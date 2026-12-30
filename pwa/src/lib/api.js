import { session, clearSession } from './session'
import { cachedResponse, cacheResponse, clearApiCache } from './apiCache'

const API_BASE = import.meta.env.VITE_API_BASE || '/api/v1'

export class ApiError extends Error {
  constructor(message, status, payload) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.payload = payload
  }
}

export async function api(path, { method = 'GET', body, auth = true, query, clearAuthOn401 = true, cache = true } = {}) {
  const headers = { Accept: 'application/json' }
  const isFormData = typeof FormData !== 'undefined' && body instanceof FormData

  if (body !== undefined && !isFormData) headers['Content-Type'] = 'application/json'
  if (auth && session.token) headers.Authorization = `Bearer ${session.token}`

  const queryString = query ? new URLSearchParams(
    Object.entries(query).filter(([, value]) => value !== undefined && value !== null && value !== ''),
  ).toString() : ''
  const url = `${API_BASE}${path}${queryString ? `?${queryString}` : ''}`

  // GET dipakai ulang maksimal 10 detik supaya pindah halaman bolak-balik
  // tidak menembak endpoint yang sama terus-menerus (memicu 429).
  const bisaCache = method === 'GET' && cache
  const cacheKey = `${url}|${auth ? session.token : 'guest'}`

  if (bisaCache) {
    const hit = cachedResponse(cacheKey)
    if (hit) return hit
  }

  const controller = new AbortController()
  const timeout = setTimeout(() => controller.abort(), 20000)

  let response
  try {
    response = await fetch(url, {
      method,
      headers,
      signal: controller.signal,
      body: body === undefined ? undefined : isFormData ? body : JSON.stringify(body),
    })
  } catch (error) {
    if (error?.name === 'AbortError') {
      throw new ApiError('Koneksi timeout. Coba lagi nanti.', 0, null)
    }
    throw new ApiError('Tidak dapat terhubung ke server. Periksa koneksi internet.', 0, null)
  } finally {
    clearTimeout(timeout)
  }

  const payload = await response.json().catch(() => null)

  if (response.status === 401 && clearAuthOn401) {
    const hadSession = Boolean(auth && session.token)
    const expiredRole = session.role
    clearSession()

    // Hanya sesi login yang habis (bukan percobaan login gagal) yang
    // diarahkan kembali ke halaman login dengan pesan sesi berakhir.
    if (hadSession) {
      const loginPath = expiredRole === 'cashier' ? '/merchant/login' : '/login'
      if (!window.location.hash.startsWith(`#${loginPath}`)) {
        window.location.hash = `#${loginPath}?expired=1`
      }
    }
  }

  if (!response.ok || payload?.status === 'error') {
    throw new ApiError(payload?.message || `Permintaan gagal (${response.status})`, response.status, payload)
  }

  if (bisaCache) {
    cacheResponse(cacheKey, payload)
  } else {
    // Mutasi berhasil: data GET lama tidak relevan lagi.
    clearApiCache()
  }

  return payload
}
