import { describe, expect, it, vi } from 'vitest'
import { apiIsAvailable } from './api'

describe('API availability', () => {
  it('reads the same-origin health endpoint', async () => {
    const request = vi.fn<typeof fetch>().mockResolvedValue(Response.json({ status: 'ok' }))
    await expect(apiIsAvailable(request)).resolves.toBe(true)
    expect(request).toHaveBeenCalledWith('/api/v1/health', {
      headers: { Accept: 'application/json' },
    })
  })

  it('handles unavailable and invalid responses', async () => {
    const request = vi.fn<typeof fetch>()
      .mockRejectedValueOnce(new Error('offline'))
      .mockResolvedValueOnce(new Response('unavailable', { status: 503 }))
      .mockResolvedValueOnce(Response.json({ status: 'unexpected' }))

    await expect(apiIsAvailable(request)).resolves.toBe(false)
    await expect(apiIsAvailable(request)).resolves.toBe(false)
    await expect(apiIsAvailable(request)).resolves.toBe(false)
  })
})
