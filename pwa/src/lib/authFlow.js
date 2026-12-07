// Penjaga stack halaman auth.
//
// Android memakai pushAndRemoveUntil + PopScope(canPop:false) agar halaman
// sukses tidak bisa dibuka lagi lewat tombol back. Di browser, history API
// tidak bisa menghapus entry lama, jadi kita jaga dengan dua penanda:
// - authSuccessPending: hanya boleh membuka halaman sukses sekali setelah OTP.
// - authFlowDone: setelah sukses, halaman OTP/register/reset lama ditolak.
const SUCCESS_PENDING = 'theta_auth_success_pending'
const FLOW_DONE = 'theta_auth_flow_done'

export const AUTH_FLOW_ROUTES = new Set([
  'register',
  'forgot-password',
  'otp',
  'reset-password',
])

export function beginAuthSuccess() {
  sessionStorage.setItem(SUCCESS_PENDING, '1')
}

export function isAuthSuccessPending() {
  return sessionStorage.getItem(SUCCESS_PENDING) === '1'
}

export function completeAuthSuccess() {
  sessionStorage.removeItem(SUCCESS_PENDING)
  sessionStorage.setItem(FLOW_DONE, '1')
}

export function isAuthFlowDone() {
  return sessionStorage.getItem(FLOW_DONE) === '1'
}

export function clearAuthFlowDone() {
  sessionStorage.removeItem(FLOW_DONE)
}
