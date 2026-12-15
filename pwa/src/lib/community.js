// Segmen tab Komunitas + label status keanggotaan.
// Satu sumber supaya CommunityView dan ClubDetailView tidak berbeda teks.

// Urutan tab: Klub (paling kiri), Touring (tengah), Event (paling kanan).
export const COMMUNITY_SEGMENTS = [
  { id: 'klub', label: 'Klub' },
  { id: 'touring', label: 'Touring' },
  { id: 'event', label: 'Event' },
]

// Fase B (T8) sudah merilis daftar acara, jadi tab awal kembali ke Touring
// seperti prototipe. Urutan tab tetap Klub (paling kiri) sesuai permintaan.
export const DEFAULT_SEGMENT = 'touring'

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

/** Syarat & ketentuan gabung acara — 5 butir Draft (§1.3). */
export const ACTIVITY_JOIN_TERMS = [
  'Acara diselenggarakan oleh klub terverifikasi (atau Tjahaja Baru). Theta (CV. Tjahaja Baru) hanya menyediakan platform informasi dan pendaftaran.',
  'Peserta wajib memiliki SIM, STNK aktif, helm SNI, dan motor yang layak jalan.',
  'Patuhi lalu lintas dan arahan road captain maupun sweeper selama acara.',
  'Biaya pendaftaran dibayar langsung ke penyelenggara. Theta tidak menerima, menyimpan atau menjamin pengembalian dana.',
  'Nama, nomor HP dan kontak daruratmu dibagikan ke penyelenggara untuk keperluan acara.',
]

/** Pernyataan penyelenggara — 4 checkbox, +1 bila berbayar (Draft). */
export function activityStatements(kind, paid) {
  const base = [
    'Saya admin klub ini yang ditunjuk Tjahaja Baru, dan membuat acara atas nama klub.',
    kind === 'tour'
      ? 'Klub bertanggung jawab penuh atas pelaksanaan acara, termasuk keselamatan peserta, rute, road captain dan sweeper.'
      : 'Klub bertanggung jawab penuh atas pelaksanaan acara, termasuk keselamatan peserta dan tempat acara.',
    'Klub mengurus pemberitahuan atau izin ke pihak berwenang bila diperlukan (konvoi, keramaian, undian).',
    'Informasi acara benar. Theta (CV. Tjahaja Baru) hanya menyediakan platform dan tidak bertanggung jawab atas acara klub.',
  ]

  if (paid) {
    base.push('Dana pendaftaran hanya dipakai untuk keperluan acara, dan saya akan melaporkan penggunaannya ke peserta setelah acara.')
  }

  return base
}

/* ---------- Tanggal (kalender acara) ---------- */

export const MONTHS_ID = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
]

export const WEEKDAYS_ID = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']

export function isoDate(date) {
  const y = date.getFullYear()
  const m = String(date.getMonth() + 1).padStart(2, '0')
  const d = String(date.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

export function parseIso(value) {
  const [y, m, d] = String(value || '').split('-').map(Number)
  return new Date(y, (m || 1) - 1, d || 1)
}

/** "SAB 5 DES" — label chip tanggal kartu touring. */
export function dayMonthLabel(value) {
  const date = parseIso(value)
  const weekday = ['MIN', 'SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB'][date.getDay()]
  const month = ['JAN', 'FEB', 'MAR', 'APR', 'MEI', 'JUN', 'JUL', 'AGU', 'SEP', 'OKT', 'NOV', 'DES'][date.getMonth()]
  return `${weekday} ${date.getDate()} ${month}`
}

export function daysBetween(start, end) {
  return Math.round((parseIso(end) - parseIso(start)) / 86400000) + 1
}
