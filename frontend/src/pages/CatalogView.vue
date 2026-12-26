<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import MediaGalleryInput from '../components/Cms/MediaGalleryInput.vue'
import MediaImageInput from '../components/Cms/MediaImageInput.vue'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MInput from '../components/ui/MInput.vue'
import MModal from '../components/ui/MModal.vue'
import { ApiError, api } from '../services/api'
import { useAuthStore } from '../stores/auth'

interface ServiceCategory {
  id: number
  name: string
  slug: string
  description: string | null
  image: string | null
  sort_order: number
  is_active: boolean
}

interface ServiceItem {
  id: number
  code: string
  slug: string | null
  name: string
  description: string | null
  short_description: string | null
  full_description: string | null
  featured_image: string | null
  gallery: string[] | null
  seo_title: string | null
  seo_description: string | null
  duration_minutes: number
  is_bookable: boolean
  is_active: boolean
  is_featured: boolean
  sort_order: number
  cta_label: string | null
  cta_url: string | null
  category: { id: number; name: string } | null
}

interface TestCategory {
  id: number
  name: string
}

interface LaboratoryTestItem {
  id: number
  code: string
  name: string
  is_active: boolean
  is_approved: boolean
  category: { id: number; name: string } | null
}

interface SpecimenTypeItem {
  id: number
  code: string
  name: string
  is_active: boolean
}

interface TestPanelItem {
  id: number
  name: string
  code: string
  is_approved: boolean
  tests: { id: number; name: string }[]
}

const auth = useAuthStore()

const tab = ref<'services' | 'tests' | 'specimens' | 'panels'>('services')

const canManageServices = computed(() => auth.hasPermission('services.manage'))
const canManageLab = computed(() => auth.hasPermission('services.lab.manage'))
const editableCategories = computed(() => serviceCategories.value.filter((category) => category.slug !== 'eski-sistem-hizmetleri'))

const services = ref<ServiceItem[]>([])
const serviceCategories = ref<ServiceCategory[]>([])
const tests = ref<LaboratoryTestItem[]>([])
const testCategories = ref<TestCategory[]>([])
const specimenTypes = ref<SpecimenTypeItem[]>([])
const panels = ref<TestPanelItem[]>([])
const loading = ref(true)
const error = ref<string | null>(null)

// --- Hizmet formu ---
const serviceModal = ref(false)
const editingServiceId = ref<number | null>(null)
const serviceForm = reactive({
  category_id: '',
  code: '',
  slug: '',
  name: '',
  short_description: '',
  full_description: '',
  featured_image: '',
  gallery: [] as string[],
  seo_title: '',
  seo_description: '',
  duration_minutes: '30',
  is_bookable: true,
  is_featured: false,
  sort_order: '0',
  cta_label: '',
  cta_url: '',
  price: '',
})
const serviceErrors = ref<Record<string, string[]>>({})
const newCategoryName = ref('')
const addingCategory = ref(false)

// --- Tahlil formu ---
const testModal = ref(false)
const testForm = reactive({
  category_id: '',
  code: '',
  name: '',
  description: '',
  specimen_type_ids: [] as number[],
  instruction: '',
})
const testErrors = ref<Record<string, string[]>>({})

// --- Numune türü formu ---
const specimenModal = ref(false)
const specimenForm = reactive({ code: '', name: '' })
const specimenErrors = ref<Record<string, string[]>>({})

// --- Panel formu ---
const panelModal = ref(false)
const panelForm = reactive({ name: '', code: '', test_ids: [] as number[] })
const panelErrors = ref<Record<string, string[]>>({})

async function loadAll(): Promise<void> {
  loading.value = true
  error.value = null

  try {
    const [s, sc, t, tc, st, p] = await Promise.all([
      api.get<{ data: ServiceItem[] }>('/services'),
      api.get<{ data: ServiceCategory[] }>('/service-categories'),
      api.get<{ data: LaboratoryTestItem[] }>('/laboratory/tests'),
      api.get<{ data: TestCategory[] }>('/laboratory/test-categories'),
      api.get<{ data: SpecimenTypeItem[] }>('/laboratory/specimen-types'),
      api.get<{ data: TestPanelItem[] }>('/laboratory/test-panels'),
    ])
    services.value = s.data
    serviceCategories.value = sc.data
    tests.value = t.data
    testCategories.value = tc.data
    specimenTypes.value = st.data
    panels.value = p.data
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Katalog yüklenemedi.'
  } finally {
    loading.value = false
  }
}

async function saveService(): Promise<void> {
  serviceErrors.value = {}

  const payload = {
    category_id: serviceForm.category_id || null,
    code: serviceForm.code,
    slug: serviceForm.slug || null,
    name: serviceForm.name,
    short_description: serviceForm.short_description || null,
    full_description: serviceForm.full_description || null,
    featured_image: serviceForm.featured_image || null,
    gallery: serviceForm.gallery,
    seo_title: serviceForm.seo_title || null,
    seo_description: serviceForm.seo_description || null,
    duration_minutes: Number(serviceForm.duration_minutes),
    is_bookable: serviceForm.is_bookable,
    is_featured: serviceForm.is_featured,
    sort_order: Number(serviceForm.sort_order || 0),
    cta_label: serviceForm.cta_label || null,
    cta_url: serviceForm.cta_url || null,
  }

  try {
    let serviceId = editingServiceId.value

    if (serviceId) {
      await api.patch(`/services/${serviceId}`, payload)
    } else {
      const response = await api.post<{ data: ServiceItem }>('/services', payload)
      serviceId = response.data.id
    }

    if (serviceForm.price !== '' && canManageServices.value && serviceId) {
      await api.post(`/services/${serviceId}/prices`, {
        amount: Number(serviceForm.price),
        currency: 'TRY',
      })
    }

    serviceModal.value = false
    editingServiceId.value = null
    await loadAll()
  } catch (err) {
    if (err instanceof ApiError) {
      serviceErrors.value = err.errors
    }
  }
}

function slugify(value: string): string {
  const map: Record<string, string> = { ı: 'i', ş: 's', ğ: 'g', ü: 'u', ö: 'o', ç: 'c', İ: 'i' }
  return value
    .split('')
    .map((char) => map[char] ?? char)
    .join('')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '')
}

async function addCategory(): Promise<void> {
  const name = newCategoryName.value.trim()
  if (!name) return
  addingCategory.value = true

  try {
    await api.post('/service-categories', { name, slug: slugify(name), is_active: true })
    newCategoryName.value = ''
    await loadAll()
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Kategori eklenemedi.'
  } finally {
    addingCategory.value = false
  }
}

/* ---------------- Kategori düzenleme ---------------- */
const categoryModal = ref(false)
const categoryErrors = ref<Record<string, string[]>>({})
const editingCategoryId = ref<number | null>(null)
const savingCategory = ref(false)
const categoryForm = reactive({
  name: '',
  slug: '',
  description: '',
  image: '',
  sort_order: '0',
  is_active: true,
})

function resetCategoryForm(): void {
  editingCategoryId.value = null
  Object.assign(categoryForm, { name: '', slug: '', description: '', image: '', sort_order: '0', is_active: true })
  categoryErrors.value = {}
}

function openCategoryEditor(category?: ServiceCategory): void {
  if (!category) {
    resetCategoryForm()
    return
  }
  editingCategoryId.value = category.id
  Object.assign(categoryForm, {
    name: category.name,
    slug: category.slug,
    description: category.description ?? '',
    image: category.image ?? '',
    sort_order: String(category.sort_order ?? 0),
    is_active: category.is_active,
  })
  categoryErrors.value = {}
}

function onCategoryNameInput(): void {
  if (!editingCategoryId.value) {
    categoryForm.slug = slugify(categoryForm.name)
  }
}

async function saveCategory(): Promise<void> {
  categoryErrors.value = {}
  savingCategory.value = true

  const payload = {
    name: categoryForm.name,
    slug: categoryForm.slug || slugify(categoryForm.name),
    description: categoryForm.description || null,
    image: categoryForm.image || null,
    sort_order: Number(categoryForm.sort_order || 0),
    is_active: categoryForm.is_active,
  }

  try {
    if (editingCategoryId.value) {
      await api.patch(`/service-categories/${editingCategoryId.value}`, payload)
    } else {
      await api.post('/service-categories', payload)
    }
    categoryModal.value = false
    await loadAll()
  } catch (err) {
    if (err instanceof ApiError) {
      categoryErrors.value = err.errors
      if (Object.keys(err.errors).length === 0) error.value = err.message
    }
  } finally {
    savingCategory.value = false
  }
}

async function saveTest(): Promise<void> {
  testErrors.value = {}

  try {
    await api.post('/laboratory/tests', {
      category_id: testForm.category_id || null,
      code: testForm.code,
      name: testForm.name,
      description: testForm.description || null,
      specimen_type_ids: testForm.specimen_type_ids,
      preparation_instructions: testForm.instruction.trim()
        ? [{ instruction: testForm.instruction.trim() }]
        : [],
    })
    testModal.value = false
    await loadAll()
  } catch (err) {
    if (err instanceof ApiError) {
      testErrors.value = err.errors
    }
  }
}

async function saveSpecimen(): Promise<void> {
  specimenErrors.value = {}

  try {
    await api.post('/laboratory/specimen-types', { ...specimenForm })
    specimenModal.value = false
    await loadAll()
  } catch (err) {
    if (err instanceof ApiError) {
      specimenErrors.value = err.errors
    }
  }
}

async function savePanel(): Promise<void> {
  panelErrors.value = {}

  try {
    await api.post('/laboratory/test-panels', { ...panelForm })
    panelModal.value = false
    await loadAll()
  } catch (err) {
    if (err instanceof ApiError) {
      panelErrors.value = err.errors
    }
  }
}

async function approveTest(test: LaboratoryTestItem): Promise<void> {
  await api.post(`/laboratory/tests/${test.id}/approve`)
  await loadAll()
}

async function approvePanel(panel: TestPanelItem): Promise<void> {
  await api.post(`/laboratory/test-panels/${panel.id}/approve`)
  await loadAll()
}

function openServiceModal(service?: ServiceItem): void {
  editingServiceId.value = service?.id ?? null

  Object.assign(serviceForm, {
    category_id: service?.category?.id ? String(service.category.id) : '',
    code: service?.code ?? '',
    slug: service?.slug ?? '',
    name: service?.name ?? '',
    short_description: service?.short_description ?? '',
    full_description: service?.full_description ?? '',
    featured_image: service?.featured_image ?? '',
    gallery: [...(service?.gallery ?? [])],
    seo_title: service?.seo_title ?? '',
    seo_description: service?.seo_description ?? '',
    duration_minutes: String(service?.duration_minutes ?? '30'),
    is_bookable: service?.is_bookable ?? true,
    is_featured: service?.is_featured ?? false,
    sort_order: String(service?.sort_order ?? '0'),
    cta_label: service?.cta_label ?? '',
    cta_url: service?.cta_url ?? '',
    price: '',
  })

  serviceErrors.value = {}
  serviceModal.value = true
}

function openTestModal(): void {
  Object.assign(testForm, { category_id: '', code: '', name: '', description: '', specimen_type_ids: [], instruction: '' })
  testErrors.value = {}
  testModal.value = true
}

function openSpecimenModal(): void {
  Object.assign(specimenForm, { code: '', name: '' })
  specimenErrors.value = {}
  specimenModal.value = true
}

function openPanelModal(): void {
  Object.assign(panelForm, { name: '', code: '', test_ids: [] })
  panelErrors.value = {}
  panelModal.value = true
}

function toggleId(list: number[], id: number): void {
  const index = list.indexOf(id)
  if (index >= 0) {
    list.splice(index, 1)
  } else {
    list.push(id)
  }
}

onMounted(loadAll)
</script>

<template>
  <div class="py-8">
    <h1 class="text-heading-2 text-ink">Katalog</h1>
    <p class="mt-1 text-body-sm text-steel">Hizmetler ve laboratuvar kataloğu. Tahliller ancak onaylandıktan sonra taleplerde kullanılabilir.</p>

    <div class="mt-6 flex flex-wrap gap-2">
      <button
        v-for="t in (['services', 'tests', 'specimens', 'panels'] as const)"
        :key="t"
        type="button"
        class="rounded-full px-3 py-1.5 text-body-sm font-medium transition-colors"
        :class="tab === t ? 'bg-primary text-on-primary' : 'border border-hairline bg-canvas text-steel'"
        @click="tab = t"
      >
        {{ { services: 'Hizmetler', tests: 'Tahliller', specimens: 'Numune Türleri', panels: 'Paneller' }[t] }}
      </button>
    </div>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>
    <p v-if="loading" class="mt-8 text-body-sm text-stone">Yükleniyor…</p>

    <!-- HİZMETLER -->
    <template v-if="!loading && tab === 'services'">
      <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
        <form v-if="canManageServices" class="flex flex-wrap items-center gap-2" @submit.prevent="addCategory">
          <input v-model="newCategoryName" type="text" placeholder="Yeni kategori adı" class="h-10 w-56 rounded-lg border border-hairline bg-surface px-3 text-body-sm" />
          <MButton variant="secondary" type="submit" :loading="addingCategory" :disabled="!newCategoryName.trim()">+ Kategori</MButton>
        </form>
        <div class="flex flex-wrap items-center gap-2">
          <MButton v-if="canManageServices" variant="secondary" @click="resetCategoryForm(); categoryModal = true">Kategoriler</MButton>
          <MButton v-if="canManageServices" variant="primary" @click="openServiceModal()">+ Hizmet Ekle</MButton>
        </div>
      </div>
      <div class="mt-4 overflow-x-auto rounded-xl border border-hairline bg-canvas">
        <table class="w-full min-w-[760px] text-left">
          <thead>
            <tr class="border-b border-hairline-soft text-micro-uppercase text-stone">
              <th class="px-4 py-3">Kod</th>
              <th class="px-4 py-3">Ad</th>
              <th class="px-4 py-3">Kategori</th>
              <th class="px-4 py-3">Süre</th>
              <th class="px-4 py-3">Durum</th>
              <th class="px-4 py-3">Vitrin</th>
              <th class="px-4 py-3" />
            </tr>
          </thead>
          <tbody>
            <tr v-for="service in services" :key="service.id" class="border-b border-hairline-soft last:border-0">
              <td class="px-4 py-3 text-body-sm text-steel">{{ service.code }}</td>
              <td class="px-4 py-3 text-body-sm font-medium text-ink">{{ service.name }}</td>
              <td class="px-4 py-3 text-body-sm text-steel">{{ service.category?.name ?? '—' }}</td>
              <td class="px-4 py-3 text-body-sm text-steel">{{ service.duration_minutes }} dk</td>
              <td class="px-4 py-3">
                <MBadge v-if="!service.is_active" variant="neutral">Pasif</MBadge>
                <MBadge v-else-if="service.is_bookable" variant="success">Randevuya açık</MBadge>
                <MBadge v-else variant="neutral">Randevuya kapalı</MBadge>
              </td>
              <td class="px-4 py-3">
                <MBadge v-if="service.is_featured" variant="purple">Öne çıkan</MBadge>
                <span v-else class="text-caption text-stone">—</span>
              </td>
              <td class="px-4 py-3 text-right">
                <button v-if="canManageServices" type="button" class="text-body-sm font-medium text-brand-blue" @click="openServiceModal(service)">Düzenle</button>
              </td>
            </tr>
            <tr v-if="services.length === 0">
              <td colspan="7" class="px-4 py-6 text-center text-body-sm text-steel">Hizmet eklenmemiş.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- TAHLİLLER -->
    <template v-if="!loading && tab === 'tests'">
      <div class="mt-6 flex justify-end">
        <MButton v-if="canManageLab" variant="primary" @click="openTestModal">+ Tahlil Ekle</MButton>
      </div>
      <div class="mt-4 overflow-x-auto rounded-xl border border-hairline bg-canvas">
        <table class="w-full min-w-[640px] text-left">
          <thead>
            <tr class="border-b border-hairline-soft text-micro-uppercase text-stone">
              <th class="px-4 py-3">Kod</th>
              <th class="px-4 py-3">Ad</th>
              <th class="px-4 py-3">Kategori</th>
              <th class="px-4 py-3">Onay</th>
              <th class="px-4 py-3" />
            </tr>
          </thead>
          <tbody>
            <tr v-for="test in tests" :key="test.id" class="border-b border-hairline-soft last:border-0">
              <td class="px-4 py-3 text-body-sm text-steel">{{ test.code }}</td>
              <td class="px-4 py-3 text-body-sm font-medium text-ink">{{ test.name }}</td>
              <td class="px-4 py-3 text-body-sm text-steel">{{ test.category?.name ?? '—' }}</td>
              <td class="px-4 py-3">
                <MBadge :variant="test.is_approved ? 'success' : 'yellow'">
                  {{ test.is_approved ? 'Onaylı' : 'Onaysız' }}
                </MBadge>
              </td>
              <td class="px-4 py-3 text-right">
                <button
                  v-if="canManageLab && !test.is_approved"
                  type="button"
                  class="text-body-sm font-medium text-brand-blue"
                  @click="approveTest(test)"
                >
                  Onayla
                </button>
              </td>
            </tr>
            <tr v-if="tests.length === 0">
              <td colspan="5" class="px-4 py-6 text-center text-body-sm text-steel">Tahlil eklenmemiş.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- NUMUNE TÜRLERİ -->
    <template v-if="!loading && tab === 'specimens'">
      <div class="mt-6 flex justify-end">
        <MButton v-if="canManageLab" variant="primary" @click="openSpecimenModal">+ Numune Türü Ekle</MButton>
      </div>
      <div class="mt-4 overflow-x-auto rounded-xl border border-hairline bg-canvas">
        <table class="w-full min-w-[480px] text-left">
          <thead>
            <tr class="border-b border-hairline-soft text-micro-uppercase text-stone">
              <th class="px-4 py-3">Kod</th>
              <th class="px-4 py-3">Ad</th>
              <th class="px-4 py-3">Durum</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="type in specimenTypes" :key="type.id" class="border-b border-hairline-soft last:border-0">
              <td class="px-4 py-3 text-body-sm text-steel">{{ type.code }}</td>
              <td class="px-4 py-3 text-body-sm font-medium text-ink">{{ type.name }}</td>
              <td class="px-4 py-3">
                <MBadge :variant="type.is_active ? 'success' : 'neutral'">{{ type.is_active ? 'Aktif' : 'Pasif' }}</MBadge>
              </td>
            </tr>
            <tr v-if="specimenTypes.length === 0">
              <td colspan="3" class="px-4 py-6 text-center text-body-sm text-steel">Numune türü eklenmemiş.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- PANELLER -->
    <template v-if="!loading && tab === 'panels'">
      <div class="mt-6 flex justify-end">
        <MButton v-if="canManageLab" variant="primary" @click="openPanelModal">+ Panel Ekle</MButton>
      </div>
      <div class="mt-4 overflow-x-auto rounded-xl border border-hairline bg-canvas">
        <table class="w-full min-w-[560px] text-left">
          <thead>
            <tr class="border-b border-hairline-soft text-micro-uppercase text-stone">
              <th class="px-4 py-3">Kod</th>
              <th class="px-4 py-3">Ad</th>
              <th class="px-4 py-3">Tahliller</th>
              <th class="px-4 py-3">Onay</th>
              <th class="px-4 py-3" />
            </tr>
          </thead>
          <tbody>
            <tr v-for="panel in panels" :key="panel.id" class="border-b border-hairline-soft last:border-0">
              <td class="px-4 py-3 text-body-sm text-steel">{{ panel.code }}</td>
              <td class="px-4 py-3 text-body-sm font-medium text-ink">{{ panel.name }}</td>
              <td class="px-4 py-3 text-body-sm text-steel">{{ panel.tests.map((t) => t.name).join(', ') || '—' }}</td>
              <td class="px-4 py-3">
                <MBadge :variant="panel.is_approved ? 'success' : 'yellow'">
                  {{ panel.is_approved ? 'Onaylı' : 'Onaysız' }}
                </MBadge>
              </td>
              <td class="px-4 py-3 text-right">
                <button
                  v-if="canManageLab && !panel.is_approved"
                  type="button"
                  class="text-body-sm font-medium text-brand-blue"
                  @click="approvePanel(panel)"
                >
                  Onayla
                </button>
              </td>
            </tr>
            <tr v-if="panels.length === 0">
              <td colspan="5" class="px-4 py-6 text-center text-body-sm text-steel">Panel eklenmemiş.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- Kategori düzenleme modalı -->
    <MModal :open="categoryModal" title="Hizmet Kategorileri" wide @close="categoryModal = false">
      <div class="space-y-4">
        <ul class="grid gap-2 sm:grid-cols-2">
          <li
            v-for="category in editableCategories"
            :key="category.id"
            class="flex items-center justify-between gap-2 rounded-lg border border-hairline-soft bg-canvas px-3 py-2"
            :class="{ 'border-brand-blue': editingCategoryId === category.id }"
          >
            <span class="flex min-w-0 items-center gap-2">
              <img v-if="category.image" :src="category.image" alt="" class="size-9 shrink-0 rounded-lg object-cover" />
              <span class="truncate text-body-sm font-medium text-ink">{{ category.name }}</span>
            </span>
            <button type="button" class="shrink-0 text-caption font-medium text-brand-blue" @click="openCategoryEditor(category)">Düzenle</button>
          </li>
        </ul>

        <form class="space-y-3 rounded-xl border border-hairline-soft p-3" @submit.prevent="saveCategory">
          <div class="flex items-center justify-between gap-2">
            <p class="text-body-sm font-medium text-ink">{{ editingCategoryId ? 'Kategoriyi düzenle' : 'Yeni kategori' }}</p>
            <button v-if="editingCategoryId" type="button" class="text-caption font-medium text-brand-blue" @click="resetCategoryForm">Yeni kategori ekle</button>
          </div>
          <div class="grid gap-3 sm:grid-cols-2">
            <MInput v-model="categoryForm.name" label="Kategori adı" required :error="categoryErrors.name?.[0]" @update:model-value="onCategoryNameInput" />
            <MInput v-model="categoryForm.slug" label="Slug" required :error="categoryErrors.slug?.[0]" />
          </div>
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Açıklama</span>
            <textarea v-model="categoryForm.description" rows="2" class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-body-sm"></textarea>
          </label>
          <MediaImageInput v-model="categoryForm.image" label="Kategori görseli" helper="Kategori sayfasında ve ana sayfadaki kategori listesinde gösterilir." :error="categoryErrors.image?.[0]" />
          <div class="flex flex-wrap items-end gap-4">
            <label class="flex items-center gap-2 pb-3 text-body-sm text-ink">
              <input v-model="categoryForm.is_active" type="checkbox" class="size-4 accent-brand-blue" /> Aktif
            </label>
            <MInput v-model="categoryForm.sort_order" label="Sıra" type="number" class="w-28" />
          </div>
          <div class="flex justify-end">
            <MButton variant="primary" type="submit" :loading="savingCategory">Kaydet</MButton>
          </div>
        </form>
      </div>
    </MModal>

    <!-- Hizmet ekleme modalı -->
    <MModal :open="serviceModal" :title="editingServiceId ? 'Hizmeti Düzenle' : 'Yeni Hizmet'" wide @close="serviceModal = false">
      <form id="service-form" class="space-y-4" novalidate @submit.prevent="saveService">
        <div class="grid gap-4 sm:grid-cols-2">
          <MInput v-model="serviceForm.name" label="Ad" required :error="serviceErrors.name?.[0]" />
          <MInput v-model="serviceForm.code" label="Kod" required :error="serviceErrors.code?.[0]" />
          <MInput v-model="serviceForm.slug" label="Slug (boşsa addan üretilir)" placeholder="online-doktor" :error="serviceErrors.slug?.[0]" />
          <label class="block">
            <span class="mb-1.5 block text-body-sm font-medium text-ink">Kategori</span>
            <select v-model="serviceForm.category_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
              <option value="">Kategorisiz</option>
              <option v-for="category in serviceCategories" :key="category.id" :value="String(category.id)">{{ category.name }}</option>
            </select>
          </label>
          <MInput v-model.number="serviceForm.duration_minutes" label="Süre (dakika)" type="number" required :error="serviceErrors.duration_minutes?.[0]" />
          <MInput v-model.number="serviceForm.sort_order" label="Sıra" type="number" />
        </div>

        <MInput v-model="serviceForm.short_description" label="Kısa açıklama (kart ve özet)" :error="serviceErrors.short_description?.[0]" />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Detay açıklaması (güvenli HTML)</span>
          <textarea v-model="serviceForm.full_description" rows="5" class="w-full rounded-lg border border-hairline-strong px-3 py-2 font-mono text-body-sm"></textarea>
        </label>

        <MediaImageInput
          v-model="serviceForm.featured_image"
          label="Öne çıkan görsel"
          helper="Hizmet sayfasında ve öne çıkan hizmet kartlarında gösterilir."
          :error="serviceErrors.featured_image?.[0]"
        />
        <MediaGalleryInput
          v-model="serviceForm.gallery"
          label="Galeri"
          helper="Hizmet sayfasında galeri olarak listelenir."
          :error="serviceErrors.gallery?.[0]"
        />
        <MInput v-model="serviceForm.price" label="Fiyat (TL, opsiyonel)" type="number" :error="serviceErrors.amount?.[0]" />

        <div class="grid gap-4 sm:grid-cols-2">
          <MInput v-model="serviceForm.seo_title" label="SEO başlığı" />
          <MInput v-model="serviceForm.seo_description" label="SEO açıklaması" />
          <MInput v-model="serviceForm.cta_label" label="CTA yazısı" placeholder="Randevu / bilgi al" />
          <MInput v-model="serviceForm.cta_url" label="CTA bağlantısı" />
        </div>

        <div class="flex flex-wrap gap-5">
          <label class="flex items-center gap-2 text-body-sm text-ink">
            <input v-model="serviceForm.is_bookable" type="checkbox" class="size-4 rounded accent-brand-blue" />
            Randevuya açık
          </label>
          <label class="flex items-center gap-2 text-body-sm text-ink">
            <input v-model="serviceForm.is_featured" type="checkbox" class="size-4 rounded accent-brand-blue" />
            Öne çıkan hizmet
          </label>
        </div>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="serviceModal = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="service-form">Kaydet</MButton>
        </div>
      </template>
    </MModal>

    <!-- Tahlil ekleme modalı -->
    <MModal :open="testModal" title="Yeni Tahlil" @close="testModal = false">
      <form id="test-form" class="space-y-4" novalidate @submit.prevent="saveTest">
        <MInput v-model="testForm.name" label="Ad" required :error="testErrors.name?.[0]" />
        <MInput v-model="testForm.code" label="Kod" required :error="testErrors.code?.[0]" />
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Kategori</span>
          <select v-model="testForm.category_id" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
            <option value="">Kategorisiz</option>
            <option v-for="category in testCategories" :key="category.id" :value="category.id">{{ category.name }}</option>
          </select>
        </label>
        <MInput v-model="testForm.description" label="Açıklama" />
        <fieldset>
          <legend class="mb-1.5 block text-body-sm font-medium text-ink">Numune gereksinimleri</legend>
          <div v-if="specimenTypes.length" class="flex flex-wrap gap-2">
            <label v-for="type in specimenTypes" :key="type.id" class="flex items-center gap-1.5 rounded-full border border-hairline px-3 py-1.5 text-body-sm text-ink">
              <input
                type="checkbox"
                :checked="testForm.specimen_type_ids.includes(type.id)"
                class="size-4 rounded accent-brand-blue"
                @change="toggleId(testForm.specimen_type_ids, type.id)"
              />
              {{ type.name }}
            </label>
          </div>
          <p v-else class="text-body-sm text-steel">Önce numune türü ekleyin (Numune Türleri sekmesi).</p>
        </fieldset>
        <MInput v-model="testForm.instruction" label="Hazırlık talimatı" placeholder="Örn. 8-12 saat açlık gerekir." />
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="testModal = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="test-form">Kaydet</MButton>
        </div>
      </template>
    </MModal>

    <!-- Numune türü modalı -->
    <MModal :open="specimenModal" title="Yeni Numune Türü" @close="specimenModal = false">
      <form id="specimen-form" class="space-y-4" novalidate @submit.prevent="saveSpecimen">
        <MInput v-model="specimenForm.name" label="Ad" required :error="specimenErrors.name?.[0]" />
        <MInput v-model="specimenForm.code" label="Kod" required :error="specimenErrors.code?.[0]" />
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="specimenModal = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="specimen-form">Kaydet</MButton>
        </div>
      </template>
    </MModal>

    <!-- Panel modalı -->
    <MModal :open="panelModal" title="Yeni Panel" @close="panelModal = false">
      <form id="panel-form" class="space-y-4" novalidate @submit.prevent="savePanel">
        <MInput v-model="panelForm.name" label="Ad" required :error="panelErrors.name?.[0]" />
        <MInput v-model="panelForm.code" label="Kod" required :error="panelErrors.code?.[0]" />
        <fieldset>
          <legend class="mb-1.5 block text-body-sm font-medium text-ink">Tahliller</legend>
          <div v-if="tests.length" class="flex max-h-48 flex-wrap gap-2 overflow-y-auto">
            <label v-for="test in tests" :key="test.id" class="flex items-center gap-1.5 rounded-full border border-hairline px-3 py-1.5 text-body-sm text-ink">
              <input
                type="checkbox"
                :checked="panelForm.test_ids.includes(test.id)"
                class="size-4 rounded accent-brand-blue"
                @change="toggleId(panelForm.test_ids, test.id)"
              />
              {{ test.name }}
            </label>
          </div>
          <p v-else class="text-body-sm text-steel">Önce tahlil ekleyin.</p>
        </fieldset>
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="panelModal = false">Vazgeç</MButton>
          <MButton variant="primary" type="submit" form="panel-form">Kaydet</MButton>
        </div>
      </template>
    </MModal>
  </div>
</template>
