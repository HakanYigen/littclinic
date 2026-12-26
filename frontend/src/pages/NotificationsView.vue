<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MInput from '../components/ui/MInput.vue'
import MModal from '../components/ui/MModal.vue'
import { ApiError, api } from '../services/api'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()

type Tab = 'logs' | 'templates'
const tab = ref<Tab>('logs')
const error = ref<string | null>(null)
const notice = ref<string | null>(null)

interface SmsStatus {
  provider: string
  configured: boolean
  sender_configured: boolean
}

interface WhatsAppStatus {
  provider: string
  configured: boolean
}

interface TemplateItem {
  id: number
  code: string
  channel: string
  name: string
  body: string
  is_active: boolean
}

interface StatusData {
  sms: SmsStatus
  whatsapp: WhatsAppStatus
  templates: TemplateItem[]
}

interface LogItem {
  id: number
  job_id: number
  channel: string
  provider: string
  provider_message_id: string | null
  status: string
  error_code: string | null
  error_message: string | null
  recipient: string | null
  recipient_name: string | null
  body: string | null
  sent_at: string | null
  delivered_at: string | null
  created_at: string | null
}

const status = ref<StatusData | null>(null)
const logs = ref<LogItem[]>([])
const templates = ref<TemplateItem[]>([])
const allowedVariables = ref<string[]>([])
const logFilter = ref('')
const loading = ref(true)

const canManageTemplates = computed(() => auth.hasPermission('notifications.templates.manage'))

const editModal = ref(false)
const editingTemplate = ref<TemplateItem | null>(null)
const templateForm = reactive({ name: '', body: '', is_active: true })
const templateErrors = ref<Record<string, string[]>>({})

const testForm = reactive({ phone: '', body: 'LittClinic test mesaji.' })
const testSending = ref(false)

function formatDateTime(iso: string | null): string {
  return iso ? new Date(iso).toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' }) : '—'
}

function formatVariable(variable: string): string {
  return '{' + variable + '}'
}

const statusVariant = (status: string) => {
  if (status === 'delivered') return 'success'
  if (status === 'accepted') return 'yellow'
  if (status === 'not_configured') return 'neutral'
  return 'coral'
}

async function loadStatus(): Promise<void> {
  const response = await api.get<{ data: StatusData }>('/notifications/status').catch(() => null)
  status.value = response?.data ?? null
}

async function loadLogs(): Promise<void> {
  const params = new URLSearchParams()
  if (logFilter.value) params.set('status', logFilter.value)
  const response = await api.get<{ data: LogItem[] }>(`/notifications/logs?${params.toString()}`).catch(() => ({ data: [] }))
  logs.value = response.data
}

async function loadTemplates(): Promise<void> {
  const response = await api.get<{ data: TemplateItem[]; allowed_variables: string[] }>('/notifications/templates').catch(() => null)
  templates.value = response?.data ?? []
  allowedVariables.value = response?.allowed_variables ?? []
}

function openTemplate(template: TemplateItem): void {
  editingTemplate.value = template
  Object.assign(templateForm, { name: template.name, body: template.body, is_active: template.is_active })
  templateErrors.value = {}
  editModal.value = true
}

async function saveTemplate(): Promise<void> {
  if (!editingTemplate.value) return
  templateErrors.value = {}

  try {
    await api.patch(`/notifications/templates/${editingTemplate.value.id}`, { ...templateForm })
    editModal.value = false
    await Promise.all([loadTemplates(), loadStatus()])
    notice.value = 'Şablon güncellendi.'
  } catch (err) {
    if (err instanceof ApiError) templateErrors.value = err.errors
  }
}

async function sendTest(): Promise<void> {
  testSending.value = true
  error.value = null
  notice.value = null

  try {
    const response = await api.post<{ data: { provider_message_id: string | null; note: string } }>('/notifications/test', { ...testForm })
    notice.value = `Test SMS'i sağlayıcıya iletildi (job: ${response.data.provider_message_id ?? '—'}). ${response.data.note}`
    await loadLogs()
  } catch (err) {
    if (err instanceof ApiError) {
      error.value = Object.values(err.errors)[0]?.[0] ?? err.message
    }
  } finally {
    testSending.value = false
  }
}

function configureTab(next: Tab): void {
  tab.value = next
  if (next === 'logs') loadLogs()
  else loadTemplates()
}

onMounted(async () => {
  loading.value = true
  await Promise.all([loadStatus(), loadLogs(), loadTemplates()])
  loading.value = false
})
</script>

<template>
  <div class="py-8">
    <h1 class="text-heading-2 text-ink">Bildirimler</h1>
    <p class="mt-1 text-body-sm text-steel">SMS/WhatsApp gönderim geçmişi, şablonlar ve sağlayıcı durumu.</p>

    <!-- Sağlayıcı durumu -->
    <div class="mt-6 grid gap-3 sm:grid-cols-2">
      <div class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
        <div class="flex items-center justify-between">
          <p class="text-body-sm font-medium text-ink">SMS ({{ status?.sms.provider ?? 'netgsm' }})</p>
          <MBadge :variant="status?.sms.configured ? 'success' : 'neutral'">
            {{ status?.sms.configured ? 'Yapılandırıldı' : 'Yapılandırılmadı' }}
          </MBadge>
        </div>
        <p class="mt-1 text-caption text-steel">
          Gönderici başlığı: {{ status?.sms.sender_configured ? 'tanımlı' : 'tanımsız' }} ·
          API anahtarı / kullanıcı bilgileri sunucu .env dosyasında tutulur (arayüzde gösterilmez).
        </p>
        <p v-if="!status?.sms.configured" class="mt-1 text-caption text-yellow-dark">
          NETGSM_API_KEY (veya NETGSM_USERNAME + NETGSM_PASSWORD) ve NETGSM_SENDER tanımlanana kadar gönderimler "not configured" olarak kaydedilir.
        </p>
      </div>

      <div class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
        <div class="flex items-center justify-between">
          <p class="text-body-sm font-medium text-ink">WhatsApp</p>
          <MBadge :variant="status?.whatsapp.configured ? 'success' : 'neutral'">
            {{ status?.whatsapp.configured ? 'Yapılandırıldı' : 'Yapılandırılmadı' }}
          </MBadge>
        </div>
        <p class="mt-1 text-caption text-steel">
          Resmi WhatsApp Business Platform; hesap ve onaylı şablon bilgileri gelene kadar canlı gönderim yapılmaz.
        </p>
      </div>
    </div>

    <!-- Test gönderimi -->
    <div v-if="canManageTemplates" class="mt-4 rounded-xxxl border border-hairline p-4">
      <p class="text-body-sm font-medium text-ink">Test SMS'i</p>
      <div class="mt-3 flex flex-wrap items-end gap-3">
        <MInput v-model="testForm.phone" label="Telefon" placeholder="+905xx…" />
        <MInput v-model="testForm.body" label="Mesaj" />
        <MButton variant="secondary" :loading="testSending" @click="sendTest">Test gönder</MButton>
      </div>
      <p class="mt-1 text-caption text-stone">202 kabul = teslimat değildir; teslimat raporu ayrı takip edilir.</p>
    </div>

    <div class="mt-6 flex flex-wrap gap-2">
      <button
        v-for="t in (['logs', 'templates'] as const)"
        :key="t"
        type="button"
        class="rounded-full px-3 py-1.5 text-body-sm font-medium"
        :class="tab === t ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
        @click="configureTab(t)"
      >
        {{ { logs: 'Gönderim Geçmişi', templates: 'Şablonlar' }[t] }}
      </button>
    </div>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>
    <p v-if="notice" class="mt-4 rounded-xl bg-surface-yellow p-3 text-body-sm text-yellow-dark">{{ notice }}</p>
    <p v-if="loading" class="mt-6 text-body-sm text-stone">Yükleniyor…</p>

    <!-- GEÇMİŞ -->
    <section v-if="tab === 'logs'" class="mt-4">
      <select v-model="logFilter" class="h-9 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm" @change="loadLogs">
        <option value="">Tüm durumlar</option>
        <option value="accepted">Kabul edildi (teslimat değil)</option>
        <option value="delivered">İletildi</option>
        <option value="failed">Başarısız</option>
        <option value="not_configured">Yapılandırılmadı</option>
      </select>

      <div class="mt-3 overflow-x-auto rounded-xl border border-hairline bg-canvas">
        <table class="w-full min-w-[840px] text-left">
          <thead>
            <tr class="border-b border-hairline-soft text-micro-uppercase text-stone">
              <th class="px-4 py-3">Alıcı</th>
              <th class="px-4 py-3">Mesaj</th>
              <th class="px-4 py-3">Sağlayıcı</th>
              <th class="px-4 py-3">İş No</th>
              <th class="px-4 py-3">Durum</th>
              <th class="px-4 py-3">Gönderim</th>
              <th class="px-4 py-3">Teslimat</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="log in logs" :key="log.id" class="border-b border-hairline-soft last:border-0">
              <td class="px-4 py-3 text-body-sm text-ink">{{ log.recipient ?? '—' }}<span class="text-caption text-steel"> {{ log.recipient_name }}</span></td>
              <td class="max-w-[20rem] px-4 py-3 text-caption text-steel">{{ log.body ?? '—' }}</td>
              <td class="px-4 py-3 text-body-sm text-steel">{{ log.provider }} ({{ log.channel }})</td>
              <td class="px-4 py-3 font-mono text-caption text-steel">{{ log.provider_message_id ?? '—' }}</td>
              <td class="px-4 py-3">
                <MBadge :variant="statusVariant(log.status)">{{ log.status }}</MBadge>
                <p v-if="log.error_code" class="mt-1 text-caption text-coral-dark">{{ log.error_code }}</p>
              </td>
              <td class="px-4 py-3 text-caption text-steel">{{ formatDateTime(log.sent_at) }}</td>
              <td class="px-4 py-3 text-caption text-steel">{{ formatDateTime(log.delivered_at) }}</td>
            </tr>
            <tr v-if="logs.length === 0">
              <td colspan="7" class="px-4 py-6 text-center text-body-sm text-steel">Gönderim kaydı yok.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- ŞABLONLAR -->
    <section v-if="tab === 'templates'" class="mt-4">
      <p class="text-caption text-steel">
        İzinli değişkenler: <span class="font-mono">{{ allowedVariables.map(formatVariable).join(' ') }}</span> —
        sağlık/tahlil bilgisi şablonlara konmaz.
      </p>

      <ul class="mt-3 space-y-2">
        <li v-for="template in templates" :key="template.id" class="rounded-xxxl border border-hairline-soft bg-canvas p-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-body-sm font-medium text-ink">
              {{ template.name }}
              <span class="text-caption font-normal text-steel">· {{ template.code }} / {{ template.channel }}</span>
            </p>
            <div class="flex items-center gap-2">
              <MBadge :variant="template.is_active ? 'success' : 'neutral'">{{ template.is_active ? 'Aktif' : 'Pasif' }}</MBadge>
              <button v-if="canManageTemplates" type="button" class="text-caption font-medium text-brand-blue" @click="openTemplate(template)">
                Düzenle
              </button>
            </div>
          </div>
          <p class="mt-2 rounded-lg bg-surface p-2 text-body-sm text-slate">{{ template.body }}</p>
        </li>
      </ul>
    </section>

    <!-- ŞABLON MODAL -->
    <MModal :open="editModal" title="Şablonu Düzenle" @close="editModal = false">
      <form id="template-form" class="space-y-4" novalidate @submit.prevent="saveTemplate">
        <MInput v-model="templateForm.name" label="Ad" />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Metin</span>
          <textarea v-model="templateForm.body" rows="4" class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-body-md" />
          <span v-if="templateErrors.body" class="mt-1 block text-caption text-coral-dark">{{ templateErrors.body[0] }}</span>
          <span class="mt-1 block text-caption text-stone">İzinli: {{ allowedVariables.map(formatVariable).join(', ') }}</span>
        </label>
        <label class="flex items-center gap-2 text-body-sm text-ink">
          <input v-model="templateForm.is_active" type="checkbox" class="size-4 rounded accent-brand-blue" />
          Aktif
        </label>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="editModal = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="template-form">Kaydet</MButton>
        </div>
      </template>
    </MModal>
  </div>
</template>
