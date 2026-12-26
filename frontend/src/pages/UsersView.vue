<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import MBadge from '../components/ui/MBadge.vue'
import { useDialog } from '../composables/useDialog'
import MButton from '../components/ui/MButton.vue'
import MModal from '../components/ui/MModal.vue'
import { ApiError, api } from '../services/api'
import { useAuthStore } from '../stores/auth'

interface UserEmployee {
  id: number
  employee_no: string
  job_title: string | null
  is_active: boolean
}

interface UserItem {
  id: number
  name: string
  email: string
  phone: string | null
  display_color: string | null
  is_active: boolean
  roles?: string[]
  employee?: UserEmployee | null
}

interface EmployeeOption {
  id: number
  name: string
  job_title: string | null
  user_id: number | null
  linked_user: { id: number; name: string; email: string } | null
}

interface UserListResponse {
  data: UserItem[]
  meta: { current_page: number; last_page: number; total: number }
}
interface RoleItem { id: number; slug: string; name: string; description: string | null }

const auth = useAuthStore()
const dialog = useDialog()

const users = ref<UserItem[]>([])
const employees = ref<EmployeeOption[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const busyId = ref<number | null>(null)
const search = ref('')
const roles = ref<RoleItem[]>([])
const roleModal = ref(false)
const selectedUser = ref<UserItem | null>(null)
const selectedRoles = ref<string[]>([])

const employeeModal = ref(false)
const selectedEmployeeId = ref('')
const employeeError = ref<string | null>(null)

const canManage = computed(() => auth.hasPermission('users.deactivate'))
const canManageRoles = computed(() => auth.hasPermission('users.roles.manage'))
const canLinkEmployee = computed(() => auth.hasPermission('users.update'))

const filtered = computed(() => {
  const term = search.value.trim().toLowerCase()
  if (!term) return users.value
  return users.value.filter((user) => `${user.name} ${user.email}`.toLowerCase().includes(term))
})

function initials(name: string): string {
  return name.split(' ').filter(Boolean).map((part) => part[0]).slice(0, 2).join('').toUpperCase()
}

function employeeLabel(employee: UserEmployee): string {
  const parts = [employee.job_title || 'Personel']
  if (employee.employee_no) parts.push(employee.employee_no)
  return parts.join(' · ')
}

function employeeOptionLabel(employee: EmployeeOption): string {
  const parts = [employee.name]
  if (employee.job_title) parts.push(employee.job_title)
  if (employee.linked_user && employee.linked_user.id !== selectedUser.value?.id) {
    parts.push(`(${employee.linked_user.name} hesabına bağlı)`)
  }
  return parts.join(' · ')
}

function employeeOptionDisabled(employee: EmployeeOption): boolean {
  return Boolean(employee.linked_user && employee.linked_user.id !== selectedUser.value?.id)
}

async function load(): Promise<void> {
  loading.value = true
  error.value = null

  try {
    const response = await api.get<UserListResponse>('/users')
    users.value = response.data
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Kullanıcılar yüklenemedi.'
  } finally {
    loading.value = false
  }
}

let rolesLoaded = false
let employeesLoaded = false

async function loadAuxData(): Promise<void> {
  if (canManageRoles.value && !rolesLoaded) {
    rolesLoaded = true
    const roleResponse = await api.get<{ data: RoleItem[] }>('/user-roles').catch(() => ({ data: [] }))
    roles.value = roleResponse.data
  }
  if (canLinkEmployee.value && !employeesLoaded) {
    employeesLoaded = true
    const employeeResponse = await api.get<{ data: EmployeeOption[] }>('/employees').catch(() => ({ data: [] }))
    employees.value = employeeResponse.data
  }
}

// İzinler /me çağrısıyla sayfa açıldıktan sonra gelebilir; rolleri ve
// personel listesini izinler hazır olunca yükle.
watch([canManageRoles, canLinkEmployee], () => { void loadAuxData() }, { immediate: true })

function openRoleModal(user: UserItem): void {
  selectedUser.value = user
  selectedRoles.value = [...(user.roles ?? [])]
  roleModal.value = true
}

async function saveRoles(): Promise<void> {
  if (!selectedUser.value || selectedRoles.value.length === 0) return
  busyId.value = selectedUser.value.id
  try {
    const response = await api.patch<{ data: UserItem }>(`/users/${selectedUser.value.id}/roles`, { roles: selectedRoles.value })
    const item = users.value.find((user) => user.id === selectedUser.value?.id)
    if (item) item.roles = response.data.roles
    roleModal.value = false
  } catch (err) {
    error.value = err instanceof ApiError ? err.message : 'Roller kaydedilemedi.'
  } finally {
    busyId.value = null
  }
}

/* ---------------- Personel bağlantısı ---------------- */
function openEmployeeModal(user: UserItem): void {
  selectedUser.value = user
  selectedEmployeeId.value = user.employee ? String(user.employee.id) : ''
  employeeError.value = null
  employeeModal.value = true
}

async function saveEmployee(): Promise<void> {
  if (!selectedUser.value) return
  busyId.value = selectedUser.value.id
  employeeError.value = null

  try {
    const response = await api.patch<{ data: UserItem }>(`/users/${selectedUser.value.id}/employee`, {
      employee_id: selectedEmployeeId.value ? Number(selectedEmployeeId.value) : null,
    })
    const item = users.value.find((user) => user.id === selectedUser.value?.id)
    if (item) item.employee = response.data.employee ?? null

    // Personel listesindeki bağlantı durumunu tazele
    const employeeResponse = await api.get<{ data: EmployeeOption[] }>('/employees').catch(() => null)
    if (employeeResponse) employees.value = employeeResponse.data

    employeeModal.value = false
  } catch (err) {
    if (err instanceof ApiError) {
      employeeError.value = Object.values(err.errors)[0]?.[0] ?? err.message
    } else {
      employeeError.value = 'Personel bağlantısı kaydedilemedi.'
    }
  } finally {
    busyId.value = null
  }
}

async function unlinkEmployee(): Promise<void> {
  selectedEmployeeId.value = ''
  await saveEmployee()
}

async function toggleStatus(user: UserItem): Promise<void> {
  const next = !user.is_active
  const action = next ? 'aktifleştirmek' : 'pasife almak'

  if (!await dialog.confirm(`${user.name} kullanıcısını ${action} istediğinize emin misiniz?${next ? '' : ' Pasif kullanıcı giriş yapamaz ve açık oturumları kapanır.'}`)) {
    return
  }

  busyId.value = user.id
  error.value = null

  try {
    const response = await api.patch<{ data: { id: number; is_active: boolean } }>(`/users/${user.id}/status`, { is_active: next })
    const item = users.value.find((u) => u.id === user.id)
    if (item) item.is_active = response.data.is_active
  } catch (err) {
    if (err instanceof ApiError) {
      error.value = Object.values(err.errors)[0]?.[0] ?? err.message
    }
  } finally {
    busyId.value = null
  }
}

onMounted(load)
</script>

<template>
  <div class="py-8">
    <h1 class="text-heading-2 text-ink">Kullanıcılar</h1>
    <p class="mt-1 text-body-sm text-steel">
      Panel hesapları. Pasif kullanıcı giriş yapamaz; admin yeniden aktifleştirdiğinde giriş yapabilir.
      Asıl personel kaydı <RouterLink to="/personel" class="font-medium text-brand-blue">Personel</RouterLink>
      sayfasından eklenir; personel eklerken buradaki hesap birlikte oluşturulur veya mevcut bir kullanıcı bağlanır.
    </p>

    <div class="mt-6 flex flex-wrap items-center gap-3">
      <input
        v-model="search"
        type="search"
        placeholder="Ad veya e-posta ara…"
        class="h-10 w-full max-w-[24rem] rounded-lg border border-hairline bg-surface px-3 text-body-sm"
      />
      <span class="text-caption text-steel">{{ users.length }} kullanıcı</span>
    </div>

    <p v-if="error" class="mt-4 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ error }}</p>
    <p v-if="loading" class="mt-8 text-body-sm text-stone">Yükleniyor…</p>

    <ul v-else class="mt-6 space-y-2">
      <li
        v-for="user in filtered"
        :key="user.id"
        class="flex flex-wrap items-center justify-between gap-3 rounded-xxxl border border-hairline-soft bg-canvas p-4"
        :class="{ 'opacity-60': !user.is_active }"
      >
        <div class="flex min-w-0 items-center gap-3">
          <span
            class="flex size-10 shrink-0 items-center justify-center rounded-full text-micro font-semibold text-on-primary"
            :style="{ backgroundColor: user.display_color ?? '#4262ff' }"
          >
            {{ initials(user.name) }}
          </span>
          <div class="min-w-0">
            <p class="truncate text-body-md font-medium text-ink">{{ user.name }}</p>
            <p class="truncate text-caption text-steel">{{ user.email }} · {{ user.roles?.join(', ') || 'rol yok' }}</p>
            <p class="truncate text-caption" :class="user.employee ? 'text-steel' : 'text-stone'">
              <template v-if="user.employee">Personel: {{ employeeLabel(user.employee) }}</template>
              <template v-else>Personel kaydı bağlı değil (puantaj giriş/çıkışı yapamaz)</template>
            </p>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
          <MBadge :variant="user.is_active ? 'success' : 'neutral'">{{ user.is_active ? 'Aktif' : 'Pasif' }}</MBadge>
          <button
            v-if="canManage && user.id !== auth.user?.id"
            type="button"
            class="text-body-sm font-medium"
            :class="user.is_active ? 'text-coral-dark' : 'text-brand-blue'"
            :disabled="busyId === user.id"
            @click="toggleStatus(user)"
          >
            {{ user.is_active ? 'Pasife al' : 'Aktifleştir' }}
          </button>
          <button
            v-if="canLinkEmployee"
            type="button"
            class="text-body-sm font-medium text-brand-blue"
            @click="openEmployeeModal(user)"
          >
            Personel bağla
          </button>
          <button
            v-if="canManageRoles"
            type="button"
            class="text-body-sm font-medium text-brand-blue"
            @click="openRoleModal(user)"
          >
            Roller
          </button>
          <span v-else-if="user.id === auth.user?.id" class="text-caption text-stone">(siz)</span>
        </div>
      </li>
      <li v-if="filtered.length === 0" class="text-body-sm text-steel">Kullanıcı bulunamadı.</li>
    </ul>

    <MModal :open="roleModal" :title="`${selectedUser?.name ?? ''} · Roller`" @close="roleModal = false">
      <p class="text-body-sm text-steel">Bu kullanıcı için bir veya daha fazla rol seçin. Yönetici rolleri tüm modüllere erişebilir.</p>
      <div class="mt-4 space-y-2">
        <label v-for="role in roles" :key="role.slug" class="flex items-start gap-3 rounded-xl border border-hairline-soft p-3">
          <input v-model="selectedRoles" type="checkbox" :value="role.slug" class="mt-1 size-4 accent-brand-blue" />
          <span>
            <span class="block text-body-sm font-medium text-ink">{{ role.name }}</span>
            <span class="block text-caption text-steel">{{ role.description || role.slug }}</span>
          </span>
        </label>
      </div>
      <template #footer>
        <div class="flex justify-end gap-3">
          <MButton variant="secondary" @click="roleModal = false">Vazgeç</MButton>
          <MButton variant="primary" :disabled="selectedRoles.length === 0" :loading="busyId === selectedUser?.id" @click="saveRoles">Kaydet</MButton>
        </div>
      </template>
    </MModal>

    <MModal :open="employeeModal" :title="`${selectedUser?.name ?? ''} · Personel Bağlantısı`" @close="employeeModal = false">
      <p class="text-body-sm text-steel">
        Kullanıcıyı bir personel kaydına bağlayın. Bağlı kullanıcı, Puantaj ekranında bu personel kaydı için giriş/çıkış yapabilir.
        Bir kullanıcı yalnızca bir personel kaydına bağlanabilir.
      </p>
      <label class="mt-4 block">
        <span class="mb-1.5 block text-body-sm font-medium text-ink">Personel kaydı</span>
        <select v-model="selectedEmployeeId" class="h-11 w-full rounded-lg border border-hairline-strong bg-canvas px-3 text-body-md text-ink">
          <option value="">Bağlantı yok</option>
          <option
            v-for="employee in employees"
            :key="employee.id"
            :value="String(employee.id)"
            :disabled="employeeOptionDisabled(employee)"
          >
            {{ employeeOptionLabel(employee) }}
          </option>
        </select>
      </label>
      <p v-if="selectedUser?.employee" class="mt-2 text-caption text-steel">
        Şu anki bağlantı: {{ employeeLabel(selectedUser.employee) }}
      </p>
      <p v-if="employeeError" class="mt-3 rounded-xl bg-brand-red p-3 text-body-sm text-coral-dark">{{ employeeError }}</p>
      <template #footer>
        <div class="flex flex-wrap justify-end gap-3">
          <MButton v-if="selectedEmployeeId" variant="ghost" class="text-coral-dark" :disabled="busyId === selectedUser?.id" @click="unlinkEmployee">Bağlantıyı kaldır</MButton>
          <MButton variant="secondary" @click="employeeModal = false">Vazgeç</MButton>
          <MButton variant="primary" :loading="busyId === selectedUser?.id" @click="saveEmployee">Kaydet</MButton>
        </div>
      </template>
    </MModal>
  </div>
</template>
