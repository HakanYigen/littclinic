<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import MBadge from '../ui/MBadge.vue'
import MButton from '../ui/MButton.vue'
import MInput from '../ui/MInput.vue'
import MModal from '../ui/MModal.vue'
import { ApiError, api } from '../../services/api'
import { useDialog } from '../../composables/useDialog'
import { useAuthStore } from '../../stores/auth'
import { formatMoney } from '../../utils/format'

const props = defineProps<{ patientId: number }>()

const auth = useAuthStore()
const dialog = useDialog()

interface InvoiceItem {
  id: number
  description: string
  quantity: number
  unit_amount: string
  total: string
}

interface Invoice {
  id: number
  invoice_no: string | null
  total_amount: string
  paid_amount: string
  status: string
  notes: string | null
  created_at: string
  items: InvoiceItem[]
}

interface Payment {
  id: number
  payment_no: string | null
  amount: string
  status: string
  paid_at: string
  payment_method: { name: string } | null
  allocations: { amount: string; invoice: { invoice_no: string | null } | null }[]
  advance_amount?: string
  cancel_reason: string | null
}

interface PaymentMethodItem {
  id: number
  name: string
  code: string
}

const invoices = ref<Invoice[]>([])
const payments = ref<Payment[]>([])
const balance = ref('0.00')
const credit = ref('0.00')
const paymentMethods = ref<PaymentMethodItem[]>([])
const loading = ref(true)
const error = ref<string | null>(null)

const canCreate = computed(() => auth.hasPermission('finance.payments.create'))
const canCancel = computed(() => auth.hasPermission('finance.payments.cancel'))

const invoiceModal = ref(false)
const invoiceForm = reactive({
  notes: '',
  items: [{ description: '', quantity: 1, unit_amount: '' }] as { description: string; quantity: number; unit_amount: string }[],
})
const invoiceErrors = ref<Record<string, string[]>>({})

const payModal = ref(false)
const payingInvoice = ref<Invoice | null>(null)
const payForm = reactive({ amount: '', payment_method_id: '', notes: '' })
const payErrors = ref<Record<string, string[]>>({})
const paying = ref(false)
let payKey = crypto.randomUUID()

const STATUS_LABELS: Record<string, string> = {
  open: 'Açık',
  partially_paid: 'Kısmi Ödendi',
  paid: 'Ödendi',
  cancelled: 'İptal Edildi',
}

function formatDate(iso: string | null): string {
  return iso ? new Date(iso).toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' }) : '—'
}

async function load(): Promise<void> {
  loading.value = true
  error.value = null

  try {
    const [account, methods] = await Promise.all([
      api.get<{ data: { invoices: Invoice[]; payments: Payment[]; balance: string; credit: string } }>(`/patients/${props.patientId}/invoices`),
      api.get<{ data: PaymentMethodItem[] }>('/payment-methods').catch(() => ({ data: [] })),
    ])

    invoices.value = account.data.invoices
    payments.value = account.data.payments
    balance.value = account.data.balance
    credit.value = account.data.credit ?? '0.00'
    paymentMethods.value = methods.data
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Hasta hesabı yüklenemedi.'
  } finally {
    loading.value = false
  }
}

function openInvoiceModal(): void {
  invoiceForm.notes = ''
  invoiceForm.items = [{ description: '', quantity: 1, unit_amount: '' }]
  invoiceErrors.value = {}
  invoiceModal.value = true
}

function addInvoiceRow(): void {
  invoiceForm.items.push({ description: '', quantity: 1, unit_amount: '' })
}

function removeInvoiceRow(index: number): void {
  if (invoiceForm.items.length > 1) invoiceForm.items.splice(index, 1)
}

async function saveInvoice(): Promise<void> {
  invoiceErrors.value = {}

  try {
    await api.post(`/patients/${props.patientId}/invoices`, {
      items: invoiceForm.items
        .filter((item) => item.description.trim() && item.unit_amount !== '')
        .map((item) => ({
          description: item.description,
          quantity: item.quantity,
          unit_amount: Number(item.unit_amount),
        })),
      notes: invoiceForm.notes || null,
    })
    invoiceModal.value = false
    await load()
  } catch (err) {
    if (err instanceof ApiError) invoiceErrors.value = err.errors
  }
}

function openPay(invoice: Invoice | null): void {
  payingInvoice.value = invoice
  Object.assign(payForm, {
    amount: invoice
      ? String(Number(invoice.total_amount) - Number(invoice.paid_amount))
      : Number(balance.value) > 0 ? balance.value : '',
    payment_method_id: paymentMethods.value[0]?.id ?? '',
    notes: '',
  })
  payErrors.value = {}
  payKey = crypto.randomUUID()
  payModal.value = true
}

async function submitPay(): Promise<void> {
  paying.value = true
  payErrors.value = {}

  try {
    await api.post(
      `/patients/${props.patientId}/payments`,
      {
        amount: payForm.amount,
        payment_method_id: payForm.payment_method_id,
        notes: payForm.notes || null,
      },
      { headers: { 'Idempotency-Key': payKey } },
    )
    payModal.value = false
    await load()
  } catch (err) {
    if (err instanceof ApiError) payErrors.value = err.errors
  } finally {
    paying.value = false
  }
}

async function cancelPayment(payment: Payment): Promise<void> {
  const reason = await dialog.prompt('İptal gerekçesi (ters kayıt oluşur):', 'Tahsilatı iptal et', 'İptal gerekçesi')
  if (typeof reason !== 'string' || !reason.trim()) return

  try {
    await api.post(`/patient-payments/${payment.id}/cancel`, { reason })
    await load()
  } catch (err) {
    if (err instanceof ApiError) error.value = Object.values(err.errors)[0]?.[0] ?? err.message
  }
}

onMounted(load)
</script>

<template>
  <div class="max-w-4xl">
    <p v-if="error" class="mb-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>
    <p v-if="loading" class="text-body-sm text-stone">Yükleniyor…</p>

    <template v-else>
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-3">
          <div class="rounded-xxxl bg-surface px-5 py-3">
            <p class="text-micro-uppercase text-stone">Açık Bakiye</p>
            <p class="text-heading-4" :class="Number(balance) > 0 ? 'text-coral-dark' : 'text-success-accent'">{{ formatMoney(balance) }}</p>
          </div>
          <div class="rounded-xxxl bg-surface px-5 py-3">
            <p class="text-micro-uppercase text-stone">Avans / Alacak</p>
            <p class="text-heading-4" :class="Number(credit) > 0 ? 'text-success-accent' : 'text-steel'">{{ formatMoney(credit) }}</p>
          </div>
        </div>
        <div class="flex gap-2">
          <MButton v-if="canCreate" variant="secondary" @click="openPay(null)">Tahsilat al</MButton>
          <MButton v-if="canCreate" variant="primary" @click="openInvoiceModal">+ Fatura</MButton>
        </div>
      </div>

      <h3 class="mt-8 text-heading-5 text-ink">Hasta faturaları</h3>
      <ul class="mt-3 space-y-2">
        <li v-for="invoice in invoices" :key="invoice.id" class="rounded-xl border border-hairline-soft bg-canvas p-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <p class="text-body-sm font-medium text-ink">{{ invoice.invoice_no ?? '#' + invoice.id }} · {{ formatDate(invoice.created_at) }}</p>
              <p class="text-caption text-steel">
                Toplam {{ formatMoney(invoice.total_amount) }} · Ödenen {{ formatMoney(invoice.paid_amount) }} ·
                Kalan {{ formatMoney(Number(invoice.total_amount) - Number(invoice.paid_amount)) }}
              </p>
            </div>
            <div class="flex items-center gap-2">
              <MBadge :variant="invoice.status === 'paid' ? 'success' : invoice.status === 'cancelled' ? 'neutral' : 'yellow'">
                {{ STATUS_LABELS[invoice.status] ?? invoice.status }}
              </MBadge>
              <button
                v-if="canCreate && ['open', 'partially_paid'].includes(invoice.status)"
                type="button"
                class="text-caption font-medium text-brand-blue"
                @click="openPay(invoice)"
              >
                Ödeme al
              </button>
            </div>
          </div>
          <ul class="mt-2 flex flex-wrap gap-1.5">
            <li v-for="item in invoice.items" :key="item.id" class="rounded-full bg-surface px-2 py-0.5 text-caption text-steel">
              {{ item.description }} × {{ item.quantity }} = {{ formatMoney(item.total) }}
            </li>
          </ul>
        </li>
        <li v-if="invoices.length === 0" class="text-body-sm text-steel">Fatura yok.</li>
      </ul>

      <h3 class="mt-8 text-heading-5 text-ink">Tahsilatlar</h3>
      <ul class="mt-3 space-y-2">
        <li v-for="payment in payments" :key="payment.id" class="rounded-xl border border-hairline-soft bg-canvas p-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <p class="text-body-sm font-medium" :class="payment.status === 'cancelled' ? 'text-stone line-through' : 'text-ink'">
                {{ payment.payment_no }} · {{ formatMoney(payment.amount) }} · {{ payment.payment_method?.name ?? '—' }}
              </p>
              <p class="text-caption text-steel">
                {{ formatDate(payment.paid_at) }} ·
                {{ payment.allocations.map((a) => `${a.invoice?.invoice_no ?? '#'} (${formatMoney(a.amount)})`).join(', ') || 'avans (faturaya dağıtılmadı)' }}
              </p>
              <p v-if="payment.status !== 'cancelled' && Number(payment.advance_amount ?? 0) > 0" class="text-caption text-steel">
                {{ formatMoney(payment.advance_amount) }} avans / alacak olarak kaydedildi
              </p>
              <p v-if="payment.cancel_reason" class="text-caption text-coral-dark">İptal: {{ payment.cancel_reason }}</p>
            </div>
            <div class="flex items-center gap-2">
              <MBadge :variant="payment.status === 'cancelled' ? 'neutral' : 'success'">
                {{ payment.status === 'cancelled' ? 'İptal' : 'Tamamlandı' }}
              </MBadge>
              <button
                v-if="canCancel && payment.status !== 'cancelled'"
                type="button"
                class="text-caption font-medium text-coral-dark"
                @click="cancelPayment(payment)"
              >
                İptal / ters kayıt
              </button>
            </div>
          </div>
        </li>
        <li v-if="payments.length === 0" class="text-body-sm text-steel">Tahsilat yok.</li>
      </ul>
    </template>

    <!-- FATURA MODAL -->
    <MModal :open="invoiceModal" title="Yeni Hasta Faturası" @close="invoiceModal = false">
      <form id="patient-invoice-form" class="space-y-4" novalidate @submit.prevent="saveInvoice">
        <div v-for="(item, index) in invoiceForm.items" :key="index" class="grid gap-3 rounded-xl border border-hairline-soft p-3 sm:grid-cols-[1fr_80px_110px_40px]">
          <input v-model="item.description" placeholder="Açıklama *" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <input v-model.number="item.quantity" type="number" min="1" placeholder="Adet" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <input v-model="item.unit_amount" type="number" placeholder="Birim ₺" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <button type="button" class="text-coral-dark" aria-label="Satırı kaldır" @click="removeInvoiceRow(index)">✕</button>
        </div>
        <button type="button" class="text-body-sm font-medium text-brand-blue" @click="addInvoiceRow">+ Satır ekle</button>
        <MInput v-model="invoiceForm.notes" label="Not" />
        <p v-if="invoiceErrors.items" class="text-caption text-coral-dark">{{ invoiceErrors.items[0] }}</p>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="invoiceModal = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="patient-invoice-form">Kaydet</MButton>
        </div>
      </template>
    </MModal>

    <!-- TAHSİLAT MODAL -->
    <MModal :open="payModal" title="Tahsilat" @close="payModal = false">
      <form id="patient-pay-form" class="space-y-4" novalidate @submit.prevent="submitPay">
        <p v-if="payingInvoice" class="text-body-sm text-steel">
          Fatura {{ payingInvoice.invoice_no }} · kalan
          {{ formatMoney(Number(payingInvoice.total_amount) - Number(payingInvoice.paid_amount)) }}.
          Kalanı aşan tutar avans olarak kaydedilir.
        </p>
        <p v-else-if="Number(balance) > 0" class="text-body-sm text-steel">
          Tutar en eski açık faturadan başlayarak dağıtılır; açık bakiyeyi aşan kısım avans (alacak) olarak kaydedilir.
        </p>
        <p v-else class="text-body-sm text-steel">
          Açık fatura/bakiye yok. Tahsilat tamamen avans (alacak) olarak kaydedilir; sonraki faturalarda otomatik mahsup edilir.
        </p>
        <MInput v-model="payForm.amount" label="Tutar (₺)" type="number" required :error="payErrors.amount?.[0]" />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Ödeme yöntemi</span>
          <select v-model="payForm.payment_method_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option v-for="method in paymentMethods" :key="method.id" :value="method.id">{{ method.name }}</option>
          </select>
        </label>
        <MInput v-model="payForm.notes" label="Not" />
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="payModal = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="patient-pay-form" :loading="paying">Tahsil et</MButton>
        </div>
      </template>
    </MModal>
  </div>
</template>
