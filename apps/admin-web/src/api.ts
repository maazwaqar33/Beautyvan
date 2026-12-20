export async function apiIsAvailable(fetchApi: typeof fetch = fetch): Promise<boolean> {
  try {
    const response = await fetchApi('/api/v1/health', { headers: { Accept: 'application/json' } })
    if (!response.ok) return false
    const data: unknown = await response.json()
    return data !== null && typeof data === 'object' && 'status' in data && data.status === 'ok'
  } catch {
    return false
  }
}

export interface AdminProfile {
  organization: string
  displayName: string
  role: string
  csrfToken: string
  canManageAppearance: boolean
}

export interface Overview {
  vans: number
  staff: number
  customers: number
  treatments: number
  consultations: number
}

export type Palette = 'sage' | 'champagne' | 'slate'
export type Theme = 'light' | 'dark' | 'system'

export interface Appearance {
  palette: Palette
  version: number
}

export class ApiError extends Error {
  constructor(public readonly status: number, public readonly code: string, public readonly detail = '') {
    super(code)
  }
}

export async function requestAdmin<T>(path: string, options: RequestInit = {}): Promise<T> {
  const response = await fetch(`/api/v1/admin/${path}`, {
    ...options,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', ...options.headers },
  })
  if (!response.ok) {
    const error = await response.json().catch(() => null)
    throw new ApiError(
      response.status,
      typeof error?.code === 'string' ? error.code : 'request_failed',
      typeof error?.message === 'string' ? error.message : '',
    )
  }
  return response.status === 204 ? undefined as T : response.json()
}

export const getSession = () => requestAdmin<AdminProfile>('session')
export const getOverview = () => requestAdmin<Overview>('overview')
export const getAppearance = () => requestAdmin<Appearance>('appearance')
export const signIn = (credentials: { organization: string; email: string; password: string; code: string }) =>
  requestAdmin<AdminProfile>('session', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(credentials),
  })
export const signOut = (csrfToken: string) => requestAdmin<void>('session', {
  method: 'DELETE',
  headers: { 'X-CSRF-Token': csrfToken },
})
export const requestRecovery = (details: { organization: string; email: string }) =>
  requestAdmin<{ status: 'accepted' }>('recovery', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(details),
  })
export const completeRecovery = (details: { token: string; password: string; code: string }) =>
  requestAdmin<void>('recovery', {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(details),
  })
export const publishAppearance = (appearance: Appearance, csrfToken: string) =>
  requestAdmin<Appearance>('appearance', {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
    body: JSON.stringify(appearance),
  })
