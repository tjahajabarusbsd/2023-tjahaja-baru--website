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
  const next = new Date(date.getFullYear(), date.getMonth() + 3, date.getDate())
  const base = new Date(today.getFullYear(), today.getMonth(), today.getDate())
  const days = Math.round((next - base) / 86400000)
  if (days > 0) return `${days} hari lagi`
  if (days === 0) return 'Hari ini'
  return `Lewat ${Math.abs(days)} hari`
}
