export interface ConflictDetail {
  resource_type: 'employee' | 'driver' | 'vehicle'
  resource_label: string
  resource_id: number
  resource_name: string
  existing_appointment: {
    id: number
    patient_name: string | null
    starts_at: string | null
    ends_at: string | null
    status?: string
  } | null
  overlap: { starts_at: string; ends_at: string }
  type: string
}

export interface AlternativeSlot {
  starts_at: string
  ends_at: string
}

export interface ApiErrorPayload {
  message?: string
  errors?: Record<string, string[]>
  conflicts?: ConflictDetail[]
  alternatives?: AlternativeSlot[]
  transport_warnings?: string[]
}

export class ApiError extends Error {
  status: number
  errors: Record<string, string[]>
  conflicts: ConflictDetail[]
  alternatives: AlternativeSlot[]
  transportWarnings: string[]

  constructor(
    message: string,
    status: number,
    errors: Record<string, string[]> = {},
    extra: { conflicts?: ConflictDetail[]; alternatives?: AlternativeSlot[]; transportWarnings?: string[] } = {},
  ) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.errors = errors
    this.conflicts = extra.conflicts ?? []
    this.alternatives = extra.alternatives ?? []
    this.transportWarnings = extra.transportWarnings ?? []
  }
}

const TOKEN_KEY = 'littclinic_token'

export function getToken(): string | null {
  return localStorage.getItem(TOKEN_KEY)
}

export function setToken(token: string | null): void {
  if (token) {
    localStorage.setItem(TOKEN_KEY, token)
  } else {
    localStorage.removeItem(TOKEN_KEY)
  }
}

export const AUTH_EVENTS = {
  unauthorized: 'littclinic:unauthorized',
} as const

async function request<T>(
  method: string,
  path: string,
  body?: unknown,
  options?: { headers?: Record<string, string> },
): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' }
  const token = getToken()
  if (token) {
    headers.Authorization = `Bearer ${token}`
  }
  if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
  }
  Object.assign(headers, options?.headers ?? {})

  const response = await fetch(`/api/v1${path}`, {
    method,
    headers,
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })

  return handleResponse<T>(response, path)
}

async function handleResponse<T>(response: Response, path: string): Promise<T> {
  if (response.status === 401 && !path.startsWith('/auth/login')) {
    setToken(null)
    window.dispatchEvent(new CustomEvent(AUTH_EVENTS.unauthorized))
    throw new ApiError('Oturum süresi doldu. Lütfen tekrar giriş yapın.', 401)
  }

  if (response.status === 204) {
    return undefined as T
  }

  const payload = (await response.json().catch(() => null)) as ApiErrorPayload | null

  if (!response.ok) {
    throw new ApiError(
      payload?.message ?? `İstek başarısız oldu (HTTP ${response.status}).`,
      response.status,
      payload?.errors ?? {},
      {
        conflicts: payload?.conflicts,
        alternatives: payload?.alternatives,
        transportWarnings: payload?.transport_warnings,
      },
    )
  }

  return payload as T
}

export const api = {
  get: <T>(path: string) => request<T>('GET', path),
  post: <T>(path: string, body?: unknown, options?: { headers?: Record<string, string> }) =>
    request<T>('POST', path, body, options),
  patch: <T>(path: string, body?: unknown) => request<T>('PATCH', path, body),
  delete: <T>(path: string) => request<T>('DELETE', path),
  postForm: async <T>(path: string, form: FormData, options?: { headers?: Record<string, string> }): Promise<T> => {
    const headers: Record<string, string> = { Accept: 'application/json' }
    const token = getToken()
    if (token) {
      headers.Authorization = `Bearer ${token}`
    }
    Object.assign(headers, options?.headers ?? {})

    const response = await fetch(`/api/v1${path}`, { method: 'POST', headers, body: form })

    return handleResponse<T>(response, path)
  },
  upload: async <T>(path: string, file: File): Promise<T> => {
    const form = new FormData()
    form.append('file', file)

    const headers: Record<string, string> = { Accept: 'application/json' }
    const token = getToken()
    if (token) {
      headers.Authorization = `Bearer ${token}`
    }

    const response = await fetch(`/api/v1${path}`, { method: 'POST', headers, body: form })

    return handleResponse<T>(response, path)
  },
  download: async (path: string): Promise<{ blob: Blob; name: string }> => {
    const headers: Record<string, string> = { Accept: 'application/json' }
    const token = getToken()
    if (token) {
      headers.Authorization = `Bearer ${token}`
    }

    const response = await fetch(`/api/v1${path}`, { method: 'GET', headers })

    if (!response.ok) {
      throw new ApiError(`İndirme başarısız oldu (HTTP ${response.status}).`, response.status)
    }

    const disposition = response.headers.get('Content-Disposition') ?? ''
    const nameMatch = disposition.match(/filename="?([^";]+)"?/)
    const fallbackName = path.split('/').pop() ?? 'dosya'

    return { blob: await response.blob(), name: nameMatch?.[1] ?? fallbackName }
  },
}
