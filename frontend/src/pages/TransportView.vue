<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MDatePicker from '../components/ui/MDatePicker.vue'
import { ApiError, api } from '../services/api'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()

type Tab = 'calendar' | 'drivers' | 'vehicles' | 'settings'
const tab = ref<Tab>('calendar')

interface DriverItem {
  id: number
  name: string
  phone: string | null
  work_start: string | null
  work_end: string | null
  is_active: boolean
}

interface VehicleItem {
  id: number
  plate: string
  description: string | null
  is_active: boolean
}

interface AssignmentItem {
  id: number
  appointment: { id: number; patient_name: string | null; starts_at: string | null; ends_at: string | null; employees: string[] }
  driver: { id: number; name: string } | null
  vehicle: { id: number; plate: string } | null
  pickup_at: string | null
  travel_minutes: number
  wait_policy_label: string
  return_required: boolean
  return_minutes: number | null
  pickup_point: string | null
  dropoff_point: string | null
  note: string | null
  status: string
}

const drivers = ref<DriverItem[]>([])
const vehicles = ref<VehicleItem[]>([])
const assignments = ref<AssignmentItem[]>([])
const selectedDriverId = ref<number | ''>('')
const selectedDate = ref(toDateKey(new Date()))
const loading = ref(true)
const error = ref<string | null>(null)

const driverForm = reactive({ name: '', phone: '', work_start: '', work_end: '' })
const vehicleForm = reactive({ plate: '', description: '' })

const canManageDrivers = computed(() => auth.hasPermission('transport.drivers.manage'))
const canManageVehicles = computed(() => auth.hasPermission('transport.vehicles.manage'))
const canManageSettings = computed(() => auth.hasPermission('settings.manage'))

const schedulingSettings = reactive({
  'business_hours.start': '08:00',
  'business_hours.end': '18:00',
  slot_step_minutes: 15,
  default_travel_minutes: 30,
  buffer_minutes: 10,
  cancel_reason_required: false,
  reminder_hours_before: '24,2',
})

function toDateKey(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function formatTime(iso: string | null): string {
  return iso ? new Date(iso).toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' }) : '—'
}

async function loadCalendar(): Promise<void> {
  if (selectedDriverId.value === '') return

  try {
    const params = new URLSearchParams({ date: selectedDate.value, driver_id: String(selectedDriverId.value) })
    const response = await api.get<{ data: AssignmentItem[] }>(`/transport/assignments?${params.toString()}`)
    assignments.value = response.data
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Sürücü takvimi yüklenemedi.'
  }
}

async function loadAll(): Promise<void> {
  loading.value = true
  error.value = null

  try {
    const [driverResponse, vehicleResponse] = await Promise.all([
      api.get<{ data: DriverItem[] }>('/drivers'),
      api.get<{ data: VehicleItem[] }>('/vehicles'),
    ])
    drivers.value = driverResponse.data
    vehicles.value = vehicleResponse.data
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Veriler yüklenemedi.'
  } finally {
    loading.value = false
  }

  await loadCalendar()
}

async function saveDriver(): Promise<void> {
  await api.post('/drivers', { ...driverForm, work_start: driverForm.work_start || null, work_end: driverForm.work_end || null })
  Object.assign(driverForm, { name: '', phone: '', work_start: '', work_end: '' })
  await loadAll()
}

async function saveVehicle(): Promise<void> {
  await api.post('/vehicles', { ...vehicleForm })
  Object.assign(vehicleForm, { plate: '', description: '' })
  await loadAll()
}

async function toggleDriverActive(driver: DriverItem): Promise<void> {
  await api.patch(`/drivers/${driver.id}`, { is_active: !driver.is_active })
  await loadAll()
}

async function loadSettings(): Promise<void> {
  try {
    const response = await api.get<{ data: Record<string, unknown> }>('/scheduling/settings')
    const raw = response.data
    const businessHours = (raw.business_hours ?? {}) as { start?: string; end?: string }

    schedulingSettings['business_hours.start'] = businessHours.start ?? '08:00'
    schedulingSettings['business_hours.end'] = businessHours.end ?? '18:00'
    schedulingSettings.slot_step_minutes = (raw.slot_step_minutes as number) ?? 15
    schedulingSettings.default_travel_minutes = (raw.default_travel_minutes as number) ?? 30
    schedulingSettings.buffer_minutes = (raw.buffer_minutes as number) ?? 10
    schedulingSettings.cancel_reason_required = (raw.cancel_reason_required as boolean) ?? false
    schedulingSettings.reminder_hours_before = String(raw.reminder_hours_before ?? '24,2')
  } catch {
    // ayarlar okunamazsa varsayılanlar
  }
}

async function saveSettings(): Promise<void> {
  await api.patch('/scheduling/settings', {
    business_hours: {
      start: schedulingSettings['business_hours.start'],
      end: schedulingSettings['business_hours.end'],
    },
    slot_step_minutes: schedulingSettings.slot_step_minutes,
    default_travel_minutes: schedulingSettings.default_travel_minutes,
    buffer_minutes: schedulingSettings.buffer_minutes,
    cancel_reason_required: schedulingSettings.cancel_reason_required,
    reminder_hours_before: schedulingSettings.reminder_hours_before,
  })
}

watch([selectedDriverId, selectedDate], loadCalendar)

onMounted(loadAll)
</script>

<template>
  <div class="py-8">
    <h1 class="text-heading-2 text-ink">Ulaşım</h1>
    <p class="mt-1 text-body-sm text-steel">Sürücü ve araç takvimi, sürücü/araç yönetimi.</p>

    <div class="mt-6 flex flex-wrap gap-2">
      <button
        v-for="t in (['calendar', 'drivers', 'vehicles', 'settings'] as const)"
        :key="t"
        type="button"
        class="rounded-full px-3 py-1.5 text-body-sm font-medium"
        :class="tab === t ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
        @click="tab = t; if (t === 'settings') void loadSettings()"
      >
        {{ { calendar: 'Sürücü Takvimi', drivers: 'Sürücüler', vehicles: 'Araçlar', settings: 'Ayarlar' }[t] }}
      </button>
    </div>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>

    <!-- SÜRÜCÜ TAKVİMİ -->
    <section v-if="tab === 'calendar'" class="mt-6">
      <div class="rounded-xxxl border border-hairline-soft bg-canvas p-3">
        <div class="flex flex-wrap items-center gap-3">
          <select v-model="selectedDriverId" class="h-9 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm">
            <option value="">Sürücü seçin</option>
            <option v-for="driver in drivers" :key="driver.id" :value="driver.id">{{ driver.name }}</option>
          </select>
          <div class="w-40"><MDatePicker v-model="selectedDate" size="sm" /></div>
        </div>
      </div>

      <div v-if="assignments.length" class="mt-4 overflow-hidden rounded-xxxl border border-hairline-soft bg-canvas">
        <div v-for="assignment in assignments" :key="assignment.id" class="flex items-start gap-3 border-b border-hairline-soft p-4 last:border-0 sm:gap-4">
          <div class="w-12 shrink-0 text-left tabular-nums sm:w-14">
            <p class="text-body-sm font-semibold text-ink">{{ formatTime(assignment.pickup_at) }}</p>
            <p class="text-caption text-steel">Alış</p>
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-body-md font-medium text-ink">{{ assignment.appointment.patient_name }}</p>
            <p class="mt-1 text-caption text-steel">
              Personel: {{ assignment.appointment.employees.join(', ') || '—' }} ·
              Yol {{ assignment.travel_minutes }} dk ·
              Hizmet {{ formatTime(assignment.appointment.starts_at) }}–{{ formatTime(assignment.appointment.ends_at) }}
            </p>
            <p class="mt-1 text-caption text-steel">
              {{ assignment.wait_policy_label }}<template v-if="assignment.return_required"> · Dönüş {{ assignment.return_minutes ?? '—' }} dk</template>
              <template v-if="assignment.pickup_point"> · Alış: {{ assignment.pickup_point }}</template>
              <template v-if="assignment.dropoff_point"> · Bırakış: {{ assignment.dropoff_point }}</template>
            </p>
            <RouterLink :to="`/randevular?appointment=${assignment.appointment.id}`" class="mt-1 inline-block text-caption font-medium text-brand-blue">
              Randevuyu aç ↗
            </RouterLink>
          </div>
          <div class="flex w-24 shrink-0 justify-center sm:w-28">
            <MBadge :variant="assignment.status === 'completed' ? 'success' : 'neutral'">{{ assignment.status }}</MBadge>
          </div>
        </div>
      </div>
      <p v-else class="mt-6 text-body-sm text-steel">Bu gün sürücü için görev yok.</p>
    </section>

    <!-- SÜRÜCÜLER -->
    <section v-if="tab === 'drivers'" class="mt-6 max-w-2xl">
      <div v-if="canManageDrivers" class="rounded-xxxl border border-hairline p-4">
        <form class="grid gap-3 sm:grid-cols-2" novalidate @submit.prevent="saveDriver">
          <input v-model="driverForm.name" placeholder="Sürücü adı *" required class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <input v-model="driverForm.phone" placeholder="Telefon" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <input v-model="driverForm.work_start" type="time" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <input v-model="driverForm.work_end" type="time" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <MButton variant="primary" type="submit" class="sm:col-span-2">Sürücü ekle</MButton>
        </form>
      </div>
      <ul class="mt-4 space-y-2">
        <li v-for="driver in drivers" :key="driver.id" class="flex items-center justify-between rounded-xl border border-hairline-soft bg-canvas p-3">
          <div>
            <p class="text-body-sm font-medium text-ink">{{ driver.name }}</p>
            <p class="text-caption text-steel">{{ driver.phone ?? '—' }} · {{ driver.work_start ?? '—' }}–{{ driver.work_end ?? '—' }}</p>
          </div>
          <div class="flex items-center gap-3">
            <MBadge :variant="driver.is_active ? 'success' : 'neutral'">{{ driver.is_active ? 'Aktif' : 'Pasif' }}</MBadge>
            <button v-if="canManageDrivers" type="button" class="text-caption text-brand-blue" @click="toggleDriverActive(driver)">
              {{ driver.is_active ? 'Pasife al' : 'Aktifleştir' }}
            </button>
          </div>
        </li>
        <li v-if="drivers.length === 0" class="text-body-sm text-steel">Sürücü tanımlanmamış.</li>
      </ul>
    </section>

    <!-- ARAÇLAR -->
    <section v-if="tab === 'vehicles'" class="mt-6 max-w-2xl">
      <div v-if="canManageVehicles" class="rounded-xxxl border border-hairline p-4">
        <form class="grid gap-3 sm:grid-cols-2" novalidate @submit.prevent="saveVehicle">
          <input v-model="vehicleForm.plate" placeholder="Plaka *" required class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <input v-model="vehicleForm.description" placeholder="Açıklama" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <MButton variant="primary" type="submit" class="sm:col-span-2">Araç ekle</MButton>
        </form>
      </div>
      <ul class="mt-4 space-y-2">
        <li v-for="vehicle in vehicles" :key="vehicle.id" class="flex items-center justify-between rounded-xl border border-hairline-soft bg-canvas p-3">
          <div>
            <p class="text-body-sm font-medium text-ink">{{ vehicle.plate }}</p>
            <p class="text-caption text-steel">{{ vehicle.description ?? '—' }}</p>
          </div>
          <MBadge :variant="vehicle.is_active ? 'success' : 'neutral'">{{ vehicle.is_active ? 'Aktif' : 'Pasif' }}</MBadge>
        </li>
        <li v-if="vehicles.length === 0" class="text-body-sm text-steel">Araç tanımlanmamış.</li>
      </ul>
    </section>

    <!-- AYARLAR -->
    <section v-if="tab === 'settings'" class="mt-6 max-w-[36rem]">
      <p v-if="!canManageSettings" class="text-body-sm text-steel">Ayarları düzenlemek için yetkiniz yok.</p>
      <form v-else class="space-y-4 rounded-xxxl border border-hairline p-4" novalidate @submit.prevent="saveSettings">
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block"><span class="mb-1 block text-caption text-steel">Çalışma başlangıcı</span>
            <input v-model="schedulingSettings['business_hours.start']" type="time" class="h-10 w-full rounded-lg border border-hairline-strong px-3 text-body-sm" /></label>
          <label class="block"><span class="mb-1 block text-caption text-steel">Çalışma bitişi</span>
            <input v-model="schedulingSettings['business_hours.end']" type="time" class="h-10 w-full rounded-lg border border-hairline-strong px-3 text-body-sm" /></label>
          <label class="block"><span class="mb-1 block text-caption text-steel">Slot adımı (dk)</span>
            <input v-model.number="schedulingSettings.slot_step_minutes" type="number" min="5" class="h-10 w-full rounded-lg border border-hairline-strong px-3 text-body-sm" /></label>
          <label class="block"><span class="mb-1 block text-caption text-steel">Varsayılan yolculuk süresi (dk)</span>
            <input v-model.number="schedulingSettings.default_travel_minutes" type="number" min="1" class="h-10 w-full rounded-lg border border-hairline-strong px-3 text-body-sm" /></label>
          <label class="block"><span class="mb-1 block text-caption text-steel">Ulaşım tamponu (dk)</span>
            <input v-model.number="schedulingSettings.buffer_minutes" type="number" min="0" class="h-10 w-full rounded-lg border border-hairline-strong px-3 text-body-sm" /></label>
          <label class="block"><span class="mb-1 block text-caption text-steel">Hatırlatma (saat öncesi, virgülle)</span>
            <input v-model="schedulingSettings.reminder_hours_before" type="text" inputmode="numeric" placeholder="24,2" class="h-10 w-full rounded-lg border border-hairline-strong px-3 text-body-sm" /></label>
        </div>
        <label class="flex items-center gap-2 text-body-sm text-ink">
          <input v-model="schedulingSettings.cancel_reason_required" type="checkbox" class="size-4 rounded accent-brand-blue" />
          İptal nedeni zorunlu
        </label>
        <p class="text-caption text-stone">Personel çalışma saatleri ve personel randevu süreleri Personel kayıtlarından yönetilir.</p>
        <MButton variant="primary" type="submit">Ayarları kaydet</MButton>
      </form>
    </section>
  </div>
</template>
