<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import { IconBuildingBank, IconCash, IconCreditCard, IconScale, IconTrendingDown, IconTrendingUp, IconWallet } from '@tabler/icons-vue'
import ImportContactsModal from '../components/Cms/ImportContactsModal.vue'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MDatePicker from '../components/ui/MDatePicker.vue'
import MInput from '../components/ui/MInput.vue'
import MModal from '../components/ui/MModal.vue'
import { ApiError, api } from '../services/api'
import { useAuthStore } from '../stores/auth'
import { formatMoney, formatSignedMoney } from '../utils/format'

const auth = useAuthStore()

type Tab = 'movements' | 'invoices' | 'suppliers' | 'reports' | 'closing'
const tab = ref<Tab>('movements')
const error = ref<string | null>(null)

// Kasa bilgilerini (hareket, özet, rapor, kapanış) yalnızca kasa görüntüleme
// yetkisi olanlar görür. Personel yalnızca kasa giriş/çıkış kaydı oluşturur.
const canViewCash = computed(() => auth.hasPermission('finance.cash.view'))
const canCreateEntry = computed(() => auth.hasPermission('finance.cash.entries.create'))

/* ---------------- Tipler ---------------- */
interface PaymentMethodItem {
  id: number
  code: string
  name: string
  affects_physical_cash: boolean
}

interface CompanyItem {
  id: number
  legal_name: string
}

interface ExpenseCategoryItem {
  id: number
  name: string
}

interface CashMovement {
  id: number
  occurred_at: string
  transaction_type: string
  transaction_type_label: string
  direction: 'in' | 'out'
  signed_amount: string
  amount: string
  description: string
  payment_method: string | null
  payment_method_code: string | null
  notes: string | null
  affects_physical_cash: boolean
  company: { id: number; name: string } | null
  actor: { id: number | null; name: string | null; color: string | null }
  invoice_status: string | null
  is_reversal: boolean
}

interface CashSummary {
  date: string
  cash_in: string
  cash_out: string
  net_cash: string
  expected_cash: string
  methods: { payment_method_id: number; code: string; name: string; net: string; affects_physical_cash: boolean }[]
  closing: ClosingPayload | null
}

interface CashOverviewMethod {
  payment_method_id: number
  code: string
  name: string
  income: string
  expense: string
  net: string
  affects_physical_cash: boolean
}

interface CashOverview {
  from: string
  to: string
  total_income: string
  total_expense: string
  net: string
  income_count: number
  expense_count: number
  methods: CashOverviewMethod[]
}

interface InvoicedRecord {
  id: number
  invoice_id: number | null
  invoice_no: string | null
  invoice_date: string | null
  status: string
  patient: { id: number; full_name: string | null; patient_no: string | null } | null
  company: { id: number; legal_name: string } | null
  total_amount: string | null
  paid_amount: string | null
}

interface ClosingPayload {
  id: number
  closing_date: string
  expected_cash: string
  counted_cash: string
  cash_difference: string
  pos_total: string
  transfer_total: string
  other_total: string
  notes: string | null
  status: string
  closed_by: string | null
  closed_at: string | null
  approved_by: string | null
  approved_at: string | null
  details: { payment_method: string | null; code: string | null; expected_amount: string; counted_amount: string; difference: string }[]
  approvals: { decision: string; by: string | null; notes: string | null; at: string | null }[]
}

interface SupplierItem {
  id: number
  name: string
  contact_name: string | null
  phone: string | null
  email: string | null
  is_active: boolean
  remaining_debt: string
}

interface SupplierInvoiceItem {
  id: number
  supplier: { id: number; name: string | null }
  category: { id: number; name: string } | null
  invoice_company: { id: number; name: string } | null
  invoice_no: string | null
  invoice_date: string | null
  due_date: string | null
  total_amount: string
  paid_amount: string
  remaining_amount: string
  status: { value: string; label: string }
  description: string | null
  created_at: string
}

/* ---------------- Ortak veri ---------------- */
const paymentMethods = ref<PaymentMethodItem[]>([])
const companies = ref<CompanyItem[]>([])
const expenseCategories = ref<ExpenseCategoryItem[]>([])

async function loadPaymentMethods(): Promise<void> {
  const response = await api
    .get<{ data: PaymentMethodItem[]; companies?: CompanyItem[] }>('/payment-methods')
    .catch(() => ({ data: [] as PaymentMethodItem[], companies: [] as CompanyItem[] }))
  paymentMethods.value = response.data
  if (response.companies) {
    companies.value = response.companies
  }
}

async function loadReferenceData(): Promise<void> {
  const [methods, companyResponse, categories] = await Promise.all([
    api.get<{ data: PaymentMethodItem[] }>('/payment-methods').catch(() => ({ data: [] })),
    api.get<{ data: CompanyItem[] }>('/companies').catch(() => ({ data: [] })),
    api.get<{ data: ExpenseCategoryItem[] }>('/expense-categories').catch(() => ({ data: [] })),
  ])
  paymentMethods.value = methods.data
  companies.value = companyResponse.data
  expenseCategories.value = categories.data
}

/* ---------------- Hareketler ---------------- */
const movements = ref<CashMovement[]>([])
const movementsLoading = ref(true)
const filters = reactive({ type: '', q: '' })

type OverviewPeriod = 'all' | 'today' | 'week' | 'month' | 'year'
const PERIODS: { value: OverviewPeriod; label: string }[] = [
  { value: 'all', label: 'Tümü' },
  { value: 'today', label: 'Bugün' },
  { value: 'week', label: 'Bu Hafta' },
  { value: 'month', label: 'Bu Ay' },
  { value: 'year', label: 'Bu Yıl' },
]
const overviewPeriod = ref<OverviewPeriod>('today')
const overview = ref<CashOverview | null>(null)
const overviewLoading = ref(false)
const directionFilter = ref<'in' | 'out'>('in')
const selectedMovement = ref<CashMovement | null>(null)
const movementDetailOpen = ref(false)

function localDateKey(date = new Date()): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

function periodRange(period: OverviewPeriod): { from: string; to: string } {
  const today = new Date()
  const to = localDateKey(today)

  if (period === 'today') return { from: to, to }
  if (period === 'week') {
    const start = new Date(today)
    const day = (start.getDay() + 6) % 7
    start.setDate(start.getDate() - day)
    return { from: localDateKey(start), to }
  }
  if (period === 'month') {
    return { from: localDateKey(new Date(today.getFullYear(), today.getMonth(), 1)), to }
  }
  if (period === 'year') {
    return { from: localDateKey(new Date(today.getFullYear(), 0, 1)), to }
  }
  return { from: '2000-01-01', to }
}

const summaryDate = ref(localDateKey())
const summary = ref<CashSummary | null>(null)

const filteredMovements = computed(() =>
  movements.value.filter((movement) => movement.direction === directionFilter.value),
)

function methodIcon(code: string | null) {
  if (code === 'cash') return IconCash
  if (code === 'pos') return IconCreditCard
  if (code === 'transfer') return IconBuildingBank
  return IconWallet
}

function openMovementDetail(movement: CashMovement): void {
  selectedMovement.value = movement
  movementDetailOpen.value = true
}

async function loadOverview(): Promise<void> {
  overviewLoading.value = true

  try {
    const range = periodRange(overviewPeriod.value)
    const params = new URLSearchParams({ date_from: range.from, date_to: range.to })
    const response = await api.get<{ data: CashOverview }>(`/cash/overview?${params.toString()}`)
    overview.value = response.data
  } catch {
    overview.value = null
  } finally {
    overviewLoading.value = false
  }
}

async function loadMovements(): Promise<void> {
  movementsLoading.value = true
  error.value = null

  try {
    const range = periodRange(overviewPeriod.value)
    const params = new URLSearchParams({ date_from: range.from, date_to: range.to })
    if (filters.type) params.set('type', filters.type)
    if (filters.q) params.set('q', filters.q)
    const response = await api.get<{ data: CashMovement[] }>(`/cash/transactions?${params.toString()}`)
    movements.value = response.data
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Kasa hareketleri yüklenemedi.'
  } finally {
    movementsLoading.value = false
  }
}

const invoicedRecords = ref<InvoicedRecord[]>([])
const invoicedLoading = ref(false)
const invoicedFilters = reactive({ company_id: '', status: '' })

async function loadInvoiced(): Promise<void> {
  invoicedLoading.value = true

  try {
    const params = new URLSearchParams()
    if (invoicedFilters.company_id) params.set('company_id', invoicedFilters.company_id)
    if (invoicedFilters.status) params.set('status', invoicedFilters.status)
    const response = await api.get<{ data: InvoicedRecord[] }>(`/patient-invoices/invoiced?${params.toString()}`)
    invoicedRecords.value = response.data
  } catch {
    invoicedRecords.value = []
  } finally {
    invoicedLoading.value = false
  }
}

async function loadSummary(): Promise<void> {
  try {
    const response = await api.get<{ data: CashSummary }>(`/cash/summary?date=${summaryDate.value}`)
    summary.value = response.data
  } catch {
    summary.value = null
  }
}

function formatDateTime(iso: string | null): string {
  return iso ? new Date(iso).toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' }) : '—'
}

/* ---------------- Tahsilat ---------------- */
const collectOpen = ref(false)
const collecting = ref(false)
const collectErrors = ref<Record<string, string[]>>({})
const collectForm = reactive({
  patientQuery: '',
  patientId: null as number | null,
  patientLabel: '',
  balance: '',
  credit: '',
  amount: '',
  payment_method_id: '',
  paying_company_id: '',
  invoice_issued: false,
  invoice_no: '',
  invoice_date: '',
  notes: '',
})
const collectPatients = ref<{ id: number; full_name: string; patient_no: string | null; phone_primary: string | null }[]>([])
let collectTimer: ReturnType<typeof setTimeout> | undefined

watch(() => collectForm.patientQuery, (query) => {
  if (query === collectForm.patientLabel) return
  clearTimeout(collectTimer)
  collectTimer = setTimeout(async () => {
    const response = await api.get<{ data: typeof collectPatients.value }>(`/patients?q=${encodeURIComponent(query)}`).catch(() => ({ data: [] }))
    collectPatients.value = response.data
  }, 250)
})

async function selectCollectPatient(patient: { id: number; full_name: string; patient_no: string | null }): Promise<void> {
  collectForm.patientId = patient.id
  collectForm.patientLabel = `${patient.full_name} (${patient.patient_no ?? '—'})`
  collectForm.patientQuery = collectForm.patientLabel
  collectPatients.value = []

  const response = await api.get<{ data: { balance: string; credit: string } }>(`/patients/${patient.id}/invoices`).catch(() => null)
  collectForm.balance = response?.data.balance ?? ''
  collectForm.credit = response?.data.credit ?? ''
}

let collectKey = crypto.randomUUID()

function openCollect(): void {
  Object.assign(collectForm, {
    patientQuery: '',
    patientId: null,
    patientLabel: '',
    balance: '',
    credit: '',
    amount: '',
    payment_method_id: paymentMethods.value[0]?.id ?? '',
    paying_company_id: '',
    invoice_issued: false,
    invoice_no: '',
    invoice_date: '',
    notes: '',
  })
  collectErrors.value = {}
  collectKey = crypto.randomUUID()
  collectOpen.value = true
}

async function submitCollect(): Promise<void> {
  if (!collectForm.patientId) return

  if (collectForm.invoice_issued && !collectForm.paying_company_id) {
    collectErrors.value = { paying_company_id: ['Fatura kesildiğinde şirket seçilmelidir.'] }
    return
  }

  collecting.value = true
  collectErrors.value = {}

  try {
    await api.post(
      `/patients/${collectForm.patientId}/payments`,
      {
        amount: collectForm.amount,
        payment_method_id: collectForm.payment_method_id,
        paying_company_id: collectForm.paying_company_id || null,
        invoice_issued: collectForm.invoice_issued,
        invoice_no: collectForm.invoice_issued ? (collectForm.invoice_no || null) : null,
        invoice_date: collectForm.invoice_issued ? (collectForm.invoice_date || null) : null,
        notes: collectForm.notes || null,
      },
      { headers: { 'Idempotency-Key': collectKey } },
    )
    collectOpen.value = false
    await Promise.all([loadMovements(), loadSummary(), loadOverview()])
  } catch (err) {
    if (err instanceof ApiError) collectErrors.value = err.errors
  } finally {
    collecting.value = false
  }
}

/* ---------------- Gider ---------------- */
const expenseOpen = ref(false)
const savingExpense = ref(false)
const expenseErrors = ref<Record<string, string[]>>({})
const expenseFile = ref<File | null>(null)
const expenseForm = reactive({
  description: '',
  expense_category_id: '',
  amount: '',
  paid_at: localDateKey(),
  payment_method_id: '',
  paying_company_id: '',
  supplier_id: '',
  invoice_issued: false,
  invoice_company_id: '',
  invoice_no: '',
  invoice_date: '',
  due_date: '',
  notes: '',
})
let expenseKey = crypto.randomUUID()

function openExpense(): void {
  Object.assign(expenseForm, {
    description: '', expense_category_id: '', amount: '', paid_at: localDateKey(),
    payment_method_id: paymentMethods.value[0]?.id ? String(paymentMethods.value[0].id) : '', paying_company_id: '',
    supplier_id: '', invoice_issued: false, invoice_company_id: '', invoice_no: '', invoice_date: '', due_date: '', notes: '',
  })
  expenseFile.value = null
  expenseErrors.value = {}
  expenseKey = crypto.randomUUID()
  expenseOpen.value = true
}

async function submitExpense(): Promise<void> {
  savingExpense.value = true
  expenseErrors.value = {}

  const form = new FormData()
  form.append('description', expenseForm.description)
  if (expenseForm.expense_category_id) form.append('expense_category_id', expenseForm.expense_category_id)
  form.append('amount', expenseForm.amount)
  form.append('paid_at', expenseForm.paid_at)
  form.append('payment_method_id', expenseForm.payment_method_id)
  if (expenseForm.paying_company_id) form.append('paying_company_id', expenseForm.paying_company_id)
  form.append('supplier_id', expenseForm.supplier_id)
  form.append('invoice_issued', expenseForm.invoice_issued ? '1' : '0')
  if (expenseForm.invoice_company_id) form.append('invoice_company_id', expenseForm.invoice_company_id)
  if (expenseForm.invoice_no) form.append('invoice_no', expenseForm.invoice_no)
  if (expenseForm.invoice_date) form.append('invoice_date', expenseForm.invoice_date)
  if (expenseForm.due_date) form.append('due_date', expenseForm.due_date)
  if (expenseForm.notes) form.append('notes', expenseForm.notes)
  if (expenseFile.value) form.append('invoice_file', expenseFile.value)

  try {
    await api.postForm('/expenses', form, { headers: { 'Idempotency-Key': expenseKey } })
    expenseOpen.value = false
    await Promise.all([loadMovements(), loadSummary(), loadInvoices(), loadSuppliers(), loadOverview()])
  } catch (err) {
    if (err instanceof ApiError) expenseErrors.value = err.errors
  } finally {
    savingExpense.value = false
  }
}

function onExpenseFile(event: Event): void {
  expenseFile.value = (event.target as HTMLInputElement).files?.[0] ?? null
}

/* ---------------- Tedarikçiler ---------------- */
const suppliers = ref<SupplierItem[]>([])
const supplierInvoices = ref<SupplierInvoiceItem[]>([])
const supplierForm = reactive({ name: '', phone: '', email: '' })
const supplierModal = ref(false)
const supplierImportOpen = ref(false)
const payModal = ref(false)
const payingInvoice = ref<SupplierInvoiceItem | null>(null)
const payForm = reactive({ amount: '', payment_method_id: '', paying_company_id: '', notes: '' })
const payErrors = ref<Record<string, string[]>>({})

async function loadSuppliers(): Promise<void> {
  const response = await api.get<{ data: SupplierItem[] }>('/suppliers').catch(() => ({ data: [] }))
  suppliers.value = response.data
}

async function loadInvoices(): Promise<void> {
  const response = await api.get<{ data: SupplierInvoiceItem[] }>('/supplier-invoices').catch(() => ({ data: [] }))
  supplierInvoices.value = response.data
}

async function saveSupplier(): Promise<void> {
  await api.post('/suppliers', { ...supplierForm })
  Object.assign(supplierForm, { name: '', phone: '', email: '' })
  supplierModal.value = false
  await loadSuppliers()
}

function openPay(invoice: SupplierInvoiceItem): void {
  payingInvoice.value = invoice
  Object.assign(payForm, {
    amount: invoice.remaining_amount,
    payment_method_id: paymentMethods.value[0]?.id ? String(paymentMethods.value[0].id) : '',
    paying_company_id: '',
    notes: '',
  })
  payErrors.value = {}
  payModal.value = true
}

async function submitPay(): Promise<void> {
  if (!payingInvoice.value) return
  payErrors.value = {}

  try {
    await api.post('/supplier-payments', {
      supplier_invoice_id: payingInvoice.value.id,
      amount: payForm.amount,
      payment_method_id: payForm.payment_method_id,
      paying_company_id: payForm.paying_company_id || null,
      notes: payForm.notes || null,
    })
    payModal.value = false
    await Promise.all([loadInvoices(), loadSuppliers(), loadMovements(), loadSummary(), loadOverview()])
  } catch (err) {
    if (err instanceof ApiError) payErrors.value = err.errors
  }
}

/* ---------------- Raporlar ---------------- */
interface ReportData {
  totals: { invoice_total: string; paid_total: string; remaining_total: string; invoice_count: number; payment_count: number }
  by_invoice_company: { company_id: number | null; company_name: string; invoice_total: string }[]
  by_paying_company: { company_id: number | null; company_name: string; paid_total: string }[]
  by_payment_method: { payment_method_id: number; total: string }[]
  by_supplier: { supplier_id: number; supplier_name: string; invoice_total: string; paid_total: string; remaining: string }[]
  invoice_status_counts: Record<string, number>
  payer_differs_from_invoice_company: { payment_id: number; payment_no: string; supplier: string; paying_company: string; invoice_company: string; amount: string }[]
}

const report = ref<ReportData | null>(null)
const reportFilters = reactive({ date_from: '', date_to: '', paying_company_id: '', invoice_company_id: '', invoice_status: '' })

async function loadReport(): Promise<void> {
  const params = new URLSearchParams()
  for (const [key, value] of Object.entries(reportFilters)) if (value) params.set(key, value)
  const response = await api.get<{ data: ReportData }>(`/finance/reports/company-expenses?${params.toString()}`).catch(() => null)
  report.value = response?.data ?? null
}

/* ---------------- Kapanış ---------------- */
const closings = ref<ClosingPayload[]>([])
const countedCash = ref('')
const closingNotes = ref('')
const correctionOpen = ref(false)
const correctionTarget = ref<ClosingPayload | null>(null)
const correctionForm = reactive({ amount: '', direction: 'in', description: '' })

async function loadClosings(): Promise<void> {
  const response = await api.get<{ data: ClosingPayload[] }>('/cash/closings').catch(() => ({ data: [] }))
  closings.value = response.data
}

async function closeDay(): Promise<void> {
  error.value = null

  try {
    await api.post('/cash/closings', {
      closing_date: summaryDate.value,
      counted_cash: countedCash.value || '0',
      notes: closingNotes.value || null,
    })
    countedCash.value = ''
    closingNotes.value = ''
    await Promise.all([loadClosings(), loadSummary(), loadMovements(), loadOverview()])
  } catch (err) {
    if (err instanceof ApiError) error.value = Object.values(err.errors)[0]?.[0] ?? err.message
  }
}

async function approveClosing(closing: ClosingPayload, decision: 'approved' | 'rejected'): Promise<void> {
  try {
    await api.post(`/cash/closings/${closing.id}/approve`, { decision })
    await loadClosings()
  } catch (err) {
    if (err instanceof ApiError) error.value = Object.values(err.errors)[0]?.[0] ?? err.message
  }
}

function openCorrection(closing: ClosingPayload): void {
  correctionTarget.value = closing
  Object.assign(correctionForm, { amount: '', direction: 'in', description: '' })
  correctionOpen.value = true
}

async function submitCorrection(): Promise<void> {
  if (!correctionTarget.value) return
  await api.post(`/cash/closings/${correctionTarget.value.id}/corrections`, { ...correctionForm })
  correctionOpen.value = false
  await Promise.all([loadMovements(), loadSummary(), loadOverview()])
}

/* ---------------- Transfer ---------------- */
const transferOpen = ref(false)
const transferForm = reactive({ from_company_id: '', to_company_id: '', amount: '', notes: '' })

async function submitTransfer(): Promise<void> {
  await api.post('/cash/transfers', {
    from_company_id: transferForm.from_company_id,
    to_company_id: transferForm.to_company_id,
    amount: transferForm.amount,
    notes: transferForm.notes || null,
  })
  transferOpen.value = false
  await Promise.all([loadMovements(), loadSummary(), loadOverview()])
}

/* ---------------- Manuel kasa giriş/çıkış ---------------- */
const entryModalOpen = ref(false)
const entrySaving = ref(false)
const entryErrors = ref<Record<string, string[]>>({})
const entryError = ref<string | null>(null)
const entryNotice = ref<string | null>(null)
const entryForm = reactive({
  direction: 'in' as 'in' | 'out',
  amount: '',
  payment_method_id: '' as number | '',
  company_id: '' as number | '',
  description: '',
  notes: '',
})
let entryKey = crypto.randomUUID()

function resetEntryForm(): void {
  Object.assign(entryForm, {
    amount: '',
    payment_method_id: paymentMethods.value[0]?.id ?? '',
    company_id: '',
    description: '',
    notes: '',
  })
  entryErrors.value = {}
  entryError.value = null
  entryKey = crypto.randomUUID()
}

function openEntryModal(): void {
  resetEntryForm()
  entryForm.direction = 'in'
  entryModalOpen.value = true
}

async function submitEntry(): Promise<void> {
  entryErrors.value = {}
  entryError.value = null

  const validation: Record<string, string[]> = {}
  if (!String(entryForm.amount).trim() || Number(entryForm.amount) <= 0) {
    validation.amount = ['Geçerli bir tutar girin.']
  }
  if (!entryForm.payment_method_id) {
    validation.payment_method_id = ['Ödeme yöntemi seçin.']
  }
  if (!entryForm.company_id) {
    validation.company_id = ['Şirket seçin.']
  }
  if (!entryForm.description.trim()) {
    validation.description = ['Açıklama girin.']
  }

  if (Object.keys(validation).length) {
    entryErrors.value = validation
    return
  }

  entrySaving.value = true

  try {
    await api.post('/cash/entries', {
      direction: entryForm.direction,
      amount: entryForm.amount,
      payment_method_id: entryForm.payment_method_id,
      company_id: entryForm.company_id,
      description: entryForm.description,
      notes: entryForm.notes || null,
    }, { headers: { 'Idempotency-Key': entryKey } })

    entryNotice.value = entryForm.direction === 'in'
      ? 'Kasa giriş kaydı oluşturuldu.'
      : 'Kasa çıkış kaydı oluşturuldu.'

    Object.assign(entryForm, { amount: '', description: '', notes: '' })
    entryErrors.value = {}
    entryKey = crypto.randomUUID()

    if (entryModalOpen.value) {
      entryModalOpen.value = false
      await Promise.all([loadMovements(), loadSummary(), loadOverview()])
    }
  } catch (err) {
    if (err instanceof ApiError) {
      entryErrors.value = err.errors
      if (Object.keys(err.errors).length === 0) entryError.value = err.message
    } else {
      entryError.value = 'Kasa kaydı oluşturulamadı.'
    }
  } finally {
    entrySaving.value = false
  }
}

/* ---------------- Başlat ---------------- */
watch(overviewPeriod, () => { loadOverview(); loadMovements() })
watch(() => filters.type, loadMovements)
watch(summaryDate, loadSummary)
watch(tab, (value) => {
  if (value === 'invoices') loadInvoiced()
  if (value === 'suppliers') { loadSuppliers(); loadInvoices() }
  if (value === 'reports') loadReport()
  if (value === 'closing') { loadClosings(); loadSummary() }
})

// İzinler /me çağrısıyla sayfa açıldıktan sonra da gelebilir; moda göre bir
// kez veri yükle.
let cashInitialized = false

watch([canViewCash, canCreateEntry], async ([canView, canCreate]) => {
  if (cashInitialized) return

  if (canView) {
    cashInitialized = true
    await loadReferenceData()
    await Promise.all([loadMovements(), loadSummary(), loadOverview()])
  } else if (canCreate) {
    cashInitialized = true
    await loadPaymentMethods()
  }
}, { immediate: true })
</script>

<template>
  <div class="py-8">
    <!-- Tam kasa ekranı: yalnızca kasa görüntüleme yetkisi olanlar (admin) -->
    <template v-if="canViewCash">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-heading-2 text-ink">Kasa</h1>
        <p class="mt-1 text-body-sm text-steel">Gelir/gider hareketleri, tedarikçi borçları, şirket raporları ve gün sonu.</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <MButton v-if="canCreateEntry" variant="secondary" @click="openEntryModal">+ Kasa Giriş/Çıkış</MButton>
        <MButton variant="secondary" @click="openCollect">+ Tahsilat</MButton>
        <MButton variant="primary" @click="openExpense">+ Gider</MButton>
      </div>
    </div>
    <p v-if="entryNotice" class="mt-4 rounded-xl bg-surface-yellow p-3 text-body-sm text-yellow-dark">{{ entryNotice }}</p>

    <div class="mt-6 flex flex-wrap gap-2">
      <button
        v-for="t in (['movements', 'invoices', 'suppliers', 'reports', 'closing'] as const)"
        :key="t"
        type="button"
        class="rounded-full px-3 py-1.5 text-body-sm font-medium"
        :class="tab === t ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
        @click="tab = t"
      >
        {{ { movements: 'Hareketler', invoices: 'Faturalar', suppliers: 'Tedarikçiler', reports: 'Raporlar', closing: 'Gün Sonu' }[t] }}
      </button>
    </div>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>

    <!-- HAREKETLER -->
    <section v-if="tab === 'movements'" class="mt-6">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2">
          <button
            v-for="period in PERIODS"
            :key="period.value"
            type="button"
            class="rounded-full px-3 py-1.5 text-body-sm font-medium"
            :class="overviewPeriod === period.value ? 'bg-brand-blue text-on-primary' : 'border border-hairline bg-canvas text-steel'"
            @click="overviewPeriod = period.value"
          >
            {{ period.label }}
          </button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <input v-model="filters.q" type="search" placeholder="Açıklama/kişi ara…" class="h-10 w-full max-w-[18rem] rounded-lg border border-hairline bg-surface px-3 text-body-sm" @keyup.enter="loadMovements" />
          <select v-model="filters.type" class="h-10 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm">
            <option value="">Tüm türler</option>
            <option value="patient_payment">Tahsilat</option>
            <option value="supplier_payment">Tedarikçi Ödemesi</option>
            <option value="expense">Gider</option>
            <option value="cash_in">Kasa Girişi</option>
            <option value="cash_out">Kasa Çıkışı</option>
            <option value="transfer_in">Transfer (Giriş)</option>
            <option value="transfer_out">Transfer (Çıkış)</option>
            <option value="correction">Düzeltme</option>
          </select>
          <button type="button" class="text-body-sm font-medium text-brand-blue" @click="transferOpen = true">Şirketler arası transfer</button>
        </div>
      </div>

      <div v-if="overviewLoading && !overview" class="mt-4 text-body-sm text-stone">Yükleniyor…</div>
      <div v-else-if="overview" class="mt-4 grid gap-3 sm:grid-cols-3">
        <div class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="text-body-sm font-semibold text-ink">Toplam Gelir</p>
              <p class="mt-1 text-heading-3 text-success-accent">{{ formatMoney(overview.total_income) }}</p>
            </div>
            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-surface text-success-accent" aria-hidden="true">
              <IconTrendingUp size="22" stroke="2" />
            </span>
          </div>
        </div>
        <div class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="text-body-sm font-semibold text-ink">Toplam Gider</p>
              <p class="mt-1 text-heading-3 text-coral-dark">{{ formatMoney(overview.total_expense) }}</p>
            </div>
            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-surface text-coral-dark" aria-hidden="true">
              <IconTrendingDown size="22" stroke="2" />
            </span>
          </div>
        </div>
        <div class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="text-body-sm font-semibold text-ink">Net Bakiye</p>
              <p class="mt-1 text-heading-3 text-brand-blue">{{ formatMoney(overview.net) }}</p>
            </div>
            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-surface text-brand-blue" aria-hidden="true">
              <IconScale size="22" stroke="2" />
            </span>
          </div>
        </div>
      </div>

      <div v-if="overview" class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <div v-for="method in overview.methods" :key="method.code" class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="text-caption text-steel">{{ method.name }}</p>
              <p class="mt-1 text-heading-4 text-ink">{{ formatMoney(method.net) }}</p>
            </div>
            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-surface text-steel" aria-hidden="true">
              <component :is="methodIcon(method.code)" size="22" stroke="2" />
            </span>
          </div>
          <p class="mt-2 flex flex-wrap items-center gap-x-1.5 text-caption text-steel">
            <span><span class="font-semibold text-success-accent">Gelir</span> {{ formatMoney(method.income) }}</span>
            <span class="text-stone" aria-hidden="true">·</span>
            <span><span class="font-semibold text-coral-dark">Gider</span> {{ formatMoney(method.expense) }}</span>
          </p>
        </div>
      </div>

      <div class="mt-6 flex flex-wrap gap-2">
        <button
          type="button"
          class="rounded-full px-3 py-1.5 text-body-sm font-semibold"
          :class="directionFilter === 'in' ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
          @click="directionFilter = 'in'"
        >
          Gelirler ({{ overview?.income_count ?? 0 }})
        </button>
        <button
          type="button"
          class="rounded-full px-3 py-1.5 text-body-sm font-semibold"
          :class="directionFilter === 'out' ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
          @click="directionFilter = 'out'"
        >
          Giderler ({{ overview?.expense_count ?? 0 }})
        </button>
      </div>

      <p v-if="movementsLoading" class="mt-6 text-body-sm text-stone">Yükleniyor…</p>

      <div v-else class="mt-3 overflow-hidden rounded-xxxl border border-hairline-soft bg-canvas">
        <div class="overflow-x-auto">
          <table class="w-full min-w-[760px] text-left">
            <thead class="border-b border-hairline-soft bg-surface text-micro-uppercase text-stone">
              <tr>
                <th class="px-4 py-3">Tarih</th>
                <th class="px-4 py-3">Tutar</th>
                <th class="px-4 py-3">Ödeme</th>
                <th class="px-4 py-3">Detay</th>
                <th class="px-4 py-3">Notlar</th>
                <th class="px-4 py-3 text-right">İşlem</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="movement in filteredMovements" :key="movement.id" class="border-b border-hairline-soft last:border-0">
                <td class="px-4 py-3 text-caption text-steel">{{ formatDateTime(movement.occurred_at) }}</td>
                <td class="px-4 py-3 text-body-sm font-semibold" :class="movement.direction === 'in' ? 'text-success-accent' : 'text-coral-dark'">
                  {{ formatSignedMoney(movement.amount, movement.direction) }}
                </td>
                <td class="px-4 py-3">
                  <span class="inline-flex items-center gap-1.5 rounded-full bg-surface px-2 py-1 text-caption text-steel">
                    <component :is="methodIcon(movement.payment_method_code)" size="14" stroke="1.8" />
                    {{ movement.payment_method ?? '—' }}
                  </span>
                </td>
                <td class="px-4 py-3">
                  <p class="text-body-sm text-ink">{{ movement.description }}</p>
                  <p class="text-caption text-steel">{{ movement.actor.name ?? 'Sistem' }}<template v-if="movement.company"> · {{ movement.company.name }}</template></p>
                </td>
                <td class="px-4 py-3 text-caption text-steel">{{ movement.notes ?? '—' }}</td>
                <td class="px-4 py-3 text-right">
                  <button type="button" class="text-caption font-medium text-brand-blue" @click="openMovementDetail(movement)">Detay</button>
                </td>
              </tr>
              <tr v-if="filteredMovements.length === 0">
                <td colspan="6" class="px-4 py-8 text-center text-body-sm text-steel">Bu filtrelerde hareket yok.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- FATURALAR -->
    <section v-if="tab === 'invoices'" class="mt-6">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <p class="text-body-sm font-medium text-ink">Faturalı hastalar</p>
          <p class="mt-1 text-caption text-steel">Tahsilat sırasında “Fatura kesildi” işaretlenen hasta faturaları.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <select v-model="invoicedFilters.company_id" class="h-9 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm">
            <option value="">Tüm şirketler</option>
            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.legal_name }}</option>
          </select>
          <select v-model="invoicedFilters.status" class="h-9 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm">
            <option value="">Tüm durumlar</option>
            <option value="issued">Kesildi</option>
            <option value="pending">Bekliyor</option>
            <option value="none">Kesilmedi</option>
          </select>
          <MButton variant="secondary" @click="loadInvoiced">Filtrele</MButton>
        </div>
      </div>

      <p v-if="invoicedLoading" class="mt-6 text-body-sm text-stone">Yükleniyor…</p>

      <div v-else class="mt-4 overflow-hidden rounded-xxxl border border-hairline-soft bg-canvas">
        <div class="overflow-x-auto">
          <table class="w-full min-w-[760px] text-left">
            <thead class="border-b border-hairline-soft bg-surface text-micro-uppercase text-stone">
              <tr>
                <th class="px-4 py-3">Tarih</th>
                <th class="px-4 py-3">Hasta</th>
                <th class="px-4 py-3">Şirket</th>
                <th class="px-4 py-3">Fatura No</th>
                <th class="px-4 py-3">Tutar</th>
                <th class="px-4 py-3">Durum</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="record in invoicedRecords" :key="record.id" class="border-b border-hairline-soft last:border-0">
                <td class="px-4 py-3 text-caption text-steel">{{ record.invoice_date ?? '—' }}</td>
                <td class="px-4 py-3">
                  <RouterLink v-if="record.patient" :to="`/hastalar/${record.patient.id}`" class="text-body-sm font-medium text-brand-blue">
                    {{ record.patient.full_name }}
                  </RouterLink>
                  <span v-else class="text-body-sm text-steel">—</span>
                  <span v-if="record.patient?.patient_no" class="text-caption text-steel"> · {{ record.patient.patient_no }}</span>
                </td>
                <td class="px-4 py-3 text-body-sm text-ink">{{ record.company?.legal_name ?? '—' }}</td>
                <td class="px-4 py-3 text-caption text-steel">{{ record.invoice_no ?? '—' }}</td>
                <td class="px-4 py-3 text-body-sm font-medium text-ink">{{ record.total_amount ? formatMoney(record.total_amount) : '—' }}</td>
                <td class="px-4 py-3">
                  <MBadge :variant="record.status === 'issued' ? 'success' : record.status === 'pending' ? 'yellow' : 'neutral'">
                    {{ record.status === 'issued' ? 'Kesildi' : record.status === 'pending' ? 'Bekliyor' : 'Kesilmedi' }}
                  </MBadge>
                </td>
              </tr>
              <tr v-if="invoicedRecords.length === 0">
                <td colspan="6" class="px-4 py-8 text-center text-body-sm text-steel">Faturalı hasta kaydı yok.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- TEDARİKÇİLER -->
    <section v-if="tab === 'suppliers'" class="mt-6 space-y-8">
      <div>
        <div class="flex items-center justify-between">
          <p class="text-body-sm font-medium text-ink">Tedarikçiler</p>
          <div class="flex flex-wrap items-center gap-2">
            <MButton variant="secondary" @click="supplierImportOpen = true">Excel’den İçe Aktar</MButton>
            <MButton variant="secondary" @click="supplierModal = true">+ Tedarikçi</MButton>
          </div>
        </div>
        <ul class="mt-3 grid gap-3 md:grid-cols-2">
          <li v-for="supplier in suppliers" :key="supplier.id" class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
            <p class="text-body-md font-medium text-ink">{{ supplier.name }}</p>
            <p class="mt-0.5 text-caption text-steel">{{ supplier.phone ?? '—' }}<template v-if="supplier.email"> · {{ supplier.email }}</template></p>
            <p class="mt-2 text-body-sm" :class="Number(supplier.remaining_debt) > 0 ? 'text-coral-dark' : 'text-success-accent'">
              Kalan borç: {{ formatMoney(supplier.remaining_debt) }}
            </p>
          </li>
          <li v-if="suppliers.length === 0" class="text-body-sm text-steel">Tedarikçi tanımlanmamış.</li>
        </ul>
      </div>

      <div>
        <p class="text-body-sm font-medium text-ink">Tedarikçi faturaları</p>
        <div class="mt-3 overflow-x-auto rounded-xl border border-hairline bg-canvas">
          <table class="w-full min-w-[720px] text-left">
            <thead>
              <tr class="border-b border-hairline-soft text-micro-uppercase text-stone">
                <th class="px-4 py-3">Tedarikçi</th>
                <th class="px-4 py-3">Fatura</th>
                <th class="px-4 py-3">Tarih</th>
                <th class="px-4 py-3 text-right">Toplam</th>
                <th class="px-4 py-3 text-right">Ödenen</th>
                <th class="px-4 py-3 text-right">Kalan</th>
                <th class="px-4 py-3">Durum</th>
                <th class="px-4 py-3" />
              </tr>
            </thead>
            <tbody>
              <tr v-for="invoice in supplierInvoices" :key="invoice.id" class="border-b border-hairline-soft last:border-0">
                <td class="px-4 py-3 text-body-sm text-ink">{{ invoice.supplier.name }}</td>
                <td class="px-4 py-3 text-body-sm text-steel">{{ invoice.invoice_no ?? '#' + invoice.id }}</td>
                <td class="px-4 py-3 text-body-sm text-steel">{{ invoice.invoice_date }}</td>
                <td class="px-4 py-3 text-right text-body-sm text-ink">{{ formatMoney(invoice.total_amount, false) }}</td>
                <td class="px-4 py-3 text-right text-body-sm text-steel">{{ formatMoney(invoice.paid_amount, false) }}</td>
                <td class="px-4 py-3 text-right text-body-sm font-medium text-coral-dark">{{ formatMoney(invoice.remaining_amount, false) }}</td>
                <td class="px-4 py-3">
                  <MBadge :variant="invoice.status.value === 'paid' ? 'success' : invoice.status.value === 'cancelled' ? 'neutral' : 'yellow'">
                    {{ invoice.status.label }}
                  </MBadge>
                </td>
                <td class="px-4 py-3 text-right">
                  <button
                    v-if="['open', 'partially_paid'].includes(invoice.status.value)"
                    type="button"
                    class="text-body-sm font-medium text-brand-blue"
                    @click="openPay(invoice)"
                  >
                    Ödeme yap
                  </button>
                </td>
              </tr>
              <tr v-if="supplierInvoices.length === 0">
                <td colspan="8" class="px-4 py-6 text-center text-body-sm text-steel">Gider/fatura kaydı yok.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- RAPORLAR -->
    <section v-if="tab === 'reports'" class="mt-6">
      <div class="flex flex-wrap items-end gap-3">
        <MDatePicker v-model="reportFilters.date_from" label="Başlangıç" />
        <MDatePicker v-model="reportFilters.date_to" label="Bitiş" />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Ödeyen şirket</span>
          <select v-model="reportFilters.paying_company_id" class="h-11 rounded-lg border border-hairline-strong bg-canvas px-3 text-body-sm">
            <option value="">Tümü</option>
            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.legal_name }}</option>
          </select>
        </label>
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Fatura şirketi</span>
          <select v-model="reportFilters.invoice_company_id" class="h-11 rounded-lg border border-hairline-strong bg-canvas px-3 text-body-sm">
            <option value="">Tümü</option>
            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.legal_name }}</option>
          </select>
        </label>
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Fatura durumu</span>
          <select v-model="reportFilters.invoice_status" class="h-11 rounded-lg border border-hairline-strong bg-canvas px-3 text-body-sm">
            <option value="">Tümü</option>
            <option value="issued">Kesilmiş</option>
            <option value="pending">Bekliyor</option>
            <option value="none">Kayıt yok</option>
          </select>
        </label>
        <MButton variant="primary" @click="loadReport">Filtrele</MButton>
      </div>

      <template v-if="report">
        <div class="mt-6 grid gap-3 sm:grid-cols-3">
          <div class="rounded-xxxl bg-surface p-4">
            <p class="text-micro-uppercase text-stone">Fatura Toplamı (Gider)</p>
            <p class="mt-1 text-heading-4 text-ink">{{ formatMoney(report.totals.invoice_total) }}</p>
          </div>
          <div class="rounded-xxxl bg-surface p-4">
            <p class="text-micro-uppercase text-stone">Ödenen</p>
            <p class="mt-1 text-heading-4 text-ink">{{ formatMoney(report.totals.paid_total) }}</p>
          </div>
          <div class="rounded-xxxl bg-surface p-4">
            <p class="text-micro-uppercase text-stone">Kalan Borç</p>
            <p class="mt-1 text-heading-4 text-coral-dark">{{ formatMoney(report.totals.remaining_total) }}</p>
          </div>
        </div>

        <div class="mt-6 grid gap-6 md:grid-cols-2">
          <div class="rounded-xxxl border border-hairline-soft p-4">
            <p class="text-body-sm font-medium text-ink">Fatura şirketine göre (tahakkuk)</p>
            <ul class="mt-2 space-y-1">
              <li v-for="row in report.by_invoice_company" :key="String(row.company_id)" class="flex justify-between text-body-sm">
                <span class="text-steel">{{ row.company_name }}</span>
                <span class="text-ink">{{ formatMoney(row.invoice_total) }}</span>
              </li>
              <li v-if="report.by_invoice_company.length === 0" class="text-body-sm text-steel">Kayıt yok.</li>
            </ul>
          </div>

          <div class="rounded-xxxl border border-hairline-soft p-4">
            <p class="text-body-sm font-medium text-ink">Ödemeyi yapan şirkete göre</p>
            <ul class="mt-2 space-y-1">
              <li v-for="row in report.by_paying_company" :key="String(row.company_id)" class="flex justify-between text-body-sm">
                <span class="text-steel">{{ row.company_name }}</span>
                <span class="text-ink">{{ formatMoney(row.paid_total) }}</span>
              </li>
              <li v-if="report.by_paying_company.length === 0" class="text-body-sm text-steel">Kayıt yok.</li>
            </ul>
          </div>

          <div class="rounded-xxxl border border-hairline-soft p-4">
            <p class="text-body-sm font-medium text-ink">Tedarikçiye göre</p>
            <ul class="mt-2 space-y-1">
              <li v-for="row in report.by_supplier" :key="row.supplier_id" class="flex justify-between text-body-sm">
                <span class="text-steel">{{ row.supplier_name }}</span>
                <span class="text-ink">{{ formatMoney(row.invoice_total) }} / {{ formatMoney(row.remaining) }}</span>
              </li>
              <li v-if="report.by_supplier.length === 0" class="text-body-sm text-steel">Kayıt yok.</li>
            </ul>
          </div>

          <div class="rounded-xxxl border border-hairline-soft p-4">
            <p class="text-body-sm font-medium text-ink">Fatura durumu</p>
            <ul class="mt-2 space-y-1 text-body-sm">
              <li class="flex justify-between"><span class="text-steel">Kesilmiş</span><span class="text-ink">{{ report.invoice_status_counts.issued }}</span></li>
              <li class="flex justify-between"><span class="text-steel">Bekleyen</span><span class="text-ink">{{ report.invoice_status_counts.pending }}</span></li>
              <li class="flex justify-between"><span class="text-steel">Kayıt yok</span><span class="text-ink">{{ report.invoice_status_counts.none }}</span></li>
            </ul>
          </div>
        </div>

        <div class="mt-6 rounded-xxxl border border-hairline-soft p-4">
          <p class="text-body-sm font-medium text-ink">Ödeyen şirket ≠ fatura şirketi olan işlemler</p>
          <ul class="mt-2 space-y-1">
            <li v-for="row in report.payer_differs_from_invoice_company" :key="row.payment_id" class="flex flex-wrap justify-between gap-2 text-body-sm">
              <span class="text-steel">{{ row.payment_no }} · {{ row.supplier }}</span>
              <span class="text-ink">{{ row.paying_company }} → {{ row.invoice_company }} · {{ formatMoney(row.amount) }}</span>
            </li>
            <li v-if="report.payer_differs_from_invoice_company.length === 0" class="text-body-sm text-steel">Kayıt yok.</li>
          </ul>
        </div>
      </template>
    </section>

    <!-- GÜN SONU -->
    <section v-if="tab === 'closing'" class="mt-6 space-y-8">
      <div class="rounded-xxxl border border-hairline-soft p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <p class="text-body-sm font-medium text-ink">Gün sonu kapanışı</p>
          <div class="w-40"><MDatePicker v-model="summaryDate" size="sm" /></div>
        </div>

        <div v-if="summary" class="mt-4 grid gap-3 sm:grid-cols-3">
          <div class="rounded-lg bg-surface p-3">
            <p class="text-micro-uppercase text-stone">Beklenen Nakit</p>
            <p class="mt-1 text-heading-5 text-ink">{{ formatMoney(summary.expected_cash) }}</p>
          </div>
          <div class="rounded-lg bg-surface p-3">
            <p class="text-micro-uppercase text-stone">Nakit Giriş / Çıkış</p>
            <p class="mt-1 text-body-sm text-ink">+{{ summary.cash_in }} / −{{ summary.cash_out }}</p>
          </div>
          <div class="rounded-lg bg-surface p-3">
            <p class="text-micro-uppercase text-stone">POS / Havale</p>
            <p class="mt-1 text-body-sm text-ink">
              {{ formatMoney(summary.methods.find((m) => m.code === 'pos')?.net ?? '0') }} /
              {{ formatMoney(summary.methods.find((m) => m.code === 'transfer')?.net ?? '0') }}
            </p>
          </div>
        </div>

        <div v-if="!summary?.closing" class="mt-4 flex flex-wrap items-end gap-3">
          <MInput v-model="countedCash" label="Sayılan nakit (₺)" type="number" />
          <MInput v-model="closingNotes" label="Açıklama" />
          <MButton variant="primary" @click="closeDay">Kapanışı tamamla</MButton>
        </div>
        <p v-else class="mt-4 rounded-xl bg-surface-yellow p-3 text-body-sm text-yellow-dark">
          Bu gün için kapanış yapıldı ({{ summary.closing.status }}). Kilitli günden sonra düzeltmeler "Düzeltme" ile yeni kayıt olarak eklenir.
        </p>
      </div>

      <div>
        <p class="text-body-sm font-medium text-ink">Kapanış geçmişi</p>
        <ul class="mt-3 space-y-2">
          <li v-for="closing in closings" :key="closing.id" class="rounded-xl border border-hairline-soft bg-canvas p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <p class="text-body-sm font-medium text-ink">{{ closing.closing_date }} · Sayılan {{ formatMoney(closing.counted_cash) }} (Beklenen {{ formatMoney(closing.expected_cash) }})</p>
              <div class="flex items-center gap-2">
                <MBadge :variant="closing.status === 'approved' ? 'success' : closing.status === 'rejected' ? 'coral' : 'yellow'">{{ closing.status }}</MBadge>
                <button
                  v-if="closing.status === 'closed' && auth.hasPermission('finance.cash.approve')"
                  type="button"
                  class="text-caption font-medium text-brand-blue"
                  @click="approveClosing(closing, 'approved')"
                >
                  Onayla
                </button>
                <button
                  v-if="closing.status === 'closed' && auth.hasPermission('finance.cash.approve')"
                  type="button"
                  class="text-caption font-medium text-coral-dark"
                  @click="approveClosing(closing, 'rejected')"
                >
                  Reddet
                </button>
                <button
                  v-if="auth.hasPermission('finance.cash.approve')"
                  type="button"
                  class="text-caption font-medium text-steel"
                  @click="openCorrection(closing)"
                >
                  Düzeltme
                </button>
              </div>
            </div>
            <p class="mt-1 text-caption text-steel">
              Fark: {{ formatMoney(closing.cash_difference) }} · POS {{ formatMoney(closing.pos_total) }} · Havale {{ formatMoney(closing.transfer_total) }} ·
              Kapatan: {{ closing.closed_by ?? '—' }}<template v-if="closing.approved_by"> · Onaylayan: {{ closing.approved_by }}</template>
            </p>
          </li>
          <li v-if="closings.length === 0" class="text-body-sm text-steel">Kapanış kaydı yok.</li>
        </ul>
      </div>
    </section>

    <!-- TAHSİLAT MODAL -->
    <MModal :open="collectOpen" title="Tahsilat" @close="collectOpen = false">
      <form id="collect-form" class="space-y-4" novalidate @submit.prevent="submitCollect">
        <div class="relative">
          <MInput v-model="collectForm.patientQuery" label="Hasta" placeholder="Ad, hasta no veya telefon ara…" required />
          <ul v-if="collectPatients.length" class="absolute z-10 mt-1 max-h-40 w-full overflow-y-auto rounded-lg border border-hairline bg-canvas shadow-modal">
            <li v-for="patient in collectPatients" :key="patient.id">
              <button type="button" class="block w-full px-3 py-2 text-left text-body-sm hover:bg-surface" @click="selectCollectPatient(patient)">
                {{ patient.full_name }} ({{ patient.patient_no ?? '—' }})
              </button>
            </li>
          </ul>
          <p class="mt-1 text-caption text-steel">
            {{ collectForm.patientLabel || 'Hasta seçilmedi' }}
            <template v-if="collectForm.balance !== ''"> · Açık bakiye: {{ formatMoney(collectForm.balance) }}</template>
            <template v-if="Number(collectForm.credit) > 0"> · Avans/alacak: {{ formatMoney(collectForm.credit) }}</template>
          </p>
        </div>

        <MInput v-model="collectForm.amount" label="Tutar (₺)" type="number" required :error="collectErrors.amount?.[0]" />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Ödeme yöntemi</span>
          <select v-model="collectForm.payment_method_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option v-for="method in paymentMethods" :key="method.id" :value="method.id">{{ method.name }}</option>
          </select>
        </label>
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Ödemeyi yapan / tahsil edilen şirket</span>
          <select v-model="collectForm.paying_company_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option value="">Seçin (opsiyonel)</option>
            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.legal_name }}</option>
          </select>
        </label>
        <label class="flex items-center gap-2 text-body-sm text-ink">
          <input v-model="collectForm.invoice_issued" type="checkbox" class="size-4 rounded accent-brand-blue" />
          Fatura kesildi
        </label>
        <div v-if="collectForm.invoice_issued" class="grid gap-3 sm:grid-cols-2">
          <MInput v-model="collectForm.invoice_no" label="Fatura No" placeholder="Opsiyonel" />
          <MDatePicker v-model="collectForm.invoice_date" label="Fatura Tarihi" />
        </div>
        <p v-if="collectErrors.paying_company_id" class="text-caption text-coral-dark">{{ collectErrors.paying_company_id[0] }}</p>
        <MInput v-model="collectForm.notes" label="Not" />
        <p class="text-caption text-stone">
          Tutar, en eski açık faturadan başlanarak otomatik dağıtılır. Açık fatura yoksa veya tutar açık bakiyeyi aşarsa
          kalan kısım avans (alacak) olarak kaydedilir; sonraki faturalarda otomatik mahsup edilir.
        </p>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="collectOpen = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="collect-form" :loading="collecting">Tahsil et</MButton>
        </div>
      </template>
    </MModal>

    <!-- GİDER MODAL -->
    <MModal :open="expenseOpen" title="Yeni Gider" @close="expenseOpen = false">
      <form id="expense-form" class="space-y-4" novalidate @submit.prevent="submitExpense">
        <MInput v-model="expenseForm.description" label="Gider açıklaması" required :error="expenseErrors.description?.[0]" />
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Gider kategorisi</span>
            <select v-model="expenseForm.expense_category_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option value="">Seçin</option>
              <option v-for="category in expenseCategories" :key="category.id" :value="category.id">{{ category.name }}</option>
            </select>
          </label>
          <MInput v-model="expenseForm.amount" label="Tutar (₺)" type="number" required :error="expenseErrors.amount?.[0]" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <MDatePicker v-model="expenseForm.paid_at" label="Tarih" required />
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Ödeme yöntemi</span>
            <select v-model="expenseForm.payment_method_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option v-for="method in paymentMethods" :key="method.id" :value="method.id">{{ method.name }}</option>
            </select>
          </label>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Ödemeyi yapan şirket</span>
            <select v-model="expenseForm.paying_company_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option value="">Seçin</option>
              <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.legal_name }}</option>
            </select>
          </label>
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Ödeme yapılan tedarikçi</span>
            <select v-model="expenseForm.supplier_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option value="">Seçin</option>
              <option v-for="supplier in suppliers" :key="supplier.id" :value="supplier.id">{{ supplier.name }}</option>
            </select>
            <span v-if="expenseErrors.supplier_id" class="mt-1 block text-caption text-coral-dark">{{ expenseErrors.supplier_id[0] }}</span>
          </label>
        </div>
        <label class="flex items-center gap-2 text-body-sm text-ink">
          <input v-model="expenseForm.invoice_issued" type="checkbox" class="size-4 rounded accent-brand-blue" />
          Fatura kesildi
        </label>
        <div class="grid gap-4 sm:grid-cols-2">
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Fatura hangi şirket adına?</span>
            <select v-model="expenseForm.invoice_company_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option value="">Seçin</option>
              <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.legal_name }}</option>
            </select>
          </label>
          <MInput v-model="expenseForm.invoice_no" label="Fatura numarası" :error="expenseErrors.invoice_no?.[0]" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <MDatePicker v-model="expenseForm.invoice_date" label="Fatura tarihi" />
          <MDatePicker v-model="expenseForm.due_date" label="Vade tarihi" />
        </div>
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Fatura dosyası (PDF/resim)</span>
          <input type="file" accept=".pdf,.jpg,.jpeg,.png" class="text-body-sm" @change="onExpenseFile" />
        </label>
        <MInput v-model="expenseForm.notes" label="Not" />
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="expenseOpen = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="expense-form" :loading="savingExpense">Kaydet</MButton>
        </div>
      </template>
    </MModal>

    <!-- TEDARİKÇİ MODAL -->
    <MModal :open="supplierModal" title="Yeni Tedarikçi" @close="supplierModal = false">
      <form id="supplier-form" class="space-y-4" novalidate @submit.prevent="saveSupplier">
        <MInput v-model="supplierForm.name" label="Firma adı" required />
        <MInput v-model="supplierForm.phone" label="Telefon" />
        <MInput v-model="supplierForm.email" label="E-posta" type="email" />
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="supplierModal = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="supplier-form">Kaydet</MButton>
        </div>
      </template>
    </MModal>

    <!-- ÖDEME MODAL -->
    <MModal :open="payModal" :title="payingInvoice ? `Ödeme · ${payingInvoice.supplier.name}` : 'Ödeme'" @close="payModal = false">
      <form id="pay-form" class="space-y-4" novalidate @submit.prevent="submitPay">
        <p v-if="payingInvoice" class="text-body-sm text-steel">
          Fatura {{ payingInvoice.invoice_no ?? '#' + payingInvoice.id }} · Kalan: <span class="font-medium text-ink">{{ formatMoney(payingInvoice.remaining_amount) }}</span>
        </p>
        <MInput v-model="payForm.amount" label="Tutar (₺)" type="number" required :error="payErrors.amount?.[0]" />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Ödeme yöntemi</span>
          <select v-model="payForm.payment_method_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option v-for="method in paymentMethods" :key="method.id" :value="method.id">{{ method.name }}</option>
          </select>
        </label>
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Ödemeyi yapan şirket</span>
          <select v-model="payForm.paying_company_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option value="">Seçin</option>
            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.legal_name }}</option>
          </select>
        </label>
        <MInput v-model="payForm.notes" label="Not" />
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="payModal = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="pay-form">Öde</MButton>
        </div>
      </template>
    </MModal>

    <!-- TRANSFER MODAL -->
    <MModal :open="transferOpen" title="Şirketler Arası Transfer" @close="transferOpen = false">
      <form id="transfer-form" class="space-y-4" novalidate @submit.prevent="submitTransfer">
        <p class="rounded-xl bg-surface-yellow p-3 text-caption text-yellow-dark">
          Transfer GİDER DEĞİLDİR; gider raporlarına yansımaz ve nakit bakiyesini değiştirmez.
        </p>
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Gönderen şirket</span>
          <select v-model="transferForm.from_company_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option value="">Seçin</option>
            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.legal_name }}</option>
          </select>
        </label>
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Alan şirket</span>
          <select v-model="transferForm.to_company_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option value="">Seçin</option>
            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.legal_name }}</option>
          </select>
        </label>
        <MInput v-model="transferForm.amount" label="Tutar (₺)" type="number" required />
        <MInput v-model="transferForm.notes" label="Not" />
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="transferOpen = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="transfer-form">Transferi kaydet</MButton>
        </div>
      </template>
    </MModal>

    <!-- DÜZELTME MODAL -->
    <MModal :open="correctionOpen" title="Kapanış Düzeltmesi" @close="correctionOpen = false">
      <form id="correction-form" class="space-y-4" novalidate @submit.prevent="submitCorrection">
        <p class="text-caption text-steel">
          Eski kapanış kaydı DEĞİŞTİRİLMEZ; yeni düzeltme hareketi oluşturulur ve audit log'a yazılır.
          <template v-if="correctionTarget">Kapanış: {{ correctionTarget.closing_date }}</template>
        </p>
        <MInput v-model="correctionForm.amount" label="Tutar (₺)" type="number" required />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Yön</span>
          <select v-model="correctionForm.direction" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option value="in">Kasa girişi (+)</option>
            <option value="out">Kasa çıkışı (−)</option>
          </select>
        </label>
        <MInput v-model="correctionForm.description" label="Açıklama" required />
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="correctionOpen = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="correction-form">Düzeltmeyi kaydet</MButton>
        </div>
      </template>
    </MModal>

    <!-- HAREKET DETAY MODAL -->
    <MModal :open="movementDetailOpen" title="Kasa Hareketi" @close="movementDetailOpen = false">
      <div v-if="selectedMovement" class="space-y-2 text-body-sm">
        <p><span class="text-steel">Tarih:</span> {{ formatDateTime(selectedMovement.occurred_at) }}</p>
        <p><span class="text-steel">Tür:</span> {{ selectedMovement.transaction_type_label }}</p>
        <p>
          <span class="text-steel">Tutar:</span>
          <span :class="selectedMovement.direction === 'in' ? 'text-success-accent' : 'text-coral-dark'">
            {{ formatSignedMoney(selectedMovement.amount, selectedMovement.direction) }}
          </span>
        </p>
        <p><span class="text-steel">Ödeme:</span> {{ selectedMovement.payment_method ?? '—' }}</p>
        <p><span class="text-steel">Açıklama:</span> {{ selectedMovement.description }}</p>
        <p><span class="text-steel">İşlemi yapan:</span> {{ selectedMovement.actor.name ?? 'Sistem' }}</p>
        <p v-if="selectedMovement.company"><span class="text-steel">Şirket:</span> {{ selectedMovement.company.name }}</p>
        <p v-if="selectedMovement.notes"><span class="text-steel">Notlar:</span> {{ selectedMovement.notes }}</p>
        <p v-if="selectedMovement.invoice_status"><span class="text-steel">Fatura:</span> {{ selectedMovement.invoice_status }}</p>
        <p v-if="selectedMovement.is_reversal" class="text-coral-dark">Bu kayıt bir ters kayıttır.</p>
      </div>
    </MModal>

    <!-- MANUEL KASA GİRİŞ/ÇIKIŞ MODAL (admin) -->
    <MModal :open="entryModalOpen" title="Kasa Giriş / Çıkış" @close="entryModalOpen = false">
      <form id="entry-form" class="space-y-4" novalidate @submit.prevent="submitEntry">
        <p class="text-caption text-steel">Manuel kasa giriş veya çıkış kaydı oluşturur; kayıt kasa hareketlerinde görünür.</p>
        <div>
          <span class="mb-1.5 block text-body-sm font-medium text-ink">İşlem türü</span>
          <div class="flex gap-2">
            <button type="button" class="rounded-full px-4 py-2 text-body-sm font-medium" :class="entryForm.direction === 'in' ? 'bg-primary text-on-primary' : 'border border-hairline-strong text-steel'" @click="entryForm.direction = 'in'">Kasa Girişi</button>
            <button type="button" class="rounded-full px-4 py-2 text-body-sm font-medium" :class="entryForm.direction === 'out' ? 'bg-primary text-on-primary' : 'border border-hairline-strong text-steel'" @click="entryForm.direction = 'out'">Kasa Çıkışı</button>
          </div>
        </div>
        <MInput v-model="entryForm.amount" label="Tutar (₺)" type="number" required :error="entryErrors.amount?.[0]" />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Ödeme yöntemi <span class="text-coral-dark">*</span></span>
          <select v-model="entryForm.payment_method_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option value="">Seçin</option>
            <option v-for="method in paymentMethods" :key="method.id" :value="method.id">{{ method.name }}</option>
          </select>
          <span v-if="entryErrors.payment_method_id?.[0]" class="mt-1 block text-caption text-coral-dark">{{ entryErrors.payment_method_id[0] }}</span>
        </label>
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Şirket <span class="text-coral-dark">*</span></span>
          <select v-model="entryForm.company_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option value="">Şirket seçin</option>
            <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.legal_name }}</option>
          </select>
          <span v-if="entryErrors.company_id?.[0]" class="mt-1 block text-caption text-coral-dark">{{ entryErrors.company_id[0] }}</span>
        </label>
        <MInput v-model="entryForm.description" label="Açıklama" required placeholder="Örn. kasadan nakit ödeme" :error="entryErrors.description?.[0]" />
        <MInput v-model="entryForm.notes" label="Not (opsiyonel)" :error="entryErrors.notes?.[0]" />
        <p v-if="entryError" class="rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ entryError }}</p>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="entryModalOpen = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="entry-form" :loading="entrySaving">Kaydı oluştur</MButton>
        </div>
      </template>
    </MModal>

    <ImportContactsModal :open="supplierImportOpen" target="suppliers" @close="supplierImportOpen = false" @imported="loadSuppliers" />
    </template>

    <!-- Personel görünümü: yalnızca kasa giriş/çıkış kaydı; kasa bilgileri gösterilmez -->
    <template v-else-if="canCreateEntry">
      <div class="max-w-[32rem]">
        <h1 class="text-heading-2 text-ink">Kasa Giriş / Çıkış</h1>
        <p class="mt-1 text-body-sm text-steel">
          Kasa giriş ve çıkış kayıtlarını buradan oluşturabilirsiniz. Kasa hareketleri, bakiyeler ve raporlar yalnızca yöneticiler tarafından görüntülenir.
        </p>
        <p v-if="entryNotice" class="mt-4 rounded-xl bg-surface-yellow p-3 text-body-sm text-yellow-dark">{{ entryNotice }}</p>
        <form class="mt-5 space-y-4 rounded-xxxl border border-hairline-soft bg-canvas p-5" novalidate @submit.prevent="submitEntry">
          <div>
            <span class="mb-1.5 block text-body-sm font-medium text-ink">İşlem türü</span>
            <div class="flex gap-2">
              <button type="button" class="rounded-full px-4 py-2 text-body-sm font-medium" :class="entryForm.direction === 'in' ? 'bg-primary text-on-primary' : 'border border-hairline-strong text-steel'" @click="entryForm.direction = 'in'">Kasa Girişi</button>
              <button type="button" class="rounded-full px-4 py-2 text-body-sm font-medium" :class="entryForm.direction === 'out' ? 'bg-primary text-on-primary' : 'border border-hairline-strong text-steel'" @click="entryForm.direction = 'out'">Kasa Çıkışı</button>
            </div>
          </div>
          <MInput v-model="entryForm.amount" label="Tutar (₺)" type="number" required :error="entryErrors.amount?.[0]" />
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Ödeme yöntemi <span class="text-coral-dark">*</span></span>
            <select v-model="entryForm.payment_method_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option value="">Seçin</option>
              <option v-for="method in paymentMethods" :key="method.id" :value="method.id">{{ method.name }}</option>
            </select>
            <span v-if="entryErrors.payment_method_id?.[0]" class="mt-1 block text-caption text-coral-dark">{{ entryErrors.payment_method_id[0] }}</span>
          </label>
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Şirket <span class="text-coral-dark">*</span></span>
            <select v-model="entryForm.company_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option value="">Şirket seçin</option>
              <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.legal_name }}</option>
            </select>
            <span v-if="entryErrors.company_id?.[0]" class="mt-1 block text-caption text-coral-dark">{{ entryErrors.company_id[0] }}</span>
          </label>
          <MInput v-model="entryForm.description" label="Açıklama" required placeholder="Örn. kasadan nakit ödeme" :error="entryErrors.description?.[0]" />
          <MInput v-model="entryForm.notes" label="Not (opsiyonel)" :error="entryErrors.notes?.[0]" />
          <p v-if="entryError" class="rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ entryError }}</p>
          <MButton variant="primary" type="submit" :loading="entrySaving" class="w-full">Kaydı oluştur</MButton>
        </form>
      </div>
    </template>

    <template v-else>
      <template v-if="!auth.user">
        <p class="text-body-sm text-steel">Yetkiler yükleniyor…</p>
      </template>
      <template v-else>
        <h1 class="text-heading-2 text-ink">Kasa</h1>
        <p class="mt-2 text-body-sm text-steel">Bu ekranı görüntüleme yetkiniz yok.</p>
      </template>
    </template>
  </div>
</template>
