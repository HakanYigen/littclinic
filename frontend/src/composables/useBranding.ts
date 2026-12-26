import { ref } from 'vue'
import { api } from '../services/api'

export interface Branding {
  clinic_name: string
  logo_header: string
  logo_footer: string
  favicon: string
}

const STORAGE_KEY = 'littclinic_branding_v1'

const fallbackBranding: Branding = {
  clinic_name: 'LittClinic',
  logo_header: '',
  logo_footer: '',
  favicon: '',
}

function readCachedBranding(): Branding | null {
  try {
    const raw = localStorage.getItem(STORAGE_KEY)
    if (!raw) return null
    const parsed = JSON.parse(raw) as Partial<Branding>
    if (!parsed || typeof parsed !== 'object') return null

    return {
      clinic_name: typeof parsed.clinic_name === 'string' && parsed.clinic_name ? parsed.clinic_name : fallbackBranding.clinic_name,
      logo_header: typeof parsed.logo_header === 'string' ? parsed.logo_header : '',
      logo_footer: typeof parsed.logo_footer === 'string' ? parsed.logo_footer : '',
      favicon: typeof parsed.favicon === 'string' ? parsed.favicon : '',
    }
  } catch {
    return null
  }
}

function writeCachedBranding(value: Branding): void {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(value))
  } catch {
    // Depolama kapalıysa sessizce geç; marka bilgisi yine bu oturumda kullanılır.
  }
}

const cached = readCachedBranding()
const branding = ref<Branding>(cached ?? { ...fallbackBranding })
/**
 * İlk marka isteği tamamlanana kadar wordmark fallback'i göstermeyi engeller;
 * localStorage'da önbellek varsa logo ilk kareden itibaren hazırdır.
 */
const ready = ref(Boolean(cached))

let loaded = false
let pending: Promise<void> | null = null

export function useBranding() {
  async function load(): Promise<void> {
    if (loaded) {
      ready.value = true
      return
    }

    if (!pending) {
      pending = api
        .get<{ data: Branding }>('/site/branding')
        .then((response) => {
          if (response?.data) {
            branding.value = { ...fallbackBranding, ...response.data }
            writeCachedBranding(branding.value)
          }
          loaded = true
        })
        .catch(() => {
          // Marka bilgisi alınamazsa önbellek/varsayılan wordmark kullanılır.
        })
        .finally(() => {
          pending = null
          ready.value = true
        })
    }

    return pending
  }

  return { branding, ready, load }
}
