<script setup lang="ts">
import { ref } from 'vue'
import MModal from '../ui/MModal.vue'
import { ApiError } from '../../services/api'
import { useMediaLibrary, type MediaItem } from '../../composables/useMediaLibrary'

withDefaults(
  defineProps<{
    label?: string
    error?: string
    helper?: string
    mediaId?: number | null
    urlEditable?: boolean
  }>(),
  {
    label: undefined,
    error: undefined,
    helper: undefined,
    mediaId: null,
    urlEditable: true,
  },
)

const model = defineModel<string>({ default: '' })
const emit = defineEmits<{ 'update:mediaId': [value: number | null] }>()

const { images, loading, loadImages, uploadImage } = useMediaLibrary()
const fileInput = ref<HTMLInputElement | null>(null)
const uploading = ref(false)
const pickerOpen = ref(false)
const localError = ref<string | null>(null)

function pickFile(): void {
  if (fileInput.value) {
    fileInput.value.value = ''
    fileInput.value.click()
  }
}

async function onFileChange(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return

  uploading.value = true
  localError.value = null

  try {
    const uploaded = await uploadImage(file)
    model.value = uploaded.url
    emit('update:mediaId', uploaded.id)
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
  model.value = item.url
  emit('update:mediaId', item.id)
  pickerOpen.value = false
}

function clear(): void {
  model.value = ''
  emit('update:mediaId', null)
}

function onUrlInput(event: Event): void {
  model.value = (event.target as HTMLInputElement).value
  emit('update:mediaId', null)
}
</script>

<template>
  <div class="block">
    <span v-if="label" class="mb-1.5 block text-body-sm font-medium text-ink">{{ label }}</span>
    <div class="flex flex-wrap items-start gap-3 rounded-xl border border-hairline-soft bg-canvas p-3">
      <div class="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-hairline-soft bg-white">
        <img v-if="model" :src="model" alt="" class="size-full object-cover" />
        <span v-else class="text-caption text-stone">Yok</span>
      </div>
      <div class="min-w-0 flex-1 space-y-2">
        <div class="flex flex-wrap items-center gap-2">
          <button
            type="button"
            class="rounded-full border border-hairline-strong px-3 py-1.5 text-body-sm font-medium text-ink disabled:opacity-50"
            :disabled="uploading"
            @click="pickFile"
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
          <button v-if="model" type="button" class="px-2 py-1.5 text-body-sm text-coral-dark" @click="clear">Kaldır</button>
        </div>
        <input
          v-if="urlEditable"
          :value="model"
          type="text"
          placeholder="/storage/media/… veya https://…"
          class="h-9 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-sm text-ink"
          @input="onUrlInput"
        />
        <p v-else class="text-caption text-steel">Görseli dosya yükleyerek veya medya kütüphanesinden seçerek ekleyin.</p>
      </div>
      <input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" @change="onFileChange" />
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
