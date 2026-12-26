<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import ImportContactsModal from '../components/Cms/ImportContactsModal.vue'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MDatePicker from '../components/ui/MDatePicker.vue'
import MInput from '../components/ui/MInput.vue'
import MModal from '../components/ui/MModal.vue'
import { ApiError, api } from '../services/api'

interface PatientContactSummary {
  sms_consent: boolean
  whatsapp_consent: boolean
  is_primary: boolean
  is_active: boolean
}

interface PatientListItem {
  id: number
  patient_no: string | null
  first_name: string
  last_name: string
  full_name: string
  phone_primary: string | null
  status: string
  is_restricted: boolean
  restriction_reason: string | null
  contacts?: PatientContactSummary[]
}

interface ServiceGroup {
  service_id: number
  name: string
  patient_count: number
}

interface PatientListResponse {
  data: PatientListItem[]
  meta: { total: number; current_page: number; last_page: number; from: number | null; to: number | null }
}

interface DuplicateWarning {
  message: string
  patient_id: number
  patient_no: string
  full_name: string
}

const patients = ref<PatientListItem[]>([])
const total = ref(0)
const loading = ref(true)
const error = ref<string | null>(null)
const search = ref('')
const statusFilter = ref('')
const serviceFilter = ref<number | ''>('')
const serviceGroups = ref<ServiceGroup[]>([])
const groupsExpanded = ref(false)
const GROUPS_PREVIEW_LIMIT = 10
const page = ref(1)
const lastPage = ref(1)
const from = ref(0)
const to = ref(0)
const listTop = ref<HTMLElement | null>(null)

const modalOpen = ref(false)
const importOpen = ref(false)
const creating = ref(false)
const formErrors = ref<Record<string, string[]>>({})
const duplicateWarning = ref<DuplicateWarning | null>(null)

const form = reactive({
  first_name: '',
  last_name: '',
  birth_date: '',
  gender: '',
  phone: '',
  email: '',
  notes: '',
  sms_consent: true,
  whatsapp_consent: true,
})

let searchTimer: ReturnType<typeof setTimeout> | undefined

async function load(): Promise<void> {
  loading.value = true
  error.value = null

  try {
    const params = new URLSearchParams()
    if (search.value) params.set('q', search.value)
    if (statusFilter.value === 'restricted') {
      params.set('restricted', '1')
    } else if (statusFilter.value) {
      params.set('status', statusFilter.value)
    }
    if (serviceFilter.value) params.set('service_id', String(serviceFilter.value))
    params.set('page', String(page.value))

    const response = await api.get<PatientListResponse>(`/patients?${params.toString()}`)
    patients.value = response.data
    total.value = response.meta.total
    lastPage.value = response.meta.last_page
    page.value = response.meta.current_page
    from.value = response.meta.from ?? 0
    to.value = response.meta.to ?? 0
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Hastalar yüklenemedi.'
  } finally {
    loading.value = false
  }
}

watch(search, () => {
  clearTimeout(searchTimer)
  page.value = 1
  searchTimer = setTimeout(load, 300)
})

watch(statusFilter, () => {
  page.value = 1
  load()
})

watch(serviceFilter, () => {
  page.value = 1
  load()
})

async function loadServiceGroups(): Promise<void> {
  const response = await api.get<{ data: ServiceGroup[] }>('/patients/service-groups').catch(() => ({ data: [] }))
  serviceGroups.value = response.data
}

const selectedGroup = computed(
  () => serviceGroups.value.find((group) => group.service_id === serviceFilter.value) ?? null,
)

const visibleGroups = computed(() => {
  if (groupsExpanded.value) return serviceGroups.value

  const top = serviceGroups.value.slice(0, GROUPS_PREVIEW_LIMIT)
  const selected = selectedGroup.value

  if (selected && !top.some((group) => group.service_id === selected.service_id)) {
    return [...top, selected]
  }

  return top
})

function toggleServiceGroup(serviceId: number): void {
  serviceFilter.value = serviceFilter.value === serviceId ? '' : serviceId
}

function clearGroupFilter(): void {
  serviceFilter.value = ''
}

const visiblePages = computed<(number | 'ellipsis')[]>(() => {
  const pages = lastPage.value
  const current = page.value

  if (pages <= 7) return Array.from({ length: pages }, (_, index) => index + 1)

  const selected = new Set<number>([1, pages, current - 1, current, current + 1])
  const sorted = [...selected].filter((value) => value >= 1 && value <= pages).sort((a, b) => a - b)
  const result: (number | 'ellipsis')[] = []

  sorted.forEach((value, index) => {
    if (index > 0 && value - sorted[index - 1] > 1) result.push('ellipsis')
    result.push(value)
  })

  return result
})

async function goToPage(nextPage: number): Promise<void> {
  if (nextPage < 1 || nextPage > lastPage.value || nextPage === page.value) return

  page.value = nextPage
  await load()
  listTop.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

function openCreate(): void {
  Object.assign(form, {
    first_name: '',
    last_name: '',
    birth_date: '',
    gender: '',
    phone: '',
    email: '',
    notes: '',
    sms_consent: true,
    whatsapp_consent: true,
  })
  formErrors.value = {}
  duplicateWarning.value = null
  modalOpen.value = true
}

function patientInitials(patient: PatientListItem): string {
  const first = patient.first_name.trim().charAt(0)
  const last = patient.last_name.trim().charAt(0)
  return `${first}${last}`.toLocaleUpperCase('tr-TR') || '?'
}

/** Birincil iletişim kaydının SMS / WhatsApp izin durumu (özet rozet için). */
function patientConsents(patient: PatientListItem): { sms: boolean; whatsapp: boolean } | null {
  const contacts = patient.contacts ?? []
  const primary = contacts.find((contact) => contact.is_primary && contact.is_active) ?? contacts.find((contact) => contact.is_active)
  if (!primary) return null
  return { sms: primary.sms_consent, whatsapp: primary.whatsapp_consent }
}

async function createPatient(): Promise<void> {
  creating.value = true
  formErrors.value = {}
  duplicateWarning.value = null

  try {
    const response = await api.post<{ data: PatientListItem; duplicate_warning: DuplicateWarning | null }>('/patients', {
      ...form,
      birth_date: form.birth_date || null,
      phone: form.phone || null,
      email: form.email || null,
      notes: form.notes || null,
    })

    if (response.duplicate_warning) {
      duplicateWarning.value = response.duplicate_warning
    }

    modalOpen.value = false
    await load()
  } catch (err) {
    if (err instanceof ApiError) {
      formErrors.value = err.errors
    }
  } finally {
    creating.value = false
  }
}

onMounted(() => {
  load()
  loadServiceGroups()
})
</script>

<template>
  <div class="py-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-heading-2 text-ink">Hastalar</h1>
        <p class="mt-0.5 text-body-sm text-steel">{{ total }} kayıt</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <MButton variant="secondary" @click="importOpen = true">Excel’den İçe Aktar</MButton>
        <MButton variant="primary" @click="openCreate">+ Yeni Hasta</MButton>
      </div>
    </div>

    <div
      v-if="duplicateWarning"
      class="mt-4 flex items-start justify-between gap-4 rounded-xxxl bg-surface-yellow p-4"
      role="alert"
    >
      <div>
        <p class="text-body-sm font-medium text-yellow-dark">{{ duplicateWarning.message }}</p>
        <RouterLink :to="`/hastalar/${duplicateWarning.patient_id}`" class="text-body-sm font-medium text-brand-blue">
          {{ duplicateWarning.full_name }} ({{ duplicateWarning.patient_no }})
        </RouterLink>
      </div>
      <button type="button" class="text-yellow-dark" aria-label="Uyarıyı kapat" @click="duplicateWarning = null">✕</button>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-3">
      <input
        v-model="search"
        type="search"
        placeholder="Ad, hasta no veya telefon ara…"
        class="h-10 w-full max-w-[24rem] rounded-lg border border-hairline bg-surface px-3 py-3 text-body-sm text-ink placeholder:text-steel focus:border-2 focus:border-brand-blue focus:outline-none"
      />
      <select
        v-model="statusFilter"
        class="h-10 rounded-full border border-hairline-strong bg-canvas px-3 py-1 text-body-sm font-medium text-ink"
      >
        <option value="">Tüm durumlar</option>
        <option value="active">Aktif</option>
        <option value="archived">Arşivli</option>
        <option value="restricted">İşlem yapılmayacak</option>
      </select>
    </div>

    <!-- Hizmet grupları: hizmete göre hasta listesi filtresi -->
    <div v-if="serviceGroups.length" class="mt-4 rounded-xxxl border border-hairline-soft bg-canvas p-4">
      <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
          <p class="text-body-sm font-medium text-ink">Hizmete göre hasta grupları</p>
          <p class="mt-0.5 text-caption text-steel">
            Bir gruba tıklayın; o hizmeti almış hastalar aşağıda listelenir.
          </p>
        </div>
        <button
          v-if="selectedGroup"
          type="button"
          class="text-caption font-medium text-brand-blue"
          @click="clearGroupFilter"
        >
          Grubu temizle
        </button>
      </div>

      <div class="mt-3 flex flex-wrap gap-2">
        <button
          v-for="group in visibleGroups"
          :key="group.service_id"
          type="button"
          class="rounded-full px-3 py-1.5 text-body-sm font-medium transition-colors"
          :class="serviceFilter === group.service_id
            ? 'bg-primary text-on-primary'
            : 'border border-hairline bg-canvas text-ink hover:bg-surface'"
          @click="toggleServiceGroup(group.service_id)"
        >
          {{ group.name }} ({{ group.patient_count }})
        </button>
      </div>

      <button
        v-if="serviceGroups.length > GROUPS_PREVIEW_LIMIT"
        type="button"
        class="mt-2 text-caption font-medium text-brand-blue"
        @click="groupsExpanded = !groupsExpanded"
      >
        {{ groupsExpanded ? 'Daha az göster' : `Tüm grupları göster (${serviceGroups.length})` }}
      </button>
    </div>

    <div v-if="selectedGroup" class="mt-4 flex flex-wrap items-center gap-2 text-body-sm text-steel">
      <span class="font-medium text-ink">{{ selectedGroup.name }} hastaları</span>
      <span>· {{ total }} hasta</span>
    </div>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>

    <div v-if="loading" class="mt-4 text-body-sm text-stone">Yükleniyor…</div>

    <ul v-else-if="patients.length" ref="listTop" class="mt-4 space-y-2">
      <li v-for="patient in patients" :key="patient.id">
        <RouterLink
          :to="`/hastalar/${patient.id}`"
          class="group flex items-center gap-3.5 rounded-2xl border border-hairline-soft bg-canvas px-4 py-3 transition-all hover:border-hairline-strong hover:shadow-subtle sm:gap-4"
        >
          <span
            class="flex size-10 shrink-0 items-center justify-center rounded-full text-body-sm font-semibold"
            :class="patient.is_restricted ? 'bg-brand-red text-coral-dark' : 'bg-surface text-slate'"
            aria-hidden="true"
          >
            {{ patientInitials(patient) }}
          </span>

          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
              <p class="truncate text-body-md font-medium text-ink">{{ patient.full_name }}</p>
              <MBadge v-if="patient.is_restricted" variant="danger">İşlem yapılmayacak</MBadge>
            </div>
            <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-caption text-steel">
              <span>{{ patient.patient_no ?? '—' }}</span>
              <span aria-hidden="true">·</span>
              <span class="truncate">{{ patient.phone_primary ?? 'Telefon yok' }}</span>
              <template v-if="patientConsents(patient)">
                <span
                  class="hidden items-center gap-1 rounded-full px-1.5 py-px text-micro font-medium sm:inline-flex"
                  :class="patientConsents(patient)?.sms ? 'bg-surface text-slate' : 'bg-brand-red text-coral-dark'"
                  :title="patientConsents(patient)?.sms ? 'SMS izni var' : 'SMS izni yok'"
                >
                  SMS {{ patientConsents(patient)?.sms ? '✓' : 'yok' }}
                </span>
                <span
                  class="hidden items-center gap-1 rounded-full px-1.5 py-px text-micro font-medium sm:inline-flex"
                  :class="patientConsents(patient)?.whatsapp ? 'bg-surface text-slate' : 'bg-brand-red text-coral-dark'"
                  :title="patientConsents(patient)?.whatsapp ? 'WhatsApp izni var' : 'WhatsApp izni yok'"
                >
                  WhatsApp {{ patientConsents(patient)?.whatsapp ? '✓' : 'yok' }}
                </span>
              </template>
            </p>
          </div>

          <div class="flex shrink-0 items-center gap-2">
            <span
              class="inline-flex items-center gap-1.5 text-caption font-medium"
              :class="patient.status === 'active' ? 'text-slate' : 'text-steel'"
            >
              <span
                class="size-1.5 rounded-full"
                :class="patient.status === 'active' ? 'bg-success-accent' : 'bg-stone'"
                aria-hidden="true"
              />
              {{ patient.status === 'active' ? 'Aktif' : 'Arşivli' }}
            </span>
            <span
              class="flex size-7 items-center justify-center rounded-full text-stone transition-colors group-hover:bg-surface group-hover:text-ink"
              aria-hidden="true"
            >
              <svg viewBox="0 0 20 20" fill="none" class="size-4">
                <path d="M7.5 5l5 5-5 5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </span>
          </div>
        </RouterLink>
      </li>
    </ul>

    <p v-else class="mt-4 text-body-sm text-steel">Kayıt bulunamadı. Yeni hasta oluşturabilirsiniz.</p>

    <div v-if="!loading && patients.length" class="mt-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-caption text-steel">{{ from }}–{{ to }} / {{ total }} kayıt</p>
      <div class="flex flex-wrap items-center gap-1">
        <button
          type="button"
          class="h-8 rounded-full border border-hairline-strong px-3 text-caption text-ink transition-colors hover:bg-surface disabled:cursor-not-allowed disabled:opacity-40"
          :disabled="page <= 1"
          @click="goToPage(page - 1)"
        >
          ‹ Önceki
        </button>
        <template v-for="(item, index) in visiblePages" :key="index">
          <span v-if="item === 'ellipsis'" class="px-1 text-caption text-steel">…</span>
          <button
            v-else
            type="button"
            class="flex size-8 items-center justify-center rounded-full text-caption font-medium transition-colors"
            :class="item === page ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-ink hover:bg-surface'"
            @click="goToPage(item)"
          >
            {{ item }}
          </button>
        </template>
        <button
          type="button"
          class="h-8 rounded-full border border-hairline-strong px-3 text-caption text-ink transition-colors hover:bg-surface disabled:cursor-not-allowed disabled:opacity-40"
          :disabled="page >= lastPage"
          @click="goToPage(page + 1)"
        >
          Sonraki ›
        </button>
      </div>
    </div>

    <MModal :open="modalOpen" title="Yeni Hasta" @close="modalOpen = false">
      <form id="patient-create-form" class="space-y-4" novalidate @submit.prevent="createPatient">
        <div class="grid gap-4 sm:grid-cols-2">
          <MInput v-model="form.first_name" label="Ad" required :error="formErrors.first_name?.[0]" />
          <MInput v-model="form.last_name" label="Soyad" required :error="formErrors.last_name?.[0]" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <MDatePicker v-model="form.birth_date" label="Doğum tarihi" :error="formErrors.birth_date?.[0]" />
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Cinsiyet</span>
            <select v-model="form.gender" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option value="">Belirtilmedi</option>
              <option value="female">Kadın</option>
              <option value="male">Erkek</option>
              <option value="other">Diğer</option>
            </select>
          </label>
        </div>
        <MInput v-model="form.phone" label="Telefon" placeholder="05xx xxx xx xx" :error="formErrors.phone?.[0]" />
        <MInput v-model="form.email" label="E-posta" type="email" :error="formErrors.email?.[0]" />
        <MInput v-model="form.notes" label="Not" :error="formErrors.notes?.[0]" />
        <div class="grid gap-2 sm:grid-cols-2">
          <label class="flex items-center gap-2 text-body-sm text-ink">
            <input v-model="form.sms_consent" type="checkbox" class="size-4 rounded accent-brand-blue" />
            SMS izni var
          </label>
          <label class="flex items-center gap-2 text-body-sm text-ink">
            <input v-model="form.whatsapp_consent" type="checkbox" class="size-4 rounded accent-brand-blue" />
            WhatsApp izni var
          </label>
        </div>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="modalOpen = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="patient-create-form" :loading="creating">Kaydet</MButton>
        </div>
      </template>
    </MModal>

    <ImportContactsModal :open="importOpen" target="patients" @close="importOpen = false" @imported="load" />
  </div>
</template>
