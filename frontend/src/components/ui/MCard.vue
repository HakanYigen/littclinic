<script setup lang="ts">
type Tint = 'white' | 'yellow' | 'coral' | 'teal' | 'rose'

withDefaults(
  defineProps<{
    tint?: Tint
    padding?: 'xl' | 'xxl'
  }>(),
  {
    tint: 'white',
    padding: 'xl',
  },
)

const tintClasses: Record<Tint, string> = {
  // tasarım sistemi: card-feature-* — 28px köşeli pastel kartlar
  white: 'border border-hairline-soft bg-canvas',
  yellow: 'bg-brand-yellow text-primary',
  coral: 'bg-coral-light text-primary',
  teal: 'bg-teal-light text-primary',
  rose: 'bg-rose-light text-primary',
}

const paddingClasses: Record<'xl' | 'xxl', string> = {
  xl: 'p-6',
  xxl: 'p-8',
}
</script>

<template>
  <div class="rounded-xxxl" :class="[tintClasses[tint], paddingClasses[padding]]">
    <slot />
  </div>
</template>
