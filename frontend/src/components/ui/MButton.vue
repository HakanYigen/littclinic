<script setup lang="ts">
type Variant = 'primary' | 'yellow' | 'blue' | 'secondary' | 'danger' | 'ghost'

withDefaults(
  defineProps<{
    variant?: Variant
    type?: 'button' | 'submit'
    disabled?: boolean
    loading?: boolean
  }>(),
  {
    variant: 'primary',
    type: 'button',
    disabled: false,
    loading: false,
  },
)

const variantClasses: Record<Variant, string> = {
  // tasarım sistemi: button-primary — siyah pill, basılınca charcoal
  primary: 'rounded-full bg-primary px-6 py-3 text-on-primary active:bg-charcoal disabled:bg-hairline disabled:text-muted',
  yellow: 'rounded-full bg-brand-yellow px-6 py-3 text-primary',
  blue: 'rounded-full bg-brand-blue px-6 py-3 text-on-primary active:bg-blue-pressed',
  secondary: 'rounded-full border border-hairline-strong bg-transparent px-6 py-3 text-ink',
  danger: 'rounded-full bg-coral-dark px-6 py-3 text-on-primary hover:opacity-90',
  ghost: 'rounded-lg bg-transparent px-3 py-2 text-ink',
}
</script>

<template>
  <button
    :type="type"
    :disabled="disabled || loading"
    class="inline-flex items-center justify-center gap-2 rounded-full text-button-md font-medium transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-blue/40 focus-visible:ring-offset-2 disabled:cursor-not-allowed"
    :class="variantClasses[variant]"
  >
    <span
      v-if="loading"
      class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
      aria-hidden="true"
    />
    <slot />
  </button>
</template>
