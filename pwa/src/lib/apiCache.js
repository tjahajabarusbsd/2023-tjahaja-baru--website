// Cache singkat untuk request GET + penggabungan request yang sedang jalan.
// Tujuan: navigasi cepat antar halaman tidak menembak endpoint yang sama
// berulang kali (penyebab 429 "Terlalu banyak percobaan").
const TTL_MS = 10000

const store = new Map()
const inflight = new Map()

export function cachedResponse(key) {
  const hit = store.get(key)
  if (!hit) return null

  if (hit.expires <= Date.now()) {
    store.delete(key)
    return null
  }

  return hit.data
}

export function cacheResponse(key, data) {
  store.set(key, { data, expires: Date.now() + TTL_MS })
}

export function pendingRequest(key) {
  return inflight.get(key) || null
}

export function trackRequest(key, promise) {
  inflight.set(key, promise)
  promise.catch(() => {}).finally(() => inflight.delete(key))
}

export function clearApiCache() {
  store.clear()
}
