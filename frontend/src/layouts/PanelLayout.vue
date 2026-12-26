<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ReminderCenter from '../components/Reminders/ReminderCenter.vue'
import ReminderModal from '../components/Reminders/ReminderModal.vue'
import MButton from '../components/ui/MButton.vue'
import MIcon from '../components/ui/MIcon.vue'
import { AUTH_EVENTS } from '../services/api'
import { useBranding } from '../composables/useBranding'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()
const { branding, ready: brandingReady, load: loadBranding } = useBranding()
const reminderModalOpen = ref(false)
const mobileNavOpen = ref(false)

interface NavItem {
  label: string
  icon: 'dashboard' | 'calendar' | 'users' | 'staff' | 'cash' | 'wallet' | 'clock' | 'catalog' | 'car' | 'flask' | 'bell' | 'world' | 'user-cog'
  to: string
  permission?: string
  anyPermissions?: string[]
  superAdminOnly?: boolean
}

/**
 * Tüm modüller aktif; yalnızca kullanıcının izinli olduğu menüler gösterilir.
 */
const navItems: NavItem[] = [
  { label: 'Genel Bakış', icon: 'dashboard', to: '/' },
  { label: 'Randevular', icon: 'calendar', to: '/randevular', permission: 'appointments.view' },
  { label: 'Hastalar', icon: 'users', to: '/hastalar', permission: 'patients.view' },
  { label: 'Personel', icon: 'staff', to: '/personel', permission: 'reports.staff.view' },
  { label: 'Maaşlar', icon: 'wallet', to: '/maaslar', superAdminOnly: true },
  { label: 'Laboratuvar', icon: 'flask', to: '/laboratuvar', permission: 'lab_orders.view' },
  { label: 'Katalog', icon: 'catalog', to: '/katalog', permission: 'services.view' },
  { label: 'Ulaşım', icon: 'car', to: '/ulasim', permission: 'transport.calendar.view' },
  { label: 'Kasa', icon: 'cash', to: '/kasa', anyPermissions: ['finance.cash.view', 'finance.cash.entries.create'] },
  { label: 'Puantaj', icon: 'clock', to: '/puantaj' },
  { label: 'Bildirimler', icon: 'bell', to: '/bildirimler', permission: 'notifications.logs.view' },
  { label: 'Web Sitesi', icon: 'world', to: '/cms', permission: 'cms.pages.manage' },
  { label: 'Kullanıcılar', icon: 'user-cog', to: '/kullanicilar', permission: 'users.view' },
]

const visibleNavItems = computed(() =>
  navItems.filter((item) => {
    if (item.superAdminOnly && !auth.isSuperAdmin) {
      return false
    }

    if (item.anyPermissions) {
      return item.anyPermissions.some((permission) => auth.hasPermission(permission))
    }

    return !item.permission || auth.hasPermission(item.permission)
  }),
)

const activePath = computed(() => route.path)
const mobileNavItems = computed(() => visibleNavItems.value.slice(0, 5))

watch(() => route.fullPath, () => {
  mobileNavOpen.value = false
})

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape' && mobileNavOpen.value) {
    mobileNavOpen.value = false
  }
}

const initials = computed(() =>
  auth.user?.name
    ?.split(' ')
    .filter(Boolean)
    .map((part) => part[0])
    .slice(0, 2)
    .join('')
    .toUpperCase() ?? '',
)

function handleUnauthorized(): void {
  router.push({ name: 'login' })
}

async function logout(): Promise<void> {
  await auth.logout()
  router.push({ name: 'login' })
}

onMounted(() => {
  window.addEventListener(AUTH_EVENTS.unauthorized, handleUnauthorized)
  document.addEventListener('keydown', onKeydown)
  loadBranding()

  // Her açılışta izinleri tazele (rol değişikliği yansısın)
  auth.fetchMe().catch(() => {
    // Oturum geçersizse api.ts 401 olayını tetikler; yönlendirme orada yapılır.
  })
})

onBeforeUnmount(() => {
  window.removeEventListener(AUTH_EVENTS.unauthorized, handleUnauthorized)
  document.removeEventListener('keydown', onKeydown)
})
</script>

<template>
  <div class="flex min-h-dvh">
    <!-- Masaüstü sol navigasyon -->
    <aside class="sticky top-0 hidden h-dvh w-64 shrink-0 flex-col border-r border-hairline-soft bg-canvas lg:flex">
      <div class="flex h-16 items-center border-b border-hairline-soft px-6">
        <img
          v-if="branding.logo_header"
          :src="branding.logo_header"
          :alt="branding.clinic_name"
          class="h-9 w-auto max-w-[176px] object-contain"
        />
        <span v-else-if="brandingReady" class="brand-wordmark text-heading-4">{{ branding.clinic_name }}</span>
        <span v-else class="block h-9 w-28 animate-pulse rounded-lg bg-surface" aria-hidden="true" />
      </div>

      <nav class="flex-1 overflow-y-auto p-4" aria-label="Ana menü">
        <ul class="space-y-1">
          <li v-for="item in visibleNavItems" :key="item.label">
            <RouterLink
              v-if="item.to"
              :to="item.to"
              class="flex items-center gap-3 rounded-full px-4 py-2.5 text-body-sm font-medium transition-colors"
              :class="activePath === item.to ? 'bg-primary text-on-primary' : 'text-steel hover:bg-surface'"
            >
              <MIcon :name="item.icon" />
              {{ item.label }}
            </RouterLink>
          </li>
        </ul>
      </nav>

      <div class="border-t border-hairline-soft p-4">
        <button
          type="button"
          class="mb-3 flex w-full items-center gap-3 rounded-full px-4 py-2.5 text-body-sm font-medium text-steel transition-colors hover:bg-surface"
          @click="reminderModalOpen = true"
        >
          <MIcon name="bell" />
          Hatırlatıcılar
        </button>
        <a
          href="/site"
          target="_blank"
          rel="noopener"
          class="mb-3 block text-caption font-medium text-brand-blue"
        >
          Kurumsal site ↗
        </a>
        <div class="flex items-center gap-3">
          <span
            class="flex size-9 shrink-0 items-center justify-center rounded-full text-micro font-semibold text-on-primary"
            :style="{ backgroundColor: auth.user?.display_color ?? '#4262ff' }"
          >
            {{ initials }}
          </span>
          <div class="min-w-0 flex-1">
            <RouterLink :to="{ name: 'account' }" class="block truncate text-body-sm font-medium text-ink hover:text-brand-blue">
              {{ auth.user?.name }}
            </RouterLink>
            <p class="truncate text-caption text-steel">{{ auth.user?.email }}</p>
          </div>
          <MButton variant="ghost" :aria-label="'Çıkış yap'" @click="logout">
            <MIcon name="logout" />
          </MButton>
        </div>
      </div>
    </aside>

    <!-- İçerik -->
    <div class="flex min-w-0 flex-1 flex-col">
      <!-- Mobil üst bar -->
      <header class="sticky top-0 z-10 flex h-14 items-center justify-between gap-2 border-b border-hairline-soft bg-canvas px-3 lg:hidden">
        <div class="flex min-w-0 items-center gap-1">
          <MButton
            variant="ghost"
            aria-label="Menüyü aç"
            :aria-expanded="mobileNavOpen"
            @click="mobileNavOpen = true"
          >
            <MIcon name="menu" />
          </MButton>
          <img
            v-if="branding.logo_header"
            :src="branding.logo_header"
            :alt="branding.clinic_name"
            class="h-7 w-auto max-w-[132px] object-contain sm:max-w-[150px]"
          />
          <span v-else-if="brandingReady" class="truncate brand-wordmark text-heading-5">{{ branding.clinic_name }}</span>
          <span v-else class="block h-7 w-24 animate-pulse rounded-lg bg-surface" aria-hidden="true" />
        </div>
        <div class="flex shrink-0 items-center gap-1">
          <MButton variant="ghost" aria-label="Hatırlatıcılar" @click="reminderModalOpen = true">
            <MIcon name="bell" />
          </MButton>
          <MButton variant="ghost" aria-label="Çıkış yap" @click="logout">
            <MIcon name="logout" />
          </MButton>
        </div>
      </header>

      <main class="w-full flex-1 px-4 pb-24 md:px-8 lg:pb-8">
        <RouterView />
      </main>

      <!-- Mobil alt navigasyon -->
      <nav
        class="fixed inset-x-0 bottom-0 z-10 border-t border-hairline-soft bg-canvas pb-[env(safe-area-inset-bottom)] lg:hidden"
        aria-label="Mobil menü"
      >
        <ul
          class="grid w-full"
          :style="{ gridTemplateColumns: `repeat(${Math.max(mobileNavItems.length, 1)}, minmax(0, 1fr))` }"
        >
          <li v-for="item in mobileNavItems" :key="item.label" class="min-w-0">
            <RouterLink
              v-if="item.to"
              :to="item.to"
              class="flex w-full flex-col items-center gap-0.5 px-1 py-2 text-center text-[11px] leading-tight"
              :class="activePath === item.to ? 'font-medium text-ink' : 'text-steel'"
            >
              <MIcon :name="item.icon" />
              <span class="max-w-full truncate">{{ item.label }}</span>
            </RouterLink>
            <span v-else class="flex w-full flex-col items-center gap-0.5 px-1 py-2 text-center text-[11px] leading-tight text-muted">
              <MIcon :name="item.icon" />
              <span class="max-w-full truncate">{{ item.label }}</span>
            </span>
          </li>
        </ul>
      </nav>
    </div>

    <!-- Mobil menü çekmecesi (tüm sayfalar) -->
    <Teleport to="body">
      <div
        v-if="mobileNavOpen"
        class="fixed inset-0 z-50 lg:hidden"
        role="dialog"
        aria-modal="true"
        aria-label="Mobil ana menü"
      >
        <div class="absolute inset-0 bg-ink/50" @click="mobileNavOpen = false" />
        <aside class="relative flex h-full w-[min(20rem,86vw)] flex-col bg-canvas shadow-modal">
          <div class="flex h-14 shrink-0 items-center justify-between border-b border-hairline-soft px-4">
            <img
              v-if="branding.logo_header"
              :src="branding.logo_header"
              :alt="branding.clinic_name"
              class="h-7 w-auto max-w-[150px] object-contain"
            />
            <span v-else-if="brandingReady" class="truncate brand-wordmark text-heading-5">{{ branding.clinic_name }}</span>
            <span v-else class="block h-7 w-24 animate-pulse rounded-lg bg-surface" aria-hidden="true" />
            <MButton variant="ghost" aria-label="Menüyü kapat" @click="mobileNavOpen = false">
              <MIcon name="x" />
            </MButton>
          </div>

          <nav class="flex-1 overflow-y-auto p-4" aria-label="Mobil ana menü">
            <ul class="space-y-1">
              <li v-for="item in visibleNavItems" :key="item.label">
                <RouterLink
                  :to="item.to"
                  class="flex items-center gap-3 rounded-full px-4 py-3 text-body-sm font-medium transition-colors"
                  :class="activePath === item.to ? 'bg-primary text-on-primary' : 'text-steel hover:bg-surface'"
                  @click="mobileNavOpen = false"
                >
                  <MIcon :name="item.icon" />
                  {{ item.label }}
                </RouterLink>
              </li>
            </ul>

            <div class="mt-4 space-y-1 border-t border-hairline-soft pt-4">
              <button
                type="button"
                class="flex w-full items-center gap-3 rounded-full px-4 py-3 text-left text-body-sm font-medium text-steel hover:bg-surface"
                @click="mobileNavOpen = false; reminderModalOpen = true"
              >
                <MIcon name="bell" />
                Hatırlatıcılar
              </button>
              <a
                href="/site"
                target="_blank"
                rel="noopener"
                class="flex w-full items-center gap-3 rounded-full px-4 py-3 text-body-sm font-medium text-steel hover:bg-surface"
              >
                <MIcon name="world" />
                Kurumsal site ↗
              </a>
            </div>
          </nav>

          <div class="flex shrink-0 items-center gap-3 border-t border-hairline-soft p-4">
            <span
              class="flex size-9 shrink-0 items-center justify-center rounded-full text-micro font-semibold text-on-primary"
              :style="{ backgroundColor: auth.user?.display_color ?? '#4262ff' }"
            >
              {{ initials }}
            </span>
            <div class="min-w-0 flex-1">
              <RouterLink :to="{ name: 'account' }" class="block truncate text-body-sm font-medium text-ink" @click="mobileNavOpen = false">
                {{ auth.user?.name }}
              </RouterLink>
              <p class="truncate text-caption text-steel">{{ auth.user?.email }}</p>
            </div>
            <MButton variant="ghost" aria-label="Çıkış yap" @click="logout">
              <MIcon name="logout" />
            </MButton>
          </div>
        </aside>
      </div>
    </Teleport>

    <!-- Zamanı gelen hatırlatıcılar için otomatik bildirim modalı (diğer modalların üzerinde görünür) -->
    <ReminderModal :open="reminderModalOpen" @close="reminderModalOpen = false" />
    <ReminderCenter :suspended="reminderModalOpen" />
  </div>
</template>