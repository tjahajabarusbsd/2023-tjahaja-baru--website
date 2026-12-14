// Segmen tab Komunitas + label status keanggotaan.
// Satu sumber supaya CommunityView dan ClubDetailView tidak berbeda teks.

// Urutan tab: Klub (paling kiri), Touring (tengah), Event (paling kanan).
export const COMMUNITY_SEGMENTS = [
  { id: 'klub', label: 'Klub' },
  { id: 'touring', label: 'Touring' },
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

/** Syarat & ketentuan gabung klub — teks asli sheet "Gabung" di Draft. */
export const CLUB_JOIN_TERMS = [
  'Klub ini dikelola oleh pengurusnya sendiri. Theta (CV. Tjahaja Baru) hanya menyediakan platform dan bukan penyelenggara kegiatan klub.',
  'Kamu tunduk pada aturan klub (AD/ART atau tata tertib) yang dibuat pengurus.',
  'Nama, nomor HP dan motormu dibagikan ke pengurus klub untuk keperluan keanggotaan.',
  'Iuran, bila ada, dibayar langsung ke rekening klub. Theta tidak menerima, menyimpan atau menjamin pengembalian dana.',
  'Pengurus dapat menolak atau mengeluarkan anggota sesuai aturan klub.',
]

export const CLUB_FOCUS = [
  { value: 'semua', label: 'Semua motor' },
  { value: 'maxi', label: 'Maxi' },
  { value: 'classy', label: 'Classy' },
  { value: 'sport', label: 'Sport' },
  { value: 'daily', label: 'Daily' },
  { value: 'moped', label: 'Moped' },
]

/** 5 pernyataan pengurus pada form daftar klub (Draft; butir 1 disesuaikan §5.7). */
export const CLUB_STATEMENTS = [
  'Saya calon ketua klub dan bertanggung jawab atas data pengurus yang saya ajukan. Verifikasi KTP menyusul dan unggahannya opsional.',
  'Saya memahami bahwa admin klub (maks. 3: ketua, sekretaris, bendahara) ditunjuk Tjahaja Baru setelah verifikasi, dan Tjahaja Baru dapat mencabut status klub bila melanggar ketentuan.',
  'Klub dikelola oleh pengurusnya; Theta (CV. Tjahaja Baru) hanya penyedia platform.',
  'Klub tidak dipakai untuk kegiatan melanggar hukum, balap liar atau ujaran kebencian.',
  'Dana iuran dan acara dikelola transparan dan dilaporkan ke anggota.',
]

export function rupiah(value) {
  return 'Rp ' + Number(value || 0).toLocaleString('id-ID')
}
