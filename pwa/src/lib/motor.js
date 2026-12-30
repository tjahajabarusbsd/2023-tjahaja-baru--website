// Padanan ringkas dari helper Flutter:
// - MotorStatusHelper (approved/verified, fallback pending)
// - OilReminderHelper (servis terbaru)

export function visibleMotors(list) {
  if (!Array.isArray(list) || list.length === 0) return []
  const verified = list.filter((motor) => ['approved', 'verified'].includes(motor.status_verifikasi))
  if (verified.length > 0) return verified
  return list.filter((motor) => motor.status_verifikasi === 'pending')
}

export function latestService(motor) {
  const history = Array.isArray(motor?.riwayat_servis) ? motor.riwayat_servis : []
  if (history.length === 0) return null

  let latest = null
  for (const item of history) {
    const date = Date.parse(item?.tanggal_servis || '')
    if (latest === null) {
      latest = { ...item, timestamp: Number.isNaN(date) ? 0 : date }
      continue
    }
    if (!Number.isNaN(date) && date > latest.timestamp) {
      latest = { ...item, timestamp: date }
    }
  }
  return latest
}

export function formatKm(value) {
  const number = Number(value)
  if (!Number.isFinite(number) || number <= 0) return '-'
  return number.toLocaleString('id-ID')
}

export function motorStatusLabel(status) {
  if (status === 'approved' || status === 'verified') return 'Terverifikasi'
  if (status === 'pending') return 'Menunggu verifikasi'
  return 'Belum terverifikasi'
}

export function oilCountdown(motor, today = new Date()) {
  const last = latestService(motor)
  const raw = last?.tanggal_servis
  if (!raw) return ''
  const date = new Date(raw)
  if (Number.isNaN(date.getTime())) return ''
  const next = oilTargetDate(motor)
  if (!next) return ''
  const base = new Date(today.getFullYear(), today.getMonth(), today.getDate())
  const days = Math.round((next - base) / 86400000)
  if (days > 0) return `${days} hari lagi`
  if (days === 0) return 'Hari ini'
  return `Lewat ${Math.abs(days)} hari`
}

/** Baris ringkas: warna · tahun · KM (milage servis terakhir). */
export function motorMeta(motor) {
  const parts = []
  if (motor?.warna) parts.push(String(motor.warna))
  if (motor?.tahun) parts.push(String(motor.tahun))
  const km = motorOdometer(motor)
  if (km !== null) parts.push(`${formatKm(km)} km`)
  return parts.join(' · ')
}

/** Odometer = milage servis terakhir dari API riwayat servis. */
export function motorOdometer(motor) {
  const km = Number(latestService(motor)?.milage)
  return Number.isFinite(km) && km > 0 ? km : null
}

/** Pengingat ganti oli: milage servis terakhir + 3.000 km DAN + 3 bulan dari tanggal servis terakhir. */
export const OIL_INTERVAL_KM = 3000
export const OIL_INTERVAL_MONTHS = 3

export function oilTargetKm(motor) {
  const km = motorOdometer(motor)
  return km === null ? null : km + OIL_INTERVAL_KM
}

export function oilTargetDate(motor) {
  const raw = latestService(motor)?.tanggal_servis
  if (!raw) return null
  const date = new Date(raw)
  if (Number.isNaN(date.getTime())) return null

  // Tambah 3 bulan kalender; tanggal akhir bulan dijepit ke hari terakhir bulan tujuan
  // (31 Jan + 3 bulan -> 30 Apr, bukan 1 Mei).
  const targetMonth = new Date(date.getFullYear(), date.getMonth() + OIL_INTERVAL_MONTHS, 1)
  const lastDay = new Date(targetMonth.getFullYear(), targetMonth.getMonth() + 1, 0).getDate()

  return new Date(
    targetMonth.getFullYear(),
    targetMonth.getMonth(),
    Math.min(date.getDate(), lastDay),
  )
}

export function oilDateText(motor) {
  const next = oilTargetDate(motor)
  if (!next) return ''
  return next.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
}

export function oilText(motor) {
  const parts = []
  const target = oilTargetKm(motor)
  if (target !== null) parts.push(`${formatKm(target)} km`)
  const dateText = oilDateText(motor)
  if (dateText) parts.push(dateText)
  return parts.length ? parts.join(' · ') : '—'
}

export function pajakText(motor) {
  const raw = motor?.pajak_stnk
  if (!raw) return '—'

  const date = new Date(`${String(raw).slice(0, 10)}T00:00:00`)
  if (Number.isNaN(date.getTime())) return '—'

  return date.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
}

export function servisGratisText(motor) {
  const kuota = Number(motor?.servis_gratis_kuota)
  const terpakai = Number(motor?.servis_gratis_terpakai)

  if (!Number.isFinite(kuota) || kuota <= 0) return '—'
  if (!Number.isFinite(terpakai) || terpakai <= 0) return '—'

  return `ke-${terpakai} dari ${kuota}`
}

export function shortMotorName(motor) {
  const name = String(motor?.nama_model || '')
    .replace(/^ALL NEW\s+/i, '')
    .trim()

  return name || 'motor'
}
