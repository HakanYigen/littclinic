import { ref } from 'vue'
import { api } from '../services/api'

export interface MediaItem {
  id: number
  name: string
  alt_text: string | null
  mime: string | null
  size: number
  url: string
  created_at: string
}

const images = ref<MediaItem[]>([])
const loaded = ref(false)
const loading = ref(false)

/**
 * CMS medya kütüphanesi: görsel listesi ve dosya yükleme.
 * Liste önbelleği bileşenler arasında paylaşılır; yüklemeden sonra tazelenir.
 */
export function useMediaLibrary() {
  async function loadImages(force = false): Promise<void> {
    if (loading.value) return
    if (loaded.value && !force) return

    loading.value = true
    try {
      const response = await api.get<{ data: MediaItem[] }>('/cms/media')
      images.value = response.data.filter((item) => item.mime?.startsWith('image/'))
      loaded.value = true
    } catch {
      // Liste yüklenemezse mevcut önbellek korunur; yükleme yine denenebilir.
    } finally {
      loading.value = false
    }
  }

  async function uploadImage(file: File): Promise<{ id: number; url: string }> {
    const form = new FormData()
    form.append('file', file)
    const response = await api.postForm<{ data: { id: number; url: string } }>('/cms/media', form)
    loaded.value = false
    return response.data
  }

  return { images, loading, loadImages, uploadImage }
}
