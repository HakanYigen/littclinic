<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import MButton from '../components/ui/MButton.vue'
import MInput from '../components/ui/MInput.vue'
import { ApiError } from '../services/api'
import { useBranding } from '../composables/useBranding'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()
const { branding, ready: brandingReady, load: loadBranding } = useBranding()

onMounted(() => {
  loadBranding()
})

const email = ref('')
const password = ref('')
const loading = ref(false)
const formError = ref<string | null>(null)
const fieldErrors = ref<Record<string, string[]>>({})

async function submit(): Promise<void> {
  loading.value = true
  formError.value = null
  fieldErrors.value = {}

  try {
    await auth.login(email.value, password.value)

    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/'
    router.push(redirect)
  } catch (error) {
    if (error instanceof ApiError) {
      fieldErrors.value = error.errors
      formError.value = Object.keys(error.errors).length === 0 ? error.message : null
    } else {
      formError.value = 'Beklenmeyen bir hata oluştu. Lütfen tekrar deneyin.'
    }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="grid min-h-dvh place-items-center bg-surface-soft px-4">
    <div class="w-full max-w-[24rem]">
      <div class="mb-8 text-center">
        <img
          v-if="branding.logo_header"
          :src="branding.logo_header"
          :alt="branding.clinic_name"
          class="mx-auto h-14 w-auto max-w-[240px] object-contain"
        />
        <p v-else-if="brandingReady" class="brand-wordmark text-heading-2">{{ branding.clinic_name }}</p>
        <span v-else class="mx-auto block h-14 w-40 animate-pulse rounded-xl bg-surface" aria-hidden="true" />
        <p class="mt-1 text-body-sm text-steel">Küçük klinik yönetim paneli</p>
      </div>

      <form class="rounded-xxxl border border-hairline-soft bg-canvas p-8 shadow-card" novalidate @submit.prevent="submit">
        <h1 class="text-heading-5 text-ink">Giriş yap</h1>
        <p class="mt-1 text-body-sm text-steel">Devam etmek için hesabınızla oturum açın.</p>

        <div v-if="formError" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark" role="alert">
          {{ formError }}
        </div>

        <div class="mt-6 space-y-4">
          <MInput
            v-model="email"
            label="E-posta"
            type="email"
            autocomplete="username"
            placeholder="ornek@littclinic.example"
            required
            :error="fieldErrors.email?.[0]"
          />
          <MInput
            v-model="password"
            label="Parola"
            type="password"
            autocomplete="current-password"
            placeholder="••••••••"
            required
            :error="fieldErrors.password?.[0]"
          />
        </div>

        <MButton variant="primary" type="submit" :loading="loading" class="mt-6 w-full">
          Giriş yap
        </MButton>
      </form>

      <p class="mt-6 text-center text-caption text-stone">
        LittClinic · Küçük klinik yönetim paneli
      </p>
    </div>
  </div>
</template>
