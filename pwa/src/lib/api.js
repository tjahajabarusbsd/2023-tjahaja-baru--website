import { session, clearSession } from './session'

const API_BASE = import.meta.env.VITE_API_BASE || '/api/v1'

export class ApiError extends Error {
  constructor(message, status, payload) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.payload = payload
  }
}

export async function api(path, { method = 'GET', body, auth = true, query, clearAuthOn401 = true } = {}) {
  const headers = { Accept: 'application/json' }
  const isFormData = typeof FormData !== 'undefined' && body instanceof FormData

  if (body !== undefined && !isFormData) headers['Content-Type'] = 'application/json'
  if (auth && session.token) headers.Authorization = `Bearer ${session.token}`

  const queryString = query ? new URLSearchParams(
    Object.entries(query).filter(([, value]) => value !== undefined && value !== null && value !== ''),
  ).toString() : ''
  const url = `${API_BASE}${path}${queryString ? `?${queryString}` : ''}`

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
    clearSession()
  }

  if (!response.ok || payload?.status === 'error') {
    throw new ApiError(payload?.message || `Permintaan gagal (${response.status})`, response.status, payload)
  }

  return payload
}
