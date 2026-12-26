<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import ConflictModal from '../components/Appointment/ConflictModal.vue'
import AppointmentModal from '../components/Appointment/AppointmentModal.vue'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MDatePicker from '../components/ui/MDatePicker.vue'
import MIcon from '../components/ui/MIcon.vue'
import MModal from '../components/ui/MModal.vue'
import { useDialog } from '../composables/useDialog'
import { useBranding } from '../composables/useBranding'
import { ApiError, api } from '../services/api'
import type { AlternativeSlot, ConflictDetail } from '../services/api'
import { useAuthStore } from '../stores/auth'
import { appointmentWhatsAppMessage, whatsAppUrl } from '../utils/whatsapp'

const route = useRoute()
const auth = useAuthStore()
const dialog = useDialog()
const { branding } = useBranding()

type ViewMode = 'day' | 'week' | 'month'

interface AppointmentItem {
  id: number
  patient: { id: number; full_name: string | null; phone_primary: string | null }
  status: { value: string; label: string }
  location_type: { value: string; label: string }
  transport_required: boolean
  start_at: string
  end_at: string
  notes: string | null
  series_id: number | null
  services: { id: number; code: string; name: string; duration_minutes: number }[]
  employees: { id: number; name: string; color: string | null }[]
  transport_assignment: {
    id: number
    driver: { id: number; name: string } | null
    vehicle: { id: number; plate: string } | null
    pickup_at: string | null
    travel_minutes: number
    wait_policy: string
    wait_policy_label: string
    return_required: boolean
    return_minutes: number | null
    pickup_point: string | null
    dropoff_point: string | null
    note: string | null
    status: string
  } | null
  cancellation: { cancelled_at: string | null; cancelled_by: string | null; reason: string | null; notes: string | null } | null
  reminders?: { id: number; channel: string; send_at: string | null; status: string; sent_at: string | null; error: string | null }[]
  can: Record<string, boolean>
}

const STATUS_OPTIONS = [
  { value: '', label: 'Tüm durumlar' },
  { value: 'scheduled', label: 'Planlandı' },
  { value: 'confirmed', label: 'Onaylandı' },
  { value: 'completed', label: 'Tamamlandı' },
  { value: 'cancelled', label: 'İptal Edildi' },
  { value: 'no_show', label: 'Gelmedi' },
]

const appointments = ref<AppointmentItem[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)

const viewMode = ref<ViewMode>('week')
const currentDate = ref(toDateKey(new Date()))
const employeeFilter = ref<number | ''>('')
const statusFilter = ref('')
const serviceFilter = ref<number | ''>('')
const employees = ref<{ id: number; name: string; color: string | null }[]>([])
const services = ref<{ id: number; name: string }[]>([])

const createModal = ref(false)
const conflictModal = ref(false)
const conflicts = ref<ConflictDetail[]>([])

interface UnresolvedConflict {
  id: number
  resource_type: string
  resource_label: string
  resource_id: number
  existing_appointment: { id: number; patient_name: string | null; starts_at: string | null; ends_at: string | null } | null
  proposed_appointment_id: number | null
  starts_at: string | null
  ends_at: string | null
}

const unresolvedConflicts = ref<UnresolvedConflict[]>([])
const conflictActionError = ref<string | null>(null)

async function loadUnresolvedConflicts(): Promise<void> {
  const response = await api.get<{ data: UnresolvedConflict[] }>('/scheduling/conflicts').catch(() => null)
  unresolvedConflicts.value = response?.data ?? []
}

async function resolveConflict(conflict: UnresolvedConflict): Promise<void> {
  conflictActionError.value = null
  try {
    await api.patch(`/scheduling/conflicts/${conflict.id}/resolve`, {})
    await loadUnresolvedConflicts()
  } catch {
    conflictActionError.value = 'Çakışma kapatılamadı.'
  }
}

function formatConflictRange(conflict: UnresolvedConflict): string {
  if (!conflict.starts_at) return '—'
  const start = new Date(conflict.starts_at)
  const end = conflict.ends_at ? new Date(conflict.ends_at) : null
  const date = start.toLocaleDateString('tr-TR', { day: '2-digit', month: '2-digit' })
  const timeOptions: Intl.DateTimeFormatOptions = { hour: '2-digit', minute: '2-digit' }
  return `${date} ${start.toLocaleTimeString('tr-TR', timeOptions)}–${end ? end.toLocaleTimeString('tr-TR', timeOptions) : '—'}`
}
const alternatives = ref<AlternativeSlot[]>([])
const conflictWarnings = ref<string[]>([])
const conflictFor = ref<'reactivate' | 'transport'>('reactivate')

const detail = ref<AppointmentItem | null>(null)
const cancelForm = ref(false)

// Tamamlandı / Gelmedi / İptal yalnızca planlı veya onaylı randevuda gösterilir.
const detailCanComplete = computed(
  () => Boolean(detail.value && ['scheduled', 'confirmed'].includes(detail.value.status.value) && detail.value.can.complete),
)
const detailCanCancel = computed(
  () => Boolean(detail.value && ['scheduled', 'confirmed'].includes(detail.value.status.value) && detail.value.can.cancel),
)
const detailHasActions = computed(() => {
  const current = detail.value
  if (!current) return false
  if (current.status.value === 'cancelled') return current.can.reactivate
  return (current.status.value === 'scheduled' && current.can.update) || detailCanComplete.value || detailCanCancel.value
})
const cancelReason = ref('')
const cancelNotes = ref('')

const drivers = ref<{ id: number; name: string }[]>([])
const vehicles = ref<{ id: number; plate: string }[]>([])
const transportForm = reactive({
  driver_id: '' as number | '',
  vehicle_id: '' as number | '',
  pickup_at: '',
  travel_minutes: 30,
  wait_policy: 'drop_off' as 'wait' | 'drop_off',
  return_required: false,
  return_minutes: 30,
  pickup_point: '',
  dropoff_point: '',
  note: '',
})

const canOverride = computed(() => auth.hasPermission('appointments.scheduling.override'))
const canManageTransport = computed(() => auth.hasPermission('transport.assignments.manage'))

/* ---------- Tarih yardımcıları ---------- */
function toDateKey(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function parseDateKey(key: string): Date {
  const [y, m, d] = key.split('-').map(Number)
  return new Date(y, m - 1, d)
}

function addDays(d: Date, n: number): Date {
  const copy = new Date(d)
  copy.setDate(copy.getDate() + n)
  return copy
}

function startOfWeek(d: Date): Date {
  const copy = new Date(d)
  const day = (copy.getDay() + 6) % 7
  copy.setDate(copy.getDate() - day)
  copy.setHours(0, 0, 0, 0)
  return copy
}

function formatTime(iso: string): string {
  return new Date(iso).toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' })
}

function formatDateTimeShort(iso: string | null): string {
  return iso ? new Date(iso).toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' }) : '—'
}

const REMINDER_STATUS: Record<string, string> = {
  pending: 'Bekliyor',
  sent: 'Gönderildi',
  failed: 'Başarısız',
  cancelled: 'İptal',
}

function reminderVariant(status: string): 'yellow' | 'success' | 'coral' | 'neutral' {
  if (status === 'sent') return 'success'
  if (status === 'failed') return 'coral'
  if (status === 'cancelled') return 'neutral'
  return 'yellow'
}

function formatDateShort(d: Date): string {
  return d.toLocaleDateString('tr-TR', { weekday: 'short', day: 'numeric', month: 'short' })
}

function formatDateLong(key: string): string {
  return parseDateKey(key).toLocaleDateString('tr-TR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
}

function appointmentTitle(appointment: AppointmentItem): string {
  return appointment.services.map((service) => service.name).join(', ') || 'Randevu'
}

/** Haftalık görünümdeki randevu kartında WhatsApp ile hazır mesajla yazma bağlantısı. */
function appointmentWhatsAppLink(appointment: AppointmentItem): string {
  if (!appointment.patient.phone_primary) {
    return ''
  }

  const start = new Date(appointment.start_at)

  if (Number.isNaN(start.getTime())) {
    return ''
  }

  const date = start.toLocaleDateString('tr-TR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    timeZone: 'Europe/Istanbul',
  })

  const time = start.toLocaleTimeString('tr-TR', {
    hour: '2-digit',
    minute: '2-digit',
    timeZone: 'Europe/Istanbul',
  })

  return whatsAppUrl(
    appointment.patient.phone_primary,
    appointmentWhatsAppMessage({
      patient: appointment.patient.full_name ?? 'Merhaba',
      date,
      time,
      clinic: branding.value.clinic_name || 'LittClinic',
    }),
  )
}

function isCancelled(appointment: AppointmentItem): boolean {
  return appointment.status.value === 'cancelled'
}

function statusDotClass(value: string): string {
  if (value === 'confirmed' || value === 'completed') return 'bg-success-accent'
  if (value === 'cancelled') return 'bg-stone'
  if (value === 'no_show') return 'bg-coral-dark'
  return 'bg-brand-blue'
}

function statusBadgeVariant(value: string): 'neutral' | 'success' | 'coral' | 'purple' {
  if (value === 'confirmed' || value === 'completed') return 'success'
  if (value === 'no_show') return 'coral'
  if (value === 'cancelled') return 'neutral'
  return 'purple'
}

function isToday(day: Date): boolean {
  return toDateKey(day) === toDateKey(new Date())
}

function formatWeekday(day: Date): string {
  return day.toLocaleDateString('tr-TR', { weekday: 'short' })
}

function formatDayMonth(day: Date): string {
  return day.toLocaleDateString('tr-TR', { day: 'numeric', month: 'short' })
}

function shiftPeriod(direction: number): void {
  const d = parseDateKey(currentDate.value)
  if (viewMode.value === 'day') currentDate.value = toDateKey(addDays(d, direction))
  else if (viewMode.value === 'week') currentDate.value = toDateKey(addDays(d, direction * 7))
  else currentDate.value = toDateKey(new Date(d.getFullYear(), d.getMonth() + direction, 1))
}

function goToday(): void {
  currentDate.value = toDateKey(new Date())
}

/* ---------- Veri yükleme ---------- */
async function load(): Promise<void> {
  loading.value = true
  loadError.value = null

  try {
    const params = new URLSearchParams()
    const d = parseDateKey(currentDate.value)

    if (viewMode.value === 'day') {
      params.set('date', currentDate.value)
    } else if (viewMode.value === 'week') {
      const start = startOfWeek(d)
      params.set('start', start.toISOString())
      params.set('end', addDays(start, 7).toISOString())
    } else {
      const start = startOfWeek(new Date(d.getFullYear(), d.getMonth(), 1))
      params.set('start', start.toISOString())
      params.set('end', addDays(start, 42).toISOString())
    }

    if (employeeFilter.value !== '') params.set('employee_id', String(employeeFilter.value))
    if (statusFilter.value) params.set('status', statusFilter.value)

    const response = await api.get<{ data: AppointmentItem[] }>(`/appointments?${params.toString()}`)
    appointments.value = response.data
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.message : 'Randevular yüklenemedi.'
  } finally {
    loading.value = false
  }
}

const filteredAppointments = computed(() =>
  appointments.value.filter((appointment) => {
    if (serviceFilter.value !== '' && !appointment.services.some((service) => service.id === serviceFilter.value)) return false
    return true
  }),
)

const sortedAppointments = computed(() =>
  [...filteredAppointments.value].sort((a, b) => a.start_at.localeCompare(b.start_at)),
)

const weekDays = computed(() => {
  const start = startOfWeek(parseDateKey(currentDate.value))
  return Array.from({ length: 7 }, (_, i) => addDays(start, i))
})

const appointmentsByDay = computed(() => {
  const map = new Map<string, AppointmentItem[]>()
  for (const appointment of sortedAppointments.value) {
    const key = toDateKey(new Date(appointment.start_at))
    if (!map.has(key)) map.set(key, [])
    map.get(key)!.push(appointment)
  }
  return map
})

const monthGrid = computed(() => {
  const d = parseDateKey(currentDate.value)
  const start = startOfWeek(new Date(d.getFullYear(), d.getMonth(), 1))
  return Array.from({ length: 42 }, (_, i) => addDays(start, i))
})

const currentMonth = computed(() => {
  const d = parseDateKey(currentDate.value)
  return `${d.toLocaleDateString('tr-TR', { month: 'long', year: 'numeric' })}`
})

const periodTitle = computed(() => {
  const d = parseDateKey(currentDate.value)
  if (viewMode.value === 'day') return formatDateLong(currentDate.value)
  if (viewMode.value === 'week') {
    const start = startOfWeek(d)
    return `${formatDateShort(start)} – ${formatDateShort(addDays(start, 6))}`
  }
  return currentMonth.value
})

/* ---------- Aksiyonlar ---------- */
async function openDetail(appointment: AppointmentItem): Promise<void> {
  cancelForm.value = false
  try {
    const response = await api.get<{ data: AppointmentItem }>(`/appointments/${appointment.id}`)
    detail.value = response.data
  } catch {
    detail.value = appointment
  }
}

async function reloadDetail(): Promise<void> {
  if (detail.value) await openDetail(detail.value)
  await load()
}

async function cancelAppointment(): Promise<void> {
  if (!detail.value) return

  await api.post(`/appointments/${detail.value.id}/cancel`, {
    reason: cancelReason.value || null,
    notes: cancelNotes.value || null,
  })

  cancelForm.value = false
  cancelReason.value = ''
  cancelNotes.value = ''
  await reloadDetail()
}

async function deleteAppointment(target: AppointmentItem | null = detail.value): Promise<void> {
  if (!target) return

  const confirmed = await dialog.confirm(
    `${target.patient.full_name ?? 'Hasta'} randevusu kalıcı olarak silinsin mi? Bu işlem geri alınamaz.`,
    'Randevuyu sil',
  )

  if (!confirmed) return

  try {
    await api.delete(`/appointments/${target.id}`)
    if (detail.value?.id === target.id) {
      detail.value = null
    }
    await load()
  } catch (error) {
    await dialog.alert(
      error instanceof ApiError ? error.message : 'Randevu silinemedi.',
      'Silinemedi',
    )
  }
}

async function reactivate(override = false, overrideReason = ''): Promise<void> {
  if (!detail.value) return

  try {
    await api.post(`/appointments/${detail.value.id}/reactivate`, override ? { override: true, override_reason: overrideReason } : {})
    await reloadDetail()
  } catch (error) {
    if (error instanceof ApiError && error.status === 409) {
      conflicts.value = error.conflicts
      alternatives.value = error.alternatives
      conflictWarnings.value = error.transportWarnings
      conflictFor.value = 'reactivate'
      conflictModal.value = true
      return
    }
    throw error
  }
}

async function complete(action: 'complete' | 'no-show' | 'confirm'): Promise<void> {
  if (!detail.value) return
  const appointmentId = detail.value.id

  try {
    await api.post(`/appointments/${appointmentId}/${action}`)

    if (action === 'confirm') {
      await reloadDetail()
      return
    }

    // Tamamlandı / Gelmedi: detay modalı kapanır, takvim listesi tazelenir.
    if (detail.value?.id === appointmentId) {
      detail.value = null
      cancelForm.value = false
    }
    await load()
  } catch (error) {
    const message = error instanceof ApiError
      ? Object.values(error.errors)[0]?.[0] ?? error.message
      : 'Randevu güncellenemedi.'
    await dialog.alert(message, 'İşlem yapılamadı')
  }
}

async function planTransport(override = false, overrideReason = ''): Promise<void> {
  if (!detail.value) return

  try {
    await api.post(`/appointments/${detail.value.id}/transport`, {
      driver_id: transportForm.driver_id,
      vehicle_id: transportForm.vehicle_id,
      pickup_at: transportForm.pickup_at ? new Date(transportForm.pickup_at).toISOString() : null,
      travel_minutes: transportForm.travel_minutes,
      wait_policy: transportForm.wait_policy,
      return_required: transportForm.return_required,
      return_minutes: transportForm.return_required ? transportForm.return_minutes : null,
      pickup_point: transportForm.pickup_point || null,
      dropoff_point: transportForm.dropoff_point || null,
      note: transportForm.note || null,
      override,
      override_reason: overrideReason || null,
    })
    await reloadDetail()
  } catch (error) {
    if (error instanceof ApiError && error.status === 409) {
      conflicts.value = error.conflicts
      alternatives.value = error.alternatives
      conflictWarnings.value = error.transportWarnings
      conflictFor.value = 'transport'
      conflictModal.value = true
      return
    }
    if (error instanceof ApiError) {
      loadError.value = error.message
      for (const messages of Object.values(error.errors)) {
        if (messages[0]) loadError.value = messages[0]
      }
    }
  }
}

function onConflictOverride(reason: string): void {
  conflictModal.value = false
  if (conflictFor.value === 'reactivate') void reactivate(true, reason)
  else void planTransport(true, reason)
}

async function transportAction(action: 'complete' | 'cancel'): Promise<void> {
  if (!detail.value?.transport_assignment) return
  await api.post(`/transport/assignments/${detail.value.transport_assignment.id}/${action}`)
  await reloadDetail()
}

watch([currentDate, viewMode, employeeFilter, statusFilter], load)
onMounted(async () => {
  void loadUnresolvedConflicts()
  const queryAppointment = route.query.appointment
  const [employeeResponse, serviceResponse] = await Promise.all([
    api.get<{ data: { id: number; name: string; color: string | null }[] }>('/employees').catch(() => ({ data: [] })),
    api.get<{ data: { id: number; name: string }[] }>('/services').catch(() => ({ data: [] })),
  ])
  employees.value = employeeResponse.data
  services.value = serviceResponse.data

  if (viewMode.value === 'day') await load()
  else await load()

  if (queryAppointment) {
    try {
      const response = await api.get<{ data: AppointmentItem }>(`/appointments/${queryAppointment}`)
      await openDetail(response.data)
    } catch {
      // randevu bulunamadı
    }
  }
})
</script>

<template>
  <div class="py-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <h1 class="text-heading-2 text-ink">Randevular</h1>
      <MButton v-if="auth.hasPermission('appointments.create')" variant="primary" @click="createModal = true">+ Yeni Randevu</MButton>
    </div>

    <!-- Görünüm + navigasyon + filtreler -->
    <div class="mt-6 rounded-xxxl border border-hairline-soft bg-canvas p-3">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <div class="flex rounded-full bg-surface p-1">
            <button
              v-for="mode in (['day', 'week', 'month'] as const)"
              :key="mode"
              type="button"
              class="rounded-full px-3 py-1.5 text-body-sm font-medium transition-colors"
              :class="viewMode === mode ? 'bg-primary text-on-primary' : 'text-steel hover:text-ink'"
              @click="viewMode = mode"
            >
              {{ { day: 'Gün', week: 'Hafta', month: 'Ay' }[mode] }}
            </button>
          </div>
          <div class="flex items-center gap-1">
            <button type="button" class="flex size-9 items-center justify-center rounded-full border border-hairline-strong text-body-sm text-ink transition-colors hover:bg-surface" aria-label="Önceki dönem" @click="shiftPeriod(-1)">‹</button>
            <button type="button" class="h-9 rounded-full border border-hairline-strong px-3 text-body-sm text-ink transition-colors hover:bg-surface" @click="goToday">Bugün</button>
            <button type="button" class="flex size-9 items-center justify-center rounded-full border border-hairline-strong text-body-sm text-ink transition-colors hover:bg-surface" aria-label="Sonraki dönem" @click="shiftPeriod(1)">›</button>
          </div>
          <div class="w-40"><MDatePicker v-model="currentDate" size="sm" /></div>
          <p class="text-body-sm font-semibold text-ink">{{ periodTitle }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <select v-model="employeeFilter" class="h-9 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm">
            <option value="">Tüm personeller</option>
            <option v-for="employee in employees" :key="employee.id" :value="employee.id">{{ employee.name }}</option>
          </select>
          <select v-model="statusFilter" class="h-9 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm">
            <option v-for="option in STATUS_OPTIONS" :key="option.value" :value="option.value">{{ option.label }}</option>
          </select>
          <select v-model="serviceFilter" class="h-9 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm">
            <option value="">Tüm hizmetler</option>
            <option v-for="service in services" :key="service.id" :value="service.id">{{ service.name }}</option>
          </select>
        </div>
      </div>
    </div>

    <p v-if="loadError" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ loadError }}</p>
    <p v-if="loading" class="mt-8 text-body-sm text-stone">Yükleniyor…</p>

    <div v-if="unresolvedConflicts.length" class="mt-4 rounded-xxxl border border-hairline-soft bg-surface-yellow p-4">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <p class="text-body-sm font-medium text-ink">Çözülmemiş çakışmalar</p>
          <p class="mt-0.5 text-caption text-steel">Çakışma kayıtları silinmez; kontrol edildikten sonra “Çözüldü” olarak kapatılır.</p>
        </div>
        <span class="rounded-full bg-canvas px-2.5 py-0.5 text-caption font-medium text-ink">{{ unresolvedConflicts.length }}</span>
      </div>
      <p v-if="conflictActionError" class="mt-2 text-caption text-coral-dark">{{ conflictActionError }}</p>
      <ul class="mt-3 space-y-1">
        <li v-for="conflict in unresolvedConflicts" :key="conflict.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-canvas px-3 py-2 text-caption">
          <span class="text-ink">
            <span class="font-medium">{{ conflict.resource_label }}</span>
            · {{ formatConflictRange(conflict) }}
            <template v-if="conflict.existing_appointment"> · {{ conflict.existing_appointment.patient_name ?? 'Hasta' }}</template>
          </span>
          <button type="button" class="rounded-full bg-primary px-3 py-1 text-caption font-medium text-on-primary" @click="resolveConflict(conflict)">
            Çözüldü
          </button>
        </li>
      </ul>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-3 text-caption text-steel">
      <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-brand-blue" /> Planlandı</span>
      <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-success-accent" /> Onaylandı / Tamamlandı</span>
      <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-stone" /> İptal</span>
      <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-coral-dark" /> Gelmedi</span>
      <span class="flex items-center gap-1.5"><MIcon name="car" class="size-4" /> Ulaşım</span>
    </div>

    <!-- GÜN -->
    <div v-if="!loading && viewMode === 'day'" class="mt-4 overflow-hidden rounded-xxxl border border-hairline-soft bg-canvas">
      <div
        v-for="appointment in sortedAppointments"
        :key="appointment.id"
        role="button"
        tabindex="0"
        class="flex w-full cursor-pointer items-start gap-3 border-b border-hairline-soft p-4 text-left transition-colors last:border-0 hover:bg-surface sm:gap-4"
        :class="isCancelled(appointment) ? 'opacity-60' : ''"
        @click="openDetail(appointment)"
        @keydown.enter="openDetail(appointment)"
        @keydown.space.prevent="openDetail(appointment)"
      >
        <div class="w-12 shrink-0 text-left tabular-nums sm:w-14">
          <p class="text-body-sm font-semibold text-ink">{{ formatTime(appointment.start_at) }}</p>
          <p class="text-caption text-steel">{{ formatTime(appointment.end_at) }}</p>
        </div>
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center gap-2">
            <span class="size-2 rounded-full" :class="statusDotClass(appointment.status.value)" />
            <span class="text-body-md font-medium" :class="isCancelled(appointment) ? 'text-stone line-through' : 'text-ink'">
              {{ appointment.patient.full_name ?? '—' }}
            </span>
            <MBadge v-if="appointment.location_type.value === 'home'" variant="coral">Evde</MBadge>
            <MIcon v-if="appointment.transport_required" name="car" class="size-4 text-steel" title="Ulaşım gerekiyor" />
          </div>
          <p class="mt-1 truncate text-body-sm" :class="isCancelled(appointment) ? 'text-stone line-through' : 'text-steel'">
            {{ appointmentTitle(appointment) }}
          </p>
          <div v-if="appointment.employees.length" class="mt-2 flex flex-wrap items-center gap-1.5">
            <span
              v-for="employee in appointment.employees"
              :key="employee.id"
              class="flex items-center gap-1.5 rounded-full bg-surface px-2 py-0.5 text-caption text-ink"
            >
              <span class="size-2 rounded-full" :style="{ backgroundColor: isCancelled(appointment) ? '#a5a8b5' : (employee.color ?? '#4262ff') }" />
              {{ employee.name }}
            </span>
          </div>
        </div>
        <div class="flex w-24 shrink-0 flex-col items-center gap-1 text-center sm:w-28">
          <MBadge :variant="statusBadgeVariant(appointment.status.value)">{{ appointment.status.label }}</MBadge>
          <p class="text-caption text-steel">{{ appointment.location_type.label }}</p>
          <button
            v-if="isCancelled(appointment) && appointment.can.delete"
            type="button"
            class="mt-1 rounded-full bg-coral-dark px-3 py-1 text-caption font-medium text-on-primary hover:opacity-90"
            @click.stop="deleteAppointment(appointment)"
          >
            Sil
          </button>
        </div>
      </div>
      <p v-if="sortedAppointments.length === 0" class="p-6 text-center text-body-sm text-steel">Bu gün randevu yok.</p>
    </div>

    <!-- HAFTA -->
    <div v-if="!loading && viewMode === 'week'" class="mt-4 overflow-x-auto">
      <div class="grid min-w-[1050px] grid-cols-7 gap-2">
        <div v-for="day in weekDays" :key="toDateKey(day)" class="rounded-xxl border border-hairline-soft bg-surface p-2">
          <button
            type="button"
            class="block w-full rounded-lg px-2 py-1.5 text-center transition-colors"
            :class="isToday(day) ? 'bg-primary' : 'bg-canvas hover:bg-surface-soft'"
            @click="currentDate = toDateKey(day); viewMode = 'day'"
          >
            <p class="text-caption font-semibold" :class="isToday(day) ? 'text-on-primary' : 'text-ink'">{{ formatWeekday(day) }}</p>
            <p class="text-micro" :class="isToday(day) ? 'text-on-primary/80' : 'text-steel'">{{ formatDayMonth(day) }}</p>
          </button>
          <div class="mt-2 space-y-1">
            <div v-for="appointment in appointmentsByDay.get(toDateKey(day)) ?? []" :key="appointment.id" class="relative">
              <button
                type="button"
                class="block w-full rounded-lg border border-hairline-soft bg-canvas p-2 pr-8 text-left text-caption transition-colors hover:border-hairline-strong hover:bg-surface"
                :class="isCancelled(appointment) ? 'opacity-60' : ''"
                @click="openDetail(appointment)"
              >
                <div class="flex items-center gap-1.5">
                  <span class="size-1.5 rounded-full" :class="statusDotClass(appointment.status.value)" />
                  <span class="text-micro font-semibold text-ink">{{ formatTime(appointment.start_at) }}</span>
                </div>
                <p class="mt-0.5 truncate font-medium" :class="isCancelled(appointment) ? 'text-stone line-through' : 'text-ink'">{{ appointment.patient.full_name }}</p>
                <p class="truncate text-steel">{{ appointmentTitle(appointment) }}</p>
                <p v-if="appointment.employees[0]" class="mt-0.5 truncate text-steel">
                  {{ appointment.employees[0].name }}
                </p>
              </button>
              <a
                v-if="appointment.patient.phone_primary && appointmentWhatsAppLink(appointment)"
                :href="appointmentWhatsAppLink(appointment)"
                target="_blank"
                rel="noopener"
                class="absolute right-1.5 top-1.5 flex size-5 items-center justify-center rounded-full bg-[#25D366] text-white shadow-sm transition-transform hover:scale-105"
                :aria-label="`${appointment.patient.full_name} hastasına WhatsApp mesajı gönder`"
                title="WhatsApp ile yaz"
              >
                <svg viewBox="0 0 24 24" class="size-3" fill="currentColor" aria-hidden="true">
                  <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.52.149-.174.198-.298.297-.497.1-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z" />
                  <path d="M20.52 3.449C18.24 1.245 15.24 0 12.045 0 5.463 0 .104 5.334.101 11.893c0 2.096.549 4.14 1.595 5.945L0 24l6.335-1.652a12.02 12.02 0 0 0 5.71 1.447h.006c6.585 0 11.946-5.336 11.949-11.896 0-3.176-1.24-6.165-3.495-8.411zM12.05 21.785h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.002-5.45 4.457-9.884 9.94-9.884 2.653 0 5.148 1.034 7.022 2.91a9.83 9.83 0 0 1 2.909 6.99c-.003 5.45-4.458 9.876-9.987 9.876z" />
                </svg>
              </a>
            </div>
            <p v-if="(appointmentsByDay.get(toDateKey(day)) ?? []).length === 0" class="rounded-lg bg-canvas px-2 py-2 text-center text-micro text-steel">
              Randevu yok
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- AY -->
    <div v-if="!loading && viewMode === 'month'" class="mt-4 overflow-hidden rounded-xxxl border border-hairline-soft bg-canvas">
      <div class="grid grid-cols-7 border-b border-hairline-soft bg-surface">
        <div v-for="day in ['Pzt','Sal','Çar','Per','Cum','Cmt','Paz']" :key="day" class="px-2 py-2 text-center text-caption font-medium text-steel">{{ day }}</div>
      </div>
      <div class="grid grid-cols-7">
        <div
          v-for="day in monthGrid"
          :key="toDateKey(day)"
          class="min-h-28 border-b border-r border-hairline-soft p-1.5"
          :class="day.getMonth() === parseDateKey(currentDate).getMonth() ? 'bg-canvas' : 'bg-surface-soft opacity-60'"
        >
          <div class="flex items-center justify-between">
            <button
              type="button"
              class="flex size-6 items-center justify-center rounded-full text-caption font-medium transition-colors"
              :class="isToday(day) ? 'bg-primary text-on-primary' : 'text-ink hover:bg-surface'"
              @click="currentDate = toDateKey(day); viewMode = 'day'"
            >
              {{ day.getDate() }}
            </button>
            <span v-if="(appointmentsByDay.get(toDateKey(day)) ?? []).length" class="text-micro text-steel">
              {{ (appointmentsByDay.get(toDateKey(day)) ?? []).length }}
            </span>
          </div>
          <div class="mt-1 space-y-0.5">
            <button
              v-for="appointment in (appointmentsByDay.get(toDateKey(day)) ?? []).slice(0, 3)"
              :key="appointment.id"
              type="button"
              class="flex w-full items-center gap-1 truncate rounded px-1 py-0.5 text-left text-micro transition-colors hover:bg-surface"
              :class="isCancelled(appointment) ? 'opacity-60' : ''"
              @click="openDetail(appointment)"
            >
              <span class="size-1.5 shrink-0 rounded-full" :class="statusDotClass(appointment.status.value)" />
              <span class="truncate" :class="isCancelled(appointment) ? 'text-stone line-through' : 'text-ink'">
                {{ formatTime(appointment.start_at) }} {{ appointment.patient.full_name }}
              </span>
            </button>
            <p v-if="(appointmentsByDay.get(toDateKey(day)) ?? []).length > 3" class="px-1 text-micro text-steel">
              +{{ (appointmentsByDay.get(toDateKey(day)) ?? []).length - 3 }} daha
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- RANDEVU OLUŞTUR -->
    <AppointmentModal v-if="createModal" :open="createModal" @close="createModal = false" @created="load" />

    <!-- RANDEVU DETAYI -->
    <MModal :open="Boolean(detail)" :title="detail ? appointmentTitle(detail) : 'Randevu'" @close="detail = null">
      <div v-if="detail" class="space-y-5">
        <div class="flex flex-wrap items-center gap-2">
          <MBadge v-if="isCancelled(detail)" variant="neutral">İPTAL EDİLDİ</MBadge>
          <MBadge v-if="detail.location_type.value === 'home'" variant="coral">Evde hizmet</MBadge>
          <MBadge v-if="detail.transport_required" variant="purple">Ulaşım</MBadge>
          <MBadge v-if="detail.series_id" variant="yellow">Seri randevu</MBadge>
          <span class="text-body-sm text-steel">{{ detail.status.label }}</span>
        </div>

        <div class="rounded-xl border border-hairline-soft p-4 text-body-sm">
          <p :class="isCancelled(detail) ? 'text-stone line-through' : 'text-ink'">
            <RouterLink :to="`/hastalar/${detail.patient.id}`" class="font-medium hover:text-brand-blue" :class="isCancelled(detail) ? 'text-stone' : ''">
              {{ detail.patient.full_name }}
            </RouterLink>
          </p>
          <p class="mt-1" :class="isCancelled(detail) ? 'text-stone line-through' : 'text-steel'">
            {{ new Date(detail.start_at).toLocaleString('tr-TR') }} – {{ formatTime(detail.end_at) }}
          </p>
          <p v-if="detail.patient.phone_primary" class="mt-1">
            <a :href="`tel:${detail.patient.phone_primary}`" class="text-brand-blue">{{ detail.patient.phone_primary }}</a>
          </p>
          <p v-if="detail.notes" class="mt-2 text-steel">{{ detail.notes }}</p>
        </div>

        <!-- Personel + hizmetler -->
        <div class="flex flex-wrap gap-2">
          <span v-for="employee in detail.employees" :key="employee.id" class="flex items-center gap-1.5 rounded-full bg-surface px-2.5 py-1 text-caption text-ink">
            <span class="size-2 rounded-full" :style="{ backgroundColor: employee.color ?? '#4262ff' }" />
            {{ employee.name }}
          </span>
        </div>

        <!-- İptal bilgileri -->
        <div v-if="detail.cancellation" class="rounded-xl bg-surface p-4 text-body-sm">
          <p class="font-medium text-ink">İptal bilgileri</p>
          <p class="mt-1 text-steel">
            {{ detail.cancellation.cancelled_at ? new Date(detail.cancellation.cancelled_at).toLocaleString('tr-TR') : '—' }} ·
            {{ detail.cancellation.cancelled_by ?? '—' }}
          </p>
          <p v-if="detail.cancellation.reason" class="mt-1 text-steel">Neden: {{ detail.cancellation.reason }}</p>
          <p v-if="detail.cancellation.notes" class="mt-1 text-steel">Açıklama: {{ detail.cancellation.notes }}</p>
        </div>

        <!-- SMS hatırlatmaları -->
        <div v-if="detail.reminders?.length" class="rounded-xl bg-surface p-4 text-body-sm">
          <p class="font-medium text-ink">SMS hatırlatmaları</p>
          <ul class="mt-1 space-y-1">
            <li v-for="reminder in detail.reminders" :key="reminder.id" class="flex flex-wrap items-center justify-between gap-2 text-steel">
              <span>{{ reminder.channel.toUpperCase() }} · {{ formatDateTimeShort(reminder.send_at) }}</span>
              <MBadge :variant="reminderVariant(reminder.status)">{{ REMINDER_STATUS[reminder.status] ?? reminder.status }}</MBadge>
            </li>
          </ul>
          <p v-if="detail.reminders.find((r) => r.error)" class="mt-1 text-caption text-coral-dark">
            {{ detail.reminders.find((r) => r.error)?.error }}
          </p>
        </div>

        <!-- Ulaşım -->
        <div v-if="detail.transport_required" class="rounded-xl border border-hairline p-4">
          <p class="text-body-sm font-medium text-ink">Ulaşım</p>

          <template v-if="detail.transport_assignment">
            <div class="mt-2 space-y-1 text-body-sm text-steel">
              <p>Sürücü: <span class="text-ink">{{ detail.transport_assignment.driver?.name ?? 'atanmadı' }}</span></p>
              <p>Araç: <span class="text-ink">{{ detail.transport_assignment.vehicle?.plate ?? 'atanmadı' }}</span></p>
              <p v-if="detail.transport_assignment.pickup_at">
                Alış: <span class="text-ink">{{ new Date(detail.transport_assignment.pickup_at).toLocaleString('tr-TR') }}</span>
              </p>
              <p>Yolculuk: {{ detail.transport_assignment.travel_minutes }} dk · {{ detail.transport_assignment.wait_policy_label }}</p>
              <p v-if="detail.transport_assignment.return_required">Dönüş: {{ detail.transport_assignment.return_minutes ?? '—' }} dk</p>
              <p v-if="detail.transport_assignment.pickup_point">Alış noktası: {{ detail.transport_assignment.pickup_point }}</p>
              <p v-if="detail.transport_assignment.dropoff_point">Bırakış: {{ detail.transport_assignment.dropoff_point }}</p>
            </div>
            <div v-if="canManageTransport" class="mt-3 flex gap-3">
              <button type="button" class="text-body-sm font-medium text-brand-blue" @click="transportAction('complete')">Tamamla</button>
              <button type="button" class="text-body-sm font-medium text-coral-dark" @click="transportAction('cancel')">Görevi iptal et</button>
            </div>
          </template>

          <p v-else class="mt-2 rounded-lg bg-surface-yellow p-3 text-body-sm text-yellow-dark">
            Ulaşım planı eksik: sürücü/araç atanmadı. Planlama ekranında bu uyarı görünmeye devam edecek.
          </p>

          <form v-if="!detail.transport_assignment && canManageTransport && !isCancelled(detail)" class="mt-3 space-y-3" novalidate @submit.prevent="planTransport(false)">
            <div class="grid gap-3 sm:grid-cols-2">
              <label class="block">
                <span class="mb-1 block text-caption text-steel">Sürücü</span>
                <select v-model="transportForm.driver_id" required class="h-10 w-full rounded-lg border border-hairline-strong px-3 text-body-sm">
                  <option value="">Seçin</option>
                  <option v-for="driver in drivers" :key="driver.id" :value="driver.id">{{ driver.name }}</option>
                </select>
              </label>
              <label class="block">
                <span class="mb-1 block text-caption text-steel">Araç</span>
                <select v-model="transportForm.vehicle_id" required class="h-10 w-full rounded-lg border border-hairline-strong px-3 text-body-sm">
                  <option value="">Seçin</option>
                  <option v-for="vehicle in vehicles" :key="vehicle.id" :value="vehicle.id">{{ vehicle.plate }}</option>
                </select>
              </label>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
              <input v-model="transportForm.pickup_at" type="datetime-local" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
              <input v-model.number="transportForm.travel_minutes" type="number" min="1" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
            </div>
            <MButton variant="secondary" type="submit" class="w-full">Ulaşım planla</MButton>
          </form>
        </div>

        <!-- İptal edilmiş randevu: silme vurgulu ve görünür -->
        <div
          v-if="isCancelled(detail) && detail.can.delete"
          class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-coral-light bg-brand-red/40 p-3"
        >
          <p class="text-body-sm text-coral-dark">
            Bu randevu iptal edildi. Kaydı kalıcı olarak silebilirsiniz.
          </p>
          <MButton variant="danger" @click="deleteAppointment(detail)">Randevuyu sil</MButton>
        </div>

        <!-- Aksiyonlar -->
        <div v-if="detailHasActions" class="flex flex-wrap gap-3 border-t border-hairline-soft pt-4">
          <template v-if="isCancelled(detail)">
            <MButton v-if="detail.can.reactivate" variant="primary" @click="reactivate(false)">Yeniden aktifleştir</MButton>
          </template>
          <template v-else>
            <MButton v-if="detail.status.value === 'scheduled' && detail.can.update" variant="secondary" @click="complete('confirm')">Onayla</MButton>
            <MButton v-if="detailCanComplete" variant="secondary" @click="complete('complete')">Tamamlandı</MButton>
            <MButton v-if="detailCanComplete" variant="secondary" @click="complete('no-show')">Gelmedi</MButton>
            <MButton v-if="detailCanCancel" variant="secondary" @click="cancelForm = !cancelForm">İptal et</MButton>
          </template>
        </div>

        <form v-if="cancelForm" class="space-y-3 rounded-xl bg-surface p-4" novalidate @submit.prevent="cancelAppointment">
          <label class="block">
            <span class="mb-1 block text-caption text-steel">İptal nedeni</span>
            <input v-model="cancelReason" type="text" placeholder="Örn. hasta talebi, klinik talebi…" class="h-10 w-full rounded-lg border border-hairline-strong px-3 text-body-sm" />
          </label>
          <label class="block">
            <span class="mb-1 block text-caption text-steel">Açıklama</span>
            <textarea v-model="cancelNotes" rows="2" class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-body-sm" />
          </label>
          <MButton variant="primary" type="submit">İptali kaydet</MButton>
        </form>
      </div>
    </MModal>

    <ConflictModal
      :open="conflictModal"
      :conflicts="conflicts"
      :alternatives="alternatives"
      :transport-warnings="conflictWarnings"
      :can-override="canOverride"
      :new-patient-name="detail?.patient.full_name ?? undefined"
      @close="conflictModal = false"
      @pick-alternative="conflictModal = false"
      @override="onConflictOverride"
    />
  </div>
</template>
