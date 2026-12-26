<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { IconCalendar, IconChevronLeft, IconChevronRight } from '@tabler/icons-vue'

const props = withDefaults(defineProps<{
  label?: string
  error?: string
  required?: boolean
  placeholder?: string
  min?: string
  max?: string
  size?: 'sm' | 'md'
  clearable?: boolean
}>(), {
  label: undefined,
  error: undefined,
  required: false,
  placeholder: 'gg.aa.yyyy',
  min: undefined,
  max: undefined,
  size: 'md',
  clearable: true,
})

const model = defineModel<string>({ default: '' })

const weekdays = ['Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz']
const today = new Date()
const open = ref(false)
const wrapper = ref<HTMLElement | null>(null)
const viewMonth = ref(startOfMonth(parseKey(model.value) ?? today))

function startOfMonth(date: Date): Date {
  return new Date(date.getFullYear(), date.getMonth(), 1)
}

function parseKey(key: string | null | undefined): Date | null {
  if (!key || !/^\d{4}-\d{2}-\d{2}$/.test(key)) return null
  const [year, month, day] = key.split('-').map(Number)
  const parsed = new Date(year, month - 1, day)
  return Number.isNaN(parsed.getTime()) ? null : parsed
}

function toKey(date: Date): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

function formatDisplay(date: Date | null): string {
  return date ? date.toLocaleDateString('tr-TR') : ''
}

const selected = computed(() => parseKey(model.value))
const displayValue = computed(() => formatDisplay(selected.value))
const monthLabel = computed(() => viewMonth.value.toLocaleDateString('tr-TR', { month: 'long', year: 'numeric' }))

const days = computed(() => {
  const first = startOfMonth(viewMonth.value)
  const offset = (first.getDay() + 6) % 7
  const start = new Date(first)
  start.setDate(first.getDate() - offset)

  return Array.from({ length: 42 }, (_, index) => {
    const date = new Date(start)
    date.setDate(start.getDate() + index)
    return date
  })
})

function isSameMonth(date: Date): boolean {
  return date.getMonth() === viewMonth.value.getMonth() && date.getFullYear() === viewMonth.value.getFullYear()
}

function isToday(date: Date): boolean {
  return toKey(date) === toKey(today)
}

function isSelected(date: Date): boolean {
  return model.value === toKey(date)
}

function isDisabled(date: Date): boolean {
  const key = toKey(date)
  if (props.min && key < props.min) return true
  if (props.max && key > props.max) return true
  return false
}

function openPicker(): void {
  viewMonth.value = startOfMonth(selected.value ?? today)
  open.value = true
}

function closePicker(): void {
  open.value = false
}

function shiftMonth(delta: number): void {
  viewMonth.value = new Date(viewMonth.value.getFullYear(), viewMonth.value.getMonth() + delta, 1)
}

function selectDay(date: Date): void {
  if (isDisabled(date)) return
  model.value = toKey(date)
  closePicker()
}

function clear(): void {
  model.value = ''
  closePicker()
}

function goToday(): void {
  const key = toKey(today)
  if (props.min && key < props.min) return
  if (props.max && key > props.max) return
  model.value = key
  viewMonth.value = startOfMonth(today)
  closePicker()
}

function handleOutside(event: PointerEvent): void {
  if (wrapper.value && !wrapper.value.contains(event.target as Node)) {
    closePicker()
  }
}

onMounted(() => document.addEventListener('pointerdown', handleOutside))
onBeforeUnmount(() => document.removeEventListener('pointerdown', handleOutside))
</script>

<template>
  <div ref="wrapper" class="relative">
    <label v-if="label" class="mb-1.5 block text-body-sm font-medium text-ink">
      {{ label }}<span v-if="required" class="text-coral-dark"> *</span>
    </label>

    <button
      type="button"
      class="flex w-full items-center justify-between gap-2 rounded-lg border bg-canvas px-3 text-left transition-colors"
      :class="[
        error ? 'border-coral-dark' : 'border-hairline-strong hover:border-hairline',
        size === 'sm' ? 'h-9 text-body-sm' : 'h-11 text-body-md',
      ]"
      :aria-expanded="open"
      @click="openPicker"
    >
      <span :class="displayValue ? 'text-ink' : 'text-stone'">{{ displayValue || placeholder }}</span>
      <IconCalendar class="size-4 shrink-0 text-steel" stroke="1.8" aria-hidden="true" />
    </button>

    <p v-if="error" class="mt-1 text-caption text-coral-dark">{{ error }}</p>

    <div v-if="open" class="absolute left-0 z-50 mt-1 w-[292px] rounded-xl border border-hairline bg-canvas p-3 shadow-modal">
      <div class="flex items-center justify-between">
        <button type="button" class="flex size-8 items-center justify-center rounded-full text-ink transition-colors hover:bg-surface" aria-label="Önceki ay" @click="shiftMonth(-1)">
          <IconChevronLeft class="size-4" stroke="1.8" />
        </button>
        <p class="text-body-sm font-semibold capitalize text-ink">{{ monthLabel }}</p>
        <button type="button" class="flex size-8 items-center justify-center rounded-full text-ink transition-colors hover:bg-surface" aria-label="Sonraki ay" @click="shiftMonth(1)">
          <IconChevronRight class="size-4" stroke="1.8" />
        </button>
      </div>

      <div class="mt-2 grid grid-cols-7 gap-1">
        <span v-for="day in weekdays" :key="day" class="py-1 text-center text-micro text-steel">{{ day }}</span>
        <button
          v-for="day in days"
          :key="toKey(day)"
          type="button"
          class="flex size-8 items-center justify-center rounded-full text-caption transition-colors"
          :class="[
            isSelected(day)
              ? 'bg-primary text-on-primary'
              : isToday(day)
                ? 'bg-surface font-semibold text-ink ring-1 ring-brand-blue'
                : isSameMonth(day)
                  ? 'text-ink hover:bg-surface'
                  : 'text-stone hover:bg-surface',
            isDisabled(day) ? 'cursor-not-allowed opacity-30' : '',
          ]"
          :disabled="isDisabled(day)"
          @click="selectDay(day)"
        >
          {{ day.getDate() }}
        </button>
      </div>

      <div class="mt-2 flex items-center justify-between border-t border-hairline-soft pt-2">
        <button v-if="clearable" type="button" class="text-caption text-steel transition-colors hover:text-ink" @click="clear">Temizle</button>
        <span v-else />
        <button type="button" class="text-caption font-medium text-brand-blue" @click="goToday">Bugün</button>
      </div>
    </div>
  </div>
</template>
