// Aturan tombol kembali / arrow back.
//
// Halaman auth (login ↔ daftar ↔ lupa password ↔ OTP) dibuka bolak-balik
// oleh pengguna. Kalau setiap perpindahan memakai router.push, entri
// history menumpuk: daftar → login → daftar → login, sehingga arrow back
// berputar di antara halaman itu dan tidak pernah sampai ke Beranda.
//
// Aturan di file ini:
// - pindah ke halaman auth yang memang satu entri di belakang: router.back()
//   supaya entri sekarang hilang dari stack;
// - selain itu (dibuka langsung / dari halaman lain): router.replace(),
//   bukan push, agar entri baru tidak menumpuk;
// - arrow back di halaman login tidak pernah mendarat di halaman auth lain;
//   kalau tidak ada halaman non-auth di belakang, kembali ke Beranda.

const AUTH_ROOT = '/login'

/** fullPath entri history sebelumnya (null bila ini entri pertama). */
export function previousPath() {
  if (typeof window === 'undefined') return ''
  return String(window.history.state?.back || '')
}

/** Buang query dan hash, sisa path saja. */
export function pathOnly(location) {
  return String(location || '').split('#')[0].split('?')[0] || '/'
}

/** True untuk /login dan semua turunannya (/login/register, /login/otp, ...). */
export function isAuthPath(location) {
  const path = pathOnly(location)
  return path === AUTH_ROOT || path.startsWith(`${AUTH_ROOT}/`)
}

/**
 * Kembali ke `target` tanpa menambah entri history.
 * Dipakai tautan "Masuk" di halaman Daftar, "Kembali ke Login" di Lupa
 * Password, dan "Ubah nomor" di OTP.
 */
export function backTo(router, target) {
  const previous = pathOnly(previousPath())
  if (previous && previous === pathOnly(target)) {
    router.back()
    return
  }
  router.replace(target)
}

/**
 * Arrow back biasa: mundur satu entri bila ada, kalau tidak ganti
 * entri sekarang dengan `fallback` (bukan push, supaya tidak menumpuk).
 */
export function backOr(router, fallback = '/') {
  if (previousPath()) {
    router.back()
    return
  }
  router.replace(fallback)
}

/**
 * Arrow back di halaman login: mundur ke halaman asal (Beranda, Scan,
 * katalog, ...), tetapi tidak pernah ke halaman auth lain supaya tidak
 * terjadi loop login ↔ daftar.
 */
export function backToOrigin(router, fallback = '/') {
  const previous = previousPath()
  if (previous && !isAuthPath(previous)) {
    router.back()
    return
  }
  router.replace(fallback)
}
