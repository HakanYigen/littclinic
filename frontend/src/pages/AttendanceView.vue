<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MDatePicker from '../components/ui/MDatePicker.vue'
import MInput from '../components/ui/MInput.vue'
import MModal from '../components/ui/MModal.vue'
import { ApiError, api } from '../services/api'
import { useAuthStore } from '../stores/auth'
import { formatMoney } from '../utils/format'

const auth = useAuthStore()

type Tab = 'self' | 'records' | 'shifts' | 'reports'
const tab = ref<Tab>('self')
const error = ref<string | null>(null)

const canManage = computed(() => auth.hasPermission('attendance.manage'))
const canReport = computed(() => auth.hasPermission('attendance.reports.view'))
const canClock = computed(() => auth.hasPermission('attendance.self.clock'))
const isSuperAdmin = computed(() => auth.isSuperAdmin)

const tabs = computed(() => {
  const list: { key: Tab; label: string }[] = [{ key: 'self', label: 'Giriş / Çıkış' }]
  if (canManage.value) {
    list.push({ key: 'records', label: 'Kayıtlar' })
    list.push({ key: 'shifts', label: 'Vardiya & İzin' })
  }
  if (canReport.value) list.push({ key: 'reports', label: 'Rapor' })
  return list
})

const RECORD_STATUS: Record<string, { label: string; variant: 'yellow' | 'purple' | 'success' | 'neutral' }> = {
  open: { label: 'Açık', variant: 'yellow' },
  completed: { label: 'Tamamlandı', variant: 'success' },
  corrected: { label: 'Düzeltildi', variant: 'purple' },
}

const LEAVE_STATUS: Record<string, { label: string; variant: 'yellow' | 'success' | 'neutral' }> = {
  pending: { label: 'Onay bekliyor', variant: 'yellow' },
  approved: { label: 'Onaylandı', variant: 'success' },
  rejected: { label: 'Reddedildi', variant: 'neutral' },
}

/* ---------------- Tipler ---------------- */
interface AttendanceRecord {
  id: number
  employee_id: number
  employee_name?: string
  clock_in_at: string
  clock_out_at: string | null
  status: string
  worked_minutes: number | null
  is_open: boolean
}

interface ShiftItem {
  id: number
  employee_id: number
  employee_name: string | null
  starts_at: string
  ends_at: string
  note: string | null
  is_active: boolean
}

interface LeaveItem {
  id: number
  employee_name: string | null
  starts_on: string
  ends_on: string
  type: string
  status: string
  reason: string | null
  approved_by: string | null
}

interface CorrectionItem {
  id: number
  attendance_id: number
  employee_name: string | null
  requester: string | null
  reason: string
  before: { clock_in_at: string | null; clock_out_at: string | null }
  after: { clock_in_at: string | null; clock_out_at: string | null }
  status: string
  reviewed_by: string | null
  reviewed_at: string | null
  approval: { decision: string; notes: string | null; by: string | null } | null
  created_at: string
}

interface SelfData {
  employee: { id: number; name: string }
  now: string
  open_attendance: AttendanceRecord | null
  today_records: AttendanceRecord[]
  today_shifts: { id: number; starts_at: string; ends_at: string; note: string | null }[]
  recent_records: AttendanceRecord[]
  active_leave: { id: number; type: string; starts_on: string; ends_on: string } | null
}

interface EmployeeOption {
  id: number
  name: string
  color: string | null
}

interface ReportRow {
  employee_id: number
  employee_name: string
  date: string
  first_in: string
  last_out: string | null
  total_minutes: number
  total_hours: string
  has_open: boolean
  hourly_rate?: string | null
  payable?: string | null
}

interface ReportSummaryRow {
  employee_id: number
  employee_name: string
  days: number
  total_minutes: number
  total_hours: string
  hourly_rate?: string | null
  payable?: string | null
}

/* ---------------- Yardımcılar ---------------- */
function formatDateTime(iso: string | null): string {
  return iso ? new Date(iso).toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' }) : '—'
}

function formatTime(iso: string | null): string {
  return iso ? new Date(iso).toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' }) : '—'
}

function formatMinutes(minutes: number | null): string {
  if (minutes === null) return 'açık'
  const hours = Math.floor(minutes / 60)
  const remaining = minutes % 60
  return hours > 0 ? `${hours} sa ${remaining} dk` : `${remaining} dk`
}

function toLocalInput(iso: string | null): string {
  if (!iso) return ''
  const d = new Date(iso)
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}

const LEAVE_LABELS: Record<string, string> = { annual: 'Yıllık', sick: 'Hastalık', unpaid: 'Ücretsiz', other: 'Diğer' }

/* ---------------- Kendi ekranı ---------------- */
const self = ref<SelfData | null>(null)
const selfLoading = ref(true)
const clocking = ref(false)

async function loadSelf(): Promise<void> {
  selfLoading.value = true
  error.value = null

  try {
    const response = await api.get<{ data: SelfData }>('/attendance/me')
    self.value = response.data
  } catch (err) {
    error.value = err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : 'Kayıt yüklenemedi.'
  } finally {
    selfLoading.value = false
  }
}

async function clock(action: 'clock-in' | 'clock-out'): Promise<void> {
  clocking.value = true
  error.value = null

  try {
    await api.post(`/attendance/${action}`)
    await loadSelf()
  } catch (err) {
    error.value = err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : 'İşlem başarısız.'
  } finally {
    clocking.value = false
  }
}

/* ---------------- Kayıtlar ---------------- */
const records = ref<AttendanceRecord[]>([])
const employees = ref<EmployeeOption[]>([])
const recordFilters = reactive({ employee_id: '', date_from: '', date_to: '', status: '' })

async function loadEmployees(): Promise<void> {
  const response = await api.get<{ data: EmployeeOption[] }>('/employees').catch(() => ({ data: [] }))
  employees.value = response.data
}

async function loadRecords(): Promise<void> {
  const params = new URLSearchParams()
  for (const [key, value] of Object.entries(recordFilters)) if (value) params.set(key, value)
  const response = await api.get<{ data: AttendanceRecord[] }>(`/attendance?${params.toString()}`).catch(() => ({ data: [] }))
  records.value = response.data
}

/* ---------------- Düzeltmeler ---------------- */
const corrections = ref<CorrectionItem[]>([])
const correctionModal = ref(false)
const correctionTarget = ref<AttendanceRecord | null>(null)
const correctionForm = reactive({ clock_in_at: '', clock_out_at: '', reason: '' })
const correctionErrors = ref<Record<string, string[]>>({})

async function loadCorrections(): Promise<void> {
  const response = await api.get<{ data: CorrectionItem[] }>('/attendance/corrections').catch(() => ({ data: [] }))
  corrections.value = response.data
}

function openCorrection(record: AttendanceRecord): void {
  correctionTarget.value = record
  correctionForm.clock_in_at = toLocalInput(record.clock_in_at)
  correctionForm.clock_out_at = toLocalInput(record.clock_out_at)
  correctionForm.reason = ''
  correctionErrors.value = {}
  correctionModal.value = true
}

async function submitCorrection(): Promise<void> {
  if (!correctionTarget.value) return
  correctionErrors.value = {}

  try {
    await api.post(`/attendance/${correctionTarget.value.id}/corrections`, {
      clock_in_at: correctionForm.clock_in_at ? new Date(correctionForm.clock_in_at).toISOString() : null,
      clock_out_at: correctionForm.clock_out_at ? new Date(correctionForm.clock_out_at).toISOString() : null,
      reason: correctionForm.reason,
    })
    correctionModal.value = false
    await Promise.all([loadCorrections(), loadRecords()])
  } catch (err) {
    if (err instanceof ApiError) correctionErrors.value = err.errors
  }
}

async function decideCorrection(correction: CorrectionItem, decision: 'approved' | 'rejected'): Promise<void> {
  try {
    await api.post(`/attendance/corrections/${correction.id}/decide`, { decision })
    await Promise.all([loadCorrections(), loadRecords()])
  } catch (err) {
    error.value = err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : 'Karar kaydedilemedi.'
  }
}

/* ---------------- Vardiya & İzin ---------------- */
const shifts = ref<ShiftItem[]>([])
const leaves = ref<LeaveItem[]>([])
const shiftForm = reactive({ employee_id: '', starts_at: '', ends_at: '', note: '' })
const leaveForm = reactive({ employee_id: '', starts_on: '', ends_on: '', type: 'annual', reason: '' })

async function loadShifts(): Promise<void> {
  const [shiftResponse, leaveResponse] = await Promise.all([
    api.get<{ data: ShiftItem[] }>('/attendance/shifts').catch(() => ({ data: [] })),
    api.get<{ data: LeaveItem[] }>('/attendance/leaves').catch(() => ({ data: [] })),
  ])
  shifts.value = shiftResponse.data
  leaves.value = leaveResponse.data
}

async function createShift(): Promise<void> {
  await api.post('/attendance/shifts', {
    employee_id: shiftForm.employee_id,
    starts_at: new Date(shiftForm.starts_at).toISOString(),
    ends_at: new Date(shiftForm.ends_at).toISOString(),
    note: shiftForm.note || null,
  })
  Object.assign(shiftForm, { employee_id: '', starts_at: '', ends_at: '', note: '' })
  await loadShifts()
}

async function createLeave(): Promise<void> {
  await api.post('/attendance/leaves', { ...leaveForm, reason: leaveForm.reason || null })
  Object.assign(leaveForm, { employee_id: '', starts_on: '', ends_on: '', type: 'annual', reason: '' })
  await loadShifts()
}

async function decideLeave(leave: LeaveItem, decision: 'approved' | 'rejected'): Promise<void> {
  await api.post(`/attendance/leaves/${leave.id}/decide`, { decision })
  await loadShifts()
}

/* ---------------- Rapor ---------------- */
const reportRows = ref<ReportRow[]>([])
const reportSummary = ref<ReportSummaryRow[]>([])
const reportMeta = ref<{ month: string; total_minutes: number; row_count: number; total_payable?: string } | null>(null)
const reportMonth = ref(new Date().toISOString().slice(0, 7))
const reportEmployee = ref('')

async function loadReport(): Promise<void> {
  const params = new URLSearchParams({ month: reportMonth.value })
  if (reportEmployee.value) params.set('employee_id', reportEmployee.value)
  const response = await api.get<{ data: ReportRow[]; summary?: ReportSummaryRow[]; meta: { month: string; total_minutes: number; row_count: number; total_payable?: string } }>(
    `/attendance/report?${params.toString()}`,
  ).catch(() => null)
  reportRows.value = response?.data ?? []
  reportSummary.value = response?.summary ?? []
  reportMeta.value = response?.meta ?? null
}

async function exportReport(): Promise<void> {
  const params = new URLSearchParams({ month: reportMonth.value })
  if (reportEmployee.value) params.set('employee_id', reportEmployee.value)
  const { blob, name } = await api.download(`/attendance/report/export?${params.toString()}`)
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = name
  link.click()
  URL.revokeObjectURL(url)
}

const pendingCorrections = computed(() => corrections.value.filter((correction) => correction.status === 'pending'))

/* ---------------- Sekme geçişi ---------------- */
function switchTab(next: Tab): void {
  tab.value = next
  error.value = null
  if (next === 'self') loadSelf()
  if (next === 'records') { loadEmployees(); loadRecords(); loadCorrections() }
  if (next === 'shifts') { loadEmployees(); loadShifts() }
  if (next === 'reports') { loadEmployees(); loadReport() }
}

// İzinler /me çağrısıyla sayfa açıldıktan sonra da gelebilir; bir kez başlat.
let attendanceInitialized = false

watch([canClock, canManage, canReport], ([clock, manage, report]) => {
  if (attendanceInitialized) return

  if (manage) {
    attendanceInitialized = true
    switchTab('records')
  } else if (clock) {
    attendanceInitialized = true
    switchTab('self')
  } else if (report) {
    attendanceInitialized = true
    switchTab('reports')
  }
}, { immediate: true })
</script>

<template>
  <div class="py-8">
    <div>
      <h1 class="text-heading-2 text-ink">Puantaj</h1>
      <p class="mt-1 text-body-sm text-steel">Personel giriş/çıkış, düzeltme ve onay, vardiya/izin ve aylık rapor.</p>
    </div>

    <div class="mt-6 flex flex-wrap gap-2">
      <button
        v-for="item in tabs"
        :key="item.key"
        type="button"
        class="rounded-full px-3 py-1.5 text-body-sm font-medium"
        :class="tab === item.key ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
        @click="switchTab(item.key)"
      >
        {{ item.label }}
      </button>
    </div>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>

    <!-- KENDİ GİRİŞ/ÇIKIŞ -->
    <section v-if="tab === 'self'" class="mt-6 max-w-2xl">
      <p v-if="selfLoading" class="text-body-sm text-stone">Yükleniyor…</p>

      <template v-else-if="self">
        <div v-if="self.active_leave" class="mb-4 rounded-xxxl bg-surface-yellow p-4 text-body-sm text-yellow-dark">
          Bugün onaylı izniniz var: {{ LEAVE_LABELS[self.active_leave.type] ?? self.active_leave.type }}
          ({{ self.active_leave.starts_on }} – {{ self.active_leave.ends_on }})
        </div>

        <div class="rounded-xxxl border border-hairline-soft bg-canvas p-6">
          <p class="text-heading-5 text-ink">Merhaba, {{ self.employee.name }}</p>
          <p class="mt-1 text-body-sm text-steel">{{ new Date(self.now).toLocaleString('tr-TR') }} · sunucu saati</p>

          <div v-if="self.today_shifts.length" class="mt-3 space-y-1">
            <p v-for="shift in self.today_shifts" :key="shift.id" class="text-body-sm text-slate">
              Vardiya: {{ formatTime(shift.starts_at) }} – {{ formatTime(shift.ends_at) }}
              <span v-if="shift.note" class="text-steel">({{ shift.note }})</span>
            </p>
          </div>

          <div class="mt-5">
            <div v-if="self.open_attendance" class="rounded-md bg-surface p-4">
              <p class="flex items-center gap-2 text-body-sm font-medium text-ink">
                <span class="size-2.5 animate-pulse rounded-full bg-success-accent" />
                Açık vardiya: {{ formatTime(self.open_attendance.clock_in_at) }}'den beri
              </p>
              <p class="mt-1 text-caption text-steel">Çıkış yapmadan yeni giriş yapılamaz.</p>
            </div>
            <p v-else class="text-body-sm text-steel">Şu an açık vardiyanız yok.</p>

            <div class="mt-4 flex gap-3">
              <MButton
                v-if="!self.open_attendance"
                variant="primary"
                :loading="clocking"
                :disabled="!canClock"
                @click="clock('clock-in')"
              >
                Giriş Yap
              </MButton>
              <MButton
                v-else
                variant="primary"
                :loading="clocking"
                :disabled="!canClock"
                @click="clock('clock-out')"
              >
                Çıkış Yap
              </MButton>
            </div>
            <p class="mt-2 text-caption text-stone">Giriş/çıkış zamanı sunucuda kaydedilir; GPS veya biyometrik veri toplanmaz.</p>
          </div>
        </div>

        <div class="mt-6">
          <p class="text-body-sm font-medium text-ink">Bugünkü kayıtlar</p>
          <ul class="mt-2 space-y-2">
            <li v-for="record in self.today_records" :key="record.id" class="flex items-center justify-between rounded-xl border border-hairline-soft bg-canvas p-3 text-body-sm">
              <span class="text-ink">{{ formatTime(record.clock_in_at) }} – {{ record.clock_out_at ? formatTime(record.clock_out_at) : 'açık' }}</span>
              <span class="text-steel">{{ formatMinutes(record.worked_minutes) }}</span>
            </li>
            <li v-if="self.today_records.length === 0" class="text-body-sm text-steel">Bugün kayıt yok.</li>
          </ul>
        </div>

        <details class="mt-6 rounded-xl border border-hairline-soft bg-canvas p-3">
          <summary class="cursor-pointer text-body-sm font-medium text-ink">Son kayıtlar (son 10)</summary>
          <ul class="mt-2 space-y-1">
            <li v-for="record in self.recent_records" :key="record.id" class="flex justify-between text-caption text-steel">
              <span>{{ formatDateTime(record.clock_in_at) }}</span>
              <span>{{ record.clock_out_at ? formatTime(record.clock_out_at) : 'açık' }} · {{ formatMinutes(record.worked_minutes) }}</span>
            </li>
            <li v-if="self.recent_records.length === 0" class="text-caption text-steel">Kayıt yok.</li>
          </ul>
        </details>
      </template>
    </section>

    <!-- KAYITLAR + DÜZELTMELER -->
    <section v-if="tab === 'records'" class="mt-6">
      <div v-if="pendingCorrections.length" class="mb-6 space-y-2">
        <p class="text-body-sm font-medium text-ink">Onay bekleyen düzeltmeler ({{ pendingCorrections.length }})</p>
        <div v-for="correction in pendingCorrections" :key="correction.id" class="rounded-xxxl border border-hairline-soft bg-surface-yellow/40 p-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-body-sm font-medium text-ink">
              {{ correction.employee_name }} · {{ formatDateTime(correction.before.clock_in_at) }} – {{ formatDateTime(correction.before.clock_out_at) }}
            </p>
            <p class="text-caption text-steel">
              {{ correction.requester }} · {{ formatDateTime(correction.created_at) }}
            </p>
          </div>
          <p class="mt-1 text-body-sm text-slate">Gerekçe: {{ correction.reason }}</p>
          <p class="mt-1 text-caption text-steel">
            Önerilen: {{ formatDateTime(correction.after.clock_in_at) }} – {{ formatDateTime(correction.after.clock_out_at) }}
          </p>
          <div class="mt-2 flex gap-3">
            <button type="button" class="text-body-sm font-medium text-success-accent" @click="decideCorrection(correction, 'approved')">Onayla</button>
            <button type="button" class="text-body-sm font-medium text-coral-dark" @click="decideCorrection(correction, 'rejected')">Reddet</button>
          </div>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-3">
        <select v-model="recordFilters.employee_id" class="h-10 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm" @change="loadRecords">
          <option value="">Tüm personeller</option>
          <option v-for="employee in employees" :key="employee.id" :value="employee.id">{{ employee.name }}</option>
        </select>
        <div class="w-40"><MDatePicker v-model="recordFilters.date_from" size="sm" placeholder="Başlangıç" @update:model-value="loadRecords" /></div>
        <div class="w-40"><MDatePicker v-model="recordFilters.date_to" size="sm" placeholder="Bitiş" @update:model-value="loadRecords" /></div>
        <select v-model="recordFilters.status" class="h-10 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm" @change="loadRecords">
          <option value="">Tüm durumlar</option>
          <option value="open">Açık</option>
          <option value="completed">Tamamlandı</option>
          <option value="corrected">Düzeltildi</option>
        </select>
      </div>

      <div class="mt-4 overflow-x-auto rounded-xl border border-hairline bg-canvas">
        <table class="w-full min-w-[720px] text-left">
          <thead>
            <tr class="border-b border-hairline-soft text-micro-uppercase text-stone">
              <th class="px-4 py-3">Personel</th>
              <th class="px-4 py-3">Giriş</th>
              <th class="px-4 py-3">Çıkış</th>
              <th class="px-4 py-3">Süre</th>
              <th class="px-4 py-3">Durum</th>
              <th class="px-4 py-3" />
            </tr>
          </thead>
          <tbody>
            <tr v-for="record in records" :key="record.id" class="border-b border-hairline-soft last:border-0">
              <td class="px-4 py-3 text-body-sm text-ink">{{ record.employee_name }}</td>
              <td class="px-4 py-3 text-body-sm text-steel">{{ formatDateTime(record.clock_in_at) }}</td>
              <td class="px-4 py-3 text-body-sm text-steel">{{ record.clock_out_at ? formatDateTime(record.clock_out_at) : 'açık' }}</td>
              <td class="px-4 py-3 text-body-sm text-steel">{{ formatMinutes(record.worked_minutes) }}</td>
              <td class="px-4 py-3">
                <MBadge :variant="RECORD_STATUS[record.status]?.variant ?? 'neutral'">
                  {{ RECORD_STATUS[record.status]?.label ?? record.status }}
                </MBadge>
              </td>
              <td class="px-4 py-3 text-right">
                <button type="button" class="text-body-sm font-medium text-brand-blue" @click="openCorrection(record)">
                  Düzeltme iste
                </button>
              </td>
            </tr>
            <tr v-if="records.length === 0">
              <td colspan="6" class="px-4 py-6 text-center text-body-sm text-steel">Kayıt yok.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- VARDİYA & İZİN -->
    <section v-if="tab === 'shifts'" class="mt-6 space-y-8">
      <div class="rounded-xxxl border border-hairline p-4">
        <p class="text-body-sm font-medium text-ink">Yeni vardiya</p>
        <form class="mt-3 grid gap-3 sm:grid-cols-2" novalidate @submit.prevent="createShift">
          <select v-model="shiftForm.employee_id" required class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm">
            <option value="">Personel seçin</option>
            <option v-for="employee in employees" :key="employee.id" :value="employee.id">{{ employee.name }}</option>
          </select>
          <input v-model="shiftForm.note" placeholder="Not" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <input v-model="shiftForm.starts_at" type="datetime-local" required class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <input v-model="shiftForm.ends_at" type="datetime-local" required class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <MButton variant="primary" type="submit" class="sm:col-span-2">Vardiya ekle</MButton>
        </form>
      </div>

      <div>
        <p class="text-body-sm font-medium text-ink">Vardiyalar</p>
        <ul class="mt-2 space-y-1">
          <li v-for="shift in shifts" :key="shift.id" class="flex flex-wrap justify-between gap-2 rounded-xl border border-hairline-soft bg-canvas p-3 text-body-sm">
            <span class="text-ink">{{ shift.employee_name }}</span>
            <span class="text-steel">{{ formatDateTime(shift.starts_at) }} – {{ formatDateTime(shift.ends_at) }}<template v-if="shift.note"> · {{ shift.note }}</template></span>
          </li>
          <li v-if="shifts.length === 0" class="text-body-sm text-steel">Vardiya tanımlanmamış.</li>
        </ul>
      </div>

      <div class="rounded-xxxl border border-hairline p-4">
        <p class="text-body-sm font-medium text-ink">Yeni izin</p>
        <form class="mt-3 grid gap-3 sm:grid-cols-2" novalidate @submit.prevent="createLeave">
          <select v-model="leaveForm.employee_id" required class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm">
            <option value="">Personel seçin</option>
            <option v-for="employee in employees" :key="employee.id" :value="employee.id">{{ employee.name }}</option>
          </select>
          <select v-model="leaveForm.type" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm">
            <option v-for="(label, key) in LEAVE_LABELS" :key="key" :value="key">{{ label }}</option>
          </select>
          <MDatePicker v-model="leaveForm.starts_on" required placeholder="İzin başlangıcı" />
          <MDatePicker v-model="leaveForm.ends_on" required placeholder="İzin bitişi" />
          <input v-model="leaveForm.reason" placeholder="Açıklama" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm sm:col-span-2" />
          <MButton variant="primary" type="submit" class="sm:col-span-2">İzin ekle</MButton>
        </form>
      </div>

      <div>
        <p class="text-body-sm font-medium text-ink">İzinler</p>
        <ul class="mt-2 space-y-1">
          <li v-for="leave in leaves" :key="leave.id" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-hairline-soft bg-canvas p-3 text-body-sm">
            <span class="text-ink">{{ leave.employee_name }} · {{ LEAVE_LABELS[leave.type] ?? leave.type }}</span>
            <span class="flex items-center gap-2 text-steel">
              {{ leave.starts_on }} – {{ leave.ends_on }}
              <MBadge :variant="LEAVE_STATUS[leave.status]?.variant ?? 'neutral'">{{ LEAVE_STATUS[leave.status]?.label ?? leave.status }}</MBadge>
              <template v-if="leave.status === 'pending'">
                <button type="button" class="text-caption font-medium text-success-accent" @click="decideLeave(leave, 'approved')">Onayla</button>
                <button type="button" class="text-caption font-medium text-coral-dark" @click="decideLeave(leave, 'rejected')">Reddet</button>
              </template>
            </span>
          </li>
          <li v-if="leaves.length === 0" class="text-body-sm text-steel">İzin kaydı yok.</li>
        </ul>
      </div>
    </section>

    <!-- RAPOR -->
    <section v-if="tab === 'reports'" class="mt-6">
      <div class="flex flex-wrap items-end gap-3">
        <MInput v-model="reportMonth" label="Ay" type="month" />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Personel</span>
          <select v-model="reportEmployee" class="h-11 rounded-lg border border-hairline-strong bg-canvas px-3 text-body-sm">
            <option value="">Tümü</option>
            <option v-for="employee in employees" :key="employee.id" :value="employee.id">{{ employee.name }}</option>
          </select>
        </label>
        <MButton variant="primary" @click="loadReport">Getir</MButton>
        <MButton variant="secondary" @click="exportReport">Excel/CSV indir</MButton>
      </div>

      <p v-if="reportMeta" class="mt-4 text-body-sm text-steel">
        Toplam {{ (reportMeta.total_minutes / 60).toFixed(2) }} saat · {{ reportMeta.row_count }} kayıt
        <template v-if="isSuperAdmin && reportMeta.total_payable !== undefined">
          · <span class="font-medium text-ink">Toplam ödenmesi gereken: {{ formatMoney(reportMeta.total_payable) }}</span>
        </template>
      </p>

      <div class="mt-4 overflow-x-auto rounded-xl border border-hairline bg-canvas">
        <table class="w-full min-w-[620px] text-left">
          <thead>
            <tr class="border-b border-hairline-soft text-micro-uppercase text-stone">
              <th class="px-4 py-3">Personel</th>
              <th class="px-4 py-3">Gün</th>
              <th class="px-4 py-3">Toplam Saat</th>
              <template v-if="isSuperAdmin">
                <th class="px-4 py-3">Saatlik Ücret</th>
                <th class="px-4 py-3">Ödenecek</th>
              </template>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in reportSummary" :key="row.employee_id" class="border-b border-hairline-soft last:border-0">
              <td class="px-4 py-3 text-body-sm text-ink">{{ row.employee_name }}</td>
              <td class="px-4 py-3 text-body-sm text-steel">{{ row.days }}</td>
              <td class="px-4 py-3 text-body-sm text-steel">{{ row.total_hours }} sa</td>
              <template v-if="isSuperAdmin">
                <td class="px-4 py-3 text-body-sm text-steel">{{ row.hourly_rate ? formatMoney(row.hourly_rate) : '—' }}</td>
                <td class="px-4 py-3 text-body-sm font-medium text-ink">{{ row.payable ? formatMoney(row.payable) : '—' }}</td>
              </template>
            </tr>
            <tr v-if="reportSummary.length === 0">
              <td :colspan="isSuperAdmin ? 5 : 3" class="px-4 py-6 text-center text-body-sm text-steel">Bu ay için kayıt yok.</td>
            </tr>
          </tbody>
        </table>
      </div>

      <details v-if="reportRows.length" class="mt-4">
        <summary class="cursor-pointer text-body-sm font-medium text-ink">Günlük döküm</summary>
        <div class="mt-3 overflow-x-auto rounded-xl border border-hairline bg-canvas">
          <table class="w-full min-w-[720px] text-left">
            <thead>
              <tr class="border-b border-hairline-soft text-micro-uppercase text-stone">
                <th class="px-4 py-3">Personel</th>
                <th class="px-4 py-3">Tarih</th>
                <th class="px-4 py-3">İlk Giriş</th>
                <th class="px-4 py-3">Son Çıkış</th>
                <th class="px-4 py-3">Toplam</th>
                <th class="px-4 py-3">Açık Kayıt</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in reportRows" :key="row.employee_id + row.date" class="border-b border-hairline-soft last:border-0">
                <td class="px-4 py-3 text-body-sm text-ink">{{ row.employee_name }}</td>
                <td class="px-4 py-3 text-body-sm text-steel">{{ row.date }}</td>
                <td class="px-4 py-3 text-body-sm text-steel">{{ row.first_in }}</td>
                <td class="px-4 py-3 text-body-sm text-steel">{{ row.last_out ?? '—' }}</td>
                <td class="px-4 py-3 text-body-sm text-steel">{{ row.total_hours }} sa</td>
                <td class="px-4 py-3">
                  <MBadge v-if="row.has_open" variant="yellow">açık</MBadge>
                  <span v-else class="text-caption text-stone">—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </details>
    </section>

    <!-- DÜZELTME MODAL -->
    <MModal :open="correctionModal" title="Düzeltme Talebi" @close="correctionModal = false">
      <form id="correction-form" class="space-y-4" novalidate @submit.prevent="submitCorrection">
        <p class="text-caption text-steel">
          Düzeltme hemen uygulanmaz; onaylandıktan sonra uygulanır. Eski değerler saklanır.
        </p>
        <MInput v-model="correctionForm.clock_in_at" label="Giriş" type="datetime-local" :error="correctionErrors.clock_in_at?.[0]" />
        <MInput v-model="correctionForm.clock_out_at" label="Çıkış" type="datetime-local" :error="correctionErrors.clock_out_at?.[0]" />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Gerekçe <span class="text-coral-dark">*</span></span>
          <textarea v-model="correctionForm.reason" rows="2" required class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-body-sm" />
          <span v-if="correctionErrors.reason" class="mt-1 block text-caption text-coral-dark">{{ correctionErrors.reason[0] }}</span>
        </label>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="correctionModal = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="correction-form">Talebi gönder</MButton>
        </div>
      </template>
    </MModal>
  </div>
</template>
