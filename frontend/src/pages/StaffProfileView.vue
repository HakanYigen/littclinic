<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { IconCamera } from '@tabler/icons-vue'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MDatePicker from '../components/ui/MDatePicker.vue'
import MInput from '../components/ui/MInput.vue'
import MModal from '../components/ui/MModal.vue'
import { useDialog } from '../composables/useDialog'
import { ApiError, api } from '../services/api'
import { useAuthStore } from '../stores/auth'
import { formatMoney } from '../utils/format'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const dialog = useDialog()

interface StaffProfile {
  id: number
  name: string
  email: string | null
  phone: string | null
  has_account: boolean
  account_active: boolean
  can_change_password: boolean
  avatar_url: string | null
  display_color: string | null
  job_title: string | null
  specialty: string | null
  default_duration_minutes: number | null
  department: string | null
  hire_date: string | null
  employment_status: string
  is_active: boolean
  work_days: number[] | null
  work_start: string | null
  work_end: string | null
  hourly_rate?: string | null
}

interface AppointmentRow {
  id: number
  start_at: string
  time: string
  end_time: string
  duration_minutes: number
  status: { value: string; label: string }
  patient: { id: number; full_name: string | null }
  services: { id: number; name: string }[]
  location: string
  other_employees: string[]
}

interface ProfileData {
  profile: StaffProfile
  range: { from: string; to: string }
  summary: {
    total_appointments: number
    completed: number
    cancelled: number
    no_show: number
    upcoming: number
    distinct_patients: number
    total_completed_minutes: number
    daily_average_completed: number
  }
  daily: { date: string; total: number; completed: number; cancelled: number; no_show: number; distinct_patients: number; completed_minutes: number; service_names: string }[]
  services: { service_id: number; name: string; completed_sessions: number; total_minutes: number; center_count: number; home_count: number }[]
  charts: {
    daily_completed: { date: string; count: number }[]
    weekly_totals: { week: string; count: number }[]
    monthly_totals: { month: string; count: number }[]
    location_split: { center: number; home: number }
    hour_density: Record<string, number>
  }
  upcoming: AppointmentRow[]
}

interface HistoryEvent {
  id: string
  action: string
  action_label: string
  subject: { type: string | null; id: number | null; label: string | null }
  metadata: Record<string, unknown> | null
  created_at: string | null
}

const profile = ref<ProfileData | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
const history = ref<HistoryEvent[]>([])
const historyLoading = ref(false)
const range = reactive({ date_from: '', date_to: '' })

const detailModal = ref(false)
const detailDate = ref('')
const detailRows = ref<AppointmentRow[]>([])
const detailLoading = ref(false)

const editModal = ref(false)
const editForm = reactive({
  name: '', email: '', phone: '', job_title: '', specialty: '', hire_date: '',
  default_duration_minutes: '' as string,
  employment_status: 'active', work_start: '', work_end: '', work_days: [] as number[],
  hourly_rate: '',
  password: '', password_confirmation: '',
})
const editErrors = ref<Record<string, string[]>>({})
const editGeneralError = ref<string | null>(null)
const editSaving = ref(false)
const savedNotice = ref<string | null>(null)
const deleting = ref(false)
const photoInput = ref<HTMLInputElement | null>(null)

const DAYS = [
  { value: 1, label: 'Pzt' }, { value: 2, label: 'Sal' }, { value: 3, label: 'Çar' },
  { value: 4, label: 'Per' }, { value: 5, label: 'Cum' }, { value: 6, label: 'Cmt' }, { value: 7, label: 'Paz' },
]

const canEdit = computed(() => auth.hasPermission('users.update'))
const canExport = computed(() => auth.hasPermission('reports.staff.export'))
const isSuperAdmin = computed(() => auth.isSuperAdmin)

function localDate(daysAgo = 0): string {
  const date = new Date()
  date.setDate(date.getDate() - daysAgo)
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

function formatDate(date: string | null): string {
  if (!date) return '—'

  const parsed = new Date(date)

  return Number.isNaN(parsed.getTime()) ? date : parsed.toLocaleDateString('tr-TR')
}

function formatDateTime(date: string | null): string {
  if (!date) return '—'

  const parsed = new Date(date)

  return Number.isNaN(parsed.getTime())
    ? date
    : parsed.toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' })
}

const EMPLOYMENT_STATUS_LABELS: Record<string, string> = {
  active: 'Çalışıyor',
  inactive: 'Ayrıldı',
  on_leave: 'İzinde',
}

function employmentStatusLabel(value: string): string {
  return EMPLOYMENT_STATUS_LABELS[value] ?? value
}

function barWidth(value: number, values: number[]): string {
  const max = Math.max(...values, 1)
  return `${Math.max(2, Math.round((value / max) * 100))}%`
}

async function load(): Promise<void> {
  loading.value = true
  error.value = null

  try {
    const params = new URLSearchParams()
    if (range.date_from) params.set('date_from', range.date_from)
    if (range.date_to) params.set('date_to', range.date_to)

    const response = await api.get<{ data: ProfileData }>(`/reports/staff/${route.params.id}?${params.toString()}`)
    profile.value = response.data
  } catch {
    error.value = 'Personel raporu yüklenemedi veya bu profili görme yetkiniz yok.'
  } finally {
    loading.value = false
  }
}

async function loadHistory(): Promise<void> {
  historyLoading.value = true

  try {
    const response = await api.get<{ data: HistoryEvent[] }>(`/reports/staff/${route.params.id}/history`)
    history.value = response.data
  } catch {
    history.value = []
  } finally {
    historyLoading.value = false
  }
}

async function openDay(date: string): Promise<void> {
  detailDate.value = date
  detailModal.value = true
  detailLoading.value = true

  try {
    const response = await api.get<{ data: { appointments: AppointmentRow[] } }>(`/reports/staff/${route.params.id}/daily/${date}`)
    detailRows.value = response.data.appointments
  } finally {
    detailLoading.value = false
  }
}

async function exportCsv(): Promise<void> {
  const params = new URLSearchParams()
  if (range.date_from) params.set('date_from', range.date_from)
  if (range.date_to) params.set('date_to', range.date_to)

  const { blob, name } = await api.download(`/reports/staff/${route.params.id}/export?${params.toString()}`)

  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = name
  link.click()
  URL.revokeObjectURL(url)
}

function openEdit(): void {
  const item = profile.value?.profile
  if (!item) return

  Object.assign(editForm, {
    name: item.name,
    email: item.email ?? '',
    phone: item.phone ?? '',
    job_title: item.job_title ?? '',
    specialty: item.specialty ?? '',
    default_duration_minutes: item.default_duration_minutes ? String(item.default_duration_minutes) : '',
    hire_date: item.hire_date ?? '',
    employment_status: item.employment_status,
    work_start: item.work_start ?? '',
    work_end: item.work_end ?? '',
    work_days: [...(item.work_days ?? [])],
    hourly_rate: item.hourly_rate !== null && item.hourly_rate !== undefined ? String(item.hourly_rate) : '',
    password: '',
    password_confirmation: '',
  })
  editErrors.value = {}
  editGeneralError.value = null
  savedNotice.value = null
  editModal.value = true
}

function toggleDay(day: number): void {
  const index = editForm.work_days.indexOf(day)
  if (index >= 0) editForm.work_days.splice(index, 1)
  else editForm.work_days.push(day)
}

async function saveProfile(): Promise<void> {
  editErrors.value = {}
  editGeneralError.value = null
  savedNotice.value = null

  const password = editForm.password
  const passwordConfirmation = editForm.password_confirmation

  if (password || passwordConfirmation) {
    if (password.length < 8) {
      editErrors.value = { password: ['Şifre en az 8 karakter olmalıdır.'] }
      return
    }
    if (password !== passwordConfirmation) {
      editErrors.value = { password: ['Şifre ve şifre tekrarı eşleşmiyor.'] }
      return
    }
  }

  editSaving.value = true

  try {
    const payload: Record<string, unknown> = {
      ...editForm,
      hire_date: editForm.hire_date || null,
      default_duration_minutes: editForm.default_duration_minutes ? Number(editForm.default_duration_minutes) : null,
      work_start: editForm.work_start || null,
      work_end: editForm.work_end || null,
    }
    delete payload.password
    delete payload.password_confirmation

    if (!isSuperAdmin.value) delete payload.hourly_rate
    else payload.hourly_rate = editForm.hourly_rate === '' ? null : editForm.hourly_rate

    if (password) {
      payload.password = password
      payload.password_confirmation = passwordConfirmation
    }

    const response = await api.patch<{ data: { password_changed: boolean } }>(`/reports/staff/${route.params.id}/profile`, payload)
    editModal.value = false
    savedNotice.value = response.data.password_changed
      ? 'Profil ve panel giriş şifresi güncellendi. Kişi yeni şifresiyle panele giriş yapabilir.'
      : 'Profil güncellendi.'
    await load()
  } catch (err: unknown) {
    if (err instanceof ApiError) {
      editErrors.value = err.errors
      if (Object.keys(err.errors).length === 0) editGeneralError.value = err.message
    } else {
      editGeneralError.value = 'Profil kaydedilemedi.'
    }
  } finally {
    editSaving.value = false
  }
}

async function deleteEmployee(): Promise<void> {
  const current = profile.value?.profile
  if (!current || deleting.value) return

  const confirmed = await dialog.confirm(
    `${current.name} personel kaydı silinsin mi? Geçmiş randevu ve rapor bağlantıları korunur, personel listeden kaldırılır.`,
    'Personeli sil',
  )

  if (!confirmed) return

  deleting.value = true

  try {
    await api.delete(`/reports/staff/${route.params.id}`)
    await router.push('/personel')
  } catch (err) {
    await dialog.alert(
      err instanceof ApiError
        ? (Object.values(err.errors)[0]?.[0] ?? err.message)
        : 'Personel silinemedi.',
      'Silinemedi',
    )
  } finally {
    deleting.value = false
  }
}

const photoUploading = ref(false)
const photoError = ref<string | null>(null)

function initials(name: string): string {
  return name.split(' ').filter(Boolean).map((part) => part[0]).slice(0, 2).join('').toUpperCase()
}

async function uploadPhoto(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return

  photoError.value = null

  if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
    photoError.value = 'JPG, PNG veya WebP formatında bir görsel seçin.'
    input.value = ''
    return
  }

  if (file.size > 2 * 1024 * 1024) {
    photoError.value = 'Görsel en fazla 2 MB olabilir.'
    input.value = ''
    return
  }

  photoUploading.value = true

  try {
    const form = new FormData()
    form.append('photo', file)
    await api.postForm(`/reports/staff/${route.params.id}/photo`, form)
    await load()
  } catch (err) {
    if (err instanceof ApiError) {
      photoError.value = Object.values(err.errors)[0]?.[0] ?? err.message
    } else {
      photoError.value = 'Fotoğraf yüklenemedi.'
    }
  } finally {
    photoUploading.value = false
    input.value = ''
  }
}

onMounted(() => {
  range.date_from = localDate(29)
  range.date_to = localDate(0)
  load()
  loadHistory()
})
</script>

<template>
  <div class="py-8">
    <RouterLink to="/personel" class="text-body-sm font-medium text-brand-blue">← Personel</RouterLink>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>
    <p v-if="loading" class="mt-8 text-body-sm text-stone">Yükleniyor…</p>

    <template v-if="profile">
      <!-- PROFİL BAŞLIĞI -->
      <section class="mt-4 rounded-xxxl border border-hairline-soft bg-canvas p-5">
        <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-4">
          <div class="flex min-w-0 flex-1 items-center gap-5">
            <div class="relative shrink-0">
              <img
                v-if="profile.profile.avatar_url"
                :src="profile.profile.avatar_url"
                :alt="profile.profile.name"
                class="size-24 rounded-full border border-hairline-soft object-cover sm:size-28"
              />
              <span
                v-else
                class="flex size-24 items-center justify-center rounded-full text-heading-3 font-semibold text-on-primary sm:size-28"
                :style="{ backgroundColor: profile.profile.display_color ?? '#4262ff' }"
              >
                {{ initials(profile.profile.name) }}
              </span>
              <button
                v-if="canEdit"
                type="button"
                class="absolute -bottom-1 -right-1 flex size-8 items-center justify-center rounded-full border border-hairline-soft bg-canvas text-ink shadow-subtle transition-colors hover:bg-surface disabled:opacity-50"
                :disabled="photoUploading"
                :aria-label="profile.profile.avatar_url ? 'Fotoğrafı değiştir' : 'Fotoğraf ekle'"
                :title="profile.profile.avatar_url ? 'Fotoğrafı değiştir' : 'Fotoğraf ekle'"
                @click="photoInput?.click()"
              >
                <span v-if="photoUploading" class="size-4 animate-spin rounded-full border-2 border-hairline-strong border-t-ink" />
                <IconCamera v-else size="16" stroke="1.8" />
              </button>
            </div>

            <div class="min-w-0">
              <h1 class="truncate text-heading-2 text-ink">{{ profile.profile.name }}</h1>
              <p class="mt-1 text-body-sm text-steel">
                {{ profile.profile.job_title ?? 'Ünvan tanımsız' }}
                <template v-if="profile.profile.specialty"> · {{ profile.profile.specialty }}</template>
                <template v-if="profile.profile.department"> · {{ profile.profile.department }}</template>
              </p>
              <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-caption text-steel">
                <span>{{ profile.profile.email ?? 'e-posta yok' }}</span>
                <span>{{ profile.profile.phone ?? 'telefon yok' }}</span>
                <span>İşe başlama: {{ formatDate(profile.profile.hire_date) }}</span>
              </div>
              <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-caption text-steel">
                <span>
                  Çalışma: {{ (profile.profile.work_days ?? []).join(', ') || 'tanımsız' }}
                  <template v-if="profile.profile.work_start || profile.profile.work_end">
                    {{ profile.profile.work_start ?? '' }}–{{ profile.profile.work_end ?? '' }}
                  </template>
                </span>
                <span v-if="isSuperAdmin && profile.profile.hourly_rate !== null && profile.profile.hourly_rate !== undefined">
                  Saatlik ücret: {{ formatMoney(profile.profile.hourly_rate) }}
                  <span class="text-stone">(yalnızca süper admin görür)</span>
                </span>
              </div>
            </div>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <MBadge :variant="profile.profile.is_active ? 'success' : 'neutral'">{{ profile.profile.is_active ? 'Aktif' : 'Pasif' }}</MBadge>
            <MBadge variant="purple">{{ employmentStatusLabel(profile.profile.employment_status) }}</MBadge>
            <input ref="photoInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="uploadPhoto" />
            <MButton v-if="canEdit" variant="secondary" :loading="photoUploading" @click="photoInput?.click()">
              {{ profile.profile.avatar_url ? 'Fotoğrafı değiştir' : 'Fotoğraf ekle' }}
            </MButton>
            <MButton v-if="canEdit" variant="secondary" @click="openEdit">Düzenle</MButton>
            <MButton v-if="canExport" variant="primary" @click="exportCsv">CSV indir</MButton>
            <MButton v-if="canEdit" variant="danger" :loading="deleting" @click="deleteEmployee">Personeli sil</MButton>
          </div>
        </div>
        <p v-if="photoError" class="mt-3 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ photoError }}</p>
      </section>

      <p v-if="savedNotice" class="mt-4 rounded-xl border border-hairline-soft bg-surface p-3 text-body-sm font-medium text-success-accent">
        {{ savedNotice }}
      </p>

      <!-- TARİH ARALIĞI -->
      <div class="mt-6 flex flex-wrap items-end gap-3">
        <MDatePicker v-model="range.date_from" label="Başlangıç" />
        <MDatePicker v-model="range.date_to" label="Bitiş" />
        <MButton variant="primary" @click="load">Filtrele</MButton>
        <span class="text-caption text-steel">Kurallar: iptal/gelmedi tamamlanana sayılmaz, gelecek randevu gerçekleşmiş sayılmaz, hasta sayısı patient_id ile tekilleştirilir.</span>
      </div>

      <!-- ÖZET -->
      <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xxxl bg-surface p-4"><p class="text-micro-uppercase text-stone">Toplam Randevu</p><p class="mt-1 text-heading-4 text-ink">{{ profile.summary.total_appointments }}</p></div>
        <div class="rounded-xxxl bg-surface p-4"><p class="text-micro-uppercase text-stone">Tamamlanan</p><p class="mt-1 text-heading-4 text-success-accent">{{ profile.summary.completed }}</p></div>
        <div class="rounded-xxxl bg-surface p-4"><p class="text-micro-uppercase text-stone">İptal / Gelmedi</p><p class="mt-1 text-heading-4 text-ink">{{ profile.summary.cancelled }} / {{ profile.summary.no_show }}</p></div>
        <div class="rounded-xxxl bg-surface p-4"><p class="text-micro-uppercase text-stone">Gelecek</p><p class="mt-1 text-heading-4 text-ink">{{ profile.summary.upcoming }}</p></div>
        <div class="rounded-xxxl bg-surface p-4"><p class="text-micro-uppercase text-stone">Farklı Hasta</p><p class="mt-1 text-heading-4 text-ink">{{ profile.summary.distinct_patients }}</p></div>
        <div class="rounded-xxxl bg-surface p-4"><p class="text-micro-uppercase text-stone">Toplam Seans Süresi</p><p class="mt-1 text-heading-4 text-ink">{{ profile.summary.total_completed_minutes }} dk</p></div>
        <div class="rounded-xxxl bg-surface p-4"><p class="text-micro-uppercase text-stone">Günlük Ort. Seans</p><p class="mt-1 text-heading-4 text-ink">{{ profile.summary.daily_average_completed }}</p></div>
        <div class="rounded-xxxl bg-surface-yellow p-4"><p class="text-micro-uppercase text-yellow-dark">Merkez / Evde</p><p class="mt-1 text-heading-4 text-yellow-dark">{{ profile.charts.location_split.center }} / {{ profile.charts.location_split.home }}</p></div>
      </div>

      <!-- GRAFİKLER -->
      <div class="mt-8 grid gap-4 lg:grid-cols-2">
        <div class="rounded-xxxl border border-hairline-soft p-4">
          <p class="text-body-sm font-medium text-ink">Günlere göre tamamlanan seans</p>
          <ul class="mt-3 space-y-1.5">
            <li v-for="row in profile.charts.daily_completed.slice(-14)" :key="row.date" class="flex items-center gap-2">
              <span class="w-20 shrink-0 text-caption text-steel">{{ row.date.slice(5) }}</span>
              <span class="h-2.5 rounded-full bg-brand-blue" :style="{ width: barWidth(row.count, profile.charts.daily_completed.map((r) => r.count)) }" />
              <span class="text-caption text-ink">{{ row.count }}</span>
            </li>
          </ul>
        </div>

        <div class="rounded-xxxl border border-hairline-soft p-4">
          <p class="text-body-sm font-medium text-ink">Saatlere göre yoğunluk</p>
          <ul class="mt-3 space-y-1.5">
            <li v-for="(count, hour) in profile.charts.hour_density" :key="hour" class="flex items-center gap-2">
              <span class="w-10 shrink-0 text-caption text-steel">{{ hour }}:00</span>
              <span class="h-2.5 rounded-full bg-brand-teal" :style="{ width: barWidth(Number(count), Object.values(profile.charts.hour_density).map(Number)) }" />
              <span class="text-caption text-ink">{{ count }}</span>
            </li>
          </ul>
        </div>

        <div class="rounded-xxxl border border-hairline-soft p-4">
          <p class="text-body-sm font-medium text-ink">Haftalara göre toplam seans</p>
          <div class="mt-2 flex flex-wrap gap-2">
            <span v-for="row in profile.charts.weekly_totals.slice(-8)" :key="row.week" class="rounded-full bg-surface px-2.5 py-1 text-caption text-steel">
              {{ row.week }}: <span class="font-medium text-ink">{{ row.count }}</span>
            </span>
          </div>
        </div>

        <div class="rounded-xxxl border border-hairline-soft p-4">
          <p class="text-body-sm font-medium text-ink">Aylara göre toplam seans</p>
          <div class="mt-2 flex flex-wrap gap-2">
            <span v-for="row in profile.charts.monthly_totals" :key="row.month" class="rounded-full bg-surface px-2.5 py-1 text-caption text-steel">
              {{ row.month }}: <span class="font-medium text-ink">{{ row.count }}</span>
            </span>
          </div>
        </div>
      </div>

      <!-- HİZMET DAĞILIMI -->
      <div class="mt-8 overflow-x-auto rounded-xl border border-hairline bg-canvas">
        <table class="w-full min-w-[640px] text-left">
          <thead>
            <tr class="border-b border-hairline-soft text-micro-uppercase text-stone">
              <th class="px-4 py-3">Hizmet</th>
              <th class="px-4 py-3 text-right">Tamamlanan Seans</th>
              <th class="px-4 py-3 text-right">Toplam Süre</th>
              <th class="px-4 py-3 text-right">Merkez</th>
              <th class="px-4 py-3 text-right">Evde</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in profile.services" :key="row.service_id" class="border-b border-hairline-soft last:border-0">
              <td class="px-4 py-3 text-body-sm text-ink">{{ row.name }}</td>
              <td class="px-4 py-3 text-right text-body-sm text-steel">{{ row.completed_sessions }}</td>
              <td class="px-4 py-3 text-right text-body-sm text-steel">{{ row.total_minutes }} dk</td>
              <td class="px-4 py-3 text-right text-body-sm text-steel">{{ row.center_count }}</td>
              <td class="px-4 py-3 text-right text-body-sm text-steel">{{ row.home_count }}</td>
            </tr>
            <tr v-if="profile.services.length === 0"><td colspan="5" class="px-4 py-6 text-center text-body-sm text-steel">Bu aralıkta tamamlanan hizmet yok.</td></tr>
          </tbody>
        </table>
      </div>

      <!-- GÜNLÜK RAPOR -->
      <div class="mt-8">
        <p class="text-body-sm font-medium text-ink">Günlük rapor <span class="text-caption font-normal text-steel">(güne tıklayınca detay açılır)</span></p>
        <div class="mt-3 overflow-x-auto rounded-xl border border-hairline bg-canvas">
          <table class="w-full min-w-[760px] text-left">
            <thead>
              <tr class="border-b border-hairline-soft text-micro-uppercase text-stone">
                <th class="px-4 py-3">Tarih</th>
                <th class="px-4 py-3 text-right">Randevu</th>
                <th class="px-4 py-3 text-right">Tamamlanan</th>
                <th class="px-4 py-3 text-right">İptal</th>
                <th class="px-4 py-3 text-right">Gelmeyen</th>
                <th class="px-4 py-3 text-right">Farklı Hasta</th>
                <th class="px-4 py-3 text-right">Süre</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in profile.daily" :key="row.date" class="cursor-pointer border-b border-hairline-soft last:border-0 hover:bg-surface" @click="openDay(row.date)">
                <td class="px-4 py-3 text-body-sm text-ink">{{ formatDate(row.date) }}</td>
                <td class="px-4 py-3 text-right text-body-sm text-steel">{{ row.total }}</td>
                <td class="px-4 py-3 text-right text-body-sm text-steel">{{ row.completed }}</td>
                <td class="px-4 py-3 text-right text-body-sm text-steel">{{ row.cancelled }}</td>
                <td class="px-4 py-3 text-right text-body-sm text-steel">{{ row.no_show }}</td>
                <td class="px-4 py-3 text-right text-body-sm text-steel">{{ row.distinct_patients }}</td>
                <td class="px-4 py-3 text-right text-body-sm text-steel">{{ row.completed_minutes }} dk</td>
              </tr>
              <tr v-if="profile.daily.length === 0"><td colspan="7" class="px-4 py-6 text-center text-body-sm text-steel">Bu aralıkta randevu yok.</td></tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- GELECEK RANDEVULAR -->
      <div class="mt-8">
        <p class="text-body-sm font-medium text-ink">Gelecek randevular</p>
        <ul class="mt-2 space-y-1">
          <li v-for="row in profile.upcoming" :key="row.id" class="flex flex-wrap justify-between gap-2 rounded-lg bg-surface px-3 py-2 text-body-sm">
            <span class="text-ink">{{ formatDate(row.start_at) }} {{ row.time }} · {{ row.patient.full_name }}</span>
            <span class="text-steel">{{ row.services.map((s) => s.name).join(', ') }}</span>
          </li>
          <li v-if="profile.upcoming.length === 0" class="text-body-sm text-steel">Gelecek randevu yok.</li>
        </ul>
      </div>

      <!-- İŞLEM GEÇMİŞİ -->
      <div class="mt-8">
        <p class="text-body-sm font-medium text-ink">İşlem Geçmişi</p>
        <p class="mt-1 text-caption text-steel">Bu personelin sistemde yaptığı son 100 işlem.</p>

        <p v-if="historyLoading" class="mt-3 text-body-sm text-stone">Yükleniyor…</p>

        <ul v-else class="mt-2 space-y-2">
          <li v-for="event in history" :key="event.id" class="rounded-xl border border-hairline-soft bg-canvas p-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <p class="text-body-sm font-medium text-ink">{{ event.action_label }}</p>
              <MBadge variant="neutral">{{ formatDateTime(event.created_at) }}</MBadge>
            </div>
            <p v-if="event.subject.label" class="mt-1 text-caption text-steel">
              {{ event.subject.label }}<template v-if="event.subject.id"> #{{ event.subject.id }}</template>
            </p>
          </li>
          <li v-if="history.length === 0" class="text-body-sm text-steel">İşlem kaydı yok.</li>
        </ul>
      </div>
    </template>

    <!-- GÜN DETAYI -->
    <MModal :open="detailModal" :title="`Gün Detayı · ${detailDate}`" wide @close="detailModal = false">
      <p v-if="detailLoading" class="text-body-sm text-stone">Yükleniyor…</p>
      <ul v-else class="space-y-2">
        <li v-for="row in detailRows" :key="row.id" class="rounded-xl border border-hairline-soft p-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-body-sm font-medium text-ink">{{ row.time }}–{{ row.end_time }} · {{ row.patient.full_name }}</p>
            <MBadge :variant="row.status.value === 'completed' ? 'success' : row.status.value === 'cancelled' ? 'neutral' : 'yellow'">
              {{ row.status.label }}
            </MBadge>
          </div>
          <p class="mt-1 text-caption text-steel">
            {{ row.services.map((s) => s.name).join(', ') || 'Hizmet yok' }} · {{ row.duration_minutes }} dk ·
            {{ row.location === 'home' ? 'Evde' : 'Merkezde' }}
            <template v-if="row.other_employees.length"> · Diğer personel: {{ row.other_employees.join(', ') }}</template>
          </p>
          <div class="mt-1 flex gap-3">
            <RouterLink :to="`/hastalar/${row.patient.id}`" class="text-caption font-medium text-brand-blue">Hasta profili</RouterLink>
            <RouterLink :to="`/randevular?appointment=${row.id}`" class="text-caption font-medium text-brand-blue">Randevu detayı</RouterLink>
          </div>
        </li>
        <li v-if="detailRows.length === 0" class="text-body-sm text-steel">Bu gün randevu yok.</li>
      </ul>
    </MModal>

    <!-- PROFİL DÜZENLE -->
    <MModal :open="editModal" title="Personel Profilini Düzenle" @close="editModal = false">
      <form id="staff-edit-form" class="space-y-4" novalidate @submit.prevent="saveProfile">
        <div class="grid gap-4 sm:grid-cols-2">
          <MInput v-model="editForm.name" label="Ad Soyad" required :error="editErrors.name?.[0]" />
          <MInput v-model="editForm.email" label="E-posta (panel girişi)" type="email" :error="editErrors.email?.[0]" />
          <MInput v-model="editForm.phone" label="Telefon" />
          <MInput v-model="editForm.job_title" label="Ünvan / Görev" />
          <MInput v-model="editForm.specialty" label="Uzmanlık alanı" />
          <MInput v-model="editForm.default_duration_minutes" label="Varsayılan randevu süresi (dk)" type="number" />
          <MDatePicker v-model="editForm.hire_date" label="İşe başlama" />
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Çalışma durumu</span>
            <select v-model="editForm.employment_status" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option value="active">Aktif</option>
              <option value="on_leave">İzinde</option>
              <option value="inactive">Pasif</option>
            </select>
          </label>
          <div class="grid grid-cols-2 gap-3">
            <MInput v-model="editForm.work_start" label="Çalışma başlangıcı" type="time" />
            <MInput v-model="editForm.work_end" label="Çalışma bitişi" type="time" />
          </div>
        </div>

        <div
          v-if="profile?.profile.has_account && profile?.profile.can_change_password"
          class="rounded-xl border border-hairline-soft bg-surface p-4"
        >
          <p class="text-body-sm font-medium text-ink">Panel giriş şifresi</p>
          <p class="mt-0.5 text-caption text-steel">
            Şifreyi değiştirmek istemiyorsanız bu alanları boş bırakın. Yeni şifre en az 8 karakter olmalıdır; kaydettiğinizde kişinin eski oturumları kapanır ve yeni şifresiyle giriş yapar.
          </p>
          <div class="mt-3 grid gap-3 sm:grid-cols-2">
            <MInput
              v-model="editForm.password"
              label="Yeni şifre"
              type="password"
              autocomplete="new-password"
              :error="editErrors.password?.[0]"
            />
            <MInput
              v-model="editForm.password_confirmation"
              label="Yeni şifre (tekrar)"
              type="password"
              autocomplete="new-password"
            />
          </div>
          <p v-if="!profile?.profile.account_active" class="mt-2 text-caption text-coral-dark">
            Panel hesabı şu an pasif. Kişinin şifresiyle giriş yapabilmesi için Kullanıcılar sayfasından hesabını aktifleştirin; ayrıca uygun rol atanmış olmalıdır.
          </p>
        </div>
        <p
          v-else-if="profile?.profile.has_account && !profile?.profile.can_change_password"
          class="rounded-xl bg-surface p-3 text-caption text-steel"
        >
          Süper admin hesabının şifresi yalnızca süper admin tarafından değiştirilebilir.
        </p>
        <p v-else class="rounded-xl bg-surface p-3 text-caption text-steel">
          Bu personel kaydına bağlı panel kullanıcısı yok. Şifre belirlemek için Kullanıcılar sayfasından bu personele bir kullanıcı bağlayın.
        </p>

        <fieldset>
          <legend class="mb-1.5 block text-body-sm font-medium text-ink">Çalışma günleri</legend>
          <div class="flex flex-wrap gap-2">
            <label v-for="day in DAYS" :key="day.value" class="flex items-center gap-1.5 rounded-full border border-hairline px-3 py-1.5 text-body-sm">
              <input type="checkbox" class="size-4 rounded accent-brand-blue" :checked="editForm.work_days.includes(day.value)" @change="toggleDay(day.value)" />
              {{ day.label }}
            </label>
          </div>
        </fieldset>
        <div v-if="isSuperAdmin" class="rounded-xl border border-hairline-soft bg-surface p-3">
          <MInput v-model="editForm.hourly_rate" label="Saatlik ücret (₺)" type="number" :error="editErrors.hourly_rate?.[0]" />
          <p class="mt-1 text-caption text-steel">Saatlik ücret ve puantaj raporundaki ödenecek tutar yalnızca süper admin tarafından görülür ve düzenlenir.</p>
        </div>
        <p v-if="editGeneralError" class="rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ editGeneralError }}</p>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="editModal = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="staff-edit-form" :loading="editSaving">Kaydet</MButton>
        </div>
      </template>
    </MModal>
  </div>
</template>
