<script setup lang="ts">
import { onBeforeUnmount, onMounted, watch } from 'vue'
import MIcon from './MIcon.vue'

const props = defineProps<{
  open: boolean
  title: string
  wide?: boolean
  /** Diğer modalların üzerinde görünmesi gereken onay/uyarı pencereleri için. */
  top?: boolean
  /** Kırmızı uyarı/tehlike başlığı. */
  tone?: 'default' | 'danger'
}>()

const emit = defineEmits<{ close: [] }>()

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') {
    emit('close')
  }
}

watch(
  () => props.open,
  (open) => {
    if (open) {
      document.addEventListener('keydown', onKeydown)
    } else {
      document.removeEventListener('keydown', onKeydown)
    }
  },
)

onMounted(() => {
  if (props.open) {
    document.addEventListener('keydown', onKeydown)
  }
})

onBeforeUnmount(() => {
  document.removeEventListener('keydown', onKeydown)
})
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 flex items-end justify-center sm:items-center sm:p-6"
      :class="top ? 'z-[70]' : 'z-50'"
      role="dialog"
      aria-modal="true"
      :aria-label="title"
    >
      <div class="absolute inset-0 bg-ink/50" @click="emit('close')" />
      <div class="relative flex max-h-[92dvh] w-full flex-col rounded-t-xxxl bg-canvas shadow-modal sm:rounded-xxxl" :class="wide ? 'sm:max-w-[48rem]' : 'sm:max-w-[32rem]'">
        <header
          class="flex shrink-0 items-center justify-between border-b px-6 py-4"
          :class="tone === 'danger' ? 'border-coral-dark/20 bg-brand-red' : 'border-hairline-soft'"
        >
          <h2 class="text-heading-5" :class="tone === 'danger' ? 'text-coral-dark' : 'text-ink'">{{ title }}</h2>
          <button
            type="button"
            class="rounded-full p-2 transition-colors"
            :class="tone === 'danger' ? 'text-coral-dark hover:bg-coral-dark/10' : 'text-steel hover:bg-surface'"
            aria-label="Kapat"
            @click="emit('close')"
          >
            <MIcon name="x" />
          </button>
        </header>
        <div class="overflow-y-auto px-6 py-5">
          <slot />
        </div>
        <footer v-if="$slots.footer" class="shrink-0 border-t border-hairline-soft px-6 py-4">
          <slot name="footer" />
        </footer>
      </div>
    </div>
  </Teleport>
</template>
