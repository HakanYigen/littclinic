<script setup lang="ts">
import { ref } from 'vue'
import MButton from '../ui/MButton.vue'
import MModal from '../ui/MModal.vue'
import type { AlternativeSlot, ConflictDetail } from '../../services/api'

defineProps<{
  open: boolean
  conflicts: ConflictDetail[]
  alternatives: AlternativeSlot[]
  transportWarnings: string[]
  canOverride: boolean
  newPatientName?: string
}>()

const emit = defineEmits<{
  close: []
  pickAlternative: [slot: AlternativeSlot]
  override: [reason: string]
}>()

const overrideReason = ref('')

function formatDateTime(iso: string | null | undefined): string {
  if (!iso) return '—'
  return new Date(iso).toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' })
}

function typeLabel(type: string): string {
  if (type === 'overlap') return 'Zaman aralığı çakışması'
  return type
}
</script>

<template>
  <MModal :open="open" title="Çakışma uyarısı" @close="emit('close')">
    <div class="space-y-5">
      <p class="text-body-sm text-slate">
        Randevu kaydedilmedi. Aşağıdaki kaynak çakışmaları tespit edildi; tüm çakışmalar listelenir.
      </p>

      <ul class="space-y-3">
        <li v-for="(conflict, index) in conflicts" :key="index" class="rounded-xl border border-coral-dark/30 bg-brand-red p-4">
          <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-full bg-coral-dark/10 px-2.5 py-1 text-caption font-semibold text-coral-dark">
              {{ conflict.resource_label }}
            </span>
            <span class="text-body-sm font-medium text-ink">{{ conflict.resource_name }}</span>
          </div>
          <p class="mt-1 text-body-sm text-slate">{{ typeLabel(conflict.type) }}</p>
          <p class="mt-1 text-body-sm text-steel">
            Tarih/saat: {{ formatDateTime(conflict.overlap.starts_at) }} – {{ formatDateTime(conflict.overlap.ends_at) }}
          </p>
          <p v-if="conflict.existing_appointment" class="mt-1 text-body-sm text-steel">
            Mevcut randevu hastası: <span class="font-medium text-ink">{{ conflict.existing_appointment.patient_name ?? '—' }}</span>
          </p>
          <p class="text-body-sm text-steel">Yeni randevu hastası: <span class="font-medium text-ink">{{ newPatientName ?? '(formdaki hasta)' }}</span></p>
          <div v-if="conflict.existing_appointment" class="mt-2 flex gap-3">
            <RouterLink
              :to="`/randevular?appointment=${conflict.existing_appointment.id}`"
              class="text-body-sm font-medium text-brand-blue"
              target="_blank"
            >
              Mevcut randevuyu aç
            </RouterLink>
          </div>
        </li>
      </ul>

      <div v-if="transportWarnings.length" class="rounded-xl bg-surface-yellow p-4">
        <p class="text-body-sm font-medium text-yellow-dark">Ulaşım planı eksiklikleri</p>
        <ul class="mt-2 space-y-1">
          <li v-for="warning in transportWarnings" :key="warning" class="text-body-sm text-yellow-dark">• {{ warning }}</li>
        </ul>
      </div>

      <div v-if="alternatives.length">
        <p class="text-body-sm font-medium text-ink">Alternatif uygun saatler</p>
        <div class="mt-2 flex flex-wrap gap-2">
          <button
            v-for="slot in alternatives"
            :key="slot.starts_at"
            type="button"
            class="rounded-full border border-hairline-strong px-3 py-1.5 text-body-sm text-ink hover:border-brand-blue"
            @click="emit('pickAlternative', slot)"
          >
            {{ formatDateTime(slot.starts_at) }}
          </button>
        </div>
      </div>

      <div v-if="canOverride" class="rounded-xl border border-hairline p-4">
        <p class="text-body-sm font-medium text-ink">İstisna onayı</p>
        <p class="mt-1 text-caption text-stone">
          Bu çakışmayı yetkili kullanıcı olarak onaylayabilirsiniz; gerekçe zorunludur ve audit log'a kaydedilir.
        </p>
        <textarea
          v-model="overrideReason"
          rows="2"
          placeholder="Gerekçe…"
          class="mt-2 w-full rounded-lg border border-hairline-strong px-3 py-2 text-body-sm"
        />
      </div>
    </div>

    <template #footer>
      <div class="flex justify-end gap-3">
        <MButton variant="secondary" @click="emit('close')">Vazgeç</MButton>
        <MButton v-if="canOverride" variant="primary" :disabled="!overrideReason.trim()" @click="emit('override', overrideReason)">
          İstisna ile kaydet
        </MButton>
      </div>
    </template>
  </MModal>
</template>
