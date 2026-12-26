<script setup lang="ts">
import { reactive, ref, watch } from 'vue'
import MBadge from '../ui/MBadge.vue'
import MButton from '../ui/MButton.vue'
import MDatePicker from '../ui/MDatePicker.vue'
import MInput from '../ui/MInput.vue'
import MModal from '../ui/MModal.vue'
import { useDialog } from '../../composables/useDialog'
import { ApiError, api } from '../../services/api'

interface ReminderUser {
  id: number
  name: string
  job_title: string | null
}

interface ReminderItem {
  id: number
  user_id: number
  target_name: string | null
  creator_name: string | null
  title: string
  remind_at: string | null
  is_due: boolean
}

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()
const dialog = useDialog()

const users = ref<ReminderUser[]>([])
const created = ref<ReminderItem[]>([])
const loading = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)
const fieldErrors = ref<Record<string, string[]>>({})

const form = reactive({
  user_id: '' as number | '',
  title: '',
  date: '',
  time: '14:00',
})
const minDate = ref(localDateKey())

function localDateKey(date = new Date()): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

/** Varsayılan hatırlatıcı zamanı: şu andan 1 saat sonrası (5 dakikaya yuvarlanır). */
function defaultSlot(): { date: string; time: string } {
  const slot = new Date(Date.now() + 60 * 60 * 1000)
  slot.setMinutes(Math.ceil(slot.getMinutes() / 5) * 5, 0, 0)

  return {
    date: localDateKey(slot),
    time: `${String(slot.getHours()).padStart(2, '0')}:${String(slot.getMinutes()).padStart(2, '0')}`,
  }
}

function formatDateTime(iso: string | null): string {
  return iso ? new Date(iso).toLocaleString('tr-TR', { dateStyle: 'short', timeStyle: 'short' }) : '—'
}

function resetForm(): void {
  const slot = defaultSlot()
  Object.assign(form, {
    user_id: '',
    title: '',
    date: slot.date,
    time: slot.time,
  })
  minDate.value = localDateKey()
  fieldErrors.value = {}
  error.value = null
}

async function load(): Promise<void> {
  loading.value = true

  try {
    const response = await api.get<{ data: { created: ReminderItem[]; users: ReminderUser[] } }>('/reminders')
    users.value = response.data.users ?? []
    created.value = response.data.created ?? []
  } catch {
    // liste yenilenemezse mevcut hâli korunur
  } finally {
    loading.value = false
  }
}

watch(() => props.open, (open) => {
  if (open) {
    notice.value = null
    resetForm()
    void load()
  }
})

async function save(): Promise<void> {
  fieldErrors.value = {}
  error.value = null
  notice.value = null

  const validation: Record<string, string[]> = {}
  if (!form.user_id) validation.user_id = ['Kişi seçin.']
  if (!form.title.trim()) validation.title = ['Hatırlatıcı notu yazın.']
  if (!form.date || !form.time) validation.remind_at = ['Tarih ve saat seçin.']

  if (Object.keys(validation).length) {
    fieldErrors.value = validation
    return
  }

  saving.value = true

  try {
    const response = await api.post<{ data: ReminderItem }>('/reminders', {
      user_id: form.user_id,
      title: form.title.trim(),
      remind_at: `${form.date}T${form.time}`,
    })
    const saved = response.data

    notice.value = `Hatırlatıcı kaydedildi. ${formatDateTime(saved.remind_at)} zamanında yalnızca ${saved.target_name ?? 'seçilen kişi'} kullanıcısının ekranında açılacak; size gösterilmez.`
    form.title = ''
    await load()
    window.dispatchEvent(new Event('littclinic:reminders-changed'))
  } catch (err) {
    if (err instanceof ApiError) {
      fieldErrors.value = err.errors
      if (Object.keys(err.errors).length === 0) error.value = err.message
    } else {
      error.value = 'Hatırlatıcı kaydedilemedi.'
    }
  } finally {
    saving.value = false
  }
}

async function remove(item: ReminderItem): Promise<void> {
  if (!await dialog.confirm(`"${item.title}" hatırlatıcısı silinsin mi?`)) return

  try {
    await api.delete(`/reminders/${item.id}`)
    await load()
    window.dispatchEvent(new Event('littclinic:reminders-changed'))
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Hatırlatıcı silinemedi.'
  }
}
</script>

<template>
  <MModal :open="open" title="Hatırlatıcılar" wide @close="emit('close')">
    <p class="text-body-sm text-steel">
      Bir kişi için tarih ve saat seçerek hatırlatıcı kurun. Hatırlatıcıyı siz görmezsiniz; zamanı gelince yalnızca seçtiğiniz kişinin panel ekranında bildirim penceresi olarak açılır.
    </p>

    <form id="reminder-form" class="mt-4 space-y-4" novalidate @submit.prevent="save">
      <div class="grid gap-3 sm:grid-cols-2">
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Kişi <span class="text-coral-dark">*</span></span>
          <select
            v-model="form.user_id"
            class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink"
          >
            <option value="">Kişi seçin</option>
            <option v-for="user in users" :key="user.id" :value="user.id">
              {{ user.name }}{{ user.job_title ? ` · ${user.job_title}` : '' }}
            </option>
          </select>
          <span v-if="fieldErrors.user_id?.[0]" class="mt-1 block text-caption text-coral-dark">{{ fieldErrors.user_id[0] }}</span>
        </label>

        <MInput
          v-model="form.title"
          label="Hatırlatıcı notu"
          required
          placeholder="Örn. 14:00 seansı var, izinli — hatırlat"
          :error="fieldErrors.title?.[0]"
        />
      </div>

      <div class="grid gap-3 sm:grid-cols-2">
        <div>
          <MDatePicker v-model="form.date" label="Tarih" required :min="minDate" :error="fieldErrors.remind_at?.[0]" />
        </div>
        <label class="block">
          <span class="mb-1.5 block text-body-sm font-medium text-ink">Saat <span class="text-coral-dark">*</span></span>
          <input
            v-model="form.time"
            type="time"
            class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink"
          />
        </label>
      </div>

      <p v-if="error" class="rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>
      <p v-if="notice" class="rounded-xl bg-surface-yellow p-3 text-body-sm text-yellow-dark">{{ notice }}</p>

      <div class="flex justify-end">
        <MButton variant="primary" type="submit" :loading="saving">Hatırlatıcı kur</MButton>
      </div>
    </form>

    <div class="mt-6 border-t border-hairline-soft pt-4">
      <p class="text-body-sm font-medium text-ink">Oluşturduğunuz hatırlatıcılar</p>
      <ul v-if="created.length" class="mt-2 space-y-2">
        <li
          v-for="item in created"
          :key="item.id"
          class="flex flex-wrap items-start justify-between gap-2 rounded-xl border border-hairline-soft bg-surface p-3"
        >
          <div class="min-w-0">
            <p class="text-body-sm font-medium text-ink">{{ item.title }}</p>
            <p class="mt-0.5 text-caption text-steel">{{ item.target_name }} · {{ formatDateTime(item.remind_at) }}</p>
          </div>
          <div class="flex items-center gap-3">
            <MBadge :variant="item.is_due ? 'yellow' : 'neutral'">{{ item.is_due ? 'Zamanı geldi' : 'Planlandı' }}</MBadge>
            <button type="button" class="text-caption font-medium text-coral-dark" @click="remove(item)">Sil</button>
          </div>
        </li>
      </ul>
      <p v-else-if="!loading" class="mt-2 text-caption text-steel">Henüz hatırlatıcı yok.</p>
    </div>
  </MModal>
</template>
