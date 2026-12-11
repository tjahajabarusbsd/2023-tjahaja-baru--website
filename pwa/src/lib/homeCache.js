import { reactive } from 'vue'

/**
 * Cache singkat untuk halaman Beranda (stale-while-revalidate).
 * Dipakai supaya saat pengguna kembali ke Beranda, nama/point/level/kartu motor
 * langsung tampil dari data terakhir, lalu diperbarui di latar belakang.
 * Disimpan di memori saja (hilang saat aplikasi ditutup / logout).
 */
export const homeCache = reactive({
  userId: null,
  user: null,
  motors: null,
  checkin: null,
  tier: '',
  hasUnread: false,
  rewards: null,
  updatedAt: 0,
})

export function saveHomeCache(payload) {
  Object.assign(homeCache, payload, { updatedAt: Date.now() })
}

export function resetHomeCache() {
  Object.assign(homeCache, {
    userId: null,
    user: null,
    motors: null,
    checkin: null,
    tier: '',
    hasUnread: false,
    rewards: null,
    updatedAt: 0,
  })
}
