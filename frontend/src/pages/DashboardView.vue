<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import MButton from '../components/ui/MButton.vue'
import { api } from '../services/api'
import { useAuthStore } from '../stores/auth'
import { useBranding } from '../composables/useBranding'
import { formatMoney, isNegative } from '../utils/format'
import { appointmentWhatsAppMessage, whatsAppUrl } from '../utils/whatsapp'

const auth = useAuthStore()
const { branding } = useBranding()

interface DashboardCard {
  key: string
  title: string
  value: string
  unit: string
  meta: { label: string; value: string }[]
  link: string | null
}

interface DashboardActionItem {
  label: string
  meta: string | null
  value: string | null
  unit: string | null
  link: string | null
}

interface DashboardAction {
  key: string
  title: string
  count: number
  severity: 'danger' | 'warning' | 'info'
  description: string
  link: string | null
  value: string | null
  unit: string | null
  items: DashboardActionItem[]
}

interface NextPatient {
  id: number
  time: string
  patient: string
  patient_id: number
  patient_no: string | null
  service: string | null
  employee: string | null
  employee_color: string | null
  status: string
}

interface WeekAppointment {
  id: number
  patient: { id: number; full_name: string | null; phone_primary: string | null }
  status: { value: string; label: string }
  start_at: string
  end_at: string
  services: { id: number; name: string }[]
  employees: { id: number; name: string; color: string | null }[]
}

const cards = ref<DashboardCard[]>([])
const actions = ref<DashboardAction[]>([])
const nextPatients = ref<NextPatient[]>([])
const date = ref('')
const loading = ref(true)
const error = ref<string | null>(null)

const weekStart = ref(startOfWeek(new Date()))
const weekAppointments = ref<WeekAppointment[]>([])
const weekLoading = ref(false)
const weekError = ref<string | null>(null)

const canViewAppointments = computed(() => auth.hasPermission('appointments.view'))

function startOfWeek(value: Date): Date {
  const copy = new Date(value)
  const day = (copy.getDay() + 6) % 7
  copy.setDate(copy.getDate() - day)
  copy.setHours(0, 0, 0, 0)
  return copy
}

function addDays(value: Date, days: number): Date {
  const copy = new Date(value)
  copy.setDate(copy.getDate() + days)
  return copy
}

function toDateKey(value: Date): string {
  return `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, '0')}-${String(value.getDate()).padStart(2, '0')}`
}

function formatTime(value: string): string {
  return new Date(value).toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' })
}

const weekDays = computed(() => Array.from({ length: 7 }, (_, index) => addDays(weekStart.value, index)))

const weekRangeLabel = computed(() => {
  const start = weekStart.value
  const end = addDays(start, 6)
  const startLabel = start.toLocaleDateString('tr-TR', { day: 'numeric', month: 'long' })
  const endLabel = end.toLocaleDateString('tr-TR', { day: 'numeric', month: 'long', year: 'numeric' })

  return `${startLabel} – ${endLabel}`
})

const appointmentsByDay = computed(() => {
  const map = new Map<string, WeekAppointment[]>()

  for (const appointment of weekAppointments.value) {
    const key = toDateKey(new Date(appointment.start_at))
    if (!map.has(key)) map.set(key, [])
    map.get(key)!.push(appointment)
  }

  for (const items of map.values()) {
    items.sort((a, b) => a.start_at.localeCompare(b.start_at))
  }

  return map
})

function appointmentsForDay(day: Date): WeekAppointment[] {
  return appointmentsByDay.value.get(toDateKey(day)) ?? []
}

const weekStats = computed(() => {
  const items = weekAppointments.value

  return {
    total: items.length,
    patients: new Set(items.map((item) => item.patient.id)).size,
    noShow: items.filter((item) => item.status.value === 'no_show').length,
    cancelled: items.filter((item) => item.status.value === 'cancelled').length,
  }
})

const overdueCount = computed(() => actions.value.find((action) => action.key === 'overdue_appointments')?.count ?? 0)

function statusDotClass(value: string): string {
  if (value === 'confirmed' || value === 'completed') return 'bg-success-accent'
  if (value === 'cancelled') return 'bg-stone'
  if (value === 'no_show') return 'bg-coral-dark'
  return 'bg-brand-blue'
}

function isToday(day: Date): boolean {
  return toDateKey(day) === toDateKey(new Date())
}

async function loadWeek(): Promise<void> {
  if (!canViewAppointments.value) return

  weekLoading.value = true
  weekError.value = null

  try {
    const params = new URLSearchParams({
      start: weekStart.value.toISOString(),
      end: addDays(weekStart.value, 7).toISOString(),
    })
    const response = await api.get<{ data: WeekAppointment[] }>(`/appointments?${params.toString()}`)
    weekAppointments.value = response.data
  } catch {
    weekAppointments.value = []
    weekError.value = 'Randevu takvimi yüklenemedi.'
  } finally {
    weekLoading.value = false
  }
}

function shiftWeek(delta: number): void {
  weekStart.value = addDays(weekStart.value, delta * 7)
  loadWeek()
}

function goToday(): void {
  weekStart.value = startOfWeek(new Date())
  loadWeek()
}

watch(
  canViewAppointments,
  (canView) => {
    if (canView) loadWeek()
  },
  { immediate: true },
)

const firstName = () => auth.user?.name?.split(' ')[0] ?? ''

function displayValue(card: DashboardCard): string {
  return card.unit === '₺' ? formatMoney(card.value, false) : card.value
}

function displayMeta(card: DashboardCard, value: string): string {
  return card.unit === '₺' ? formatMoney(value, false) : value
}

function severityClass(severity: DashboardAction['severity']): string {
  if (severity === 'danger') return 'border-brand-red bg-brand-red'
  if (severity === 'warning') return 'border-surface-yellow bg-surface-yellow'
  return 'border-hairline-soft bg-canvas'
}

function severityTextClass(severity: DashboardAction['severity']): string {
  if (severity === 'danger') return 'text-coral-dark'
  if (severity === 'warning') return 'text-yellow-dark'
  return 'text-ink'
}

function displayActionValue(value: string | null, unit: string | null): string {
  if (!value) return ''
  return unit === '₺' ? `${formatMoney(value, false)} ₺` : `${value} ${unit ?? ''}`.trim()
}

/** #RRGGBB → rgba(); geçersiz renkte marka mavisine düşer. */
function hexToRgba(color: string | null | undefined, alpha: number): string {
  const hex = (color ?? '').replace('#', '')

  if (!/^[0-9a-fA-F]{6}$/.test(hex)) {
    return `rgba(66, 98, 255, ${alpha})`
  }

  const value = parseInt(hex, 16)

  return `rgba(${(value >> 16) & 255}, ${(value >> 8) & 255}, ${value & 255}, ${alpha})`
}

/** Personel rengi çok açıksa metin için koyulaştırır (okunabilirlik). */
function readableTextColor(color: string | null | undefined): string {
  const hex = (color ?? '').replace('#', '')

  if (!/^[0-9a-fA-F]{6}$/.test(hex)) {
    return '#4262ff'
  }

  const value = parseInt(hex, 16)
  const red = (value >> 16) & 255
  const green = (value >> 8) & 255
  const blue = value & 255
  const luminance = (0.299 * red + 0.587 * green + 0.114 * blue) / 255

  if (luminance <= 0.62) {
    return `#${hex}`
  }

  const darken = (channel: number) => Math.round(channel * 0.55)

  return `rgb(${darken(red)}, ${darken(green)}, ${darken(blue)})`
}

/** Randevu bloğuna sorumlu personelin renginden hafif gradyan verir. */
function appointmentBlockStyle(appointment: WeekAppointment): Record<string, string> {
  const color = appointment.employees[0]?.color

  if (!color) {
    return {}
  }

  return {
    backgroundImage: `linear-gradient(135deg, ${hexToRgba(color, 0.13)} 0%, ${hexToRgba(color, 0.04)} 55%, rgba(255, 255, 255, 0) 100%)`,
    borderColor: hexToRgba(color, 0.35),
  }
}

/** Randevu bloğundaki WhatsApp butonu: hastanın numarasına hazır mesajla gider. */
function appointmentWhatsAppLink(appointment: WeekAppointment): string {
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

onMounted(async () => {
  try {
    const response = await api.get<{ data: { cards: DashboardCard[]; date: string; actions: DashboardAction[]; next_patients?: NextPatient[] } }>('/dashboard')
    cards.value = response.data.cards
    actions.value = response.data.actions ?? []
    nextPatients.value = response.data.next_patients ?? []
    date.value = response.data.date
  } catch {
    error.value = 'Dashboard yüklenemedi.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="py-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-heading-2 text-ink">Genel Bakış</h1>
        <p class="mt-1 text-body-md text-steel">
          Merhaba, <span class="font-medium text-ink">{{ firstName() }}</span>.
          <span v-if="date" class="text-caption text-stone"> · {{ date }}</span>
        </p>
      </div>
    </div>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>
    <p v-if="loading" class="mt-8 text-body-sm text-stone">Yükleniyor…</p>

    <template v-else>
      <section class="mt-8">
        <div class="flex flex-wrap items-end justify-between gap-2">
          <div>
            <h2 class="text-heading-4 text-ink">Aksiyon Merkezi</h2>
            <p class="mt-1 text-body-sm text-steel">Bugün ilgilenmeniz gereken işler.</p>
          </div>
        </div>

        <div v-if="actions.length || nextPatients.length" class="mt-4 grid gap-4 lg:grid-cols-2">
          <article
            v-for="action in actions"
            :key="action.key"
            class="rounded-xxxl border p-5"
            :class="severityClass(action.severity)"
          >
            <div class="flex items-start justify-between gap-3">
              <div>
                <p class="text-body-sm font-medium text-ink">{{ action.title }}</p>
                <p class="mt-1 text-caption text-steel">{{ action.description }}</p>
              </div>
              <div class="text-right">
                <p class="text-heading-3" :class="severityTextClass(action.severity)">{{ action.count }}</p>
                <p v-if="action.value" class="text-caption text-steel">{{ displayActionValue(action.value, action.unit) }}</p>
              </div>
            </div>

            <ul v-if="action.items.length" class="mt-3 space-y-1">
              <li v-for="item in action.items" :key="item.label + (item.meta ?? '')">
                <RouterLink
                  v-if="item.link"
                  :to="item.link"
                  class="flex items-center justify-between gap-2 rounded-md bg-canvas px-2 py-1 text-caption hover:bg-surface"
                >
                  <span class="text-ink">{{ item.label }}<span v-if="item.meta" class="text-steel"> · {{ item.meta }}</span></span>
                  <span v-if="item.value" class="font-medium text-ink">{{ displayActionValue(item.value, item.unit) }}</span>
                </RouterLink>
                <div v-else class="flex items-center justify-between gap-2 rounded-md bg-canvas px-2 py-1 text-caption">
                  <span class="text-ink">{{ item.label }}<span v-if="item.meta" class="text-steel"> · {{ item.meta }}</span></span>
                  <span v-if="item.value" class="font-medium text-ink">{{ displayActionValue(item.value, item.unit) }}</span>
                </div>
              </li>
            </ul>

            <RouterLink v-if="action.link" :to="action.link" class="mt-3 inline-block text-caption font-medium text-brand-blue">
              İncele ↗
            </RouterLink>
          </article>

          <article v-if="canViewAppointments" class="rounded-xxxl border border-hairline-soft bg-canvas p-5">
            <div class="flex items-start justify-between gap-3">
              <div>
                <p class="text-body-sm font-medium text-ink">Sıradaki hastalar</p>
                <p class="mt-1 text-caption text-steel">Bugün sırada bekleyen randevular.</p>
              </div>
              <span class="rounded-full bg-surface px-2.5 py-0.5 text-caption font-medium text-ink">{{ nextPatients.length }}</span>
            </div>

            <ul v-if="nextPatients.length" class="mt-3 space-y-1">
              <li v-for="patient in nextPatients" :key="patient.id">
                <RouterLink
                  :to="`/hastalar/${patient.patient_id}`"
                  class="flex items-center gap-3 rounded-md bg-surface px-2.5 py-2 text-caption transition-colors hover:bg-surface-soft"
                >
                  <span class="w-10 shrink-0 font-medium tabular-nums text-ink">{{ patient.time }}</span>
                  <span class="min-w-0 flex-1">
                    <span class="block truncate font-medium text-ink">{{ patient.patient }}</span>
                    <span class="block truncate text-steel">{{ patient.service ?? 'Hizmet belirtilmemiş' }}</span>
                    <span
                      v-if="patient.employee"
                      class="mt-0.5 flex items-center gap-1.5 text-caption font-medium text-brand-blue"
                    >
                      <span
                        class="size-2 shrink-0 rounded-full ring-1 ring-black/5"
                        :style="{ backgroundColor: patient.employee_color ?? '#4262ff' }"
                        aria-hidden="true"
                      />
                      <span class="truncate">{{ patient.employee }}</span>
                    </span>
                  </span>
                  <span class="shrink-0 text-steel" aria-hidden="true">↗</span>
                </RouterLink>
              </li>
            </ul>

            <p v-else class="mt-3 rounded-md bg-surface px-2.5 py-3 text-caption text-steel">
              Bugün sırada randevu yok.
            </p>

            <RouterLink to="/randevular" class="mt-3 inline-block text-caption font-medium text-brand-blue">
              Randevu takvimi ↗
            </RouterLink>
          </article>
        </div>

        <p v-else class="mt-4 rounded-xxxl border border-hairline-soft bg-canvas p-5 text-body-sm text-steel">
          Şu an aksiyon gerektiren bir durum yok.
        </p>
      </section>

      <section v-if="canViewAppointments" class="mt-8">
        <div class="flex flex-wrap items-end justify-between gap-3">
          <div>
            <h2 class="text-heading-4 text-ink">Randevu Takvimi</h2>
            <p class="mt-1 text-body-sm text-steel">{{ weekRangeLabel }}</p>
          </div>
          <div class="flex items-center gap-2">
            <MButton variant="secondary" @click="shiftWeek(-1)">‹</MButton>
            <MButton variant="secondary" @click="goToday">Bugün</MButton>
            <MButton variant="secondary" @click="shiftWeek(1)">›</MButton>
          </div>
        </div>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <div class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
            <p class="text-micro-uppercase text-stone">Bu Hafta Randevular</p>
            <p class="mt-1 text-heading-3 text-ink">{{ weekStats.total }}</p>
            <p class="text-caption text-steel">{{ weekStats.cancelled }} iptal · {{ weekStats.noShow }} gelmedi</p>
          </div>
          <div class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
            <p class="text-micro-uppercase text-stone">Bu Hafta Hastalar</p>
            <p class="mt-1 text-heading-3 text-ink">{{ weekStats.patients }}</p>
          </div>
          <div class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
            <p class="text-micro-uppercase text-stone">Gelmedi</p>
            <p class="mt-1 text-heading-3 text-coral-dark">{{ weekStats.noShow }}</p>
          </div>
          <div class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
            <p class="text-micro-uppercase text-stone">Geciken</p>
            <p class="mt-1 text-heading-3 text-yellow-dark">{{ overdueCount }}</p>
          </div>
        </div>

        <p v-if="weekLoading" class="mt-4 text-body-sm text-stone">Yükleniyor…</p>
        <p v-else-if="weekError" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ weekError }}</p>

        <div v-else class="mt-4 overflow-x-auto">
          <div class="grid min-w-[1050px] grid-cols-7 gap-2">
            <div v-for="day in weekDays" :key="toDateKey(day)" class="rounded-xxl border border-hairline-soft bg-surface p-2">
              <div class="rounded-lg px-2 py-1.5 text-center" :class="isToday(day) ? 'bg-primary' : 'bg-canvas'">
                <p class="text-caption font-semibold" :class="isToday(day) ? 'text-on-primary' : 'text-ink'">{{ day.toLocaleDateString('tr-TR', { weekday: 'short' }) }}</p>
                <p class="text-micro" :class="isToday(day) ? 'text-on-primary/80' : 'text-steel'">{{ day.toLocaleDateString('tr-TR', { day: 'numeric', month: 'short' }) }}</p>
              </div>
              <ul class="mt-2 space-y-1">
                <li v-for="appointment in appointmentsForDay(day)" :key="appointment.id">
                  <div class="relative">
                    <RouterLink
                      :to="`/randevular?appointment=${appointment.id}`"
                      class="block rounded-lg border border-hairline-soft bg-canvas p-2 text-caption transition-colors hover:border-hairline-strong hover:bg-surface"
                      :class="appointment.status.value === 'cancelled' ? 'opacity-60' : ''"
                      :style="appointmentBlockStyle(appointment)"
                    >
                      <div class="flex items-center gap-1.5 pr-6">
                        <span class="size-1.5 rounded-full" :class="statusDotClass(appointment.status.value)" />
                        <span class="text-micro font-semibold text-ink">{{ formatTime(appointment.start_at) }}</span>
                      </div>
                      <p class="mt-0.5 truncate font-medium" :class="appointment.status.value === 'cancelled' ? 'text-stone line-through' : 'text-ink'">
                        {{ appointment.patient.full_name }}
                      </p>
                      <p class="truncate text-steel">{{ appointment.services[0]?.name ?? 'Hizmet seçilmedi' }}</p>
                      <p
                        v-if="appointment.employees[0]"
                        class="mt-0.5 flex min-w-0 items-center gap-1.5 font-medium"
                        :style="{ color: readableTextColor(appointment.employees[0].color) }"
                      >
                        <span
                          class="size-1.5 shrink-0 rounded-full"
                          :style="{ backgroundColor: appointment.employees[0].color ?? '#4262ff' }"
                          aria-hidden="true"
                        />
                        <span class="truncate">{{ appointment.employees[0].name }}</span>
                      </p>
                    </RouterLink>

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
                </li>
                <li v-if="appointmentsForDay(day).length === 0" class="rounded-lg bg-canvas px-2 py-2 text-center text-micro text-steel">
                  Randevu yok
                </li>
              </ul>
            </div>
          </div>
        </div>
      </section>

      <div class="mt-8 flex flex-wrap items-end justify-between gap-2">
        <h2 class="text-heading-4 text-ink">Bugünün Özeti</h2>
      </div>

      <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <component
          :is="card.link ? RouterLink : 'div'"
          v-for="card in cards"
          :key="card.key"
          :to="card.link ?? undefined"
          class="block rounded-xxxl border border-hairline-soft bg-canvas p-5 transition-shadow hover:shadow-subtle"
        >
          <p class="text-micro-uppercase text-stone">{{ card.title }}</p>
          <p class="mt-2 text-heading-3" :class="isNegative(card.value) ? 'text-coral-dark' : 'text-ink'">
            {{ displayValue(card) }}
            <span v-if="card.unit" class="text-body-sm font-normal text-steel">{{ card.unit }}</span>
          </p>
          <ul v-if="card.meta.length" class="mt-3 flex flex-wrap gap-x-4 gap-y-1">
            <li v-for="meta in card.meta" :key="meta.label" class="text-caption text-steel">
              {{ meta.label }}: <span class="font-medium text-ink">{{ displayMeta(card, meta.value) }}</span>
            </li>
          </ul>
        </component>

        <div v-if="cards.length === 0" class="rounded-xxxl border border-hairline-soft bg-canvas p-5 text-body-sm text-steel">
          Rolünüz için tanımlı özet kartı yok. Yetkileriniz için yöneticinizle iletişime geçin.
        </div>
      </div>
    </template>
  </div>
</template>
