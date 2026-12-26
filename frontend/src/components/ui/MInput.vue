<script setup lang="ts">
withDefaults(
  defineProps<{
    label?: string
    type?: string
    placeholder?: string
    autocomplete?: string
    error?: string
    required?: boolean
  }>(),
  {
    label: undefined,
    type: 'text',
    placeholder: undefined,
    autocomplete: undefined,
    error: undefined,
    required: false,
  },
)

const model = defineModel<string>({ default: '' })
</script>

<template>
  <label class="block">
    <span v-if="label" class="mb-1.5 block text-body-sm font-medium text-ink">
      {{ label }}<span v-if="required" class="text-coral-dark"> *</span>
    </span>
    <input
      v-model="model"
      :type="type"
      :placeholder="placeholder"
      :autocomplete="autocomplete"
      :required="required"
      :aria-invalid="Boolean(error)"
      class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 py-3 text-body-md text-ink transition-colors placeholder:text-muted focus:border-2 focus:border-brand-blue focus:outline-none"
    />
    <span v-if="error" class="mt-1 block text-caption text-coral-dark">{{ error }}</span>
  </label>
</template>
