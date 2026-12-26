<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MInput from '../components/ui/MInput.vue'
import MModal from '../components/ui/MModal.vue'
import { ApiError, api } from '../services/api'
import { useAuthStore } from '../stores/auth'
import { useDialog } from '../composables/useDialog'

const auth = useAuthStore()
const dialog = useDialog()

type Tab = 'orders' | 'collection' | 'printers'
const tab = ref<Tab>('orders')
const error = ref<string | null>(null)

/* ---------------- Tipler ---------------- */
interface PatientOption {
  id: number
  full_name: string
  patient_no: string | null
  phone_primary: string | null
}

interface TestOption {
  id: number
  code: string
  name: string
  is_active: boolean
  is_approved: boolean
}

interface PanelOption {
  id: number
  code: string
  name: string
  is_approved: boolean
  tests: { id: number; name: string }[]
}

interface OrderSummary {
  id: number
  order_no: string | null
  patient: { id: number; full_name: string | null; patient_no: string | null }
  status: { value: string; label: string }
  ordered_at: string
  test_count: number
  specimen_count: number
}

interface OrderItem {
  id: number
  test_id: number
  code: string
  name: string
  status: string
}

interface SpecimenPayload {
  id: number
  specimen_no: string | null
  status: { value: string; label: string }
  specimen_type: { id: number; code: string; name: string }
  barcode: { value: string; symbology: string; issued_at: string } | null
  collected_at: string | null
  collected_by: string | null
  tests: { id: number; code: string; name: string }[]
  notes: string | null
  latest_print_job?: { id: number; status: string; attempts_count: number; last_error: string | null; printed_at: string | null } | null
  patient?: { id: number; full_name: string | null; patient_no: string | null; phone_primary: string | null }
  order_no?: string | null
}

interface PrinterDevice {
  id: number
  name: string
  code: string
  driver: string
  queue_name: string | null
  is_online: boolean
  last_seen_at: string | null
  is_active: boolean
  dpi: number
  label_width_mm: number
  label_length_mm: number
}

interface PrintJob {
  id: number
  print_type: string
  status: string
  barcode_value: string | null
  specimen_no: string | null
  printer: string | null
  attempts_count: number
  last_error: string | null
  created_at: string
  printed_at: string | null
  attempts: { status: string; error: string | null; created_at: string }[]
}

interface SuggestionGroup {
  specimen_type_id: number
  specimen_type_name: string
  lab_order_item_ids: number[]
  test_names: string[]
}

interface OrderDetail {
  id: number
  order_no: string | null
  patient: PatientOption
  status: { value: string; label: string }
  ordered_at: string
  notes: string | null
  items: OrderItem[]
  specimens: SpecimenPayload[]
  specimen_suggestion: { groups: SuggestionGroup[]; unassigned: { lab_order_item_id: number; test_name: string }[] }
}

/* ---------------- Talepler ---------------- */
const orders = ref<OrderSummary[]>([])
const orderSearch = ref('')
const orderStatusFilter = ref('')
const ordersLoading = ref(true)

const createOpen = ref(false)
const creating = ref(false)
const createErrors = ref<Record<string, string[]>>({})
const tests = ref<TestOption[]>([])
const panels = ref<PanelOption[]>([])
const createForm = reactive({
  patientQuery: '',
  patientId: null as number | null,
  patientLabel: '',
  testIds: [] as number[],
  panelIds: [] as number[],
  notes: '',
})
const patientResults = ref<PatientOption[]>([])
let patientTimer: ReturnType<typeof setTimeout> | undefined

const detail = ref<OrderDetail | null>(null)
const detailOpen = ref(false)
const planningSpecimenType = ref<number | ''>('')
const cancellingOrder = ref(false)
const cancelOrderReason = ref('')

async function loadOrders(): Promise<void> {
  ordersLoading.value = true
  error.value = null

  try {
    const params = new URLSearchParams()
    if (orderSearch.value) params.set('q', orderSearch.value)
    if (orderStatusFilter.value) params.set('status', orderStatusFilter.value)

    const response = await api.get<{ data: OrderSummary[] }>(`/laboratory/orders?${params.toString()}`)
    orders.value = response.data
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Talepler yüklenemedi.'
  } finally {
    ordersLoading.value = false
  }
}

function searchPatients(query: string): void {
  clearTimeout(patientTimer)
  patientTimer = setTimeout(async () => {
    try {
      const response = await api.get<{ data: PatientOption[] }>(`/patients?q=${encodeURIComponent(query)}`)
      patientResults.value = response.data
    } catch {
      patientResults.value = []
    }
  }, 250)
}

watch(() => createForm.patientQuery, (query) => {
  if (query === createForm.patientLabel) return
  searchPatients(query)
})

function selectPatient(patient: PatientOption): void {
  createForm.patientId = patient.id
  createForm.patientLabel = `${patient.full_name} (${patient.patient_no ?? '—'})`
  createForm.patientQuery = createForm.patientLabel
  patientResults.value = []
}

function toggleId(list: number[], id: number): void {
  const index = list.indexOf(id)
  if (index >= 0) list.splice(index, 1)
  else list.push(id)
}

async function openCreate(): Promise<void> {
  Object.assign(createForm, { patientQuery: '', patientId: null, patientLabel: '', testIds: [], panelIds: [], notes: '' })
  createErrors.value = {}
  createOpen.value = true

  const [testResponse, panelResponse] = await Promise.all([
    api.get<{ data: TestOption[] }>('/laboratory/tests?approved=1').catch(() => ({ data: [] as TestOption[] })),
    api.get<{ data: PanelOption[] }>('/laboratory/test-panels?approved=1').catch(() => ({ data: [] as PanelOption[] })),
  ])

  tests.value = testResponse.data.filter((test) => test.is_active)
  panels.value = panelResponse.data
}

async function createOrder(): Promise<void> {
  if (!createForm.patientId) {
    createErrors.value = { patient_id: ['Hasta seçmelisiniz.'] }
    return
  }

  if (createForm.testIds.length === 0 && createForm.panelIds.length === 0) {
    createErrors.value = { test_ids: ['En az bir tahlil veya panel seçin.'] }
    return
  }

  creating.value = true
  createErrors.value = {}

  try {
    const response = await api.post<{ data: OrderDetail }>('/laboratory/orders', {
      patient_id: createForm.patientId,
      test_ids: createForm.testIds,
      panel_ids: createForm.panelIds,
      notes: createForm.notes || null,
    })

    createOpen.value = false
    await loadOrders()
    await openDetail(response.data.id)
  } catch (err) {
    if (err instanceof ApiError) {
      createErrors.value = err.errors
      if (Object.keys(err.errors).length === 0) error.value = err.message
    }
  } finally {
    creating.value = false
  }
}

async function openDetail(orderId: number): Promise<void> {
  error.value = null

  try {
    const response = await api.get<{ data: OrderDetail }>(`/laboratory/orders/${orderId}`)
    detail.value = response.data
    planningSpecimenType.value = ''
    cancellingOrder.value = false
    cancelOrderReason.value = ''
    detailOpen.value = true
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Talep yüklenemedi.'
  }
}

async function reloadDetail(): Promise<void> {
  if (detail.value) await openDetail(detail.value.id)
  await loadOrders()
}

async function createSpecimen(group: SuggestionGroup): Promise<void> {
  if (!detail.value) return

  try {
    await api.post(
      `/laboratory/orders/${detail.value.id}/specimens`,
      { specimen_type_id: group.specimen_type_id, lab_order_item_ids: group.lab_order_item_ids },
      { headers: { 'Idempotency-Key': crypto.randomUUID() } },
    )
    await reloadDetail()
  } catch (err) {
    if (err instanceof ApiError) {
      error.value = Object.values(err.errors)[0]?.[0] ?? err.message
    }
  }
}

async function cancelOrder(): Promise<void> {
  if (!detail.value) return

  try {
    await api.post(`/laboratory/orders/${detail.value.id}/cancel`, { reason: cancelOrderReason.value || null })
    await reloadDetail()
  } catch (err) {
    if (err instanceof ApiError) {
      error.value = Object.values(err.errors)[0]?.[0] ?? err.message
    }
  }
}

/* ---------------- Kan Alma ---------------- */
const specimens = ref<SpecimenPayload[]>([])
const specimenStatuses = ref<{ value: string; label: string }[]>([])
const specimenFilter = ref('')
const specimensLoading = ref(true)

const canCollect = computed(() => auth.hasPermission('specimens.collect'))
const canReprint = computed(() => auth.hasPermission('specimens.reprint'))
const canPrint = computed(() => auth.hasPermission('specimens.print'))
const canManageStatus = computed(() => auth.hasPermission('specimens.status.manage'))
const canCreateOrders = computed(() => auth.hasPermission('lab_orders.create'))
const canManageOrders = computed(() => auth.hasPermission('lab_orders.manage'))
const canManagePrinters = computed(() => auth.hasPermission('printing.devices.manage'))
const canViewPrinting = computed(() => auth.hasPermission('printing.jobs.view'))

async function loadSpecimens(): Promise<void> {
  specimensLoading.value = true

  try {
    const params = new URLSearchParams()
    if (specimenFilter.value) params.set('status', specimenFilter.value)

    const response = await api.get<{ data: SpecimenPayload[]; statuses: { value: string; label: string }[] }>(
      `/specimens?${params.toString()}`,
    )
    specimens.value = response.data
    specimenStatuses.value = response.statuses
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Numuneler yüklenemedi.'
  } finally {
    specimensLoading.value = false
  }
}

async function collect(specimen: SpecimenPayload): Promise<void> {
  try {
    await api.post(`/specimens/${specimen.id}/collect`)
    await Promise.all([loadSpecimens(), loadOrders()])
  } catch (err) {
    if (err instanceof ApiError) error.value = Object.values(err.errors)[0]?.[0] ?? err.message
  }
}

async function handover(specimen: SpecimenPayload): Promise<void> {
  try {
    await api.post(`/specimens/${specimen.id}/handover`)
    await Promise.all([loadSpecimens(), loadOrders()])
  } catch (err) {
    if (err instanceof ApiError) error.value = Object.values(err.errors)[0]?.[0] ?? err.message
  }
}

async function reprint(specimen: SpecimenPayload): Promise<void> {
  try {
    const response = await api.post<{ data: { barcode_value: string; note: string; print_job_id: number | null } }>(`/specimens/${specimen.id}/reprint`)
    await dialog.alert(`Aynı barkod yeniden basım için hazır: ${response.data.barcode_value}\n\n${response.data.note}`)
    await Promise.all([loadSpecimens(), loadPrintJobs()])
  } catch (err) {
    if (err instanceof ApiError) error.value = err.message
  }
}

async function printLabel(specimen: SpecimenPayload): Promise<void> {
  try {
    await api.post(`/specimens/${specimen.id}/print`)
    await Promise.all([loadSpecimens(), loadPrintJobs()])
  } catch (err) {
    if (err instanceof ApiError) {
      error.value = Object.values(err.errors)[0]?.[0] ?? err.message
    }
  }
}

/* ---------------- Yazıcılar ---------------- */
const printerDevices = ref<PrinterDevice[]>([])
const printJobs = ref<PrintJob[]>([])
const printersLoading = ref(false)
const newDeviceToken = ref<string | null>(null)
const deviceForm = reactive({ name: '', code: '', queue_name: '' })

async function loadPrinters(): Promise<void> {
  printersLoading.value = true

  try {
    const [deviceResponse, jobResponse] = await Promise.all([
      api.get<{ data: PrinterDevice[] }>('/printer-devices'),
      api.get<{ data: PrintJob[] }>('/print-jobs'),
    ])
    printerDevices.value = deviceResponse.data
    printJobs.value = jobResponse.data
  } catch (err) {
    if (err instanceof ApiError) error.value = err.message
  } finally {
    printersLoading.value = false
  }
}

async function loadPrintJobs(): Promise<void> {
  if (!canViewPrinting.value) return

  try {
    const response = await api.get<{ data: PrintJob[] }>('/print-jobs')
    printJobs.value = response.data
  } catch {
    // kuyruk yüklenemedi
  }
}

async function createDevice(): Promise<void> {
  newDeviceToken.value = null

  try {
    const response = await api.post<{ data: PrinterDevice & { agent_token: string } }>('/printer-devices', { ...deviceForm })
    newDeviceToken.value = response.data.agent_token
    Object.assign(deviceForm, { name: '', code: '', queue_name: '' })
    await loadPrinters()
  } catch (err) {
    if (err instanceof ApiError) error.value = Object.values(err.errors)[0]?.[0] ?? err.message
  }
}

async function toggleDeviceActive(device: PrinterDevice): Promise<void> {
  await api.patch(`/printer-devices/${device.id}`, { is_active: !device.is_active })
  await loadPrinters()
}

async function testPrint(device: PrinterDevice): Promise<void> {
  try {
    await api.post(`/printer-devices/${device.id}/test-print`)
    await loadPrintJobs()
    await dialog.alert('Test baskı işi kuyruğa eklendi. Agent bağlıysa etiket basılacak.')
  } catch (err) {
    if (err instanceof ApiError) error.value = err.message
  }
}

async function cancelSpecimen(specimen: SpecimenPayload): Promise<void> {
  const reason = await dialog.prompt('İptal gerekçesi (zorunlu):', 'Numuneyi iptal et', 'İptal gerekçesi')
  if (typeof reason !== 'string' || !reason.trim()) return

  try {
    await api.post(`/specimens/${specimen.id}/cancel`, { reason })
    await Promise.all([loadSpecimens(), loadOrders()])
  } catch (err) {
    if (err instanceof ApiError) error.value = Object.values(err.errors)[0]?.[0] ?? err.message
  }
}

/* ---------------- Yardımcılar ---------------- */
function formatDateTime(iso: string | null): string {
  return iso ? new Date(iso).toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' }) : '—'
}

const statusVariant = (status: string) => {
  if (status === 'handed_over') return 'success'
  if (status === 'cancelled') return 'neutral'
  if (status === 'collected') return 'purple'
  return 'yellow'
}

type PrintJobVariant = 'yellow' | 'purple' | 'success' | 'danger' | 'neutral'

const PRINT_JOB_STATUS: Record<string, { label: string; variant: PrintJobVariant }> = {
  queued: { label: 'Kuyrukta', variant: 'yellow' },
  claimed: { label: 'Baskıda', variant: 'purple' },
  printed: { label: 'Basıldı', variant: 'success' },
  failed: { label: 'Başarısız', variant: 'danger' },
  cancelled: { label: 'İptal edildi', variant: 'neutral' },
}

function printJobStatus(status: string): { label: string; variant: PrintJobVariant } {
  return PRINT_JOB_STATUS[status] ?? { label: status, variant: 'neutral' }
}

function printJobTextClass(status: string): string {
  if (status === 'printed') return 'text-success-accent'
  if (status === 'failed') return 'text-coral-dark'
  return 'text-steel'
}

watch([orderSearch, orderStatusFilter], loadOrders)
watch(specimenFilter, loadSpecimens)
watch(tab, (value) => {
  if (value === 'collection') loadSpecimens()
  else if (value === 'printers') loadPrinters()
  else loadOrders()
})

onMounted(() => {
  loadOrders()
  loadSpecimens()
})
</script>

<template>
  <div class="py-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-heading-2 text-ink">Laboratuvar</h1>
        <p class="mt-1 text-body-sm text-steel">Talepler, numune oluşturma, barkod ve kan alma.</p>
      </div>
      <MButton v-if="canCreateOrders && tab === 'orders'" variant="primary" @click="openCreate">+ Yeni Talep</MButton>
    </div>

    <div class="mt-6 flex flex-wrap gap-2">
      <button
        type="button"
        class="rounded-full px-3 py-1.5 text-body-sm font-medium"
        :class="tab === 'orders' ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
        @click="tab = 'orders'"
      >
        Talepler
      </button>
      <button
        type="button"
        class="rounded-full px-3 py-1.5 text-body-sm font-medium"
        :class="tab === 'collection' ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
        @click="tab = 'collection'"
      >
        Kan Alma
      </button>
      <button
        v-if="canViewPrinting"
        type="button"
        class="rounded-full px-3 py-1.5 text-body-sm font-medium"
        :class="tab === 'printers' ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
        @click="tab = 'printers'"
      >
        Yazıcılar
      </button>
    </div>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>

    <!-- TALEPLER -->
    <section v-if="tab === 'orders'" class="mt-6">
      <div class="flex flex-wrap gap-3">
        <input
          v-model="orderSearch"
          type="search"
          placeholder="Talep no veya hasta ara…"
          class="h-10 w-full max-w-[24rem] rounded-lg border border-hairline bg-surface px-3 text-body-sm text-ink placeholder:text-steel focus:border-2 focus:border-brand-blue focus:outline-none"
        />
        <select v-model="orderStatusFilter" class="h-10 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm">
          <option value="">Tüm durumlar</option>
          <option value="pending">Bekliyor</option>
          <option value="in_progress">İşlemde</option>
          <option value="completed">Tamamlandı</option>
          <option value="cancelled">İptal Edildi</option>
        </select>
      </div>

      <p v-if="ordersLoading" class="mt-6 text-body-sm text-stone">Yükleniyor…</p>

      <ul v-else class="mt-4 space-y-2">
        <li v-for="order in orders" :key="order.id">
          <button
            type="button"
            class="flex w-full items-center justify-between gap-4 rounded-xxxl border border-hairline-soft bg-canvas p-4 text-left hover:shadow-subtle"
            @click="openDetail(order.id)"
          >
            <div class="min-w-0">
              <p class="truncate text-body-md font-medium text-ink">
                {{ order.patient.full_name }} <span class="text-caption font-normal text-steel">{{ order.patient.patient_no }}</span>
              </p>
              <p class="mt-0.5 text-caption text-steel">
                {{ order.order_no }} · {{ formatDateTime(order.ordered_at) }} · {{ order.test_count }} tahlil · {{ order.specimen_count }} numune
              </p>
            </div>
            <MBadge :variant="order.status.value === 'completed' ? 'success' : order.status.value === 'cancelled' ? 'neutral' : 'yellow'">
              {{ order.status.label }}
            </MBadge>
          </button>
        </li>
        <li v-if="orders.length === 0" class="text-body-sm text-steel">Talep bulunamadı.</li>
      </ul>
    </section>

    <!-- KAN ALMA -->
    <section v-if="tab === 'collection'" class="mt-6">
      <div class="flex flex-wrap items-center gap-3">
        <select v-model="specimenFilter" class="h-10 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm">
          <option value="">Tüm numuneler</option>
          <option v-for="status in specimenStatuses" :key="status.value" :value="status.value">{{ status.label }}</option>
        </select>
        <p class="text-caption text-steel">Barkod numuneyi tanımlar. Yeniden baskı aynı barkodu kullanır; barkod burada görüntülenir.</p>
      </div>

      <p v-if="specimensLoading" class="mt-6 text-body-sm text-stone">Yükleniyor…</p>

      <ul v-else class="mt-4 grid gap-3 lg:grid-cols-2">
        <li v-for="specimen in specimens" :key="specimen.id" class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="truncate text-body-md font-medium text-ink">
                {{ specimen.patient?.full_name ?? '—' }}
                <span class="text-caption font-normal text-steel">{{ specimen.patient?.patient_no }}</span>
              </p>
              <p class="mt-0.5 text-caption text-steel">
                {{ specimen.specimen_no }} · {{ specimen.specimen_type.name }} · {{ specimen.order_no }}
              </p>
            </div>
            <MBadge :variant="statusVariant(specimen.status.value)">{{ specimen.status.label }}</MBadge>
          </div>

          <div class="mt-2 flex flex-wrap gap-1.5">
            <span v-for="test in specimen.tests" :key="test.id" class="rounded-full bg-surface px-2 py-0.5 text-caption text-ink">
              {{ test.name }}
            </span>
          </div>

          <!-- Etiket önizleme -->
          <div v-if="specimen.barcode" class="mt-3 rounded-lg border border-dashed border-hairline-strong p-3">
            <p class="text-micro-uppercase text-stone">Barkod (Code 128)</p>
            <p class="font-mono text-heading-5 tracking-wider text-ink">{{ specimen.barcode.value }}</p>
            <p class="mt-0.5 text-caption text-steel">
              {{ specimen.patient?.full_name }} · {{ specimen.specimen_no }} · {{ specimen.specimen_type.code }} ·
              {{ formatDateTime(specimen.barcode.issued_at) }}
            </p>
            <p class="mt-1 text-micro text-stone">25×50 mm etiket baskısı, yazıcı ajanı bağlandığında kullanılabilir.</p>
          </div>

          <p v-if="specimen.collected_at" class="mt-2 text-caption text-steel">
            Alındı: {{ formatDateTime(specimen.collected_at) }} · {{ specimen.collected_by ?? '—' }}
          </p>

          <p v-if="specimen.latest_print_job" class="mt-1 text-caption">
            <span class="text-stone">Etiket #{{ specimen.latest_print_job.id }}:</span>{{ ' ' }}
            <span :class="printJobTextClass(specimen.latest_print_job.status)">
              {{ printJobStatus(specimen.latest_print_job.status).label }}
            </span>
            <span v-if="specimen.latest_print_job.attempts_count > 1" class="text-stone">
              · {{ specimen.latest_print_job.attempts_count }}. deneme
            </span>
            <span v-if="specimen.latest_print_job.last_error" class="text-coral-dark"> · {{ specimen.latest_print_job.last_error }}</span>
          </p>

          <div class="mt-3 flex flex-wrap gap-3 border-t border-hairline-soft pt-3">
            <button
              v-if="canCollect && specimen.status.value === 'ready_for_collection'"
              type="button"
              class="text-body-sm font-medium text-brand-blue"
              @click="collect(specimen)"
            >
              Kan al / Toplandı
            </button>
            <button
              v-if="canPrint && specimen.status.value === 'collected'"
              type="button"
              class="text-body-sm font-medium text-brand-blue"
              @click="printLabel(specimen)"
            >
              Etiket bas
            </button>
            <button
              v-if="canManageStatus && (specimen.status.value === 'collected' || specimen.status.value === 'printed')"
              type="button"
              class="text-body-sm font-medium text-brand-blue"
              @click="handover(specimen)"
            >
              Laboratuvara teslim
            </button>
            <button
              v-if="canReprint && specimen.barcode"
              type="button"
              class="text-body-sm font-medium text-steel"
              @click="reprint(specimen)"
            >
              Yeniden bas
            </button>
            <button
              v-if="canManageStatus && !['handed_over', 'cancelled'].includes(specimen.status.value)"
              type="button"
              class="text-body-sm font-medium text-coral-dark"
              @click="cancelSpecimen(specimen)"
            >
              İptal et
            </button>
          </div>
        </li>
        <li v-if="specimens.length === 0" class="text-body-sm text-steel">Numune bulunamadı.</li>
      </ul>
    </section>

    <!-- YAZICILAR -->
    <section v-if="tab === 'printers'" class="mt-6 space-y-6">
      <div v-if="newDeviceToken" class="rounded-xxxl bg-surface-yellow p-4" role="alert">
        <p class="text-body-sm font-medium text-yellow-dark">Agent token'ı (yalnızca bir kez gösterilir)</p>
        <p class="mt-1 break-all font-mono text-body-sm text-ink">{{ newDeviceToken }}</p>
        <p class="mt-1 text-caption text-yellow-dark">printer-agent/config.json içine <code>deviceToken</code> olarak yazın. Bu değer tekrar görüntülenemez.</p>
      </div>

      <div v-if="canManagePrinters" class="rounded-xxxl border border-hairline p-4">
        <p class="text-body-sm font-medium text-ink">Yeni yazıcı cihazı</p>
        <form class="mt-3 grid gap-3 sm:grid-cols-3" novalidate @submit.prevent="createDevice">
          <input v-model="deviceForm.name" placeholder="Ad (Zebra TLP 2844) *" required class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <input v-model="deviceForm.code" placeholder="Kod (zebra-1) *" required class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <input v-model="deviceForm.queue_name" placeholder="Kuyruk adı (opsiyonel)" class="h-10 rounded-lg border border-hairline-strong px-3 text-body-sm" />
          <MButton variant="primary" type="submit" class="sm:col-span-3">Cihaz oluştur</MButton>
        </form>
      </div>

      <div>
        <p class="text-body-sm font-medium text-ink">Cihazlar</p>
        <p v-if="printersLoading" class="mt-2 text-body-sm text-stone">Yükleniyor…</p>
        <ul v-else class="mt-2 space-y-2">
          <li v-for="device in printerDevices" :key="device.id" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-hairline-soft bg-canvas p-3">
            <div>
              <p class="text-body-sm font-medium text-ink">{{ device.name }} <span class="text-caption font-normal text-steel">{{ device.code }}</span></p>
              <p class="text-caption text-steel">
                {{ device.driver }} · {{ device.dpi }} dpi · {{ device.label_width_mm }}×{{ device.label_length_mm }} mm ·
                {{ device.queue_name ?? 'kuyruk adı yok' }} ·
                son görülme: {{ formatDateTime(device.last_seen_at) }}
              </p>
            </div>
            <div class="flex items-center gap-2">
              <MBadge :variant="device.is_online ? 'success' : 'neutral'">{{ device.is_online ? 'Çevrimiçi' : 'Çevrimdışı' }}</MBadge>
              <MBadge :variant="device.is_active ? 'purple' : 'neutral'">{{ device.is_active ? 'Aktif' : 'Pasif' }}</MBadge>
              <button v-if="canManagePrinters" type="button" class="text-caption font-medium text-brand-blue" @click="testPrint(device)">Test baskı</button>
              <button v-if="canManagePrinters" type="button" class="text-caption text-steel" @click="toggleDeviceActive(device)">
                {{ device.is_active ? 'Pasife al' : 'Aktifleştir' }}
              </button>
            </div>
          </li>
          <li v-if="printerDevices.length === 0" class="text-body-sm text-steel">
            Yazıcı tanımlanmamış. Etiket basmak için önce yazıcı cihazı ekleyin.
          </li>
        </ul>
      </div>

      <div>
        <div class="flex items-center justify-between">
          <p class="text-body-sm font-medium text-ink">Baskı kuyruğu (son 100)</p>
          <button type="button" class="text-caption font-medium text-brand-blue" @click="loadPrinters">Yenile</button>
        </div>
        <ul class="mt-2 space-y-2">
          <li v-for="job in printJobs" :key="job.id" class="rounded-xl border border-hairline-soft bg-canvas p-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <p class="text-body-sm text-ink">
                #{{ job.id }} · {{ job.print_type === 'test' ? 'Test baskısı' : job.specimen_no ?? 'Numune' }}
                <span v-if="job.barcode_value" class="font-mono text-caption text-steel">{{ job.barcode_value }}</span>
              </p>
              <div class="flex items-center gap-2">
                <MBadge :variant="printJobStatus(job.status).variant">
                  {{ printJobStatus(job.status).label }}
                </MBadge>
                <span v-if="job.attempts_count > 1" class="text-caption text-steel">{{ job.attempts_count }}. deneme</span>
              </div>
            </div>
            <p class="text-caption text-steel">
              {{ job.printer ?? 'yazıcı yok' }} · oluşturuldu {{ formatDateTime(job.created_at) }}
              <template v-if="job.printed_at"> · basıldı {{ formatDateTime(job.printed_at) }}</template>
            </p>
            <p v-if="job.last_error" class="text-caption text-coral-dark">Son hata: {{ job.last_error }}</p>
          </li>
          <li v-if="printJobs.length === 0" class="text-body-sm text-steel">Baskı işi yok.</li>
        </ul>
      </div>
    </section>

    <!-- YENİ TALEP MODAL -->
    <MModal :open="createOpen" title="Yeni Laboratuvar Talebi" @close="createOpen = false">
      <form id="lab-order-form" class="space-y-4" novalidate @submit.prevent="createOrder">
        <div class="relative">
          <MInput v-model="createForm.patientQuery" label="Hasta" placeholder="Ad, hasta no veya telefon ara…" required />
          <ul v-if="patientResults.length" class="absolute z-10 mt-1 max-h-40 w-full overflow-y-auto rounded-lg border border-hairline bg-canvas shadow-modal">
            <li v-for="patient in patientResults" :key="patient.id">
              <button type="button" class="block w-full px-3 py-2 text-left text-body-sm hover:bg-surface" @click="selectPatient(patient)">
                {{ patient.full_name }} ({{ patient.patient_no ?? '—' }})
              </button>
            </li>
          </ul>
          <p v-if="createErrors.patient_id" class="mt-1 text-caption text-coral-dark">{{ createErrors.patient_id[0] }}</p>
          <p class="mt-1 text-caption text-steel">{{ createForm.patientLabel || 'Hasta seçilmedi' }}</p>
        </div>

        <fieldset>
          <legend class="mb-1.5 block text-body-sm font-medium text-ink">Tahliller (onaylı katalog)</legend>
          <div v-if="tests.length" class="flex max-h-44 flex-wrap gap-2 overflow-y-auto">
            <label v-for="test in tests" :key="test.id" class="flex items-center gap-1.5 rounded-full border border-hairline px-3 py-1.5 text-body-sm text-ink">
              <input type="checkbox" :checked="createForm.testIds.includes(test.id)" class="size-4 rounded accent-brand-blue" @change="toggleId(createForm.testIds, test.id)" />
              {{ test.name }}
            </label>
          </div>
          <p v-else class="text-body-sm text-steel">Onaylı tahlil yok. Katalog &gt; Tahliller'den ekleyip onaylayın.</p>
        </fieldset>

        <fieldset v-if="panels.length">
          <legend class="mb-1.5 block text-body-sm font-medium text-ink">Paneller</legend>
          <div class="flex flex-wrap gap-2">
            <label v-for="panel in panels" :key="panel.id" class="flex items-center gap-1.5 rounded-full border border-hairline px-3 py-1.5 text-body-sm text-ink">
              <input type="checkbox" :checked="createForm.panelIds.includes(panel.id)" class="size-4 rounded accent-brand-blue" @change="toggleId(createForm.panelIds, panel.id)" />
              {{ panel.name }}
            </label>
          </div>
        </fieldset>

        <MInput v-model="createForm.notes" label="Not" />

        <p v-if="createErrors.test_ids" class="text-caption text-coral-dark">{{ createErrors.test_ids[0] }}</p>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="createOpen = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="lab-order-form" :loading="creating">Talep oluştur</MButton>
        </div>
      </template>
    </MModal>

    <!-- TALEP DETAYI -->
    <MModal :open="detailOpen" :title="detail ? `Talep ${detail.order_no ?? ''}` : 'Talep'" @close="detailOpen = false">
      <div v-if="detail" class="space-y-5">
        <div class="flex flex-wrap items-center gap-2">
          <p class="text-body-md font-medium text-ink">{{ detail.patient.full_name }}</p>
          <MBadge :variant="detail.status.value === 'completed' ? 'success' : detail.status.value === 'cancelled' ? 'neutral' : 'yellow'">
            {{ detail.status.label }}
          </MBadge>
          <span class="text-caption text-steel">{{ formatDateTime(detail.ordered_at) }}</span>
        </div>

        <!-- Tahlil kalemleri -->
        <div>
          <p class="text-body-sm font-medium text-ink">Tahliller</p>
          <div class="mt-2 flex flex-wrap gap-1.5">
            <span v-for="item in detail.items" :key="item.id" class="rounded-full bg-surface px-2.5 py-1 text-caption text-ink">
              {{ item.name }}
              <span class="text-stone">· {{ item.status === 'collected' ? 'alındı' : item.status === 'cancelled' ? 'iptal' : 'bekliyor' }}</span>
            </span>
          </div>
        </div>

        <!-- Numune önerisi -->
        <div v-if="detail.status.value !== 'cancelled'">
          <p class="text-body-sm font-medium text-ink">Numune önerisi (onayınızla oluşturulur)</p>
          <ul class="mt-2 space-y-2">
            <li v-for="group in detail.specimen_suggestion.groups" :key="group.specimen_type_id" class="rounded-xl border border-hairline-soft p-3">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <p class="text-body-sm font-medium text-ink">{{ group.specimen_type_name }}</p>
                  <p class="text-caption text-steel">{{ group.test_names.join(', ') }}</p>
                </div>
                <MButton v-if="canCollect" variant="secondary" @click="createSpecimen(group)">Numune oluştur</MButton>
              </div>
            </li>
            <li v-if="detail.specimen_suggestion.groups.length === 0" class="text-body-sm text-steel">
              Tahlillerin numune türü tanımı yok. Katalog'dan numune gereksinimlerini tanımlayın.
            </li>
          </ul>
          <div v-if="detail.specimen_suggestion.unassigned.length" class="mt-2 rounded-xl bg-surface-yellow p-3 text-caption text-yellow-dark">
            Numune türü tanımlanmamış tahliller: {{ detail.specimen_suggestion.unassigned.map((u) => u.test_name).join(', ') }}
          </div>
        </div>

        <!-- Numuneler -->
        <div v-if="detail.specimens.length">
          <p class="text-body-sm font-medium text-ink">Oluşturulan numuneler</p>
          <ul class="mt-2 space-y-2">
            <li v-for="specimen in detail.specimens" :key="specimen.id" class="rounded-xl border border-hairline-soft p-3">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-body-sm font-medium text-ink">{{ specimen.specimen_no }} · {{ specimen.specimen_type.name }}</p>
                <MBadge :variant="statusVariant(specimen.status.value)">{{ specimen.status.label }}</MBadge>
              </div>
              <p v-if="specimen.barcode" class="mt-1 font-mono text-body-sm tracking-wider text-ink">{{ specimen.barcode.value }}</p>
              <p class="mt-0.5 text-caption text-steel">{{ specimen.tests.map((t) => t.name).join(', ') }}</p>
            </li>
          </ul>
        </div>

        <!-- Talep iptali -->
        <div v-if="canManageOrders && !['cancelled', 'completed'].includes(detail.status.value)" class="border-t border-hairline-soft pt-4">
          <button v-if="!cancellingOrder" type="button" class="text-body-sm font-medium text-coral-dark" @click="cancellingOrder = true">
            Talebi iptal et
          </button>
          <div v-else class="flex flex-wrap items-end gap-3">
            <MInput v-model="cancelOrderReason" label="İptal gerekçesi" />
            <MButton variant="secondary" @click="cancelOrder">İptali kaydet</MButton>
            <MButton variant="ghost" @click="cancellingOrder = false">Vazgeç</MButton>
          </div>
        </div>
      </div>
    </MModal>
  </div>
</template>
