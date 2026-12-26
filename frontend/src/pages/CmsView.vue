<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import CmsSiteManager from '../components/Cms/CmsSiteManager.vue'
import MediaImageInput from '../components/Cms/MediaImageInput.vue'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MInput from '../components/ui/MInput.vue'
import MModal from '../components/ui/MModal.vue'
import { ApiError, api } from '../services/api'
import { useDialog } from '../composables/useDialog'

type Tab = 'pages' | 'site'
const tab = ref<Tab>('pages')
const error = ref<string | null>(null)
const notice = ref<string | null>(null)
const dialog = useDialog()

const SECTION_TYPES = [
  { value: 'hero', label: 'Hero' },
  { value: 'statement', label: 'Marka ifadesi' },
  { value: 'categories', label: 'Hizmet kategorileri' },
  { value: 'featured_services', label: 'Öne çıkan hizmetler' },
  { value: 'steps', label: 'Nasıl çalışır' },
  { value: 'team', label: 'Ekip' },
  { value: 'membership', label: 'Üyelik planları' },
  { value: 'trust', label: 'Güven / doğrulanmış bilgiler' },
  { value: 'rich_text', label: 'Zengin metin' },
  { value: 'stats', label: 'İstatistikler' },
  { value: 'services', label: 'Hizmet listesi' },
  { value: 'faq', label: 'S.S.S.' },
  { value: 'testimonials', label: 'Referanslar' },
  { value: 'cta', label: 'CTA banner' },
  { value: 'contact', label: 'İletişim formu' },
]

const SECTION_DEFAULTS: Record<string, Record<string, unknown>> = {
  hero: { variant: 'page', eyebrow: '', heading: '', subheading: '', image: '', image_alt: '', cta_label: '', cta_url: '', secondary_label: '', secondary_url: '', badge_one: '', badge_two: '', meta: [] },
  statement: { aside_label: 'Yaklaşımımız', heading: '', accent: '', footer_text: '', footer_link_label: '', footer_link_url: '' },
  categories: { eyebrow: '', heading: 'Hizmet alanlarımız', subheading: '', link_label: 'Tüm hizmetler', link_url: '/site/hizmetler' },
  featured_services: { eyebrow: '', heading: 'Öne çıkan hizmetler', subheading: '', service_ids: [] },
  steps: { eyebrow: '', heading: 'Nasıl çalışır?', subheading: '', link_label: '', link_url: '', items: [] },
  team: { eyebrow: '', heading: 'Ekibimiz', subheading: '', members: [], disciplines: [] },
  membership: { eyebrow: '', heading: 'Üyelik programları', subheading: '', plans: [] },
  trust: { eyebrow: '', heading: 'Neden LittClinic?', subheading: '', items: [] },
  rich_text: { eyebrow: '', heading: '', subheading: '', body_html: '', image: '', image_alt: '', image_caption: '', tone: 'ivory', align: 'left' },
  stats: { heading: '', subheading: '', items: [] },
  services: { eyebrow: '', heading: 'Tüm hizmetler', subheading: '', show_chart: false, chart_heading: 'Hizmet dağılımı', tone: 'ivory' },
  faq: { eyebrow: '', heading: 'Sık sorulan sorular', subheading: '' },
  testimonials: { eyebrow: '', heading: 'Danışan deneyimleri', subheading: '' },
  cta: { eyebrow: '', heading: '', subheading: '', cta_label: '', cta_url: '', secondary_label: '', secondary_url: '' },
  contact: { eyebrow: '', heading: 'Bize ulaşın', subheading: '' },
}

interface SectionItem {
  id?: number
  type: string
  sort_order: number
  is_visible: boolean
  content: Record<string, unknown>
}

interface PageSummary {
  id: number
  title: string
  slug: string
  template: string
  status: string
  published_at: string | null
  section_count: number
  seo_title: string | null
  updated_at: string | null
}

interface PageDetail extends PageSummary {
  preview_url: string
  draft_preview_url?: string
  seo: { title: string | null; description: string | null; canonical: string | null; og_image_media_id: number | null; og_image_url?: string | null } | null
  sections: SectionItem[]
}

interface RevisionItem {
  id: number
  note: string | null
  created_by: string | null
  created_at: string | null
  title: string | null
  section_count: number
}

const pages = ref<PageSummary[]>([])
const loading = ref(true)

const createOpen = ref(false)
const createForm = reactive({ title: '', slug: '', template: 'default' })
const createErrors = ref<Record<string, string[]>>({})

const editorOpen = ref(false)
const editing = ref<PageDetail | null>(null)
const saving = ref(false)
const revisions = ref<RevisionItem[]>([])
const editorErrors = ref<Record<string, string[]>>({})
const newSectionType = ref('hero')

const STATUS_LABELS: Record<string, string> = {
  draft: 'Taslak',
  published: 'Yayında',
  scheduled: 'Zamanlanmış',
  archived: 'Arşiv',
}

function statusVariant(status: string): 'success' | 'purple' | 'neutral' | 'yellow' {
  if (status === 'published') return 'success'
  if (status === 'scheduled') return 'purple'
  if (status === 'archived') return 'neutral'
  return 'yellow'
}

function slugify(value: string): string {
  const map: Record<string, string> = { ı: 'i', ş: 's', ğ: 'g', ü: 'u', ö: 'o', ç: 'c', İ: 'i' }
  return value
    .split('')
    .map((char) => map[char] ?? char)
    .join('')
    .toLowerCase()
    .replace(/[^a-z0-9\-/]+/g, '-')
    .replace(/-+/g, '-')
    .replace(/^-|-$/g, '')
}

async function loadPages(): Promise<void> {
  loading.value = true
  error.value = null

  try {
    const response = await api.get<{ data: PageSummary[] }>('/cms/pages')
    pages.value = response.data
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Sayfalar yüklenemedi.'
  } finally {
    loading.value = false
  }
}

function openCreate(): void {
  Object.assign(createForm, { title: '', slug: '', template: 'default' })
  createErrors.value = {}
  createOpen.value = true
}

function onTitleInput(value: string): void {
  createForm.title = value
  if (!createForm.slug || createForm.slug === slugify(createForm.title.slice(0, -1))) {
    createForm.slug = slugify(value)
  }
}

async function createPage(): Promise<void> {
  createErrors.value = {}

  try {
    const response = await api.post<{ data: PageDetail }>('/cms/pages', { ...createForm, sections: [] })
    createOpen.value = false
    await loadPages()
    await openEditor(response.data.id)
  } catch (err) {
    if (err instanceof ApiError) createErrors.value = err.errors
  }
}

async function openEditor(pageId: number): Promise<void> {
  error.value = null

  try {
    const response = await api.get<{ data: PageDetail }>(`/cms/pages/${pageId}`)
    editing.value = response.data
    editorErrors.value = {}
    editorOpen.value = true
    await loadRevisions()
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Sayfa açılamadı.'
  }
}

function addSection(type: string): void {
  if (!editing.value) return

  editing.value.sections.push({
    type,
    sort_order: editing.value.sections.length,
    is_visible: true,
    content: structuredClone(SECTION_DEFAULTS[type] ?? {}),
  })
}

function removeSection(index: number): void {
  editing.value?.sections.splice(index, 1)
}

function moveSection(index: number, direction: -1 | 1): void {
  const sections = editing.value?.sections
  if (!sections) return

  const target = index + direction
  if (target < 0 || target >= sections.length) return

  const [item] = sections.splice(index, 1)
  sections.splice(target, 0, item)
}

function contentValue(section: SectionItem, key: string): string {
  return String(section.content[key] ?? '')
}

function setContent(section: SectionItem, key: string, value: unknown): void {
  section.content[key] = value
}

function setSeoTitle(value: string): void {
  if (!editing.value) return
  editing.value.seo = {
    ...(editing.value.seo ?? { title: null, description: null, canonical: null, og_image_media_id: null }),
    title: value,
  }
}

function setSeoDescription(value: string): void {
  if (!editing.value) return
  editing.value.seo = {
    ...(editing.value.seo ?? { title: null, description: null, canonical: null, og_image_media_id: null }),
    description: value,
  }
}

function setSeoOgImageUrl(value: string): void {
  if (!editing.value) return
  editing.value.seo = {
    ...(editing.value.seo ?? { title: null, description: null, canonical: null, og_image_media_id: null }),
    og_image_url: value,
  }
}

function setSeoOgImageMediaId(value: number | null): void {
  if (!editing.value) return
  editing.value.seo = {
    ...(editing.value.seo ?? { title: null, description: null, canonical: null, og_image_media_id: null }),
    og_image_media_id: value,
  }
}

interface TeamMember {
  name?: string
  title?: string
  bio?: string
  photo?: string
  service?: string
}

function teamMembers(section: SectionItem): TeamMember[] {
  return Array.isArray(section.content.members) ? (section.content.members as TeamMember[]) : []
}

function addTeamMember(section: SectionItem): void {
  section.content.members = [...teamMembers(section), { name: '', title: '', bio: '', photo: '', service: '' }]
}

function removeTeamMember(section: SectionItem, index: number): void {
  section.content.members = teamMembers(section).filter((_, i) => i !== index)
}

function setTeamMemberField(section: SectionItem, index: number, field: keyof TeamMember, value: string): void {
  const members = teamMembers(section)
  if (!members[index]) return
  members[index] = { ...members[index], [field]: value }
  section.content.members = [...members]
}

function itemsText(section: SectionItem, key: string, fields: string[]): string {
  const items = (section.content[key] as Record<string, unknown>[] | undefined) ?? []
  return items
    .map((item) => fields.map((field) => String(item[field] ?? '')).join(' | '))
    .join('\n')
}

function updateItems(section: SectionItem, key: string, text: string, fields: string[]): void {
  section.content[key] = text
    .split('\n')
    .map((line) => line.split('|').map((part) => part.trim()))
    .map((parts) => Object.fromEntries(fields.map((field, index) => [field, parts[index] ?? ''])))
    .filter((item) => Object.values(item).some((value) => value !== ''))
}

function serviceIdsText(section: SectionItem): string {
  const ids = (section.content.service_ids as number[] | undefined) ?? []
  return ids.join(', ')
}

function updateServiceIds(section: SectionItem, text: string): void {
  section.content.service_ids = text
    .split(',')
    .map((value) => Number(value.trim()))
    .filter((value) => Number.isInteger(value) && value > 0)
}

function plansText(section: SectionItem): string {
  const plans = (section.content.plans as Record<string, unknown>[] | undefined) ?? []
  return plans
    .map((plan) => {
      const features = Array.isArray(plan.features) ? (plan.features as string[]).join('; ') : ''
      return [
        plan.name,
        plan.subtitle,
        plan.price,
        plan.note,
        plan.badge,
        plan.theme,
        plan.cta_label,
        plan.cta_url,
        features,
      ]
        .map((value) => String(value ?? ''))
        .join(' | ')
    })
    .join('\n')
}

function updatePlans(section: SectionItem, text: string): void {
  section.content.plans = text
    .split('\n')
    .map((line) => line.split('|').map((part) => part.trim()))
    .map(([name, subtitle, price, note, badge, theme, cta_label, cta_url, features]) => ({
      name: name ?? '',
      subtitle: subtitle ?? '',
      price: price ?? '',
      note: note ?? '',
      badge: badge ?? '',
      theme: theme === 'dark' ? 'dark' : 'light',
      cta_label: cta_label ?? '',
      cta_url: cta_url ?? '',
      features: (features ?? '')
        .split(';')
        .map((feature) => feature.trim())
        .filter(Boolean),
    }))
    .filter((plan) => plan.name !== '')
}

const dragIndex = ref<number | null>(null)

function onDragStart(index: number, event: DragEvent): void {
  dragIndex.value = index
  event.dataTransfer?.setData('text/plain', String(index))
  if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move'
}

function onDrop(index: number): void {
  const sections = editing.value?.sections
  const from = dragIndex.value
  dragIndex.value = null
  if (!sections || from === null || from === index) return

  const [item] = sections.splice(from, 1)
  sections.splice(index, 0, item)
}

async function savePage(): Promise<void> {
  if (!editing.value) return
  saving.value = true
  editorErrors.value = {}

  try {
    const response = await api.patch<{ data: PageDetail }>(`/cms/pages/${editing.value.id}`, {
      title: editing.value.title,
      slug: editing.value.slug,
      template: editing.value.template,
      seo: editing.value.seo
        ? {
            title: editing.value.seo.title,
            description: editing.value.seo.description,
            canonical: editing.value.seo.canonical,
            og_image_media_id: editing.value.seo.og_image_media_id,
          }
        : undefined,
      sections: editing.value.sections.map((section, index) => ({
        type: section.type,
        sort_order: index,
        is_visible: section.is_visible,
        content: section.content,
      })),
    })

    editing.value = response.data
    await loadPages()
    await loadRevisions()
    notice.value = 'Sayfa kaydedildi (sürüm oluşturuldu).'
  } catch (err) {
    if (err instanceof ApiError) {
      editorErrors.value = err.errors
      if (Object.keys(err.errors).length === 0) error.value = err.message
    }
  } finally {
    saving.value = false
  }
}

async function publishPage(publishedAt: string | null = null): Promise<void> {
  if (!editing.value) return

  try {
    const response = await api.post<{ data: PageDetail }>(`/cms/pages/${editing.value.id}/publish`, publishedAt ? { published_at: publishedAt } : {})
    editing.value = response.data
    await Promise.all([loadPages(), loadRevisions()])
    notice.value = response.data.status === 'scheduled' ? 'Sayfa zamanlandı.' : 'Sayfa yayınlandı.'
  } catch (err) {
    if (err instanceof ApiError) error.value = err.message
  }
}

async function unpublishPage(): Promise<void> {
  if (!editing.value) return

  const response = await api.post<{ data: PageDetail }>(`/cms/pages/${editing.value.id}/unpublish`)
  editing.value = response.data
  await Promise.all([loadPages(), loadRevisions()])
}

async function loadRevisions(): Promise<void> {
  if (!editing.value) return

  const response = await api.get<{ data: RevisionItem[] }>(`/cms/pages/${editing.value.id}/revisions`).catch(() => ({ data: [] }))
  revisions.value = response.data
}

async function deletePage(): Promise<void> {
  if (!editing.value) return
  if (!await dialog.confirm(`"${editing.value.title}" sayfası kalıcı olarak silinsin mi? Bu işlem geri alınamaz.`)) return

  try {
    await api.delete(`/cms/pages/${editing.value.id}`)
    editorOpen.value = false
    editing.value = null
    await loadPages()
    notice.value = 'Sayfa silindi.'
  } catch (err) {
    if (err instanceof ApiError) error.value = err.message
  }
}

async function restoreRevision(revision: RevisionItem): Promise<void> {
  if (!editing.value) return
  if (!await dialog.confirm('Bu sürüm geri yüklensin mi? Mevcut hâl de yeni bir sürüm olarak saklanır.')) return

  const response = await api.post<{ data: PageDetail }>(`/cms/pages/${editing.value.id}/revisions/${revision.id}/restore`)
  editing.value = response.data
  await Promise.all([loadPages(), loadRevisions()])
}

onMounted(loadPages)
</script>

<template>
  <div class="py-8">
    <h1 class="text-heading-2 text-ink">Web Sitesi</h1>
    <p class="mt-1 text-body-sm text-steel">Sayfalar, menü, medya, içerik blokları, ayarlar ve yönlendirmeler.</p>

    <div class="mt-6 flex flex-wrap gap-2">
      <button
        v-for="t in (['pages', 'site'] as const)"
        :key="t"
        type="button"
        class="rounded-full px-3 py-1.5 text-body-sm font-medium"
        :class="tab === t ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
        @click="tab = t"
      >
        {{ { pages: 'Sayfalar', site: 'Site Yönetimi' }[t] }}
      </button>
    </div>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>
    <p v-if="notice" class="mt-4 rounded-xl bg-surface-yellow p-3 text-body-sm text-yellow-dark">{{ notice }}</p>

    <!-- SAYFALAR -->
    <section v-if="tab === 'pages'" class="mt-6">
      <div class="flex items-center justify-between">
        <p class="text-body-sm text-steel">Kurumsal site sayfaları (/site altında yayınlanır).</p>
        <MButton variant="primary" @click="openCreate">+ Yeni Sayfa</MButton>
      </div>

      <p v-if="loading" class="mt-6 text-body-sm text-stone">Yükleniyor…</p>

      <ul v-else class="mt-4 space-y-2">
        <li v-for="page in pages" :key="page.id">
          <button
            type="button"
            class="flex w-full flex-wrap items-center justify-between gap-3 rounded-xxxl border border-hairline-soft bg-canvas p-4 text-left hover:shadow-subtle"
            @click="openEditor(page.id)"
          >
            <div class="min-w-0">
              <p class="truncate text-body-md font-medium text-ink">{{ page.title }}</p>
              <p class="mt-0.5 text-caption text-steel">
                /{{ page.slug }} · {{ page.template }} · {{ page.section_count }} bölüm ·
                {{ page.updated_at ? new Date(page.updated_at).toLocaleString('tr-TR') : '' }}
              </p>
            </div>
            <MBadge :variant="statusVariant(page.status)">{{ STATUS_LABELS[page.status] ?? page.status }}</MBadge>
          </button>
        </li>
        <li v-if="pages.length === 0" class="text-body-sm text-steel">Henüz sayfa yok. "Yeni Sayfa" ile başlayın.</li>
      </ul>
    </section>

    <!-- SİTE YÖNETİMİ -->
    <CmsSiteManager v-if="tab === 'site'" class="mt-6" />

    <!-- YENİ SAYFA MODAL -->
    <MModal :open="createOpen" title="Yeni Sayfa" @close="createOpen = false">
      <form id="page-create-form" class="space-y-4" novalidate @submit.prevent="createPage">
        <MInput
          :model-value="createForm.title"
          label="Başlık"
          required
          :error="createErrors.title?.[0]"
          @update:model-value="onTitleInput"
        />
        <MInput v-model="createForm.slug" label="Slug (URL yolu)" placeholder="hakkimizda" required :error="createErrors.slug?.[0]" />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Şablon</span>
          <select v-model="createForm.template" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option value="default">Standart</option>
            <option value="home">Ana Sayfa</option>
            <option value="service">Hizmet</option>
            <option value="legal">Yasal metin</option>
          </select>
        </label>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="createOpen = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="page-create-form">Oluştur</MButton>
        </div>
      </template>
    </MModal>

    <!-- SAYFA EDİTÖRÜ -->
    <MModal :open="editorOpen" :title="editing ? `Düzenle: ${editing.title}` : 'Sayfa'" wide @close="editorOpen = false">
      <div v-if="editing" class="space-y-6">
        <div class="flex flex-wrap items-center gap-2">
          <MBadge :variant="statusVariant(editing.status)">{{ STATUS_LABELS[editing.status] ?? editing.status }}</MBadge>
          <a :href="editing.status === 'published' ? editing.preview_url : (editing.draft_preview_url ?? editing.preview_url)" target="_blank" class="text-body-sm font-medium text-brand-blue">
            {{ editing.status === 'published' ? 'Siteyi önizle' : 'Taslağı önizle' }} ↗
          </a>
          <span v-if="editing.published_at" class="text-caption text-steel">Yayın: {{ new Date(editing.published_at).toLocaleString('tr-TR') }}</span>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
          <MInput v-model="editing.title" label="Başlık" required :error="editorErrors.title?.[0]" />
          <MInput v-model="editing.slug" label="Slug" required :error="editorErrors.slug?.[0]" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
          <MInput :model-value="editing.seo?.title ?? ''" label="SEO başlığı" @update:model-value="setSeoTitle" />
          <MInput :model-value="editing.seo?.description ?? ''" label="SEO açıklaması" @update:model-value="setSeoDescription" />
        </div>
        <MediaImageInput
          :model-value="editing.seo?.og_image_url ?? ''"
          :media-id="editing.seo?.og_image_media_id ?? null"
          :url-editable="false"
          label="Paylaşım görseli (OG)"
          helper="Yalnızca sosyal medyada paylaşıldığında önizleme görseli olur; sayfanın hero alanında gösterilmez."
          @update:model-value="setSeoOgImageUrl"
          @update:media-id="setSeoOgImageMediaId"
        />

        <!-- BÖLÜMLER -->
        <div>
          <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-body-sm font-medium text-ink">Sayfa bölümleri</p>
            <div class="flex items-center gap-2">
              <select v-model="newSectionType" class="h-9 rounded-full border border-hairline-strong bg-canvas px-3 text-body-sm">
                <option v-for="type in SECTION_TYPES" :key="type.value" :value="type.value">{{ type.label }}</option>
              </select>
              <MButton variant="secondary" @click="addSection(newSectionType)">+ Bölüm</MButton>
            </div>
          </div>

          <ul class="mt-3 space-y-3">
            <li
              v-for="(section, index) in editing.sections"
              :key="section.id ?? index"
              class="rounded-xl border border-hairline-soft p-4"
              :class="{ 'opacity-60': !section.is_visible, 'ring-2 ring-brand-blue': dragIndex === index }"
              @dragover.prevent
              @drop="onDrop(index)"
            >
              <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="flex items-center gap-2 text-body-sm font-medium text-ink">
                  <span
                    draggable="true"
                    class="cursor-grab select-none text-stone"
                    title="Sürükleyerek sırala"
                    @dragstart="onDragStart(index, $event)"
                  >⠿</span>
                  {{ SECTION_TYPES.find((type) => type.value === section.type)?.label ?? section.type }}
                  <span class="text-caption font-normal text-stone">#{{ index + 1 }}</span>
                </p>
                <div class="flex items-center gap-2 text-caption">
                  <label class="flex items-center gap-1 text-steel">
                    <input v-model="section.is_visible" type="checkbox" class="size-4 rounded accent-brand-blue" /> görünür
                  </label>
                  <button type="button" class="text-steel" :disabled="index === 0" @click="moveSection(index, -1)">↑</button>
                  <button type="button" class="text-steel" :disabled="index === editing.sections.length - 1" @click="moveSection(index, 1)">↓</button>
                  <button type="button" class="text-coral-dark" @click="removeSection(index)">Kaldır</button>
                </div>
              </div>

              <div class="mt-3 grid gap-3">
                <template v-if="section.type === 'hero'">
                  <label class="block">
                    <span class="mb-1.5 block text-body-sm font-medium text-ink">Hero tipi</span>
                    <select :value="contentValue(section, 'variant')" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink" @change="setContent(section, 'variant', ($event.target as HTMLSelectElement).value)">
                      <option value="page">İç sayfa (kompakt)</option>
                      <option value="cinematic">Sinematik (tam ekran)</option>
                    </select>
                  </label>
                  <MediaImageInput
                    :model-value="contentValue(section, 'image')"
                    label="Hero görseli"
                    helper="Sayfanın hero alanında gösterilir. Bilgisayarınızdan dosya yükleyin veya medya kütüphanesinden seçin."
                    @update:model-value="setContent(section, 'image', $event)"
                  />
                  <MInput :model-value="contentValue(section, 'image_alt')" label="Hero görseli alt metni" @update:model-value="setContent(section, 'image_alt', $event)" />
                  <MInput :model-value="contentValue(section, 'eyebrow')" label="Üst etiket" @update:model-value="setContent(section, 'eyebrow', $event)" />
                  <div class="grid gap-3 sm:grid-cols-2">
                    <MInput :model-value="contentValue(section, 'heading')" label="Başlık" @update:model-value="setContent(section, 'heading', $event)" />
                    <MInput :model-value="contentValue(section, 'accent')" label="Vurgu satırı" @update:model-value="setContent(section, 'accent', $event)" />
                  </div>
                  <MInput :model-value="contentValue(section, 'subheading')" label="Alt başlık" @update:model-value="setContent(section, 'subheading', $event)" />
                  <div class="grid gap-3 sm:grid-cols-2">
                    <MInput :model-value="contentValue(section, 'cta_label')" label="Birincil buton" @update:model-value="setContent(section, 'cta_label', $event)" />
                    <MInput :model-value="contentValue(section, 'cta_url')" label="Birincil bağlantı" @update:model-value="setContent(section, 'cta_url', $event)" />
                    <MInput :model-value="contentValue(section, 'secondary_label')" label="İkincil buton" @update:model-value="setContent(section, 'secondary_label', $event)" />
                    <MInput :model-value="contentValue(section, 'secondary_url')" label="İkincil bağlantı" @update:model-value="setContent(section, 'secondary_url', $event)" />
                  </div>
                  <div class="grid gap-3 sm:grid-cols-2">
                    <MInput :model-value="contentValue(section, 'badge_one')" label="Rozet 1" @update:model-value="setContent(section, 'badge_one', $event)" />
                    <MInput :model-value="contentValue(section, 'badge_two')" label="Rozet 2" @update:model-value="setContent(section, 'badge_two', $event)" />
                  </div>
                  <label class="block">
                    <span class="mb-1.5 block text-body-sm font-medium text-ink">Alt bilgiler (her satır: değer | etiket)</span>
                    <textarea :value="itemsText(section, 'meta', ['value', 'label'])" rows="3" placeholder="Evde & merkezde | Hizmet modeli" class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-body-sm" @input="updateItems(section, 'meta', ($event.target as HTMLTextAreaElement).value, ['value', 'label'])"></textarea>
                  </label>
                </template>

                <template v-if="section.type === 'statement'">
                  <div class="grid gap-3 sm:grid-cols-2">
                    <MInput :model-value="contentValue(section, 'aside_label')" label="Kenar etiketi" @update:model-value="setContent(section, 'aside_label', $event)" />
                    <MInput :model-value="contentValue(section, 'aside_value')" label="Kenar değeri" @update:model-value="setContent(section, 'aside_value', $event)" />
                  </div>
                  <div class="grid gap-3 sm:grid-cols-2">
                    <MInput :model-value="contentValue(section, 'heading')" label="Metin" @update:model-value="setContent(section, 'heading', $event)" />
                    <MInput :model-value="contentValue(section, 'accent')" label="Vurgu (italik)" @update:model-value="setContent(section, 'accent', $event)" />
                  </div>
                  <MInput :model-value="contentValue(section, 'footer_text')" label="Alt metin" @update:model-value="setContent(section, 'footer_text', $event)" />
                  <div class="grid gap-3 sm:grid-cols-2">
                    <MInput :model-value="contentValue(section, 'footer_link_label')" label="Bağlantı yazısı" @update:model-value="setContent(section, 'footer_link_label', $event)" />
                    <MInput :model-value="contentValue(section, 'footer_link_url')" label="Bağlantı URL" @update:model-value="setContent(section, 'footer_link_url', $event)" />
                  </div>
                </template>

                <template v-if="['categories', 'featured_services', 'steps', 'team', 'membership', 'trust', 'services', 'faq', 'testimonials', 'contact', 'cta', 'rich_text', 'stats'].includes(section.type)">
                  <MInput :model-value="contentValue(section, 'eyebrow')" label="Üst etiket" @update:model-value="setContent(section, 'eyebrow', $event)" />
                  <MInput :model-value="contentValue(section, 'heading')" label="Başlık" @update:model-value="setContent(section, 'heading', $event)" />
                  <MInput :model-value="contentValue(section, 'subheading')" label="Alt başlık" @update:model-value="setContent(section, 'subheading', $event)" />
                </template>

                <template v-if="section.type === 'categories'">
                  <div class="grid gap-3 sm:grid-cols-2">
                    <MInput :model-value="contentValue(section, 'link_label')" label="Bağlantı yazısı" @update:model-value="setContent(section, 'link_label', $event)" />
                    <MInput :model-value="contentValue(section, 'link_url')" label="Bağlantı URL" @update:model-value="setContent(section, 'link_url', $event)" />
                  </div>
                  <p class="text-caption text-steel">Kategoriler hizmet kataloğundan gelir; Hizmetler modülünden yönetilir.</p>
                </template>

                <template v-if="section.type === 'featured_services'">
                  <MInput
                    :model-value="serviceIdsText(section)"
                    label="Hizmet ID'leri (virgülle)"
                    placeholder="12, 18, 24"
                    @update:model-value="updateServiceIds(section, $event)"
                  />
                  <p class="text-caption text-steel">Boş bırakılırsa katalogdaki "öne çıkan" hizmetler gösterilir.</p>
                </template>

                <template v-if="['steps', 'trust', 'stats'].includes(section.type)">
                  <label class="block">
                    <span class="mb-1.5 block text-body-sm font-medium text-ink">Maddeler (her satır: başlık/değer | açıklama/etiket)</span>
                    <textarea
                      :value="section.type === 'steps' ? itemsText(section, 'items', ['title', 'text']) : itemsText(section, 'items', ['value', 'label'])"
                      rows="5"
                      class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-body-sm"
                      @input="section.type === 'steps'
                        ? updateItems(section, 'items', ($event.target as HTMLTextAreaElement).value, ['title', 'text'])
                        : updateItems(section, 'items', ($event.target as HTMLTextAreaElement).value, ['value', 'label'])"
                    ></textarea>
                  </label>
                </template>

                <template v-if="section.type === 'steps'">
                  <div class="grid gap-3 sm:grid-cols-2">
                    <MInput :model-value="contentValue(section, 'link_label')" label="Bağlantı yazısı" @update:model-value="setContent(section, 'link_label', $event)" />
                    <MInput :model-value="contentValue(section, 'link_url')" label="Bağlantı URL" @update:model-value="setContent(section, 'link_url', $event)" />
                  </div>
                </template>

                <template v-if="section.type === 'team'">
                  <div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <span class="block text-body-sm font-medium text-ink">Ekip üyeleri</span>
                      <MButton variant="secondary" @click="addTeamMember(section)">+ Üye ekle</MButton>
                    </div>
                    <p class="mt-1 text-caption text-steel">Üye eklenirse ad, ünvan, biyografi ve fotoğraf kartları gösterilir. Boş bırakılırsa aşağıdaki uzmanlık alanları listelenir.</p>
                    <ul v-if="teamMembers(section).length" class="mt-3 space-y-3">
                      <li v-for="(member, index) in teamMembers(section)" :key="index" class="rounded-xl border border-hairline-soft bg-canvas p-3">
                        <div class="flex items-center justify-between gap-2">
                          <span class="text-caption font-medium text-steel">Üye #{{ index + 1 }}</span>
                          <button type="button" class="text-caption text-coral-dark" @click="removeTeamMember(section, index)">Kaldır</button>
                        </div>
                        <div class="mt-2 grid gap-3 sm:grid-cols-2">
                          <MInput :model-value="member.name ?? ''" label="Ad soyad" @update:model-value="setTeamMemberField(section, index, 'name', $event)" />
                          <MInput :model-value="member.title ?? ''" label="Ünvan" @update:model-value="setTeamMemberField(section, index, 'title', $event)" />
                        </div>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                          <MInput :model-value="member.bio ?? ''" label="Kısa biyografi" @update:model-value="setTeamMemberField(section, index, 'bio', $event)" />
                          <MInput :model-value="member.service ?? ''" label="İlgili hizmet / uzmanlık" @update:model-value="setTeamMemberField(section, index, 'service', $event)" />
                        </div>
                        <MediaImageInput
                          class="mt-3"
                          :model-value="member.photo ?? ''"
                          label="Fotoğraf"
                          @update:model-value="setTeamMemberField(section, index, 'photo', $event)"
                        />
                      </li>
                    </ul>
                  </div>
                  <label class="block">
                    <span class="mb-1.5 block text-body-sm font-medium text-ink">Uzmanlık alanları (ad | açıklama)</span>
                    <textarea :value="itemsText(section, 'disciplines', ['name', 'description'])" rows="5" class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-body-sm" @input="updateItems(section, 'disciplines', ($event.target as HTMLTextAreaElement).value, ['name', 'description'])"></textarea>
                  </label>
                </template>

                <template v-if="section.type === 'membership'">
                  <label class="block">
                    <span class="mb-1.5 block text-body-sm font-medium text-ink">Planlar (ad | alt başlık | fiyat | not | rozet | tema | buton | URL | özellikler)</span>
                    <textarea :value="plansText(section)" rows="6" placeholder="Plus | Üyelere özel | Bilgi alın | Koşullar için bize ulaşın | | light | Bilgi alın | /site/iletisim | Özellik 1; Özellik 2" class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-body-sm" @input="updatePlans(section, ($event.target as HTMLTextAreaElement).value)"></textarea>
                    <span class="mt-1 block text-caption text-steel">Tema: light veya dark. Özellikler noktalı virgülle ayrılır.</span>
                  </label>
                </template>

                <template v-if="section.type === 'services'">
                  <label class="flex items-center gap-2 text-body-sm text-ink">
                    <input :checked="Boolean(section.content.show_chart)" type="checkbox" class="size-4 accent-brand-blue" @change="setContent(section, 'show_chart', ($event.target as HTMLInputElement).checked)" />
                    Kategori dağılım grafiğini göster
                  </label>
                  <MInput :model-value="contentValue(section, 'chart_heading')" label="Grafik başlığı" @update:model-value="setContent(section, 'chart_heading', $event)" />
                </template>

                <template v-if="['rich_text', 'services'].includes(section.type)">
                  <label class="block">
                    <span class="mb-1.5 block text-body-sm font-medium text-ink">Arka plan</span>
                    <select :value="contentValue(section, 'tone')" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink" @change="setContent(section, 'tone', ($event.target as HTMLSelectElement).value)">
                      <option value="ivory">Fildişi</option>
                      <option value="cream">Krem</option>
                      <option value="sage">Adaçayı</option>
                    </select>
                  </label>
                </template>

                <template v-if="section.type === 'rich_text'">
                  <label class="block">
                    <span class="mb-1.5 block text-body-sm font-medium text-ink">İçerik (güvenli HTML: p, strong, em, ul, li, a, h2-h4)</span>
                    <textarea :value="contentValue(section, 'body_html')" rows="6" class="w-full rounded-lg border border-hairline-strong px-3 py-2 font-mono text-body-sm" @input="setContent(section, 'body_html', ($event.target as HTMLTextAreaElement).value)"></textarea>
                  </label>
                  <MediaImageInput
                    :model-value="contentValue(section, 'image')"
                    label="Görsel"
                    helper="Bilgisayarınızdan dosya yükleyin veya medya kütüphanesinden seçin."
                    @update:model-value="setContent(section, 'image', $event)"
                  />
                  <MInput :model-value="contentValue(section, 'image_alt')" label="Görsel alt metni" @update:model-value="setContent(section, 'image_alt', $event)" />
                  <div class="grid gap-3 sm:grid-cols-2">
                    <MInput :model-value="contentValue(section, 'image_caption')" label="Görsel açıklaması" @update:model-value="setContent(section, 'image_caption', $event)" />
                    <label class="block">
                      <span class="mb-1.5 block text-body-sm font-medium text-ink">Hizalama</span>
                      <select :value="contentValue(section, 'align')" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink" @change="setContent(section, 'align', ($event.target as HTMLSelectElement).value)">
                        <option value="left">Sol</option>
                        <option value="center">Orta</option>
                      </select>
                    </label>
                  </div>
                </template>

                <template v-if="section.type === 'cta'">
                  <div class="grid gap-3 sm:grid-cols-2">
                    <MInput :model-value="contentValue(section, 'cta_label')" label="Birincil buton" @update:model-value="setContent(section, 'cta_label', $event)" />
                    <MInput :model-value="contentValue(section, 'cta_url')" label="Birincil bağlantı" @update:model-value="setContent(section, 'cta_url', $event)" />
                    <MInput :model-value="contentValue(section, 'secondary_label')" label="İkincil buton" @update:model-value="setContent(section, 'secondary_label', $event)" />
                    <MInput :model-value="contentValue(section, 'secondary_url')" label="İkincil bağlantı" @update:model-value="setContent(section, 'secondary_url', $event)" />
                  </div>
                </template>
              </div>
            </li>
            <li v-if="editing.sections.length === 0" class="text-body-sm text-steel">Bölüm yok. Yukarıdan ekleyin.</li>
          </ul>
        </div>

        <!-- SÜRÜMLER -->
        <div>
          <p class="text-body-sm font-medium text-ink">Sürüm geçmişi</p>
          <ul class="mt-2 max-h-40 space-y-1 overflow-y-auto">
            <li v-for="revision in revisions" :key="revision.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-surface px-3 py-2 text-caption">
              <span class="text-steel">
                #{{ revision.id }} · {{ revision.note ?? '—' }} · {{ revision.created_by ?? 'sistem' }} ·
                {{ revision.created_at ? new Date(revision.created_at).toLocaleString('tr-TR') : '' }}
              </span>
              <button type="button" class="font-medium text-brand-blue" @click="restoreRevision(revision)">Geri yükle</button>
            </li>
            <li v-if="revisions.length === 0" class="text-caption text-steel">Sürüm yok.</li>
          </ul>
        </div>
      </div>

      <template #footer>
        <div class="flex flex-wrap items-center justify-end gap-3">
          <button type="button" class="mr-auto text-body-sm font-medium text-coral-dark" @click="deletePage">Sayfayı sil</button>
          <MButton v-if="editing?.status !== 'published' && editing?.status !== 'scheduled'" variant="secondary" @click="publishPage(null)">Yayınla</MButton>
          <MButton v-if="editing?.status === 'published' || editing?.status === 'scheduled'" variant="secondary" @click="unpublishPage">Yayından al</MButton>
          <MButton variant="primary" :loading="saving" @click="savePage">Kaydet</MButton>
        </div>
      </template>
    </MModal>
  </div>
</template>
