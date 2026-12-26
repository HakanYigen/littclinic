import { defineStore } from 'pinia'
import { api, getToken, setToken } from '../services/api'

export interface AuthUser {
  id: number
  name: string
  email: string
  phone: string | null
  display_color: string | null
  is_active: boolean
  mfa_enabled?: boolean
  roles?: string[]
}

interface LoginResponse {
  token: string
  user: AuthUser
}

interface MeResponse {
  user: AuthUser
  permissions: string[]
}
export const useAuthStore = defineStore('auth', {
  state: () => ({
    token: getToken(),
    user: null as AuthUser | null,
    permissions: [] as string[],
  }),

  getters: {
    isAuthenticated: (state) => Boolean(state.token),
    hasPermission: (state) => (permission: string) => state.permissions.includes(permission),
    isSuperAdmin: (state) => (state.user?.roles ?? []).includes('super_admin'),
  },

  actions: {
    async login(email: string, password: string): Promise<void> {
      const response = await api.post<LoginResponse>('/auth/login', { email, password })

      this.token = response.token
      setToken(response.token)
      this.user = response.user
      // Menü/yetki görünürlüğü için izinleri hemen yükle
      await this.fetchMe()
    },

    async fetchMe(): Promise<void> {
      const response = await api.get<MeResponse>('/me')

      this.user = response.user
      this.permissions = response.permissions
    },

    async logout(): Promise<void> {
      try {
        await api.post('/auth/logout')
      } catch {
        // Ağ hatasında bile yerel oturumu temizle
      }

      this.token = null
      this.user = null
      this.permissions = []
      setToken(null)
    },
  },
})
