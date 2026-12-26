<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import * as XLSX from 'xlsx'
import MButton from '../ui/MButton.vue'
import MModal from '../ui/MModal.vue'
import { ApiError, api } from '../../services/api'

const props = defineProps<{
  open: boolean
  target: 'patients' | 'suppliers'
}>()

const emit = defineEmits<{
  close: []
  imported: [result: { imported: number; skipped: number }]
}>()

const fileInput = ref<HTMLInputElement | null>(null)
const fileName = ref('')
const headers = ref<string[]>([])
const rows = ref<string[][]>([])
const nameColumn = ref(0)
const phoneColumn = ref(1)
const parsing = ref(false)
const importing = ref(false)
const error = ref<string | null>(null)
const result = ref<{ imported: number; skipped: number } | null>(null)

const title = computed(() => props.target === 'patients' ? 'Excel’den Hasta İçe Aktar' : 'Excel’den Tedarikçi İçe Aktar')
const targetLabel = computed(() => props.target === 'patients' ? 'hasta' : 'tedarikçi')

const canImport = computed(() =>
  rows.value.length > 0
  && nameColumn.value >= 0
  && phoneColumn.value >= 0
  && nameColumn.value !== phoneColumn.value,
)

function reset(): void {
  fileName.value = ''
  headers.value = []
  rows.value = []
  nameColumn.value = 0
  phoneColumn.value = 1
  error.value = null
  result.value = null
  parsing.value = false
  importing.value = false

  if (fileInput.value) fileInput.value.value = ''
}

watch(() => props.open, (open) => {
  if (open) reset()
})

function close(): void {
  emit('close')
}

function detectColumn(patterns: RegExp[], fallback: number): number {
  const index = headers.value.findIndex((header) => patterns.some((pattern) => pattern.test(header)))
  return index >= 0 ? index : Math.min(fallback, Math.max(0, headers.value.length - 1))
}

async function onFileChange(event: Event): Promise<void> {
  const file = (event.target as HTMLInputElement).files?.[0]

  if (!file) return

  fileName.value = file.name
  error.value = null
  result.value = null
  parsing.value = true

  try {
    const buffer = await file.arrayBuffer()
    const workbook = XLSX.read(buffer, { type: 'array' })
    const sheetName = workbook.SheetNames[0]

    if (!sheetName) {
      error.value = 'Dosyada okunabilir bir sayfa bulunamadı.'
      return
    }

    const matrix = XLSX.utils.sheet_to_json<string[]>(workbook.Sheets[sheetName], {
      header: 1,
      defval: '',
      blankrows: false,
      raw: false,
    })

    const cleaned = matrix
      .map((row) => (Array.isArray(row) ? row.map((cell) => String(cell ?? '').trim()) : []))
      .filter((row) => row.some((cell) => cell !== ''))

    if (cleaned.length === 0) {
      error.value = 'Dosya boş görünüyor.'
      return
    }

    const firstRow = cleaned[0] ?? []
    const hasHeader = firstRow.some((cell) => /ad|isim|name|hasta|müşteri|telefon|tel|gsm|cep|phone|numara/i.test(cell))

    headers.value = hasHeader
      ? firstRow.map((cell, index) => cell || `Sütun ${index + 1}`)
      : firstRow.map((_, index) => `Sütun ${index + 1}`)

    const dataRows = hasHeader ? cleaned.slice(1) : cleaned
    rows.value = dataRows.map((row) => headers.value.map((_, index) => String(row[index] ?? '').trim()))

    nameColumn.value = detectColumn([/ad/i, /isim/i, /name/i, /hasta/i, /müşteri/i], 0)
    phoneColumn.value = detectColumn([/telefon/i, /tel/i, /gsm/i, /cep/i, /phone/i, /numara/i], 1)

    if (rows.value.length === 0) {
      error.value = 'Başlık dışında veri satırı bulunamadı.'
    }
  } catch {
    error.value = 'Dosya okunamadı. Geçerli bir Excel/CSV dosyası seçin.'
  } finally {
    parsing.value = false
  }
}

async function submit(): Promise<void> {
  if (!canImport.value) return

  const payload = rows.value
    .map((row) => ({
      name: String(row[nameColumn.value] ?? '').trim(),
      phone: String(row[phoneColumn.value] ?? '').trim(),
    }))
    .filter((row) => row.name !== '')

  if (payload.length === 0) {
    error.value = 'Seçilen sütunlarda ad soyad verisi bulunamadı.'
    return
  }

  importing.value = true
  error.value = null

  try {
    const response = await api.post<{ data: { imported: number; skipped: number } }>(
      `/imports/${props.target}`,
      { rows: payload },
    )

    result.value = response.data
    emit('imported', response.data)
  } catch (err) {
    error.value = err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : 'İçe aktarma başarısız oldu.'
  } finally {
    importing.value = false
  }
}
</script>

<template>
  <MModal :open="open" :title="title" wide @close="close">
    <div class="space-y-4">
      <div class="rounded-xl border border-dashed border-hairline-strong bg-surface-soft p-5 text-center">
        <input ref="fileInput" type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="onFileChange" />
        <MButton variant="secondary" :loading="parsing" @click="fileInput?.click()">Dosya seç</MButton>
        <p class="mt-2 text-caption text-steel">{{ fileName || 'Excel (.xlsx, .xls) veya CSV dosyası' }}</p>
      </div>

      <p v-if="error" class="rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>

      <template v-if="headers.length && rows.length">
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Ad Soyad sütunu</span>
            <select v-model.number="nameColumn" class="h-10 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-sm">
              <option v-for="(header, index) in headers" :key="'name-' + index" :value="index">{{ header }}</option>
            </select>
          </label>
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Telefon sütunu</span>
            <select v-model.number="phoneColumn" class="h-10 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-sm">
              <option v-for="(header, index) in headers" :key="'phone-' + index" :value="index">{{ header }}</option>
            </select>
          </label>
        </div>

        <p class="text-caption text-steel">{{ rows.length }} satır bulundu. İlk 5 satır önizlemesi:</p>

        <div class="overflow-x-auto rounded-xl border border-hairline-soft">
          <table class="w-full min-w-[420px] text-left text-caption">
            <thead class="bg-surface text-micro-uppercase text-stone">
              <tr>
                <th v-for="(header, index) in headers" :key="'h-' + index" class="px-3 py-2">{{ header }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, rowIndex) in rows.slice(0, 5)" :key="'r-' + rowIndex" class="border-t border-hairline-soft">
                <td v-for="(cell, cellIndex) in row" :key="'c-' + cellIndex" class="px-3 py-2 text-ink">{{ cell || '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <p class="text-caption text-steel">Aynı telefon veya isimde kayıt varsa satır atlanır.</p>
      </template>

      <div v-if="result" class="rounded-xl bg-teal-light p-3 text-body-sm text-ink">
        <strong>{{ result.imported }}</strong> {{ targetLabel }} içe aktarıldı.
        <span v-if="result.skipped"> {{ result.skipped }} satır atlandı.</span>
      </div>
    </div>

    <template #footer>
      <div class="flex justify-end gap-3">
        <MButton variant="secondary" @click="close">{{ result ? 'Kapat' : 'Vazgeç' }}</MButton>
        <MButton v-if="!result" variant="primary" :loading="importing" :disabled="!canImport" @click="submit">İçe aktar</MButton>
      </div>
    </template>
  </MModal>
</template>
