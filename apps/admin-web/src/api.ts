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
