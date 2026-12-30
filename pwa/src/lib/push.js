import { api } from './api'
import { firebaseConfig, vapidKey } from './firebaseConfig'

const TOKEN_KEY = 'theta_web_push_token'

let firebasePromise = null
let messagingPromise = null
let foregroundBound = false

function isIosDevice() {
  return /iphone|ipad|ipod/i.test(navigator.userAgent || '')
}

function isStandalone() {
  return window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true
}

function isBrowserSupported() {
  return typeof window !== 'undefined'
    && 'serviceWorker' in navigator
    && 'PushManager' in window
    && 'Notification' in window
}

// SDK Firebase dimuat malas (dynamic import) supaya bundle awal PWA tetap ringan
// dan hanya diunduh saat halaman Notifikasi/Profil dibuka atau tombol diklik.
async function loadFirebase() {
  if (!firebasePromise) {
    firebasePromise = Promise.all([
      import('firebase/app'),
      import('firebase/messaging'),
    ]).then(([appMod, messagingMod]) => ({ appMod, messagingMod }))
  }

  return firebasePromise
}

async function getMessagingInstance() {
  if (!messagingPromise) {
    messagingPromise = (async () => {
      const { appMod, messagingMod } = await loadFirebase()

      if (!(await messagingMod.isSupported())) return null

      const app = appMod.getApps().length ? appMod.getApps()[0] : appMod.initializeApp(firebaseConfig)
      return messagingMod.getMessaging(app)
    })().catch(() => null)
  }

  return messagingPromise
}

async function ensureRegistration() {
  const registration = await navigator.serviceWorker.register('/app/sw.js')
  await navigator.serviceWorker.ready
  return registration
}

async function bindForeground(messaging) {
  if (foregroundBound) return
  foregroundBound = true

  const { messagingMod } = await loadFirebase()

  messagingMod.onMessage(messaging, async (payload) => {
    const notification = payload.notification || {}
    const data = payload.data || {}
    const title = notification.title || data.title || 'THETA'
    const body = notification.body || data.body || ''
    const options = {
      body,
      icon: '/app/icons/icon-192.png',
      badge: '/app/icons/icon-192.png',
      data: { ...data, url: data.url || '/app/#/notifications' },
    }

    try {
      const registration = await navigator.serviceWorker.ready
      await registration.showNotification(title, options)
    } catch {
      // Fallback terakhir di browser yang tidak mengizinkan showNotification dari SW.
      try {
        new Notification(title, { body, icon: options.icon })
      } catch {
        // abaikan
      }
    }
  })
}

/**
 * Status izin/token notifikasi untuk menampilkan banner di UI.
 * state: 'unsupported' | 'needs-install' | 'denied' | 'enabled' | 'default'
 */
export async function getPushState() {
  if (!isBrowserSupported()) return { state: 'unsupported' }

  // iOS Safari hanya bisa Web Push setelah PWA dipasang ke layar utama.
  if (isIosDevice() && !isStandalone()) return { state: 'needs-install' }

  if (Notification.permission === 'denied') return { state: 'denied' }

  const messaging = await getMessagingInstance()
  if (!messaging) return { state: 'unsupported' }

  const storedToken = localStorage.getItem(TOKEN_KEY)

  if (Notification.permission === 'granted' && storedToken) {
    // Sinkron ulang token ke server: kalau baris user_fcm_tokens sempat
    // terhapus (mis. token dianggap invalid), pendaftaran pulih otomatis
    // begitu user membuka halaman Notifikasi/Profil.
    try {
      await api('/update-fcm-token', {
        method: 'POST',
        body: { fcm_token: storedToken, platform: 'web' },
      })
    } catch {
      // best-effort; status tetap ditampilkan aktif
    }

    return { state: 'enabled', token: storedToken }
  }

  return { state: 'default' }
}

/**
 * Minta izin notifikasi (harus dipanggil dari klik tombol / gestur user),
 * ambil token FCM web, lalu kirim ke backend.
 */
export async function enablePushNotifications() {
  if (!isBrowserSupported()) {
    return { ok: false, state: 'unsupported', message: 'Browser ini belum mendukung notifikasi.' }
  }

  if (isIosDevice() && !isStandalone()) {
    return {
      ok: false,
      state: 'needs-install',
      message: 'Pasang THETA ke layar utama (Bagikan → Tambah ke Layar Utama) untuk menerima notifikasi.',
    }
  }

  const permission = Notification.permission === 'granted'
    ? 'granted'
    : await Notification.requestPermission()

  if (permission !== 'granted') {
    const denied = Notification.permission === 'denied'
    return {
      ok: false,
      state: denied ? 'denied' : 'default',
      message: denied
        ? 'Notifikasi diblokir. Izinkan lewat pengaturan browser/situs.'
        : 'Izin notifikasi belum diberikan.',
    }
  }

  const messaging = await getMessagingInstance()

  if (!messaging) {
    return { ok: false, state: 'unsupported', message: 'Notifikasi belum didukung di browser ini.' }
  }

  try {
    const { messagingMod } = await loadFirebase()
    const registration = await ensureRegistration()
    const token = await messagingMod.getToken(messaging, { vapidKey, serviceWorkerRegistration: registration })

    if (!token) {
      return { ok: false, state: 'default', message: 'Token notifikasi tidak didapatkan. Coba lagi.' }
    }

    await api('/update-fcm-token', {
      method: 'POST',
      body: { fcm_token: token, platform: 'web' },
    })

    localStorage.setItem(TOKEN_KEY, token)
    await bindForeground(messaging)

    return { ok: true, state: 'enabled', token }
  } catch (err) {
    return {
      ok: false,
      state: 'default',
      message: err?.message || 'Gagal mengaktifkan notifikasi. Coba lagi.',
    }
  }
}

/**
 * Lepas token perangkat ini dari server dan Firebase (dipanggil saat logout).
 * Best-effort: token lokal tetap dibersihkan walau API gagal.
 */
export async function removePushToken() {
  const token = localStorage.getItem(TOKEN_KEY)

  if (!token) return

  try {
    await api('/remove-fcm-token', {
      method: 'POST',
      body: { fcm_token: token },
    })
  } catch {
    // abaikan: logout tetap lanjut
  }

  try {
    const messaging = await getMessagingInstance()

    if (messaging) {
      const { messagingMod } = await loadFirebase()
      await messagingMod.deleteToken(messaging)
    }
  } catch {
    // abaikan
  }

  localStorage.removeItem(TOKEN_KEY)
}

export function hasStoredPushToken() {
  return Boolean(localStorage.getItem(TOKEN_KEY))
}
