<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import MediaImageInput from './MediaImageInput.vue'
import MBadge from '../ui/MBadge.vue'
import MButton from '../ui/MButton.vue'
import MInput from '../ui/MInput.vue'
import MModal from '../ui/MModal.vue'
import { ApiError, api } from '../../services/api'
import { useDialog } from '../../composables/useDialog'

type SubTab = 'menus' | 'media' | 'blocks' | 'settings'
const subTab = ref<SubTab>('menus')
const error = ref<string | null>(null)
const notice = ref<string | null>(null)
const settingsSaving = ref(false)
const settingsFeedback = ref<string | null>(null)
const assetError = ref(false)
const dialog = useDialog()

/* ---------------- Menüler ---------------- */
interface MenuItemNode {
  id: number
  label: string
  url: string | null
  page_id: number | null
  page_slug: string | null
  resolved_url: string
  sort_order: number
  is_active: boolean
  children: MenuItemNode[]
}

interface MenuNode {
  id: number
  code: string
  name: string
  items: MenuItemNode[]
}

interface PageOption {
  id: number
  title: string
  slug: string
}

const menus = ref<MenuNode[]>([])
const pages = ref<PageOption[]>([])
const menuForm = reactive({ code: '', name: '' })
const selectedMenuId = ref<number | ''>('')
const menuItemForm = reactive({ label: '', url: '', page_id: '' })

async function loadMenus(): Promise<void> {
  const [menuResponse, pageResponse] = await Promise.all([
    api.get<{ data: MenuNode[] }>('/cms/menus').catch(() => ({ data: [] })),
    api.get<{ data: PageOption[] }>('/cms/pages').catch(() => ({ data: [] })),
  ])
  menus.value = menuResponse.data
  pages.value = pageResponse.data

  if (selectedMenuId.value === '' && menus.value.length > 0) {
    selectedMenuId.value = menus.value[0].id
  }
}

const selectedMenu = () => menus.value.find((menu) => menu.id === Number(selectedMenuId.value))

async function createMenu(): Promise<void> {
  await api.post('/cms/menus', { ...menuForm })
  Object.assign(menuForm, { code: '', name: '' })
  await loadMenus()
}

async function addMenuItem(): Promise<void> {
  if (selectedMenuId.value === '') return

  await api.post(`/cms/menus/${selectedMenuId.value}/items`, {
    label: menuItemForm.label,
    url: menuItemForm.page_id ? null : menuItemForm.url || null,
    page_id: menuItemForm.page_id || null,
  })
  Object.assign(menuItemForm, { label: '', url: '', page_id: '' })
  await loadMenus()
}

async function deleteMenuItem(item: MenuItemNode): Promise<void> {
  await api.delete(`/cms/menu-items/${item.id}`)
  await loadMenus()
}

/* ---------------- Medya ---------------- */
interface MediaItem {
  id: number
  name: string
  alt_text: string | null
  mime: string | null
  size: number
  url: string
  created_at: string
}

const media = ref<MediaItem[]>([])
const mediaFile = ref<File | null>(null)
const mediaAlt = ref('')
const uploading = ref(false)

async function loadMedia(): Promise<void> {
  const response = await api.get<{ data: MediaItem[] }>('/cms/media').catch(() => ({ data: [] }))
  media.value = response.data
}

function onMediaFile(event: Event): void {
  mediaFile.value = (event.target as HTMLInputElement).files?.[0] ?? null
}

async function editMediaAlt(item: MediaItem): Promise<void> {
  const value = await dialog.prompt(`"${item.name}" için alt metin:`, 'Alt metni düzenle', 'Görsel açıklaması')
  if (typeof value !== 'string') return

  try {
    await api.patch(`/cms/media/${item.id}`, { alt_text: value })
    await loadMedia()
  } catch {
    error.value = 'Alt metin güncellenemedi.'
  }
}

async function deleteMedia(item: MediaItem): Promise<void> {
  if (!await dialog.confirm(`"${item.name}" medyası silinsin mi? Kullanımdaysa silinmez.`)) return

  try {
    await api.delete(`/cms/media/${item.id}`)
    await loadMedia()
    notice.value = 'Medya silindi.'
  } catch (err) {
    error.value = err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : 'Medya silinemedi.'
  }
}

async function uploadMedia(): Promise<void> {
  if (!mediaFile.value) return

  uploading.value = true

  try {
    const form = new FormData()
    form.append('file', mediaFile.value)
    if (mediaAlt.value) form.append('alt_text', mediaAlt.value)
    await api.postForm('/cms/media', form)
    mediaFile.value = null
    mediaAlt.value = ''
    await loadMedia()
  } finally {
    uploading.value = false
  }
}

/* ---------------- İçerik blokları ---------------- */
interface FaqItem { id: number; question: string; answer: string; is_active: boolean }
interface TestimonialItem { id: number; name: string; title: string | null; quote: string; is_active: boolean }
interface BannerItem { id: number; title: string; link_url: string | null; image_media_id: number | null; is_active: boolean }

const faqs = ref<FaqItem[]>([])
const testimonials = ref<TestimonialItem[]>([])
const banners = ref<BannerItem[]>([])
const faqForm = reactive({ question: '', answer: '' })
const testimonialForm = reactive({ name: '', title: '', quote: '' })
const bannerForm = reactive<{ title: string; link_url: string; image_url: string; image_media_id: number | null }>({
  title: '',
  link_url: '',
  image_url: '',
  image_media_id: null,
})

async function loadBlocks(): Promise<void> {
  const [faqResponse, testimonialResponse, bannerResponse] = await Promise.all([
    api.get<{ data: { items: FaqItem[] } }>('/cms/blocks/faq').catch(() => null),
    api.get<{ data: { items: TestimonialItem[] } }>('/cms/blocks/testimonial').catch(() => null),
    api.get<{ data: { items: BannerItem[] } }>('/cms/blocks/banner').catch(() => null),
  ])
  faqs.value = faqResponse?.data.items ?? []
  testimonials.value = testimonialResponse?.data.items ?? []
  banners.value = bannerResponse?.data.items ?? []
}

async function addFaq(): Promise<void> {
  await api.post('/cms/blocks/faq', { ...faqForm, is_active: true })
  Object.assign(faqForm, { question: '', answer: '' })
  await loadBlocks()
}

async function addTestimonial(): Promise<void> {
  await api.post('/cms/blocks/testimonial', { ...testimonialForm, is_active: true })
  Object.assign(testimonialForm, { name: '', title: '', quote: '' })
  await loadBlocks()
}

async function addBanner(): Promise<void> {
  await api.post('/cms/blocks/banner', {
    title: bannerForm.title,
    link_url: bannerForm.link_url || null,
    image_media_id: bannerForm.image_media_id,
    is_active: true,
  })
  Object.assign(bannerForm, { title: '', link_url: '', image_url: '', image_media_id: null })
  await loadBlocks()
}

async function removeBlock(type: string, id: number): Promise<void> {
  if (!await dialog.confirm('Silinsin mi?')) return
  await api.delete(`/cms/blocks/${type}/${id}`)
  await loadBlocks()
}

/* ---------------- Ayarlar ---------------- */
const settingsStored = ref<Record<string, unknown>>({})
const settingsDefaults = ref<Record<string, string>>({})
const settingsForm = reactive<Record<string, string>>({})

const IMAGE_SETTING_KEYS = ['site.logo_header', 'site.logo_footer', 'site.favicon', 'site.og_image'] as const
const imageFileInput = ref<HTMLInputElement | null>(null)
const imageUploadKey = ref<string | null>(null)
const imageUploading = ref(false)
const mediaPickerOpen = ref(false)
const mediaPickerKey = ref<string | null>(null)
const mediaPickerLoading = ref(false)

function isImageSetting(key: string): boolean {
  return (IMAGE_SETTING_KEYS as readonly string[]).includes(key)
}

const SETTING_LABELS: Record<string, string> = {
  'site.clinic_name': 'İşletme adı',
  'site.tagline': 'Slogan',
  'site.phone': 'Telefon',
  'site.email': 'E-posta',
  'site.address': 'Adres',
  'site.footer_text': 'Footer metni',
  'site.appointment_url': 'Randevu butonu yedek bağlantısı (WhatsApp varsa kullanılmaz)',
  'site.appointment_label': 'Randevu butonu yazısı',
  'site.whatsapp': 'WhatsApp numarası',
  'site.map_url': 'Harita bağlantısı',
  'site.logo_header': 'Header logosu',
  'site.logo_footer': 'Footer logosu',
  'site.favicon': 'Favicon',
  'site.og_image': 'Paylaşım görseli (OG)',
  'site.social.instagram': 'Instagram',
  'site.social.facebook': 'Facebook',
  'site.social.linkedin': 'LinkedIn',
}

function settingLabel(key: string): string {
  return SETTING_LABELS[key] ?? key
}

interface RedirectItem { id: number; from_path: string; to_path: string; status_code: number; is_active: boolean; hits: number }
interface MessageItem {
  id: number; name: string; email: string; phone: string | null; message: string;
  status: string; created_at: string
}

const redirects = ref<RedirectItem[]>([])
const messages = ref<MessageItem[]>([])
const redirectForm = reactive({ from_path: '', to_path: '', status_code: 301 })

async function loadSettings(): Promise<void> {
  const response = await api.get<{ data: Record<string, unknown>; defaults: Record<string, string> }>('/cms/settings').catch(() => null)
  settingsStored.value = response?.data ?? {}
  settingsDefaults.value = response?.defaults ?? {}
  assetError.value = false

  for (const key of Object.keys(settingsDefaults.value)) {
    settingsForm[key] = String(settingsStored.value[key] ?? settingsDefaults.value[key] ?? '')
  }
}

async function saveSettings(): Promise<void> {
  settingsSaving.value = true
  settingsFeedback.value = null
  error.value = null

  try {
    await api.patch('/cms/settings', { settings: { ...settingsForm } })
    notice.value = 'Site ayarları kaydedildi.'
    settingsFeedback.value = 'Site ayarları kaydedildi.'
    await loadSettings()
  } catch (err) {
    error.value = err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : 'Site ayarları kaydedilemedi.'
  } finally {
    settingsSaving.value = false
  }
}

async function applyImageSetting(key: string, url: string): Promise<void> {
  settingsForm[key] = url
  await saveSettings()
  notice.value = `${settingLabel(key)} güncellendi.`
}

async function clearImageSetting(key: string): Promise<void> {
  settingsForm[key] = ''
  await saveSettings()
  notice.value = `${settingLabel(key)} kaldırıldı.`
}

function triggerImageUpload(key: string): void {
  imageUploadKey.value = key
  if (imageFileInput.value) {
    imageFileInput.value.value = ''
    imageFileInput.value.click()
  }
}

async function onImageFileChange(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  const key = imageUploadKey.value

  if (!file || !key) return

  imageUploading.value = true
  error.value = null

  try {
    const form = new FormData()
    form.append('file', file)
    const response = await api.postForm<{ data: { id: number; url: string } }>('/cms/media', form)
    await applyImageSetting(key, response.data.url)
    notice.value = `${settingLabel(key)} yüklendi ve kaydedildi.`
  } catch (err) {
    error.value = err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : 'Görsel yüklenemedi.'
  } finally {
    imageUploading.value = false
    imageUploadKey.value = null
    input.value = ''
  }
}

async function openMediaPicker(key: string): Promise<void> {
  mediaPickerKey.value = key
  mediaPickerOpen.value = true
  mediaPickerLoading.value = true

  try {
    await loadMedia()
  } finally {
    mediaPickerLoading.value = false
  }
}

async function chooseMedia(item: MediaItem): Promise<void> {
  if (!mediaPickerKey.value) return

  await applyImageSetting(mediaPickerKey.value, item.url)
  mediaPickerOpen.value = false
}

const pickerImages = () => media.value.filter((item) => item.mime?.startsWith('image/'))

async function loadRedirects(): Promise<void> {
  const response = await api.get<{ data: RedirectItem[] }>('/cms/redirects').catch(() => ({ data: [] }))
  redirects.value = response.data
}

async function addRedirect(): Promise<void> {
  await api.post('/cms/redirects', { ...redirectForm })
  Object.assign(redirectForm, { from_path: '', to_path: '', status_code: 301 })
  await loadRedirects()
}

async function removeRedirect(redirect: RedirectItem): Promise<void> {
  await api.delete(`/cms/redirects/${redirect.id}`)
  await loadRedirects()
}

async function loadMessages(): Promise<void> {
  const response = await api.get<{ data: MessageItem[] }>('/cms/contact-messages').catch(() => ({ data: [] }))
  messages.value = response.data
}

async function setMessageStatus(message: MessageItem, status: string): Promise<void> {
  await api.patch(`/cms/contact-messages/${message.id}`, { status })
  await loadMessages()
}

/* ---------------- Sekme ---------------- */
function switchSubTab(next: SubTab): void {
  subTab.value = next
  error.value = null

  if (next === 'menus') loadMenus()
  if (next === 'media') loadMedia()
  if (next === 'blocks') loadBlocks()
  if (next === 'settings') { loadSettings(); loadRedirects(); loadMessages() }
}

onMounted(loadMenus)

defineExpose({})
</script>

<template>
  <div>
    <div class="flex flex-wrap gap-2">
      <button
        v-for="t in (['menus', 'media', 'blocks', 'settings'] as const)"
        :key="t"
        type="button"
        class="rounded-full px-3 py-1.5 text-body-sm font-medium"
        :class="subTab === t ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
        @click="switchSubTab(t)"
      >
        {{ { menus: 'Menü', media: 'Medya', blocks: 'İçerikler', settings: 'Ayarlar & Mesajlar' }[t] }}
      </button>
    </div>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>
    <p v-if="notice" class="mt-4 rounded-xl bg-surface-yellow p-3 text-body-sm text-yellow-dark">{{ notice }}</p>

    <!-- MENÜ -->
    <section v-if="subTab === 'menus'" class="mt-4 space-y-4">
      <div class="flex flex-wrap items-end gap-3">
        <MInput v-model="menuForm.code" label="Menü kodu" placeholder="main" />
        <MInput v-model="menuForm.name" label="Menü adı" placeholder="Ana Menü" />
        <MButton variant="primary" @click="createMenu">Menü ekle</MButton>
      </div>

      <div class="flex flex-wrap items-center gap-3">
        <select v-model="selectedMenuId" class="h-10 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm">
          <option v-for="menu in menus" :key="menu.id" :value="menu.id">{{ menu.name }} ({{ menu.code }})</option>
        </select>
      </div>

      <div v-if="selectedMenu()" class="rounded-xxxl border border-hairline p-4">
        <p class="text-body-sm font-medium text-ink">{{ selectedMenu()!.name }} öğeleri</p>
        <ul class="mt-2 space-y-1">
          <li v-for="item in selectedMenu()!.items" :key="item.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-surface px-3 py-2 text-body-sm">
            <span class="text-ink">{{ item.label }}</span>
            <span class="flex items-center gap-2 text-caption text-steel">
              {{ item.resolved_url }}
              <button type="button" class="text-coral-dark" @click="deleteMenuItem(item)">Sil</button>
            </span>
          </li>
          <li v-if="selectedMenu()!.items.length === 0" class="text-body-sm text-steel">Öğe yok.</li>
        </ul>

        <div class="mt-4 grid gap-3 sm:grid-cols-2">
          <MInput v-model="menuItemForm.label" label="Etiket" />
          <select v-model="menuItemForm.page_id" class="mt-6 h-10 rounded-lg border border-hairline-strong bg-canvas px-3 text-body-sm">
            <option value="">Sayfa seç (veya URL)</option>
            <option v-for="page in pages" :key="page.id" :value="page.id">{{ page.title }} (/{{ page.slug }})</option>
          </select>
          <MInput v-model="menuItemForm.url" label="Özel URL" placeholder="https://…" />
          <div class="flex items-end">
            <MButton variant="secondary" @click="addMenuItem">Öğe ekle</MButton>
          </div>
        </div>
      </div>
    </section>

    <!-- MEDYA -->
    <section v-if="subTab === 'media'" class="mt-4 space-y-4">
      <div class="flex flex-wrap items-end gap-3">
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Dosya (jpg, png, webp, gif, pdf)</span>
          <input type="file" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf" class="text-body-sm" @change="onMediaFile" />
        </label>
        <MInput v-model="mediaAlt" label="Alt metin" />
        <MButton variant="primary" :loading="uploading" :disabled="!mediaFile" @click="uploadMedia">Yükle</MButton>
      </div>

      <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <li v-for="item in media" :key="item.id" class="rounded-xl border border-hairline-soft bg-canvas p-3">
          <img v-if="item.mime?.startsWith('image/')" :src="item.url" :alt="item.alt_text ?? item.name" class="mb-2 h-28 w-full rounded-lg object-cover" />
          <p class="truncate text-body-sm text-ink">{{ item.name }}</p>
          <p class="text-caption text-steel">{{ item.alt_text ?? 'alt metin yok' }} · {{ (item.size / 1024).toFixed(0) }} KB</p>
          <p class="mt-1 break-all font-mono text-micro text-stone">{{ item.url }}</p>
          <div class="mt-2 flex items-center gap-3 text-caption">
            <button type="button" class="font-medium text-brand-blue" @click="editMediaAlt(item)">Alt metni düzenle</button>
            <button type="button" class="font-medium text-coral-dark" @click="deleteMedia(item)">Sil</button>
          </div>
        </li>
        <li v-if="media.length === 0" class="text-body-sm text-steel">Medya yok.</li>
      </ul>
    </section>

    <!-- İÇERİKLER -->
    <section v-if="subTab === 'blocks'" class="mt-4 space-y-8">
      <div>
        <p class="text-body-sm font-medium text-ink">S.S.S.</p>
        <div class="mt-2 grid gap-3 sm:grid-cols-2">
          <MInput v-model="faqForm.question" label="Soru" />
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Cevap</span>
            <textarea v-model="faqForm.answer" rows="2" class="w-full rounded-lg border border-hairline-strong bg-canvas px-3 py-2 text-body-md text-ink" placeholder="Kısa ve net bir yanıt yazın"></textarea>
          </label>
        </div>
        <MButton variant="secondary" class="mt-2" @click="addFaq">Soru ekle</MButton>
        <p class="mt-1 text-caption text-steel">Aktif sorular sayfadaki S.S.S. bölümünde listelenir; hiç soru yoksa bölüm gizlenir.</p>
        <ul class="mt-3 space-y-1">
          <li v-for="faq in faqs" :key="faq.id" class="flex items-center justify-between rounded-lg bg-surface px-3 py-2 text-body-sm">
            <span class="text-ink">{{ faq.question }}</span>
            <button type="button" class="text-caption text-coral-dark" @click="removeBlock('faq', faq.id)">Sil</button>
          </li>
        </ul>
      </div>

      <div>
        <p class="text-body-sm font-medium text-ink">Referanslar</p>
        <div class="mt-2 grid gap-3 sm:grid-cols-3">
          <MInput v-model="testimonialForm.name" label="Ad" />
          <MInput v-model="testimonialForm.title" label="Ünvan" />
          <MInput v-model="testimonialForm.quote" label="Yorum" />
        </div>
        <MButton variant="secondary" class="mt-2" @click="addTestimonial">Yorum ekle</MButton>
        <ul class="mt-3 space-y-1">
          <li v-for="item in testimonials" :key="item.id" class="flex items-center justify-between rounded-lg bg-surface px-3 py-2 text-body-sm">
            <span class="text-ink">{{ item.name }} · {{ item.quote }}</span>
            <button type="button" class="text-caption text-coral-dark" @click="removeBlock('testimonial', item.id)">Sil</button>
          </li>
        </ul>
      </div>

      <div>
        <p class="text-body-sm font-medium text-ink">Bannerlar</p>
        <div class="mt-2 grid gap-3 sm:grid-cols-2">
          <MInput v-model="bannerForm.title" label="Başlık" />
          <MInput v-model="bannerForm.link_url" label="Bağlantı" placeholder="/site/iletisim veya https://…" />
        </div>
        <MediaImageInput
          v-model="bannerForm.image_url"
          class="mt-3"
          label="Banner görseli"
          :url-editable="false"
          helper="Sayfa üstünde geniş şerit olarak gösterilir. Yatay (ör. 1600×400) görseller önerilir."
          @update:media-id="bannerForm.image_media_id = $event"
        />
        <MButton variant="secondary" class="mt-2" @click="addBanner">Banner ekle</MButton>
        <ul class="mt-3 space-y-1">
          <li v-for="banner in banners" :key="banner.id" class="flex items-center justify-between rounded-lg bg-surface px-3 py-2 text-body-sm">
            <span class="text-ink">{{ banner.title }}</span>
            <button type="button" class="text-caption text-coral-dark" @click="removeBlock('banner', banner.id)">Sil</button>
          </li>
        </ul>
      </div>
    </section>

    <!-- AYARLAR -->
    <section v-if="subTab === 'settings'" class="mt-4 space-y-8">
      <div>
        <p class="text-body-sm font-medium text-ink">Site ayarları</p>
        <p class="mt-1 text-caption text-steel">Logo ve favicon alanlarını dosya yükleyerek veya medya kütüphanesinden seçerek değiştirebilirsiniz.</p>
        <p v-if="assetError" class="mt-2 rounded-lg bg-brand-red p-2 text-caption text-coral-dark">
          Görseller görüntülenemiyor. Sunucuda <code>php artisan storage:link</code> komutunun çalıştırıldığından emin olun.
        </p>
        <div class="mt-2 grid gap-3 sm:grid-cols-2">
          <template v-for="key in Object.keys(settingsDefaults)" :key="key">
            <div v-if="isImageSetting(key)" class="rounded-xl border border-hairline-soft bg-canvas p-3">
              <p class="text-body-sm font-medium text-ink">{{ settingLabel(key) }}</p>
              <div class="mt-2 flex flex-wrap items-center gap-3">
                <img v-if="settingsForm[key]" :src="settingsForm[key]" alt="" class="h-16 w-16 rounded-lg border border-hairline-soft bg-white object-contain p-1" @error="assetError = true" />
                <span v-else class="flex h-16 w-16 items-center justify-center rounded-lg border border-dashed border-hairline text-caption text-steel">Yok</span>
                <div class="flex flex-wrap gap-2">
                  <MButton variant="secondary" :loading="imageUploading && imageUploadKey === key" @click="triggerImageUpload(key)">Dosya Yükle</MButton>
                  <MButton variant="secondary" @click="openMediaPicker(key)">Medya Seç</MButton>
                  <MButton v-if="settingsForm[key]" variant="ghost" @click="clearImageSetting(key)">Kaldır</MButton>
                </div>
              </div>
              <MInput v-model="settingsForm[key]" label="Görsel URL" class="mt-2" />
            </div>
            <MInput v-else v-model="settingsForm[key]" :label="settingLabel(key)" />
          </template>
        </div>
        <input ref="imageFileInput" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" @change="onImageFileChange" />
        <div class="mt-3 flex flex-wrap items-center gap-3">
          <MButton variant="primary" :loading="settingsSaving" @click="saveSettings">Ayarları kaydet</MButton>
          <span v-if="settingsFeedback" class="text-caption font-medium text-success-accent">{{ settingsFeedback }}</span>
        </div>
      </div>

      <div>
        <p class="text-body-sm font-medium text-ink">301 Yönlendirmeler</p>
        <div class="mt-2 grid gap-3 sm:grid-cols-3">
          <MInput v-model="redirectForm.from_path" label="Eski yol" placeholder="eski-hizmetler" />
          <MInput v-model="redirectForm.to_path" label="Yeni yol" placeholder="/site/hizmetler" />
          <div class="flex items-end"><MButton variant="secondary" @click="addRedirect">Ekle</MButton></div>
        </div>
        <ul class="mt-3 space-y-1">
          <li v-for="redirect in redirects" :key="redirect.id" class="flex items-center justify-between rounded-lg bg-surface px-3 py-2 text-body-sm">
            <span class="text-ink">/{{ redirect.from_path }} → {{ redirect.to_path }} <span class="text-caption text-steel">({{ redirect.status_code }}, {{ redirect.hits }} tıklama)</span></span>
            <button type="button" class="text-caption text-coral-dark" @click="removeRedirect(redirect)">Sil</button>
          </li>
          <li v-if="redirects.length === 0" class="text-body-sm text-steel">Yönlendirme yok.</li>
        </ul>
      </div>

      <div>
        <p class="text-body-sm font-medium text-ink">İletişim mesajları</p>
        <ul class="mt-2 space-y-2">
          <li v-for="message in messages" :key="message.id" class="rounded-xl border border-hairline-soft bg-canvas p-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <p class="text-body-sm font-medium text-ink">{{ message.name }} <span class="font-normal text-steel">· {{ message.email }}</span></p>
              <div class="flex items-center gap-2">
                <MBadge :variant="message.status === 'new' ? 'yellow' : message.status === 'read' ? 'purple' : 'neutral'">{{ message.status }}</MBadge>
                <button v-if="message.status === 'new'" type="button" class="text-caption text-brand-blue" @click="setMessageStatus(message, 'read')">Okundu</button>
                <button v-if="message.status !== 'archived'" type="button" class="text-caption text-steel" @click="setMessageStatus(message, 'archived')">Arşivle</button>
              </div>
            </div>
            <p class="mt-1 text-body-sm text-slate">{{ message.message }}</p>
            <p class="mt-1 text-caption text-stone">{{ new Date(message.created_at).toLocaleString('tr-TR') }}<template v-if="message.phone"> · {{ message.phone }}</template></p>
          </li>
          <li v-if="messages.length === 0" class="text-body-sm text-steel">Mesaj yok.</li>
        </ul>
      </div>
    </section>

    <MModal :open="mediaPickerOpen" title="Medya Seç" wide @close="mediaPickerOpen = false">
      <p v-if="mediaPickerLoading" class="text-body-sm text-stone">Yükleniyor…</p>
      <div v-else-if="pickerImages().length" class="grid gap-3 sm:grid-cols-3">
        <button
          v-for="item in pickerImages()"
          :key="item.id"
          type="button"
          class="rounded-xl border border-hairline-soft bg-canvas p-2 text-left transition-colors hover:border-hairline-strong"
          @click="chooseMedia(item)"
        >
          <img :src="item.url" :alt="item.alt_text ?? item.name" class="h-24 w-full rounded-lg bg-white object-contain" />
          <p class="mt-2 truncate text-caption text-ink">{{ item.name }}</p>
        </button>
      </div>
      <p v-else class="text-body-sm text-steel">Görsel medya yok. Medya sekmesinden dosya yükleyin.</p>
    </MModal>
  </div>
</template>
