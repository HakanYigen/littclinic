<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MInput from '../components/ui/MInput.vue'
import { ApiError, api } from '../services/api'
import { formatMoney } from '../utils/format'

interface SalaryRow {
  employee_id: number
  name: string
  job_title: string | null
  email: string | null
  hourly_rate: string | null
  days: number
  total_minutes: number
  total_hours: string
  payable: string | null
  open_records: number
}

interface SalaryTotals {
  employees: number
  total_minutes: number
  total_hours: string
  total_payable: string
  missing_rate: number
  open_records: number
}

interface SalaryData {
  month: string
  employees: SalaryRow[]
  totals: SalaryTotals
}

function currentMonth(): string {
  const now = new Date()
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`
}

const month = ref(currentMonth())
const data = ref<SalaryData | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)
// type="number" inputlarında Vue v-model değeri sayıya çevirebilir; her yerde String() ile okunur.
const rateInputs = reactive<Record<number, string | number>>({})
const savingId = ref<number | null>(null)

const rows = computed(() => data.value?.employees ?? [])
const totals = computed(() => data.value?.totals ?? null)

function formatHours(value: string): string {
  const number = Number(value)
  if (Number.isNaN(number)) return value
  return new Intl.NumberFormat('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(number)
}

function monthLabel(value: string): string {
  if (!/^\d{4}-\d{2}$/.test(value)) return value
  const [year, monthPart] = value.split('-').map(Number)
  return new Date(year, monthPart - 1, 1).toLocaleDateString('tr-TR', { month: 'long', year: 'numeric' })
}

async function load(silent = false): Promise<void> {
  if (!month.value) return
  if (!silent) loading.value = true
  error.value = null

  try {
    const response = await api.get<{ data: SalaryData }>(`/reports/salaries?month=${encodeURIComponent(month.value)}`)
    data.value = response.data

    for (const key of Object.keys(rateInputs)) delete rateInputs[Number(key)]
    for (const row of response.data.employees) rateInputs[row.employee_id] = row.hourly_rate ?? ''
  } catch (err) {
    error.value = err instanceof ApiError
      ? Object.values(err.errors)[0]?.[0] ?? err.message
      : 'Maaş özeti yüklenemedi.'
  } finally {
    loading.value = false
  }
}

function rateValue(row: SalaryRow): string {
  return String(rateInputs[row.employee_id] ?? '').trim()
}

function isDirty(row: SalaryRow): boolean {
  return rateValue(row) !== (row.hourly_rate ?? '')
}

async function saveRate(row: SalaryRow): Promise<void> {
  const raw = rateValue(row)

  if (raw !== '' && (Number.isNaN(Number(raw)) || Number(raw) < 0)) {
    error.value = 'Saatlik ücret sıfır veya pozitif bir sayı olmalıdır.'
    return
  }

  savingId.value = row.employee_id
  error.value = null
  notice.value = null

  try {
    await api.patch(`/reports/staff/${row.employee_id}/profile`, { hourly_rate: raw === '' ? null : raw })
    notice.value = `${row.name} için saatlik ücret güncellendi; ödenecek tutar yeniden hesaplandı.`
    await load(true)
  } catch (err) {
    error.value = err instanceof ApiError
      ? Object.values(err.errors)[0]?.[0] ?? err.message
      : 'Saatlik ücret kaydedilemedi.'
  } finally {
    savingId.value = null
  }
}

onMounted(() => load())
</script>

<template>
  <div class="py-8">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="text-heading-2 text-ink">Maaşlar</h1>
        <p class="mt-1 max-w-2xl text-body-sm text-steel">
          Saatlik ücrete göre aylık hak ediş. Yalnızca süper admin görür; tutarlar tamamlanmış puantaj kayıtlarından hesaplanır.
        </p>
      </div>
      <div class="flex flex-wrap items-end gap-2">
        <div class="w-44">
          <MInput v-model="month" label="Ay" type="month" />
        </div>
        <MButton variant="primary" @click="load()">Getir</MButton>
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
    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark" role="alert">{{ error }}</p>

    <p v-if="loading" class="mt-8 text-body-sm text-stone">Yükleniyor…</p>

    <template v-else-if="data && totals">
      <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <div class="rounded-xxxl bg-surface p-4">
          <p class="text-micro-uppercase text-stone">Personel</p>
          <p class="mt-1 text-heading-4 text-ink">{{ totals.employees }}</p>
          <p class="mt-0.5 text-caption text-steel">{{ monthLabel(data.month) }}</p>
        </div>
        <div class="rounded-xxxl bg-surface p-4">
          <p class="text-micro-uppercase text-stone">Çalışılan süre</p>
          <p class="mt-1 text-heading-4 text-ink">{{ formatHours(totals.total_hours) }} sa</p>
          <p class="mt-0.5 text-caption text-steel">Tamamlanmış puantaj kayıtları</p>
        </div>
        <div class="rounded-xxxl border border-hairline-soft bg-canvas p-4 sm:col-span-2 xl:col-span-1">
          <p class="text-micro-uppercase text-stone">Toplam ödenecek</p>
          <p class="mt-1 text-heading-3 text-ink">{{ formatMoney(totals.total_payable) }}</p>
          <p class="mt-0.5 text-caption text-steel">Saatlik ücreti tanımsız personel tutara dahil edilmez</p>
        </div>
      </div>

      <div v-if="totals.missing_rate > 0 || totals.open_records > 0" class="mt-3 flex flex-wrap gap-2">
        <p v-if="totals.missing_rate > 0" class="rounded-full bg-surface-yellow px-3 py-1 text-caption font-medium text-yellow-dark">
          {{ totals.missing_rate }} personelin saatlik ücreti tanımsız
        </p>
        <p v-if="totals.open_records > 0" class="rounded-full bg-surface-yellow px-3 py-1 text-caption font-medium text-yellow-dark">
          {{ totals.open_records }} açık puantaj kaydı ödenecek tutara dahil edilmedi
        </p>
      </div>

      <div class="mt-4 overflow-x-auto rounded-xxxl border border-hairline-soft bg-canvas">
        <table class="w-full min-w-[760px] text-left">
          <thead>
            <tr class="border-b border-hairline-soft text-micro-uppercase text-stone">
              <th class="px-4 py-3">Personel</th>
              <th class="px-4 py-3">Saatlik Ücret</th>
              <th class="px-4 py-3 text-right">Gün</th>
              <th class="px-4 py-3 text-right">Çalışılan Süre</th>
              <th class="px-4 py-3 text-right">Ödenecek Tutar</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.employee_id" class="border-b border-hairline-soft last:border-0">
              <td class="px-4 py-3">
                <p class="text-body-sm font-medium text-ink">{{ row.name }}</p>
                <p class="text-caption text-steel">
                  {{ row.job_title ?? 'Ünvan tanımsız' }}<template v-if="row.email"> · {{ row.email }}</template>
                </p>
              </td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                  <div class="relative w-28">
                    <input
                      v-model="rateInputs[row.employee_id]"
                      type="number"
                      min="0"
                      step="0.01"
                      placeholder="—"
                      :disabled="savingId === row.employee_id"
                      :aria-label="`${row.name} saatlik ücreti`"
                      class="h-9 w-full rounded-lg border border-hairline-strong bg-canvas px-3 pr-7 text-body-sm text-ink placeholder:text-muted focus:border-2 focus:border-brand-blue focus:outline-none"
                    />
                    <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-caption text-steel">₺</span>
                  </div>
                  <button
                    v-if="isDirty(row)"
                    type="button"
                    class="rounded-full bg-primary px-3 py-1.5 text-caption font-medium text-on-primary transition-opacity hover:opacity-90 disabled:opacity-50"
                    :disabled="savingId === row.employee_id"
                    @click="saveRate(row)"
                  >
                    {{ savingId === row.employee_id ? '…' : 'Kaydet' }}
                  </button>
                </div>
              </td>
              <td class="px-4 py-3 text-right text-body-sm text-steel">{{ row.days }}</td>
              <td class="px-4 py-3 text-right text-body-sm text-steel">
                {{ formatHours(row.total_hours) }} sa
                <span v-if="row.open_records > 0" class="ml-1 inline-flex align-middle">
                  <MBadge variant="yellow">{{ row.open_records }} açık</MBadge>
                </span>
              </td>
              <td class="px-4 py-3 text-right text-body-sm font-semibold" :class="row.payable ? 'text-ink' : 'text-stone'">
                {{ row.payable ? formatMoney(row.payable) : '—' }}
                <span v-if="!row.hourly_rate" class="block text-caption font-normal text-stone">Saatlik ücret tanımsız</span>
              </td>
            </tr>
            <tr v-if="rows.length === 0">
              <td colspan="5" class="px-4 py-6 text-center text-body-sm text-steel">Aktif personel kaydı yok.</td>
            </tr>
          </tbody>
          <tfoot v-if="rows.length > 0" class="border-t border-hairline-soft bg-surface/60">
            <tr>
              <td class="px-4 py-3 text-body-sm font-medium text-ink" colspan="2">Toplam</td>
              <td class="px-4 py-3 text-right text-body-sm text-steel">
                {{ rows.reduce((sum, row) => sum + row.days, 0) }}
              </td>
              <td class="px-4 py-3 text-right text-body-sm text-steel">{{ formatHours(totals.total_hours) }} sa</td>
              <td class="px-4 py-3 text-right text-body-sm font-semibold text-ink">{{ formatMoney(totals.total_payable) }}</td>
            </tr>
          </tfoot>
        </table>
      </div>

      <p class="mt-3 text-caption text-steel">
        Hesaplama: tamamlanmış puantaj kayıtlarındaki çalışılan süre (saat) × personelin saatlik ücreti. Açık (çıkışı
        yapılmamış) kayıtlar ve saatlik ücreti tanımsız personel ödenecek tutara dahil edilmez. Saatlik ücreti bu
        tablodaki alandan güncelleyebilirsiniz.
      </p>
    </template>
  </div>
</template>
