<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MDatePicker from '../components/ui/MDatePicker.vue'
import MInput from '../components/ui/MInput.vue'
import MModal from '../components/ui/MModal.vue'
import { ApiError, api } from '../services/api'
import { formatMoney } from '../utils/format'

interface StaffAccount {
  id: number
  name: string
  email: string
  is_active: boolean
  roles: string[]
}

interface StaffItem {
  id: number
  name: string
  job_title: string | null
  employee_no: string | null
  color: string | null
  avatar_url: string | null
  has_account: boolean
  hourly_rate?: string | null
  account?: StaffAccount | null
}

interface AvailableUser {
  user_id: number
  name: string
  email: string
}

interface RoleOption {
  slug: string
  name: string
}

interface StaffIndexResponse {
  data: StaffItem[]
  can_view_all: boolean
  can_manage: boolean
  can_create: boolean
  can_view_wage: boolean
  available_users?: AvailableUser[]
  available_roles?: RoleOption[]
}

const router = useRouter()

const staff = ref<StaffItem[]>([])
const meta = reactive({
  canViewAll: false,
  canManage: false,
  canCreate: false,
  canViewWage: false,
  availableUsers: [] as AvailableUser[],
  availableRoles: [] as RoleOption[],
})
const loading = ref(true)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)

function initials(name: string): string {
  return name
    .split(' ')
    .filter(Boolean)
    .map((part) => part[0])
    .slice(0, 2)
    .join('')
    .toLocaleUpperCase('tr-TR')
}

async function load(): Promise<void> {
  loading.value = true
  error.value = null

  try {
    const response = await api.get<StaffIndexResponse>('/reports/staff')
    staff.value = response.data
    meta.canViewAll = response.can_view_all
    meta.canManage = response.can_manage
    meta.canCreate = response.can_create
    meta.canViewWage = response.can_view_wage
    meta.availableUsers = response.available_users ?? []
    meta.availableRoles = response.available_roles ?? []
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Personel listesi yüklenemedi.'
  } finally {
    loading.value = false
  }
}

const linkedCount = computed(() => staff.value.filter((person) => person.has_account).length)

/* ---------------- Yeni personel ---------------- */
const modalOpen = ref(false)
const saving = ref(false)
const formError = ref<string | null>(null)
const formErrors = ref<Record<string, string[]>>({})

const form = reactive({
  account_mode: 'new' as 'new' | 'existing',
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  roles: [] as string[],
  user_id: '' as number | '',
  job_title: '',
  specialty: '',
  employee_no: '',
  hire_date: '',
  default_duration_minutes: '',
  hourly_rate: '',
})

const selectedExistingUser = computed(
  () => meta.availableUsers.find((user) => user.user_id === form.user_id) ?? null,
)

function resetForm(): void {
  const defaultRole = meta.availableRoles.some((role) => role.slug === 'staff')
    ? 'staff'
    : meta.availableRoles[0]?.slug ?? ''

  Object.assign(form, {
    account_mode: 'new',
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    roles: defaultRole ? [defaultRole] : [],
    user_id: '',
    job_title: '',
    specialty: '',
    employee_no: '',
    hire_date: '',
    default_duration_minutes: '',
    hourly_rate: '',
  })
  formErrors.value = {}
  formError.value = null
}

function openCreate(): void {
  resetForm()
  notice.value = null
  modalOpen.value = true
}

function toggleRole(slug: string): void {
  const index = form.roles.indexOf(slug)
  if (index >= 0) form.roles.splice(index, 1)
  else form.roles.push(slug)
}

watch(
  () => form.account_mode,
  (mode) => {
    formErrors.value = {}
    formError.value = null
    if (mode === 'existing') {
      form.password = ''
      form.password_confirmation = ''
    } else {
      form.user_id = ''
    }
  },
)

async function createStaff(): Promise<void> {
  formErrors.value = {}
  formError.value = null

  const clientErrors: Record<string, string[]> = {}

  if (form.account_mode === 'new') {
    if (!form.name.trim()) clientErrors.name = ['Ad soyad zorunludur.']
    if (!form.email.trim()) clientErrors.email = ['E-posta zorunludur.']
    if (form.password.length < 8) clientErrors.password = ['Şifre en az 8 karakter olmalıdır.']
    else if (form.password !== form.password_confirmation) {
      clientErrors.password = ['Şifre ve şifre tekrarı eşleşmiyor.']
    }
    if (form.roles.length === 0) clientErrors.roles = ['En az bir rol seçmelisiniz.']
  } else if (!form.user_id) {
    clientErrors.user_id = ['Kullanıcı seçmelisiniz.']
  }

  if (Object.keys(clientErrors).length) {
    formErrors.value = clientErrors
    return
  }

  saving.value = true

  try {
    const payload: Record<string, unknown> = {
      account_mode: form.account_mode,
      job_title: form.job_title || null,
      specialty: form.specialty || null,
      employee_no: form.employee_no || null,
      hire_date: form.hire_date || null,
      default_duration_minutes: form.default_duration_minutes === '' ? null : Number(form.default_duration_minutes),
    }

    if (meta.canViewWage) {
      payload.hourly_rate = form.hourly_rate === '' ? null : form.hourly_rate
    }

    if (form.account_mode === 'new') {
      Object.assign(payload, {
        name: form.name,
        email: form.email,
        password: form.password,
        password_confirmation: form.password_confirmation,
        roles: form.roles,
      })
    } else {
      payload.user_id = form.user_id
    }

    const response = await api.post<{ message: string }>('/employees', payload)
    modalOpen.value = false
    notice.value = response.message
    await load()
  } catch (err) {
    if (err instanceof ApiError) {
      formErrors.value = err.errors
      if (Object.keys(err.errors).length === 0) formError.value = err.message
    } else {
      formError.value = 'Personel kaydedilemedi.'
    }
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="py-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-heading-2 text-ink">Personel</h1>
        <p class="mt-1 max-w-2xl text-body-sm text-steel">
          <template v-if="meta.canViewAll">
            Personel kayıtları ve bağlı panel kullanıcıları aynı yerden yönetilir. Yeni personel eklerken panel hesabını
            birlikte oluşturabilir veya personel kaydı olmayan bir kullanıcıyı bağlayabilirsiniz.
          </template>
          <template v-else>Yalnızca kendi personel profilinizi görüyorsunuz.</template>
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <MButton v-if="meta.canViewWage" variant="secondary" @click="router.push({ name: 'salaries' })">
          Maaşları gör
        </MButton>
        <MButton v-if="meta.canCreate" variant="primary" @click="openCreate">+ Personel Ekle</MButton>
      </div>
    </div>

    <p
      v-if="notice"
      class="mt-4 flex items-start justify-between gap-4 rounded-xxxl border border-hairline-soft bg-surface p-4 text-body-sm font-medium text-ink"
      role="status"
    >
      <span>{{ notice }}</span>
      <button type="button" class="text-steel" aria-label="Bildirimi kapat" @click="notice = null">✕</button>
    </p>
    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>

    <p v-if="loading" class="mt-8 text-body-sm text-stone">Yükleniyor…</p>

    <template v-else>
      <p v-if="meta.canViewAll" class="mt-5 text-caption text-steel">
        {{ staff.length }} personel · {{ linkedCount }} bağlı panel hesabı
      </p>

      <ul v-if="staff.length" class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <li v-for="person in staff" :key="person.id">
          <RouterLink
            :to="`/personel/${person.id}`"
            class="group flex h-full flex-col gap-3 rounded-xxxl border border-hairline-soft bg-canvas p-4 transition-all hover:border-hairline-strong hover:shadow-subtle"
          >
            <div class="flex items-start gap-3.5">
              <img v-if="person.avatar_url" :src="person.avatar_url" alt="" class="size-12 shrink-0 rounded-full object-cover" />
              <span
                v-else
                class="flex size-12 shrink-0 items-center justify-center rounded-full text-body-sm font-semibold text-on-primary"
                :style="{ backgroundColor: person.color ?? '#4262ff' }"
              >
                {{ initials(person.name) }}
              </span>
              <div class="min-w-0 flex-1">
                <div class="flex items-start justify-between gap-2">
                  <p class="truncate text-body-md font-medium text-ink">{{ person.name }}</p>
                  <span class="mt-0.5 shrink-0 text-stone opacity-0 transition-opacity group-hover:opacity-100" aria-hidden="true">›</span>
                </div>
                <p class="truncate text-caption text-steel">
                  {{ person.job_title ?? 'Ünvan tanımsız' }}<template v-if="person.employee_no"> · {{ person.employee_no }}</template>
                </p>
              </div>
            </div>

            <div v-if="meta.canViewAll || meta.canViewWage" class="mt-auto space-y-2 border-t border-hairline-soft pt-3">
              <template v-if="meta.canViewAll">
                <p v-if="person.account" class="flex items-center gap-1.5 text-caption text-steel">
                  <span
                    class="size-1.5 shrink-0 rounded-full"
                    :class="person.account.is_active ? 'bg-success-accent' : 'bg-stone'"
                    aria-hidden="true"
                  />
                  <span class="truncate">{{ person.account.email }}</span>
                  <span v-if="!person.account.is_active" class="shrink-0 text-stone">(pasif)</span>
                </p>
                <p v-else class="flex items-center gap-1.5 text-caption font-medium text-coral-dark">
                  <span class="size-1.5 shrink-0 rounded-full bg-coral-dark" aria-hidden="true" />
                  Panel hesabı bağlı değil
                </p>
              </template>

              <div v-if="meta.canViewAll || meta.canViewWage" class="flex flex-wrap items-center gap-1.5">
                <template v-if="meta.canViewAll">
                  <MBadge v-for="role in person.account?.roles ?? []" :key="role" variant="neutral">{{ role }}</MBadge>
                  <span v-if="!person.account" class="text-caption text-steel">Kullanıcılar sayfasından bağlayın</span>
                </template>
                <span
                  v-if="meta.canViewWage"
                  class="ml-auto inline-flex items-center rounded-full px-2.5 py-1 text-caption font-semibold"
                  :class="person.hourly_rate ? 'bg-surface text-ink' : 'bg-surface text-steel'"
                >
                  {{ person.hourly_rate ? `${formatMoney(person.hourly_rate)}/sa` : 'Saatlik ücret tanımsız' }}
                </span>
              </div>
            </div>
          </RouterLink>
        </li>
      </ul>

      <p v-else class="mt-6 rounded-xxxl border border-hairline-soft bg-canvas p-6 text-body-sm text-steel">
        {{ meta.canCreate
          ? 'Henüz personel kaydı yok. “+ Personel Ekle” ile ilk personeli ve panel hesabını oluşturun.'
          : 'Personel kaydı yok veya kullanıcınıza bağlı personel bulunmuyor.' }}
      </p>
    </template>

    <!-- YENİ PERSONEL + PANEL HESABI -->
    <MModal :open="modalOpen" title="Yeni Personel" @close="modalOpen = false">
      <form id="staff-create-form" class="space-y-4" novalidate @submit.prevent="createStaff">
        <p v-if="formError" class="rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark" role="alert">{{ formError }}</p>

        <!-- Panel hesabı -->
        <div class="space-y-3 rounded-2xl border border-hairline-soft bg-surface/60 p-4">
          <div>
            <p class="text-body-sm font-medium text-ink">Panel hesabı <span class="text-coral-dark">*</span></p>
            <p class="mt-0.5 text-caption text-steel">
              Personelin panele giriş yapabilmesi için bir kullanıcı hesabı gerekir. Yeni hesap oluşturun veya personel
              kaydı olmayan bir kullanıcıyı bağlayın.
            </p>
          </div>

          <div class="grid gap-2 sm:grid-cols-2">
            <label
              class="flex cursor-pointer items-start gap-2 rounded-xl border px-3 py-2.5 text-body-sm"
              :class="form.account_mode === 'new' ? 'border-primary bg-canvas' : 'border-hairline-soft bg-canvas'"
            >
              <input v-model="form.account_mode" type="radio" value="new" class="mt-0.5 accent-brand-blue" />
              <span>
                <span class="block font-medium text-ink">Yeni kullanıcı hesabı</span>
                <span class="mt-0.5 block text-caption text-steel">E-posta, şifre ve rolle panel hesabı açılır</span>
              </span>
            </label>
            <label
              class="flex cursor-pointer items-start gap-2 rounded-xl border px-3 py-2.5 text-body-sm"
              :class="form.account_mode === 'existing' ? 'border-primary bg-canvas' : 'border-hairline-soft bg-canvas'"
            >
              <input v-model="form.account_mode" type="radio" value="existing" class="mt-0.5 accent-brand-blue" />
              <span>
                <span class="block font-medium text-ink">Mevcut kullanıcı</span>
                <span class="mt-0.5 block text-caption text-steel">Personel kaydı olmayan bir hesaba bağlanır</span>
              </span>
            </label>
          </div>

          <template v-if="form.account_mode === 'new'">
            <div class="grid gap-4 sm:grid-cols-2">
              <MInput v-model="form.name" label="Ad soyad" required :error="formErrors.name?.[0]" />
              <MInput v-model="form.email" label="E-posta" type="email" required :error="formErrors.email?.[0]" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
              <MInput v-model="form.password" label="Şifre" type="password" required :error="formErrors.password?.[0]" />
              <MInput v-model="form.password_confirmation" label="Şifre tekrarı" type="password" required :error="formErrors.password_confirmation?.[0]" />
            </div>
            <div>
              <p class="text-body-sm font-medium text-ink">Roller <span class="text-coral-dark">*</span></p>
              <div class="mt-2 flex flex-wrap gap-2">
                <label
                  v-for="role in meta.availableRoles"
                  :key="role.slug"
                  class="flex cursor-pointer items-center gap-1.5 rounded-full border px-3 py-1.5 text-caption font-medium transition-colors"
                  :class="form.roles.includes(role.slug) ? 'border-primary bg-primary text-on-primary' : 'border-hairline bg-canvas text-ink hover:bg-surface'"
                >
                  <input type="checkbox" class="sr-only" :checked="form.roles.includes(role.slug)" @change="toggleRole(role.slug)" />
                  {{ role.name }}
                </label>
              </div>
              <p v-if="formErrors.roles?.[0]" class="mt-1 text-caption text-coral-dark">{{ formErrors.roles[0] }}</p>
              <p v-else class="mt-1.5 text-caption text-steel">Birden fazla rol seçebilirsiniz. Çoğu personel için “Personel” yeterlidir.</p>
            </div>
          </template>

          <template v-else>
            <label class="block">
              <span class="mb-1.5 block text-body-sm font-medium text-ink">Kullanıcı <span class="text-coral-dark">*</span></span>
              <select
                v-model="form.user_id"
                class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink"
              >
                <option value="">Kullanıcı seçin</option>
                <option v-for="user in meta.availableUsers" :key="user.user_id" :value="user.user_id">
                  {{ user.name }} · {{ user.email }}
                </option>
              </select>
              <span v-if="formErrors.user_id?.[0]" class="mt-1 block text-caption text-coral-dark">{{ formErrors.user_id[0] }}</span>
              <span v-else-if="selectedExistingUser" class="mt-1 block text-caption text-steel">
                Personel adı kullanıcı hesabından gelir: {{ selectedExistingUser.name }}
              </span>
              <span v-else-if="meta.availableUsers.length === 0" class="mt-1 block text-caption text-coral-dark">
                Bağlanabilecek kullanıcı yok. Yeni kullanıcı hesabı oluşturmayı seçin.
              </span>
            </label>
          </template>
        </div>

        <!-- Personel bilgileri -->
        <div class="grid gap-4 sm:grid-cols-2">
          <MInput v-model="form.job_title" label="Ünvan" placeholder="Örn. Fizyoterapist" :error="formErrors.job_title?.[0]" />
          <MInput v-model="form.specialty" label="Uzmanlık (opsiyonel)" :error="formErrors.specialty?.[0]" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <MInput v-model="form.employee_no" label="Sicil no (boşsa otomatik)" :error="formErrors.employee_no?.[0]" />
          <MDatePicker v-model="form.hire_date" label="İşe giriş tarihi" :error="formErrors.hire_date?.[0]" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <MInput
            v-model="form.default_duration_minutes"
            label="Varsayılan randevu süresi (dk)"
            type="number"
            placeholder="Örn. 30"
            :error="formErrors.default_duration_minutes?.[0]"
          />
          <MInput
            v-if="meta.canViewWage"
            v-model="form.hourly_rate"
            label="Saatlik ücret (₺)"
            type="number"
            placeholder="Örn. 250"
            :error="formErrors.hourly_rate?.[0]"
          />
        </div>
        <p v-if="!meta.canViewWage && formErrors.hourly_rate?.[0]" class="text-caption text-coral-dark">{{ formErrors.hourly_rate[0] }}</p>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" :disabled="saving" @click="modalOpen = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="staff-create-form" :loading="saving">Personeli kaydet</MButton>
        </div>
      </template>
    </MModal>
  </div>
</template>
