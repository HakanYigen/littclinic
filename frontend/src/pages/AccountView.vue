<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import MBadge from '../components/ui/MBadge.vue'
import MButton from '../components/ui/MButton.vue'
import MInput from '../components/ui/MInput.vue'
import { ApiError, api } from '../services/api'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()

const mfaEnabled = ref(Boolean(auth.user?.mfa_enabled))
const setupData = ref<{ secret: string; otpauth_url: string; recovery_codes: string[] } | null>(null)
const confirmCode = ref('')
const disablePassword = ref('')
const error = ref<string | null>(null)
const notice = ref<string | null>(null)

async function startSetup(): Promise<void> {
  error.value = null
  setupData.value = (await api.post<{ data: typeof setupData.value }>('/auth/mfa/setup')).data
}

async function confirmMfa(): Promise<void> {
  error.value = null

  try {
    await api.post('/auth/mfa/confirm', { code: confirmCode.value })
    mfaEnabled.value = true
    setupData.value = null
    confirmCode.value = ''
    notice.value = 'İki adımlı doğrulama etkinleştirildi. Kurtarma kodlarını güvenli saklayın.'
    await auth.fetchMe()
  } catch (err) {
    if (err instanceof ApiError) error.value = Object.values(err.errors)[0]?.[0] ?? err.message
  }
}

async function disableMfa(): Promise<void> {
  error.value = null

  try {
    await api.post('/auth/mfa/disable', { password: disablePassword.value })
    mfaEnabled.value = false
    disablePassword.value = ''
    notice.value = 'İki adımlı doğrulama kapatıldı.'
    await auth.fetchMe()
  } catch (err) {
    if (err instanceof ApiError) error.value = Object.values(err.errors)[0]?.[0] ?? err.message
  }
}

async function logoutAll(): Promise<void> {
  await api.post('/auth/logout-all').catch(() => null)
  auth.token = null
  auth.user = null
  auth.permissions = []
  localStorage.removeItem('littclinic_token')
  router.push({ name: 'login' })
}

onMounted(() => {
  auth.fetchMe().then(() => { mfaEnabled.value = Boolean(auth.user?.mfa_enabled) })
})
</script>

<template>
  <div class="py-8 max-w-2xl">
    <h1 class="text-heading-2 text-ink">Hesabım</h1>
    <p class="mt-1 text-body-sm text-steel">Güvenlik: iki adımlı doğrulama ve oturum yönetimi.</p>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>
    <p v-if="notice" class="mt-4 rounded-xl bg-surface-yellow p-3 text-body-sm text-yellow-dark">{{ notice }}</p>

    <div class="mt-6 rounded-xxxl border border-hairline-soft bg-canvas p-6">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-body-md font-medium text-ink">İki adımlı doğrulama (TOTP)</p>
        <MBadge :variant="mfaEnabled ? 'success' : 'neutral'">{{ mfaEnabled ? 'Etkin' : 'Kapalı' }}</MBadge>
      </div>

      <template v-if="!mfaEnabled">
        <p class="mt-2 text-body-sm text-slate">
          Google/Microsoft Authenticator gibi bir uygulamayla girişinize ikinci bir katman ekleyin.
          Yönetici hesapları için önerilir.
        </p>

        <MButton v-if="!setupData" variant="primary" class="mt-4" @click="startSetup">Kurulumu başlat</MButton>

        <div v-else class="mt-4 space-y-4 rounded-md bg-surface p-4">
          <div>
            <p class="text-caption text-steel">Gizli anahtar (authenticator uygulamasına girin):</p>
            <p class="font-mono text-body-md tracking-wider text-ink">{{ setupData.secret }}</p>
            <p class="mt-1 break-all text-caption text-stone">{{ setupData.otpauth_url }}</p>
          </div>
          <div>
            <p class="text-caption text-steel">Kurtarma kodları (yalnızca bir kez gösterilir):</p>
            <div class="mt-1 grid grid-cols-2 gap-1 font-mono text-body-sm text-ink">
              <span v-for="code in setupData.recovery_codes" :key="code">{{ code }}</span>
            </div>
          </div>
          <div class="flex flex-wrap items-end gap-3">
            <MInput v-model="confirmCode" label="Uygulamadaki 6 haneli kod" />
            <MButton variant="primary" @click="confirmMfa">Doğrula ve etkinleştir</MButton>
          </div>
        </div>
      </template>

      <template v-else>
        <p class="mt-2 text-body-sm text-slate">Girişte authenticator kodunuz istenir. Kapatmak için parolanızı girin.</p>
        <div class="mt-3 flex flex-wrap items-end gap-3">
          <MInput v-model="disablePassword" label="Parola" type="password" />
          <MButton variant="secondary" @click="disableMfa">Kapat</MButton>
        </div>
      </template>
    </div>

    <div class="mt-6 rounded-xxxl border border-hairline-soft bg-canvas p-6">
      <p class="text-body-md font-medium text-ink">Oturumlar</p>
      <p class="mt-2 text-body-sm text-slate">Bu cihaz dahil tüm cihazlardaki token'lar iptal edilir; yeniden giriş gerekir.</p>
      <MButton variant="secondary" class="mt-4" @click="logoutAll">Tüm oturumları kapat</MButton>
    </div>
  </div>
</template>
