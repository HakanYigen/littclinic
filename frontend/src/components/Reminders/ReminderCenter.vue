<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import MButton from '../ui/MButton.vue'
import MModal from '../ui/MModal.vue'
import { api } from '../../services/api'

const props = withDefaults(defineProps<{
  /** Hatırlatıcı kurma penceresi açıkken bildirim modalı gösterilmez. */
  suspended?: boolean
}>(), {
  suspended: false,
})

interface DueReminder {
  id: number
  title: string
  remind_at: string | null
  creator_name: string | null
}

const due = ref<DueReminder[]>([])
const busyId = ref<number | null>(null)
const closingAll = ref(false)
const visible = computed(() => !props.suspended && due.value.length > 0)
let timer: ReturnType<typeof setInterval> | undefined
let fetching = false

function formatDateTime(iso: string | null): string {
  return iso ? new Date(iso).toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' }) : ''
}

async function refresh(): Promise<void> {
  if (fetching) return
  fetching = true

  try {
    const response = await api.get<{ data: { due: DueReminder[] } }>('/reminders')
    due.value = response.data.due ?? []
  } catch {
    // Sessizce geç; bir sonraki turda tekrar denenir.
  } finally {
    fetching = false
  }
}

async function dismiss(item: DueReminder): Promise<void> {
  busyId.value = item.id

  try {
    await api.post(`/reminders/${item.id}/dismiss`)
    due.value = due.value.filter((reminder) => reminder.id !== item.id)
  } catch {
    // Hata olursa hatırlatıcı listede kalır.
  } finally {
    busyId.value = null
  }
}

async function dismissAll(): Promise<void> {
  if (!due.value.length || closingAll.value) return
  closingAll.value = true

  try {
    await Promise.all(due.value.map((item) => api.post(`/reminders/${item.id}/dismiss`).catch(() => null)))
    await refresh()
  } finally {
    closingAll.value = false
  }
}

function onVisibility(): void {
  if (document.visibilityState === 'visible') void refresh()
}

function onRemindersChanged(): void {
  void refresh()
}

onMounted(() => {
  void refresh()
  timer = setInterval(() => { void refresh() }, 30000)
  document.addEventListener('visibilitychange', onVisibility)
  window.addEventListener('littclinic:reminders-changed', onRemindersChanged)
})

onBeforeUnmount(() => {
  if (timer) clearInterval(timer)
  document.removeEventListener('visibilitychange', onVisibility)
  window.removeEventListener('littclinic:reminders-changed', onRemindersChanged)
})
</script>

<template>
  <MModal :open="visible" title="Hatırlatıcı" @close="dismissAll">
    <p class="text-body-sm text-steel">
      {{ due.length === 1 ? 'Sizin için bir hatırlatıcı var.' : `Sizin için ${due.length} hatırlatıcı var.` }}
    </p>
    <ul class="mt-3 space-y-3">
      <li v-for="item in due" :key="item.id" class="rounded-2xl border border-hairline-soft bg-surface p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0">
            <p class="text-body-md font-medium text-ink">{{ item.title }}</p>
            <p class="mt-1 text-caption text-steel">
              {{ formatDateTime(item.remind_at) }}<template v-if="item.creator_name"> · {{ item.creator_name }}</template>
            </p>
          </div>
          <MButton variant="primary" :loading="busyId === item.id" @click="dismiss(item)">Tamam</MButton>
        </div>
      </li>
    </ul>
    <template #footer>
      <div class="flex justify-end">
        <MButton variant="secondary" :loading="closingAll" @click="dismissAll">Tümünü kapat</MButton>
      </div>
    </template>
  </MModal>
</template>
