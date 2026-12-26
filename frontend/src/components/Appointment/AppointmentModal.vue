<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import MButton from '../ui/MButton.vue'
import MDatePicker from '../ui/MDatePicker.vue'
import MInput from '../ui/MInput.vue'
import MModal from '../ui/MModal.vue'
import ConflictModal from './ConflictModal.vue'
import { ApiError, api } from '../../services/api'
import type { AlternativeSlot, ConflictDetail } from '../../services/api'
import { useAuthStore } from '../../stores/auth'

const props = withDefaults(
  defineProps<{
    open: boolean
    patientId?: number | null
    patientName?: string
    patientRestricted?: boolean
    restrictionReason?: string | null
  }>(),
  { patientId: null, patientName: '', patientRestricted: false, restrictionReason: null },
)

const emit = defineEmits<{
  close: []
  created: [transportWarnings: string[]]
}>()

const auth = useAuthStore()

interface PatientOption {
  id: number
  full_name: string
  patient_no: string | null
  phone_primary: string | null
  is_restricted?: boolean
  restriction_reason?: string | null
}

interface EmployeeOption {
  id: number
  name: string
  color: string | null
  job_title: string | null
  user_id: number | null
}

interface ServiceOption {
  id: number
  name: string
  code: string
  duration_minutes: number
  is_bookable: boolean
  is_active: boolean
}

interface DriverOption {
  id: number
  name: string
  is_active: boolean
}

interface VehicleOption {
  id: number
  plate: string
  is_active: boolean
}

const services = ref<ServiceOption[]>([])
const employees = ref<EmployeeOption[]>([])
const drivers = ref<DriverOption[]>([])
const vehicles = ref<VehicleOption[]>([])

// --- Hasta seçimi ---
const patientQuery = ref('')
const patientResults = ref<PatientOption[]>([])
const patientId = ref<number | null>(props.patientId)
const patientDisplayName = ref(props.patientName ?? '')
let patientSearchTimer: ReturnType<typeof setTimeout> | undefined

// "İşlem yapılmayacak" işaretli hasta: randevu kaydı öncesi kırmızı onay ister.
const selectedRestricted = ref(props.patientRestricted)
const selectedRestrictionReason = ref<string | null>(props.restrictionReason ?? null)
const restrictionAcknowledged = ref(false)
const restrictionConfirmOpen = ref(false)

function patientSearch(query: string): void {
  clearTimeout(patientSearchTimer)
  patientSearchTimer = setTimeout(async () => {
    try {
      const response = await api.get<{ data: PatientOption[] }>(`/patients?q=${encodeURIComponent(query)}`)
      patientResults.value = response.data
    } catch {
      patientResults.value = []
    }
  }, 250)
}

watch(patientQuery, (query) => {
  if (query === patientDisplayName.value) return
  patientSearch(query)
})

function selectPatient(patient: PatientOption): void {
  patientId.value = patient.id
  patientDisplayName.value = `${patient.full_name} (${patient.patient_no ?? '—'})`
  patientQuery.value = patientDisplayName.value
  patientResults.value = []
  selectedRestricted.value = Boolean(patient.is_restricted)
  selectedRestrictionReason.value = patient.restriction_reason ?? null
  restrictionAcknowledged.value = false
}

// --- Form ---
const todayIso = () => new Date().toISOString().slice(0, 10)
const currentTime = () => new Date().toTimeString().slice(0, 5)

const form = reactive({
  service_ids: [] as number[],
  employee_ids: [] as number[],
  starts_date: todayIso(),
  starts_time: currentTime(),
  duration_minutes: 30,
  location_type: 'center' as 'center' | 'home',
  transport_required: false,
  notes: '',
  // Ulaşım
  driver_id: '' as number | '',
  vehicle_id: '' as number | '',
  pickup_at: '', // datetime-local
  travel_minutes: 30,
  wait_policy: 'drop_off' as 'wait' | 'drop_off',
  return_required: false,
  return_minutes: 30,
  pickup_point: '',
  dropoff_point: '',
})

const formErrors = ref<Record<string, string[]>>({})
const formErrorMessage = ref<string | null>(null)
const submitting = ref(false)

// --- Çakışma modalı ---
const conflictOpen = ref(false)
const conflicts = ref<ConflictDetail[]>([])
const alternatives = ref<AlternativeSlot[]>([])
const transportWarnings = ref<string[]>([])

const canOverride = computed(() => auth.hasPermission('appointments.scheduling.override'))

const totalServiceDuration = computed(() =>
  services.value
    .filter((service) => form.service_ids.includes(service.id))
    .reduce((sum, service) => sum + service.duration_minutes, 0),
)

watch(totalServiceDuration, (minutes) => {
  if (minutes > 0) {
    form.duration_minutes = minutes
  }
})

watch(
  () => form.location_type,
  (location) => {
    if (location === 'home') {
      form.transport_required = true
    }
  },
)

function toggleId(list: number[], id: number): void {
  const index = list.indexOf(id)
  if (index >= 0) {
    list.splice(index, 1)
  } else {
    list.push(id)
  }
}

function localDateTimeToIso(date: string, time: string): string {
  return new Date(`${date}T${time}`).toISOString()
}

function payload(override = false, overrideReason = '', confirmRestricted = false): Record<string, unknown> {
  const transport =
    form.transport_required && form.driver_id && form.vehicle_id
      ? {
          driver_id: form.driver_id,
          vehicle_id: form.vehicle_id,
          pickup_at: form.pickup_at ? new Date(form.pickup_at).toISOString() : null,
          travel_minutes: form.travel_minutes,
          wait_policy: form.wait_policy,
          return_required: form.return_required,
          return_minutes: form.return_required ? form.return_minutes : null,
          pickup_point: form.pickup_point || null,
          dropoff_point: form.dropoff_point || null,
        }
      : undefined

  return {
    patient_id: patientId.value,
    starts_at: localDateTimeToIso(form.starts_date, form.starts_time),
    duration_minutes: form.duration_minutes,
    service_ids: form.service_ids,
    employee_ids: form.employee_ids,
    location_type: form.location_type,
    transport_required: form.transport_required,
    transport,
    notes: form.notes || null,
    override,
    override_reason: overrideReason || null,
    confirm_restricted: confirmRestricted,
  }
}

function handleError(error: unknown): void {
  if (error instanceof ApiError) {
    formErrors.value = error.errors
    if (error.status === 409) {
      conflicts.value = error.conflicts
      alternatives.value = error.alternatives
      transportWarnings.value = error.transportWarnings
      conflictOpen.value = true
      return
    }
    formErrorMessage.value = error.message
  } else {
    formErrorMessage.value = 'Beklenmeyen bir hata oluştu.'
  }
}

async function submit(override = false, overrideReason = ''): Promise<void> {
  formErrors.value = {}
  formErrorMessage.value = null

  if (!patientId.value) {
    formErrorMessage.value = 'Hasta seçmelisiniz.'
    return
  }

  if (form.employee_ids.length === 0) {
    formErrorMessage.value = 'En az bir personel seçmelisiniz.'
    return
  }

  if (selectedRestricted.value && !restrictionAcknowledged.value) {
    restrictionConfirmOpen.value = true
    return
  }

  submitting.value = true

  try {
    const response = await api.post<{ transport_warnings?: string[] }>(
      '/appointments',
      payload(override, overrideReason, restrictionAcknowledged.value),
    )
    emit('created', response.transport_warnings ?? [])
    emit('close')
    resetForm()
  } catch (error) {
    // Hasta form açıkken işaretlenmişse backend 422 döner: kırmızı onayı aç.
    if (
      error instanceof ApiError &&
      !restrictionAcknowledged.value &&
      error.errors.patient_id?.some((message) => message.includes('işaretlenmiş'))
    ) {
      selectedRestricted.value = true
      restrictionConfirmOpen.value = true
      return
    }

    handleError(error)
  } finally {
    submitting.value = false
  }
}

function confirmRestrictedSubmit(): void {
  restrictionAcknowledged.value = true
  restrictionConfirmOpen.value = false
  void submit()
}

function onPickAlternative(slot: AlternativeSlot): void {
  conflictOpen.value = false
  const local = new Date(slot.starts_at)
  form.starts_date = `${local.getFullYear()}-${String(local.getMonth() + 1).padStart(2, '0')}-${String(local.getDate()).padStart(2, '0')}`
  form.starts_time = `${String(local.getHours()).padStart(2, '0')}:${String(local.getMinutes()).padStart(2, '0')}`
  void submit()
}

function resetForm(): void {
  form.service_ids = []
  form.notes = ''
}

async function loadCatalogs(): Promise<void> {
  const [serviceResponse, employeeResponse, driverResponse, vehicleResponse] = await Promise.all([
    api.get<{ data: ServiceOption[] }>('/services'),
    api.get<{ data: EmployeeOption[] }>('/employees?assignable=1'),
    api.get<{ data: DriverOption[] }>('/drivers').catch(() => ({ data: [] as DriverOption[] })),
    api.get<{ data: VehicleOption[] }>('/vehicles').catch(() => ({ data: [] as VehicleOption[] })),
  ])

  services.value = serviceResponse.data.filter((service) => service.is_active && service.is_bookable)
  employees.value = employeeResponse.data.filter((employee) => employee.user_id !== null)
  drivers.value = driverResponse.data.filter((driver) => driver.is_active)
  vehicles.value = vehicleResponse.data.filter((vehicle) => vehicle.is_active)
}

watch(
  () => props.open,
  (open) => {
    if (open) {
      patientId.value = props.patientId
      patientDisplayName.value = props.patientName ?? ''
      patientQuery.value = patientDisplayName.value
      selectedRestricted.value = props.patientRestricted
      selectedRestrictionReason.value = props.restrictionReason ?? null
      restrictionAcknowledged.value = false
      restrictionConfirmOpen.value = false
      loadCatalogs().catch(() => {
        formErrorMessage.value = 'Kataloglar yüklenemedi.'
      })
    }
  },
  { immediate: true },
)
</script>

<template>
  <MModal :open="open" title="Yeni Randevu" @close="emit('close')">
    <form id="appointment-form" class="space-y-4" novalidate @submit.prevent="submit(false)">
      <!-- Hasta -->
      <div v-if="!props.patientId" class="relative">
        <MInput v-model="patientQuery" label="Hasta" placeholder="Ad, hasta no veya telefon ara…" required />
        <ul v-if="patientResults.length" class="absolute z-10 mt-1 max-h-48 w-full overflow-y-auto rounded-lg border border-hairline bg-canvas shadow-modal">
          <li v-for="patient in patientResults" :key="patient.id">
            <button type="button" class="block w-full px-3 py-2 text-left text-body-sm hover:bg-surface" @click="selectPatient(patient)">
              {{ patient.full_name }} ({{ patient.patient_no ?? '—' }}) · {{ patient.phone_primary ?? '' }}
            </button>
          </li>
        </ul>
        <p class="mt-1 text-caption text-steel">{{ patientDisplayName || 'Hasta seçilmedi' }}</p>
      </div>
      <p v-else class="text-body-md font-medium text-ink">Hasta: {{ props.patientName }}</p>

      <!-- Hizmetler -->
      <fieldset>
        <legend class="mb-1.5 block text-body-sm font-medium text-ink">Hizmetler</legend>
        <div v-if="services.length" class="flex max-h-40 flex-wrap gap-2 overflow-y-auto">
          <label v-for="service in services" :key="service.id" class="flex items-center gap-1.5 rounded-full border border-hairline px-3 py-1.5 text-body-sm text-ink">
            <input type="checkbox" :checked="form.service_ids.includes(service.id)" class="size-4 rounded accent-brand-blue" @change="toggleId(form.service_ids, service.id)" />
            {{ service.name }} · {{ service.duration_minutes }} dk
          </label>
        </div>
        <p v-else class="text-body-sm text-steel">Randevuya açık hizmet yok (Katalog'dan ekleyin).</p>
      </fieldset>

      <!-- Personel -->
      <fieldset>
        <legend class="mb-1.5 block text-body-sm font-medium text-ink">Personel</legend>
        <div v-if="employees.length" class="flex flex-wrap gap-2">
          <label v-for="employee in employees" :key="employee.id" class="flex items-center gap-1.5 rounded-full border border-hairline px-3 py-1.5 text-body-sm text-ink">
            <input type="checkbox" :checked="form.employee_ids.includes(employee.id)" class="size-4 rounded accent-brand-blue" @change="toggleId(form.employee_ids, employee.id)" />
            <span class="size-2.5 rounded-full" :style="{ backgroundColor: employee.color ?? '#4262ff' }" />
            {{ employee.name }}
          </label>
        </div>
        <p v-else class="text-body-sm text-steel">Personel bulunamadı.</p>
      </fieldset>

      <div class="grid gap-4 sm:grid-cols-3">
        <MDatePicker v-model="form.starts_date" label="Tarih" required />
        <MInput v-model="form.starts_time" label="Saat" type="time" required />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Süre (dk)</span>
          <input v-model.number="form.duration_minutes" type="number" min="5" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink" />
        </label>
      </div>

      <div class="grid gap-4 sm:grid-cols-2">
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Servis tipi</span>
          <select v-model="form.location_type" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option value="center">Merkezde</option>
            <option value="home">Evde hizmet</option>
          </select>
        </label>
        <label class="flex items-center gap-2 self-end pb-3 text-body-sm text-ink">
          <input v-model="form.transport_required" type="checkbox" class="size-4 rounded accent-brand-blue" />
          Ulaşım gerekiyor
        </label>
      </div>

      <!-- Ulaşım -->
      <div v-if="form.transport_required" class="space-y-3 rounded-xl border border-hairline p-4">
        <p class="text-body-sm font-medium text-ink">Ulaşım planı</p>
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="block">
            <span class="mb-1.5 block text-caption text-steel">Sürücü</span>
            <select v-model="form.driver_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option value="">Seçilmedi</option>
              <option v-for="driver in drivers" :key="driver.id" :value="driver.id">{{ driver.name }}</option>
            </select>
          </label>
          <label class="block">
            <span class="mb-1.5 block text-caption text-steel">Araç</span>
            <select v-model="form.vehicle_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option value="">Seçilmedi</option>
              <option v-for="vehicle in vehicles" :key="vehicle.id" :value="vehicle.id">{{ vehicle.plate }}</option>
            </select>
          </label>
          <label class="block">
            <span class="mb-1.5 block text-caption text-steel">Alış saati</span>
            <input v-model="form.pickup_at" type="datetime-local" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink" />
          </label>
          <label class="block">
            <span class="mb-1.5 block text-caption text-steel">Tahmini yolculuk süresi (dk)</span>
            <input v-model.number="form.travel_minutes" type="number" min="1" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink" />
          </label>
          <label class="block">
            <span class="mb-1.5 block text-caption text-steel">Sürücü davranışı</span>
            <select v-model="form.wait_policy" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option value="drop_off">Bırakıp ayrılır</option>
              <option value="wait">Seans boyunca bekler</option>
            </select>
          </label>
          <label class="flex items-center gap-2 self-end pb-3 text-caption text-steel">
            <input v-model="form.return_required" type="checkbox" class="size-4 rounded accent-brand-blue" />
            Dönüş yolculuğu gerekiyor
          </label>
          <label v-if="form.return_required" class="block">
            <span class="mb-1.5 block text-caption text-steel">Tahmini dönüş süresi (dk)</span>
            <input v-model.number="form.return_minutes" type="number" min="1" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink" />
          </label>
        </div>
        <MInput v-model="form.pickup_point" label="Alış noktası" placeholder="İşletme adresi" />
        <MInput v-model="form.dropoff_point" label="Bırakış noktası" placeholder="Hasta adresi" />
      </div>

      <MInput v-model="form.notes" label="Not" />

      <p v-if="formErrorMessage" class="rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark" role="alert">{{ formErrorMessage }}</p>
      <ul v-if="Object.keys(formErrors).length" class="rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">
        <li v-for="(messages, field) in formErrors" :key="field">{{ messages[0] }}</li>
      </ul>
    </form>

    <template #footer>
      <div class="flex justify-end gap-3">
        <MButton variant="secondary" @click="emit('close')">Vazgeç</MButton>
        <MButton variant="primary" type="submit" form="appointment-form" :loading="submitting">Kaydet</MButton>
      </div>
    </template>
  </MModal>

  <ConflictModal
    :open="conflictOpen"
    :conflicts="conflicts"
    :alternatives="alternatives"
    :transport-warnings="transportWarnings"
    :can-override="canOverride"
    @close="conflictOpen = false"
    @pick-alternative="onPickAlternative"
    @override="(reason) => { conflictOpen = false; submit(true, reason); }"
    :new-patient-name="patientDisplayName"
  />

  <!-- "İşlem yapılmayacak" hasta için kırmızı onay -->
  <MModal
    :open="restrictionConfirmOpen"
    title="Dikkat: İşlem yapılmayacak hasta"
    tone="danger"
    top
    @close="restrictionConfirmOpen = false"
  >
    <div class="space-y-4">
      <div class="rounded-2xl border border-coral-dark/20 bg-brand-red p-4">
        <p class="text-body-md font-semibold text-coral-dark">{{ patientDisplayName || 'Hasta' }}</p>
        <p class="mt-1 text-body-sm text-slate">
          Bu hasta daha önce <strong class="font-semibold text-coral-dark">“İşlem yapılmayacak”</strong> olarak işaretlenmiş.
        </p>
        <p v-if="selectedRestrictionReason" class="mt-2 rounded-lg bg-canvas/70 px-3 py-2 text-body-sm text-ink">
          <span class="font-medium">Neden:</span> {{ selectedRestrictionReason }}
        </p>
      </div>
      <p class="text-body-md font-medium text-ink">
        Yine de bu hasta için randevu oluşturmak istediğinize emin misiniz?
      </p>
      <p class="text-caption text-steel">
        Onaylarsanız randevu kaydedilir ve bu onay işlem geçmişine kaydedilir.
      </p>
    </div>
    <template #footer>
      <div class="flex flex-wrap justify-end gap-3">
        <MButton variant="secondary" type="button" @click="restrictionConfirmOpen = false">Vazgeç</MButton>
        <MButton variant="danger" type="button" :loading="submitting" @click="confirmRestrictedSubmit">
          Evet, randevu oluştur
        </MButton>
      </div>
    </template>
  </MModal>
</template>
