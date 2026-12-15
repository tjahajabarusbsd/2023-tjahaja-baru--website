import { api } from './api'

let cached = null

// Flag backend: selama true, pemilik voucher boleh menukarkan voucher
// miliknya sendiri lewat tab Voucher di halaman Scan.
export async function isVoucherSelfRedeemEnabled() {
  if (cached !== null) return cached
  try {
    const response = await api('/app-config', { auth: false })
    cached = response?.data?.voucher_self_redeem === true
    return cached
  } catch {
    return false
  }
}
