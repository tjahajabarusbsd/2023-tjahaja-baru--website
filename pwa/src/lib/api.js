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

export async function api(path, { method = 'GET', body, auth = true } = {}) {
  const headers = { Accept: 'application/json' }

  if (body !== undefined) headers['Content-Type'] = 'application/json'
  if (auth && session.token) headers.Authorization = `Bearer ${session.token}`

  let response
  try {
    response = await fetch(`${API_BASE}${path}`, {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
    })
  } catch {
    throw new ApiError('Tidak dapat terhubung ke server. Periksa koneksi internet.', 0, null)
  }

  const payload = await response.json().catch(() => null)

  if (response.status === 401) {
    clearSession()
  }

  if (!response.ok || payload?.status === 'error') {
    throw new ApiError(payload?.message || `Permintaan gagal (${response.status})`, response.status, payload)
  }

  return payload
}
