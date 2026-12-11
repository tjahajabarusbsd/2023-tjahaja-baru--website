// Lokasi pengguna untuk fitur berbasis jarak (Kuliner).
// Cache 5 menit di sessionStorage supaya pindah halaman tidak terus
// meminta izin GPS.

export const PADANG_CENTER = { lat: -0.9471, lng: 100.4172 }

const CACHE_KEY = 'theta_geo_position'
const MAX_AGE_MS = 5 * 60 * 1000

function readCache() {
  try {
    const raw = sessionStorage.getItem(CACHE_KEY)
    if (!raw) return null
    const parsed = JSON.parse(raw)
    if (!parsed?.at || Date.now() - parsed.at > MAX_AGE_MS) return null
    return parsed
  } catch {
    return null
  }
}

function writeCache(value) {
  try {
    sessionStorage.setItem(CACHE_KEY, JSON.stringify(value))
  } catch {
    // Mode privat / kuota penuh: jarak tetap dihitung dari nilai di memori.
  }
}

/**
 * @returns {Promise<{lat:number,lng:number,isFallback:boolean,at:number}>}
 * isFallback = true berarti GPS tidak tersedia/ditolak dan dipakai pusat Padang.
 */
export async function getPosition() {
  const cached = readCache()
  if (cached) return { ...cached, isFallback: Boolean(cached.isFallback) }

  if (typeof navigator === 'undefined' || !navigator.geolocation) {
    return { ...PADANG_CENTER, isFallback: true, at: Date.now() }
  }

  return new Promise((resolve) => {
    let settled = false

    const finish = (value) => {
      if (settled) return
      settled = true
      writeCache(value)
      resolve(value)
    }

    const timer = setTimeout(() => {
      finish({ ...PADANG_CENTER, isFallback: true, at: Date.now() })
    }, 8000)

    navigator.geolocation.getCurrentPosition(
      (position) => {
        clearTimeout(timer)
        finish({
          lat: position.coords.latitude,
          lng: position.coords.longitude,
          isFallback: false,
          at: Date.now(),
        })
      },
      () => {
        clearTimeout(timer)
        finish({ ...PADANG_CENTER, isFallback: true, at: Date.now() })
      },
      { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 },
    )
  })
}
