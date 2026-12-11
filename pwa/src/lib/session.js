import { reactive } from 'vue'
import { resetHomeCache } from './homeCache'
import { clearApiCache } from './apiCache'

const storedUser = (() => {
  try {
    return JSON.parse(localStorage.getItem('theta_user') || 'null')
  } catch {
    return null
  }
})()

export const session = reactive({
  token: localStorage.getItem('theta_token') || '',
  role: localStorage.getItem('theta_role') || '',
  user: storedUser,
})

export function setSession(token, role, user) {
  session.token = token
  session.role = role
  session.user = user
  localStorage.setItem('theta_token', token)
  localStorage.setItem('theta_role', role)
  localStorage.setItem('theta_user', JSON.stringify(user))
}

export function clearSession() {
  session.token = ''
  session.role = ''
  session.user = null
  localStorage.removeItem('theta_token')
  localStorage.removeItem('theta_role')
  localStorage.removeItem('theta_user')
  resetHomeCache()
  clearApiCache()
}
