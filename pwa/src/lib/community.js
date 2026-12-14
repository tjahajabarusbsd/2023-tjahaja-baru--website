// Segmen tab Komunitas + label status keanggotaan.
// Satu sumber supaya CommunityView dan ClubDetailView tidak berbeda teks.

export const COMMUNITY_SEGMENTS = [
  { id: 'touring', label: 'Touring' },
  { id: 'klub', label: 'Klub' },
  { id: 'event', label: 'Event' },
]

// Fase A belum punya acara (touring/event baru dibuat di Fase B), jadi tab
// awal dibuka di Klub. Kembalikan ke 'touring' saat T8 merilis daftar acara.
export const DEFAULT_SEGMENT = 'klub'

export function readSegment(value) {
  return COMMUNITY_SEGMENTS.some((segment) => segment.id === value) ? value : DEFAULT_SEGMENT
}

/** Kelas CSS status keanggotaan: member (hijau), pending (krem), lainnya kosong. */
export function stateClass(state) {
  if (state === 'member') return 'is-member'
  if (state === 'pending') return 'is-pending'
  return ''
}

/** Hanya status yang sudah pasti yang ditampilkan sebagai chip. */
export function stateLabel(item) {
  if (!item) return ''
  if (item.btn_state === 'member' || item.btn_state === 'pending') return item.btn_label
  return ''
}

export function badgeClass(tone) {
  if (tone === 'verified') return 'is-verified'
  if (tone === 'pending') return 'is-pending'
  return 'is-muted'
}

export function touringNote() {
  return 'Touring diselenggarakan oleh komunitas masing-masing. Theta hanya menyediakan platform informasi dan pendaftaran.'
}

export function eventNote() {
  return 'Event berhadiah undian hanya untuk event berizin Kemensos.'
}
