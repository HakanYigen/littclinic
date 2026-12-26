<script setup lang="ts">
type Variant = 'yellow' | 'purple' | 'coral' | 'success' | 'neutral' | 'danger'

withDefaults(defineProps<{ variant?: Variant }>(), { variant: 'neutral' })

const variantClasses: Record<Variant, string> = {
  yellow: 'bg-surface-yellow text-yellow-dark',
  purple: 'bg-surface-pricing-featured text-brand-blue',
  coral: 'bg-coral-light text-coral-dark',
  success: 'bg-success-accent text-on-primary',
  neutral: 'bg-surface text-steel',
  danger: 'bg-brand-red text-coral-dark',
}
</script>

<template>
  <span
    class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-caption font-semibold"
    :class="variantClasses[variant]"
  >
    <slot />
  </span>
</template>
