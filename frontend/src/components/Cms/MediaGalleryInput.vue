<script setup lang="ts">
import { ref } from 'vue'
import MModal from '../ui/MModal.vue'
import { ApiError } from '../../services/api'
import { useMediaLibrary, type MediaItem } from '../../composables/useMediaLibrary'

withDefaults(
  defineProps<{
    label?: string
    helper?: string
    error?: string
  }>(),
  {
    label: undefined,
    helper: undefined,
    error: undefined,
  },
)

const model = defineModel<string[]>({ default: () => [] })
const { images, loading, loadImages, uploadImage } = useMediaLibrary()
const fileInput = ref<HTMLInputElement | null>(null)
const uploading = ref(false)
const pickerOpen = ref(false)
const localError = ref<string | null>(null)

function pickFiles(): void {
  if (fileInput.value) {
    fileInput.value.value = ''
    fileInput.value.click()
  }
}

async function onFileChange(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const files = Array.from(input.files ?? [])
  if (files.length === 0) return

  uploading.value = true
  localError.value = null

  try {
    const next = [...model.value]
    for (const file of files) {
      const uploaded = await uploadImage(file)
      next.push(uploaded.url)
    }
    model.value = next
    await loadImages(true)
  } catch (err) {
    localError.value = err instanceof ApiError
      ? (Object.values(err.errors)[0]?.[0] ?? err.message)
      : 'Görsel yüklenemedi.'
  } finally {
    uploading.value = false
    input.value = ''
  }
}

async function openPicker(): Promise<void> {
  pickerOpen.value = true
  await loadImages(true)
}

function choose(item: MediaItem): void {
  if (!model.value.includes(item.url)) {
    model.value = [...model.value, item.url]
  }
  pickerOpen.value = false
}

function remove(index: number): void {
  model.value = model.value.filter((_, i) => i !== index)
}

function move(index: number, direction: -1 | 1): void {
  const target = index + direction
  if (target < 0 || target >= model.value.length) return
  const next = [...model.value]
  const [item] = next.splice(index, 1)
  next.splice(target, 0, item)
  model.value = next
}
</script>

<template>
  <div class="block">
    <span v-if="label" class="mb-1.5 block text-body-sm font-medium text-ink">{{ label }}</span>
    <div class="rounded-xl border border-hairline-soft bg-canvas p-3">
      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          class="rounded-full border border-hairline-strong px-3 py-1.5 text-body-sm font-medium text-ink disabled:opacity-50"
          :disabled="uploading"
          @click="pickFiles"
        >
          {{ uploading ? 'Yükleniyor…' : 'Dosya Yükle' }}
        </button>
        <button
          type="button"
          class="rounded-full border border-hairline-strong px-3 py-1.5 text-body-sm font-medium text-ink"
          @click="openPicker"
        >
          Kütüphaneden Seç
        </button>
        <span class="text-caption text-steel">{{ model.length }} görsel</span>
      </div>

      <ul v-if="model.length" class="mt-3 grid gap-3 sm:grid-cols-3">
        <li v-for="(url, index) in model" :key="`${url}-${index}`" class="overflow-hidden rounded-lg border border-hairline-soft bg-white">
          <img :src="url" alt="" class="h-24 w-full object-cover" />
          <div class="flex items-center justify-between gap-1 bg-canvas px-2 py-1 text-caption">
            <span class="flex items-center gap-1">
              <button type="button" class="px-1 text-steel disabled:opacity-30" :disabled="index === 0" @click="move(index, -1)">←</button>
              <button type="button" class="px-1 text-steel disabled:opacity-30" :disabled="index === model.length - 1" @click="move(index, 1)">→</button>
            </span>
            <button type="button" class="text-coral-dark" @click="remove(index)">Kaldır</button>
          </div>
        </li>
      </ul>
      <p v-else class="mt-2 text-caption text-steel">Henüz görsel eklenmedi.</p>

      <input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp,image/gif" multiple class="hidden" @change="onFileChange" />
    </div>
    <span v-if="helper" class="mt-1 block text-caption text-steel">{{ helper }}</span>
    <span v-if="error || localError" class="mt-1 block text-caption text-coral-dark">{{ localError ?? error }}</span>

    <MModal :open="pickerOpen" title="Kütüphaneden Görsel Seç" wide @close="pickerOpen = false">
      <p v-if="loading" class="text-body-sm text-stone">Yükleniyor…</p>
      <div v-else-if="images.length" class="grid gap-3 sm:grid-cols-3">
        <button
          v-for="item in images"
          :key="item.id"
          type="button"
          class="rounded-xl border border-hairline-soft bg-canvas p-2 text-left transition-colors hover:border-hairline-strong"
          :class="{ 'opacity-50': model.includes(item.url) }"
          @click="choose(item)"
        >
          <img :src="item.url" :alt="item.alt_text ?? item.name" class="h-24 w-full rounded-lg bg-white object-contain" />
          <p class="mt-2 truncate text-caption text-ink">{{ item.name }}</p>
        </button>
      </div>
      <p v-else class="text-body-sm text-steel">Henüz yüklenmiş görsel yok. Pencereyi kapatıp "Dosya Yükle" ile bilgisayarınızdan görsel ekleyin.</p>
    </MModal>
  </div>
</template>
