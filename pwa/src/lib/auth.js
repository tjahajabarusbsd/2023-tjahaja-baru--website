import { api } from './api'
import { setSession, clearSession, session } from './session'
import { removePushToken } from './push'

export async function loginConsumer(phone, password) {
  const response = await api('/auth/login', {
    method: 'POST',
    auth: false,
    body: { phone_number: phone, password },
  })

  const data = response.data || {}
  setSession(data.token, 'consumer', { ...data, role: 'consumer' })
  return data
}

export async function loginCashier(phone, password) {
  const response = await api('/auth/merchant-login', {
    method: 'POST',
    auth: false,
    body: { login: phone, password },
  })

  const data = response.data || {}
  setSession(data.token, 'cashier', { ...data, role: 'cashier' })
  return data
}

export async function logout() {
  try {
    // Lepas token Web Push perangkat ini selagi token login masih berlaku.
    await removePushToken()
  } catch {
    // abaikan
  }

  try {
    if (session.role === 'cashier') {
      await api('/auth/merchant-logout', { method: 'POST' })
    } else if (session.role === 'consumer') {
      await api('/logout', { method: 'POST' })
    }
  } catch {
    // Token lokal tetap dibersihkan walaupun server tidak bisa dihubungi.
  } finally {
    clearSession()
  }
}
