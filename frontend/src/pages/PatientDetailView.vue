<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MDatePicker from '../components/ui/MDatePicker.vue'
import MCard from '../components/ui/MCard.vue'
import MInput from '../components/ui/MInput.vue'
import MModal from '../components/ui/MModal.vue'
import AppointmentModal from '../components/Appointment/AppointmentModal.vue'
import PatientFinanceTab from '../components/Patient/PatientFinanceTab.vue'
import { ApiError, api } from '../services/api'
import { useDialog } from '../composables/useDialog'

interface Contact {
  id: number
  relation: string
  name: string
  phone: string
  email: string | null
  sms_consent: boolean
  whatsapp_consent: boolean
  is_active: boolean
  is_primary: boolean
}
const dialog = useDialog()

interface Note {
  id: number
  content: string
  is_sensitive: boolean
  author: { name: string } | null
  created_at: string
}

interface DocumentItem {
  id: number
  name: string
  mime: string | null
  size: number
  created_at: string
}

interface PatientProfile {
  id: number
  patient_no: string | null
  full_name: string
  first_name: string
  last_name: string
  birth_date: string | null
  gender: string | null
  phone_primary: string | null
  email: string | null
  notes: string | null
  status: string
  is_restricted: boolean
  restriction_reason: string | null
  restricted_at: string | null
  restricted_by: { id: number; name: string } | null
  contacts: Contact[]
  can: {
    update: boolean
    archive: boolean
    delete: boolean
    view_finance: boolean
    manage_documents: boolean
    manage_contacts: boolean
    manage_sensitive_notes: boolean
  }
}

const RELATION_LABELS: Record<string, string> = {
  self: 'Kendisi',
  spouse: 'Eşi',
  parent: 'Anne/Baba',
  child: 'Çocuğu',
  sibling: 'Kardeşi',
  legal_representative: 'Yasal Temsilci',
  caregiver: 'Bakıcı',
  other: 'Diğer',
}

const route = useRoute()
const router = useRouter()

const patient = ref<PatientProfile | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const tab = ref<'genel' | 'iletisim' | 'notlar' | 'belgeler' | 'randevular' | 'finans' | 'sms' | 'gecmis'>('genel')

const editMode = ref(false)
const editForm = reactive({ first_name: '', last_name: '', birth_date: '', gender: '', email: '', notes: '' })
const saving = ref(false)
const editErrors = ref<Record<string, string[]>>({})

// "İşlem yapılmayacak" işareti (düzenleme alanında)
const restrictionForm = reactive({ is_restricted: false, restriction_reason: '' })
const restrictionSaving = ref(false)
const restrictionError = ref<string | null>(null)

// Kalıcı silme (yalnızca patients.delete yetkili yöneticiler)
const deleteModal = ref(false)
const deleting = ref(false)
const deleteError = ref<string | null>(null)

function syncRestrictionForm(profile: PatientProfile): void {
  restrictionForm.is_restricted = profile.is_restricted
  restrictionForm.restriction_reason = profile.restriction_reason ?? ''
}

function toggleEdit(): void {
  editMode.value = !editMode.value
  restrictionError.value = null

  if (editMode.value && patient.value) {
    syncRestrictionForm(patient.value)
  }
}

async function saveRestriction(): Promise<void> {
  restrictionSaving.value = true
  restrictionError.value = null

  try {
    const response = await api.patch<{ data: PatientProfile }>(`/patients/${route.params.id}/restriction`, {
      is_restricted: restrictionForm.is_restricted,
      restriction_reason: restrictionForm.is_restricted ? restrictionForm.restriction_reason.trim() || null : null,
    })
    patient.value = response.data
    syncRestrictionForm(response.data)
  } catch (err) {
    restrictionError.value = err instanceof ApiError
      ? err.errors.is_restricted?.[0] ?? err.errors.restriction_reason?.[0] ?? err.message
      : 'İşlem durumu kaydedilemedi.'
  } finally {
    restrictionSaving.value = false
  }
}

function openDeleteModal(): void {
  deleteError.value = null
  deleteModal.value = true
}

function closeDeleteModal(): void {
  if (!deleting.value) deleteModal.value = false
}

async function deletePatient(): Promise<void> {
  deleting.value = true
  deleteError.value = null

  try {
    await api.delete(`/patients/${route.params.id}`)
    deleteModal.value = false
    await router.push({ name: 'patients' })
  } catch (err) {
    deleteError.value = err instanceof ApiError
      ? err.errors.patient?.[0] ?? err.message
      : 'Hasta silinemedi.'
  } finally {
    deleting.value = false
  }
}

const contactModal = ref(false)
const editingContactId = ref<number | null>(null)
const contactForm = reactive({
  relation: 'other',
  name: '',
  phone: '',
  email: '',
  sms_consent: true,
  whatsapp_consent: true,
  is_primary: false,
})
const contactErrors = ref<Record<string, string[]>>({})

const notes = ref<Note[]>([])
const noteContent = ref('')
const noteSensitive = ref(false)

const documents = ref<DocumentItem[]>([])

interface AppointmentSummary {
  id: number
  status: { value: string; label: string }
  start_at: string
  end_at: string
  services: { name: string }[]
  employees: { name: string }[]
}

const appointments = ref<AppointmentSummary[]>([])
const appointmentModal = ref(false)

function appointmentServiceNames(appointment: AppointmentSummary): string {
  return appointment.services.map((s) => s.name).join(', ')
}

function appointmentEmployeeNames(appointment: AppointmentSummary): string {
  return appointment.employees.map((e) => e.name).join(', ')
}

async function loadAppointments(): Promise<void> {
  try {
    const response = await api.get<{ data: AppointmentSummary[] }>(`/appointments?patient_id=${route.params.id}`)
    appointments.value = response.data
  } catch {
    // randevular yüklenemedi
  }
}

interface CommunicationItem {
  id: number
  kind: 'reminder' | 'log'
  channel: string
  recipient: string | null
  recipient_name: string | null
  recipient_relationship: string | null
  status: string
  scheduled_at: string | null
  sent_at: string | null
  delivered_at: string | null
  provider_message_id: string | null
  error: string | null
  message: string | null
  appointment: { id: number; start_at: string | null; status: string | null } | null
}

const smsReminders = ref<CommunicationItem[]>([])
const smsLogs = ref<CommunicationItem[]>([])

const SMS_STATUS: Record<string, { label: string; variant: 'yellow' | 'purple' | 'success' | 'coral' | 'neutral' }> = {
  pending: { label: 'Bekliyor', variant: 'yellow' },
  sent: { label: 'Gönderildi', variant: 'purple' },
  accepted: { label: 'Sağlayıcı kabul etti (teslimat değil)', variant: 'yellow' },
  delivered: { label: 'İletildi', variant: 'success' },
  failed: { label: 'Başarısız', variant: 'coral' },
  cancelled: { label: 'İptal', variant: 'neutral' },
  not_configured: { label: 'Yapılandırılmadı', variant: 'neutral' },
}

async function loadSmsHistory(): Promise<void> {
  const response = await api
    .get<{ data: { reminders: CommunicationItem[]; logs: CommunicationItem[] } }>(`/patients/${route.params.id}/communication-history`)
    .catch(() => null)

  smsReminders.value = response?.data.reminders ?? []
  smsLogs.value = response?.data.logs ?? []
}

interface HistoryEvent {
  id: string
  action: string
  action_label: string
  actor: { id: number; name: string | null } | null
  subject: { type: string | null; id: number | null; label: string | null }
  metadata: Record<string, unknown> | null
  created_at: string | null
}

const historyEvents = ref<HistoryEvent[]>([])
const historyLoading = ref(false)

async function loadHistory(): Promise<void> {
  historyLoading.value = true

  try {
    const response = await api.get<{ data: HistoryEvent[] }>(`/patients/${route.params.id}/timeline`)
    historyEvents.value = response.data
  } catch {
    historyEvents.value = []
  } finally {
    historyLoading.value = false
  }
}

const uploadBusy = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)

const canEdit = computed(() => patient.value?.can.update ?? false)

function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`
}

function formatDate(iso: string | null): string {
  if (!iso) return '-'
  return new Date(iso).toLocaleDateString('tr-TR')
}

function formatDateTime(iso: string | null): string {
  if (!iso) return '-'
  return new Date(iso).toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' })
}

async function load(): Promise<void> {
  loading.value = true
  error.value = null

  try {
    const response = await api.get<{ data: PatientProfile }>(`/patients/${route.params.id}`)
    patient.value = response.data
    syncRestrictionForm(response.data)
    Object.assign(editForm, {
      first_name: response.data.first_name,
      last_name: response.data.last_name,
      birth_date: response.data.birth_date ?? '',
      gender: response.data.gender ?? '',
      email: response.data.email ?? '',
      notes: response.data.notes ?? '',
    })
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Hasta yüklenemedi.'
  } finally {
    loading.value = false
  }
}

async function loadNotes(): Promise<void> {
  const response = await api.get<{ data: Note[] }>(`/patients/${route.params.id}/notes`)
  notes.value = response.data
}

async function loadDocuments(): Promise<void> {
  const response = await api.get<{ data: DocumentItem[] }>(`/patients/${route.params.id}/documents`)
  documents.value = response.data
}

async function saveProfile(): Promise<void> {
  saving.value = true
  editErrors.value = {}

  try {
    const response = await api.patch<{ data: PatientProfile }>(`/patients/${route.params.id}`, {
      ...editForm,
      birth_date: editForm.birth_date || null,
      email: editForm.email || null,
      notes: editForm.notes || null,
    })
    patient.value = response.data
    editMode.value = false
  } catch (err) {
    if (err instanceof ApiError) {
      editErrors.value = err.errors
    }
  } finally {
    saving.value = false
  }
}

async function archive(): Promise<void> {
  if (!await dialog.confirm('Hasta arşivlensin mi? Kayıt silinmez; yalnızca arşivlenir.')) return

  await api.post(`/patients/${route.params.id}/archive`)
  await load()
}

function openContactModal(): void {
  editingContactId.value = null
  Object.assign(contactForm, {
    relation: 'other',
    name: '',
    phone: '',
    email: '',
    sms_consent: true,
    whatsapp_consent: true,
    is_primary: false,
  })
  contactErrors.value = {}
  contactModal.value = true
}

function openEditContact(contact: Contact): void {
  editingContactId.value = contact.id
  Object.assign(contactForm, {
    relation: contact.relation,
    name: contact.name,
    phone: contact.phone,
    email: contact.email ?? '',
    sms_consent: contact.sms_consent,
    whatsapp_consent: contact.whatsapp_consent,
    is_primary: contact.is_primary,
  })
  contactErrors.value = {}
  contactModal.value = true
}

async function saveContact(): Promise<void> {
  contactErrors.value = {}

  try {
    if (editingContactId.value !== null) {
      await api.patch(`/patients/${route.params.id}/contacts/${editingContactId.value}`, {
        relation: contactForm.relation,
        name: contactForm.name,
        phone: contactForm.phone,
        email: contactForm.email || null,
        sms_consent: contactForm.sms_consent,
        whatsapp_consent: contactForm.whatsapp_consent,
      })
      contactModal.value = false
      await load()
      return
    }

    const response = await api.post<{ data: Contact }>(`/patients/${route.params.id}/contacts`, {
      ...contactForm,
      email: contactForm.email || null,
    })
    contactModal.value = false
    if (patient.value) {
      patient.value.contacts.push(response.data)
      if (response.data.is_primary) {
        patient.value.contacts = patient.value.contacts.map((c) => ({ ...c, is_primary: c.id === response.data.id }))
        patient.value.phone_primary = response.data.phone
      }
    }
  } catch (err) {
    if (err instanceof ApiError) {
      contactErrors.value = err.errors
    }
  }
}

async function makePrimary(contact: Contact): Promise<void> {
  await api.post(`/patients/${route.params.id}/contacts/${contact.id}/make-primary`)
  await load()
}

async function deactivateContact(contact: Contact): Promise<void> {
  await api.post(`/patients/${route.params.id}/contacts/${contact.id}/deactivate`)
  await load()
}

async function addNote(): Promise<void> {
  const content = noteContent.value.trim()
  if (!content) return

  await api.post(`/patients/${route.params.id}/notes`, {
    content,
    is_sensitive: noteSensitive.value,
  })
  noteContent.value = ''
  noteSensitive.value = false
  await loadNotes()
}

async function uploadDocument(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return

  uploadBusy.value = true

  try {
    await api.upload(`/patients/${route.params.id}/documents`, file)
    await loadDocuments()
  } finally {
    uploadBusy.value = false
    input.value = ''
  }
}

async function downloadDocument(doc: DocumentItem): Promise<void> {
  const { blob, name } = await api.download(`/patients/${route.params.id}/documents/${doc.id}/download`)

  const url = URL.createObjectURL(blob)
  const link = window.document.createElement('a')
  link.href = url
  link.download = name
  link.click()
  URL.revokeObjectURL(url)
}

onMounted(() => {
  load()
  loadNotes()
  loadDocuments()
  loadAppointments()
  loadSmsHistory()
  loadHistory()
})
</script>

<template>
  <div class="py-8">
    <button type="button" class="text-body-sm font-medium text-brand-blue" @click="router.push({ name: 'patients' })">
      ← Hastalar
    </button>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>
    <p v-if="loading" class="mt-8 text-body-sm text-stone">Yükleniyor…</p>

    <template v-if="patient">
      <div class="mt-4 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
            <h1 class="break-words text-[36px] leading-[1.12] tracking-[-0.6px] text-ink sm:text-[42px] sm:tracking-[-0.8px]">{{ patient.full_name }}</h1>
            <MBadge v-if="patient.is_restricted" variant="danger">İşlem yapılmayacak</MBadge>
          </div>
          <p class="mt-1 text-body-sm text-steel">
            {{ patient.patient_no ?? '—' }} ·
            {{ patient.birth_date ? formatDate(patient.birth_date) : 'Doğum tarihi yok' }} ·
            {{ patient.phone_primary ?? 'Telefon yok' }}
          </p>
          <p v-if="patient.is_restricted" class="mt-1 text-caption text-coral-dark">
            Bu hasta işlem yapılmayacak olarak işaretli<template v-if="patient.restriction_reason"> · {{ patient.restriction_reason }}</template><template v-if="patient.restricted_by"> · {{ patient.restricted_by.name }}</template>
          </p>
        </div>
        <div class="flex flex-wrap items-center justify-end gap-2">
          <span
            class="inline-flex items-center gap-1.5 rounded-full border border-hairline-soft px-3 py-1.5 text-caption font-medium"
            :class="patient.status === 'active' ? 'bg-surface text-slate' : 'bg-canvas text-steel'"
          >
            <span
              class="size-2 rounded-full"
              :class="patient.status === 'active' ? 'bg-success-accent' : 'bg-stone'"
              aria-hidden="true"
            />
            {{ patient.status === 'active' ? 'Aktif' : 'Arşivli' }}
          </span>
          <MButton v-if="canEdit && patient.status === 'active'" variant="secondary" @click="toggleEdit">
            {{ editMode ? 'Vazgeç' : 'Düzenle' }}
          </MButton>
          <MButton v-if="patient.can.archive && patient.status === 'active'" variant="secondary" @click="archive">
            Arşivle
          </MButton>
        </div>
      </div>

      <div class="mt-6 flex flex-wrap gap-2">
        <button
          v-for="t in (['genel', 'iletisim', 'notlar', 'belgeler', 'randevular', 'finans', 'sms', 'gecmis'] as const)"
          :key="t"
          type="button"
          class="rounded-full px-3 py-1.5 text-body-sm font-medium transition-colors"
          :class="tab === t ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
          @click="tab = t"
        >
          {{ { genel: 'Genel', iletisim: 'İletişim', notlar: 'Notlar', belgeler: 'Belgeler', randevular: 'Randevular', finans: 'Ödemeler', sms: 'İletişim Geçmişi', gecmis: 'Geçmiş' }[t] }}
        </button>
      </div>

      <!-- GENEL -->
      <section v-if="tab === 'genel'" class="mt-6 max-w-4xl space-y-4">
        <MCard padding="xxl">
          <form v-if="editMode" class="space-y-4" novalidate @submit.prevent="saveProfile">
            <div class="grid gap-4 sm:grid-cols-2">
              <MInput v-model="editForm.first_name" label="Ad" required :error="editErrors.first_name?.[0]" />
              <MInput v-model="editForm.last_name" label="Soyad" required :error="editErrors.last_name?.[0]" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
              <MDatePicker v-model="editForm.birth_date" label="Doğum tarihi" />
              <MInput v-model="editForm.email" label="E-posta" type="email" :error="editErrors.email?.[0]" />
            </div>
            <MInput v-model="editForm.notes" label="Not" />
            <MButton variant="primary" type="submit" :loading="saving">Kaydet</MButton>
          </form>
          <dl v-else class="grid gap-x-8 gap-y-5 sm:grid-cols-2">
            <div>
              <dt class="text-micro-uppercase text-stone">Ad Soyad</dt>
              <dd class="mt-1 text-subtitle text-ink">{{ patient.full_name }}</dd>
            </div>
            <div>
              <dt class="text-micro-uppercase text-stone">Doğum Tarihi</dt>
              <dd class="mt-1 text-subtitle text-ink">{{ formatDate(patient.birth_date) }}</dd>
            </div>
            <div>
              <dt class="text-micro-uppercase text-stone">E-posta</dt>
              <dd class="mt-1 break-words text-subtitle text-ink">{{ patient.email ?? '—' }}</dd>
            </div>
            <div>
              <dt class="text-micro-uppercase text-stone">Not</dt>
              <dd class="mt-1 whitespace-pre-line break-words text-subtitle text-slate">{{ patient.notes ?? '—' }}</dd>
            </div>
          </dl>
        </MCard>

        <template v-if="editMode">
          <!-- İşlem durumu: işlem yapılmayacak işareti -->
          <MCard>
            <h2 class="text-heading-5 text-ink">İşlem durumu</h2>
            <p class="mt-1 text-body-sm text-steel">
              İşaretlendiğinde bu hasta için randevu oluşturulurken kırmızı bir onay uyarısı gösterilir; randevu alınması engellenmez.
            </p>
            <label
              class="mt-4 flex items-start gap-2.5 rounded-xl border px-3 py-2.5 text-body-sm text-ink"
              :class="restrictionForm.is_restricted ? 'border-coral-dark/25 bg-brand-red' : 'border-hairline-soft bg-canvas'"
            >
              <input
                v-model="restrictionForm.is_restricted"
                type="checkbox"
                class="mt-0.5 size-4 rounded accent-coral-dark"
              />
              <span>
                <span class="block font-medium">İşlem yapılmayacak olarak işaretle</span>
                <span class="mt-0.5 block text-caption text-steel">
                  Geçmişte sorun çıkaran hastalar için kullanın; hasta kaydı silinmez.
                </span>
              </span>
            </label>
            <div v-if="restrictionForm.is_restricted" class="mt-3">
              <MInput
                v-model="restrictionForm.restriction_reason"
                label="Neden (opsiyonel)"
                placeholder="Örn. geçmişte randevuya gelmedi"
                :error="restrictionError ?? undefined"
              />
            </div>
            <p v-else-if="restrictionError" class="mt-3 text-caption text-coral-dark" role="alert">{{ restrictionError }}</p>
            <div class="mt-4 flex flex-wrap items-center gap-3">
              <MButton variant="secondary" type="button" :loading="restrictionSaving" @click="saveRestriction">
                Durumu kaydet
              </MButton>
              <span v-if="patient.is_restricted && !restrictionForm.is_restricted" class="text-caption text-steel">
                Kaydedince işaret kaldırılır.
              </span>
            </div>
          </MCard>

          <!-- Kalıcı silme (yalnızca yetkili yönetici) -->
          <MCard v-if="patient.can.delete">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div class="min-w-0 flex-1">
                <h2 class="text-heading-5 text-coral-dark">Hastayı kalıcı olarak sil</h2>
                <p class="mt-1 text-body-sm text-slate">
                  Bu işlem geri alınamaz. Randevu, laboratuvar, fatura veya ödeme kaydı bulunan hastalar silinemez;
                  bu durumda <strong class="font-medium text-ink">Arşivle</strong> veya
                  <strong class="font-medium text-ink">İşlem yapılmayacak</strong> işaretini kullanın.
                </p>
              </div>
              <MButton variant="danger" type="button" @click="openDeleteModal">Hastayı sil</MButton>
            </div>
          </MCard>
        </template>
      </section>

      <!-- İLETİŞİM -->
      <section v-if="tab === 'iletisim'" class="mt-6 max-w-3xl">
        <div class="mb-4 flex items-center justify-between">
          <p class="text-body-sm text-steel">Birden fazla yakın ve iletişim numarası; yalnızca bir birincil kayıt olabilir.</p>
          <MButton v-if="patient.can.manage_contacts" variant="primary" @click="openContactModal">+ İletişim Ekle</MButton>
        </div>

        <ul class="space-y-2">
          <li
            v-for="contact in patient.contacts"
            :key="contact.id"
            class="rounded-xxxl border border-hairline-soft bg-canvas p-4"
            :class="{ 'opacity-60': !contact.is_active }"
          >
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div class="min-w-0">
                <p class="text-body-md font-medium text-ink">
                  {{ contact.name }}
                  <span class="text-body-sm font-normal text-steel">({{ RELATION_LABELS[contact.relation] ?? contact.relation }})</span>
                </p>
                <p class="mt-0.5 text-body-sm text-steel">
                  <a :href="`tel:${contact.phone}`" class="text-brand-blue">{{ contact.phone }}</a>
                  <template v-if="contact.email"> · {{ contact.email }}</template>
                </p>
              </div>
              <div class="flex flex-wrap items-center gap-1.5">
                <MBadge v-if="contact.is_primary" variant="yellow">Birincil</MBadge>
                <MBadge :variant="contact.sms_consent ? 'purple' : 'neutral'">{{ contact.sms_consent ? 'SMS ✓' : 'SMS izni yok' }}</MBadge>
                <MBadge :variant="contact.whatsapp_consent ? 'coral' : 'neutral'">{{ contact.whatsapp_consent ? 'WhatsApp ✓' : 'WhatsApp izni yok' }}</MBadge>
                <MBadge v-if="!contact.is_active" variant="neutral">Pasif</MBadge>
              </div>
            </div>

            <div v-if="patient.can.manage_contacts" class="mt-3 flex flex-wrap items-center gap-3">
              <button
                type="button"
                class="text-body-sm font-medium text-brand-blue"
                @click="openEditContact(contact)"
              >
                Düzenle
              </button>
              <template v-if="contact.is_active">
                <button
                  v-if="!contact.is_primary"
                  type="button"
                  class="text-body-sm font-medium text-brand-blue"
                  @click="makePrimary(contact)"
                >
                  Birincil yap
                </button>
                <button
                  v-if="!contact.is_primary"
                  type="button"
                  class="text-body-sm font-medium text-coral-dark"
                  @click="deactivateContact(contact)"
                >
                  Pasife al
                </button>
              </template>
            </div>
          </li>
        </ul>

        <p v-if="patient.contacts.length === 0" class="text-body-sm text-steel">İletişim kaydı yok.</p>
      </section>

      <!-- NOTLAR -->
      <section v-if="tab === 'notlar'" class="mt-6 max-w-2xl">
        <form class="flex flex-col gap-2" novalidate @submit.prevent="addNote">
          <textarea
            v-model="noteContent"
            rows="3"
            placeholder="Not ekle…"
            class="w-full rounded-lg border border-hairline-strong bg-canvas px-3 py-3 text-body-md text-ink placeholder:text-muted focus:border-2 focus:border-brand-blue focus:outline-none"
          />
          <div class="flex items-center justify-between">
            <label v-if="patient.can.manage_sensitive_notes" class="flex items-center gap-2 text-body-sm text-ink">
              <input v-model="noteSensitive" type="checkbox" class="size-4 rounded accent-brand-blue" />
              Hassas not
            </label>
            <span v-else />
            <MButton variant="primary" type="submit" :disabled="!noteContent.trim()">Ekle</MButton>
          </div>
        </form>

        <ul class="mt-6 space-y-3">
          <li v-for="note in notes" :key="note.id" class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
            <p class="text-body-md text-ink">{{ note.content }}</p>
            <p class="mt-2 flex items-center gap-2 text-caption text-steel">
              {{ note.author?.name ?? 'Sistem' }} · {{ formatDate(note.created_at) }}
              <MBadge v-if="note.is_sensitive" variant="coral">Hassas</MBadge>
            </p>
          </li>
        </ul>
        <p v-if="notes.length === 0" class="text-body-sm text-steel">Not yok.</p>
      </section>

      <!-- BELGELER -->
      <section v-if="tab === 'belgeler'" class="mt-6 max-w-2xl">
        <div v-if="patient.can.manage_documents" class="mb-4">
          <input ref="fileInput" type="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="hidden" @change="uploadDocument" />
          <MButton variant="primary" :loading="uploadBusy" @click="fileInput?.click()">Belge Yükle</MButton>
          <p class="mt-1 text-caption text-stone">PDF, resim, Word · en fazla 10 MB · özel depolamada saklanır</p>
        </div>

        <ul class="space-y-2">
          <li
            v-for="document in documents"
            :key="document.id"
            class="flex items-center justify-between gap-4 rounded-xxxl border border-hairline-soft bg-canvas p-4"
          >
            <div class="min-w-0">
              <p class="truncate text-body-md font-medium text-ink">{{ document.name }}</p>
              <p class="text-caption text-steel">{{ document.mime ?? '—' }} · {{ formatBytes(document.size) }}</p>
            </div>
            <button
              v-if="patient.can.manage_documents"
              type="button"
              class="shrink-0 text-body-sm font-medium text-brand-blue"
              @click="downloadDocument(document)"
            >
              İndir
            </button>
          </li>
        </ul>
        <p v-if="documents.length === 0" class="text-body-sm text-steel">Belge yok.</p>
      </section>

      <!-- RANDEVULAR -->
      <section v-if="tab === 'randevular'" class="mt-6 max-w-3xl">
        <div class="mb-4 flex items-center justify-between">
          <p class="text-body-sm text-steel">Hastanın randevu geçmişi ve gelecek randevuları. İptal edilenler kayıtta kalır, üzeri çizili görünür.</p>
          <MButton v-if="patient.can.update" variant="primary" @click="appointmentModal = true">+ Randevu</MButton>
        </div>

        <ul class="space-y-2">
          <li
            v-for="appointment in appointments"
            :key="appointment.id"
            class="rounded-xxxl border p-4"
            :class="appointment.status.value === 'cancelled' ? 'border-hairline bg-surface opacity-70' : 'border-hairline-soft bg-canvas'"
          >
            <div class="flex items-center justify-between gap-3">
              <div>
                <p class="text-body-md font-medium" :class="appointment.status.value === 'cancelled' ? 'text-stone line-through' : 'text-ink'">
                  {{ appointmentServiceNames(appointment) || 'Randevu' }}
                </p>
                <p class="mt-0.5 text-caption text-steel">
                  {{ new Date(appointment.start_at).toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' }) }} ·
                  {{ appointmentEmployeeNames(appointment) }}
                </p>
              </div>
              <MBadge :variant="appointment.status.value === 'cancelled' ? 'neutral' : appointment.status.value === 'completed' ? 'success' : 'yellow'">
                {{ appointment.status.value === 'cancelled' ? 'İPTAL EDİLDİ' : appointment.status.label }}
              </MBadge>
            </div>
          </li>
        </ul>
        <p v-if="appointments.length === 0" class="text-body-sm text-steel">Randevu yok.</p>

        <AppointmentModal
          v-if="appointmentModal"
          :open="appointmentModal"
          :patient-id="patient.id"
          :patient-name="patient.full_name"
          :patient-restricted="patient.is_restricted"
          :restriction-reason="patient.restriction_reason"
          @close="appointmentModal = false"
          @created="loadAppointments"
        />
      </section>

      <!-- FİNANS -->
      <section v-if="tab === 'finans'" class="mt-6">
        <PatientFinanceTab v-if="patient.can.view_finance" :patient-id="patient.id" />
        <MCard v-else tint="white">
          <h2 class="text-heading-5 text-ink">Ödemeler</h2>
          <p class="mt-2 text-body-sm text-slate">Hasta finans verisini görüntüleme yetkiniz yok.</p>
        </MCard>
      </section>

      <!-- İLETİŞİM GEÇMİŞİ (SMS) -->
      <section v-if="tab === 'sms'" class="mt-6 max-w-3xl">
        <p class="text-body-sm text-steel">
          Bu hastaya gönderilen SMS'ler ve sağlayıcı kayıtları. "Kabul edildi" teslimat DEĞİLDİR; teslimat
          operatör raporuyla ayrıca doğrulanır. Numara KVKK gereği maskelidir.
        </p>

        <div class="mt-4">
          <p class="text-body-sm font-medium text-ink">Gönderim kayıtları</p>
          <ul class="mt-2 space-y-2">
            <li v-for="item in smsLogs" :key="'log-' + item.id" class="rounded-xl border border-hairline-soft bg-canvas p-3">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-body-sm text-ink">
                  {{ item.recipient ?? '—' }}
                  <template v-if="item.recipient_name"> · {{ item.recipient_name }}</template>
                  <template v-if="item.recipient_relationship">({{ RELATION_LABELS[item.recipient_relationship] ?? item.recipient_relationship }})</template>
                  · {{ item.channel.toUpperCase() }}
                </p>
                <MBadge :variant="SMS_STATUS[item.status]?.variant ?? 'neutral'">
                  {{ SMS_STATUS[item.status]?.label ?? item.status }}
                </MBadge>
              </div>
              <p class="mt-1 text-caption text-steel">
                Gönderim: {{ formatDate(item.sent_at) }}
                <template v-if="item.delivered_at"> · Teslimat: {{ formatDate(item.delivered_at) }}</template>
                <template v-if="item.provider_message_id"> · İş no: {{ item.provider_message_id }}</template>
              </p>
              <p v-if="item.message" class="mt-1 rounded-lg bg-surface p-2 text-caption text-slate">{{ item.message }}</p>
              <p v-if="item.error" class="mt-1 text-caption text-coral-dark">Hata: {{ item.error }}</p>
              <RouterLink
                v-if="item.appointment"
                :to="`/randevular?appointment=${item.appointment.id}`"
                class="mt-1 inline-block text-caption font-medium text-brand-blue"
              >
                Randevuyu aç
              </RouterLink>
            </li>
            <li v-if="smsLogs.length === 0" class="text-body-sm text-steel">Gönderim kaydı yok.</li>
          </ul>
        </div>

        <div class="mt-6">
          <p class="text-body-sm font-medium text-ink">Planlanan hatırlatmalar</p>
          <ul class="mt-2 space-y-1">
            <li v-for="item in smsReminders" :key="'rem-' + item.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-surface px-3 py-2 text-body-sm">
              <span class="text-ink">
                {{ formatDate(item.scheduled_at) }} · {{ item.recipient ?? '—' }}
                <template v-if="item.recipient_name"> · {{ item.recipient_name }}</template>
                <template v-if="item.recipient_relationship">({{ RELATION_LABELS[item.recipient_relationship] ?? item.recipient_relationship }})</template>
              </span>
              <MBadge :variant="SMS_STATUS[item.status]?.variant ?? 'neutral'">{{ SMS_STATUS[item.status]?.label ?? item.status }}</MBadge>
            </li>
            <li v-if="smsReminders.length === 0" class="text-body-sm text-steel">Planlanan hatırlatma yok.</li>
          </ul>
        </div>
      </section>

      <!-- İŞLEM GEÇMİŞİ -->
      <section v-if="tab === 'gecmis'" class="mt-6 max-w-3xl">
        <p class="text-body-sm text-steel">
          Hasta için yapılan işlemlerin kronolojik kaydı: randevu, laboratuvar, ödeme, iletişim ve baskı işlemleri.
        </p>

        <p v-if="historyLoading" class="mt-4 text-body-sm text-stone">Yükleniyor…</p>

        <ul v-else class="mt-4 space-y-2">
          <li v-for="event in historyEvents" :key="event.id" class="rounded-xl border border-hairline-soft bg-canvas p-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <p class="text-body-sm font-medium text-ink">{{ event.action_label }}</p>
              <MBadge variant="neutral">{{ formatDateTime(event.created_at) }}</MBadge>
            </div>
            <p class="mt-1 text-caption text-steel">
              <template v-if="event.actor">İşlemi yapan: {{ event.actor.name ?? '—' }}</template>
              <template v-else>İşlemi yapan: Sistem</template>
              <template v-if="event.subject.label">
                · {{ event.subject.label }}<template v-if="event.subject.id"> #{{ event.subject.id }}</template>
              </template>
            </p>
          </li>
          <li v-if="historyEvents.length === 0" class="text-body-sm text-steel">İşlem kaydı yok.</li>
        </ul>
      </section>

      <!-- İletişim ekleme / düzenleme modalı -->
      <MModal
        :open="contactModal"
        :title="editingContactId !== null ? 'İletişim Kaydını Düzenle' : 'İletişim Ekle'"
        @close="contactModal = false"
      >
        <form id="contact-form" class="space-y-4" novalidate @submit.prevent="saveContact">
          <MInput v-model="contactForm.name" label="Kişi adı" required :error="contactErrors.name?.[0]" />
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Yakınlık</span>
            <select v-model="contactForm.relation" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option v-for="(label, key) in RELATION_LABELS" :key="key" :value="key">{{ label }}</option>
            </select>
          </label>
          <MInput v-model="contactForm.phone" label="Telefon" placeholder="05xx xxx xx xx" required :error="contactErrors.phone?.[0]" />
          <MInput v-model="contactForm.email" label="E-posta (opsiyonel)" type="email" />
          <div class="space-y-2">
            <p class="text-caption text-steel">
              SMS izni işaretliyse otomatik randevu hatırlatmaları bu numaraya SMS ile gönderilir.
            </p>
            <label class="flex items-center gap-2 text-body-sm text-ink">
              <input v-model="contactForm.sms_consent" type="checkbox" class="size-4 rounded accent-brand-blue" />
              SMS izni
            </label>
            <label class="flex items-center gap-2 text-body-sm text-ink">
              <input v-model="contactForm.whatsapp_consent" type="checkbox" class="size-4 rounded accent-brand-blue" />
              WhatsApp izni
            </label>
            <label v-if="editingContactId === null" class="flex items-center gap-2 text-body-sm text-ink">
              <input v-model="contactForm.is_primary" type="checkbox" class="size-4 rounded accent-brand-blue" />
              Birincil iletişim kaydı yap
            </label>
          </div>
        </form>
        <template #footer>
          <div class="flex justify-end gap-3">
            <MButton variant="secondary" @click="contactModal = false">Vazgeç</MButton>
            <MButton variant="primary" type="submit" form="contact-form">Kaydet</MButton>
          </div>
        </template>
      </MModal>

      <!-- Kalıcı silme onayı (kırmızı) -->
      <MModal :open="deleteModal" title="Hastayı sil" tone="danger" @close="closeDeleteModal">
        <div class="space-y-3">
          <div class="rounded-2xl border border-coral-dark/20 bg-brand-red p-4">
            <p class="text-body-md font-semibold text-coral-dark">{{ patient.full_name }} kalıcı olarak silinsin mi?</p>
            <p class="mt-1 text-body-sm text-slate">
              Bu işlem geri alınamaz; hasta ve ilişkili iletişim, not, belge, adres ve izin kayıtları silinir.
              Randevu, laboratuvar, fatura veya ödeme kaydı bulunan hastalar silinemez.
            </p>
          </div>
          <p v-if="deleteError" class="rounded-xl border border-coral-dark/20 bg-brand-red p-3 text-body-sm text-coral-dark" role="alert">
            {{ deleteError }}
          </p>
        </div>
        <template #footer>
          <div class="flex flex-wrap justify-end gap-3">
            <MButton variant="secondary" type="button" :disabled="deleting" @click="closeDeleteModal">Vazgeç</MButton>
            <MButton variant="danger" type="button" :loading="deleting" @click="deletePatient">Evet, hastayı sil</MButton>
          </div>
        </template>
      </MModal>
    </template>
  </div>
</template>
