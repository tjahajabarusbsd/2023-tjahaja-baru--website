const CACHE = 'theta-pwa-v15'
const SHELL = ['/app/', '/app/manifest.webmanifest', '/app/icons/icon-192.png']

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE).then((cache) => cache.addAll(SHELL)).then(() => self.skipWaiting()),
  )
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
      .then(() => self.clients.claim()),
  )
})

self.addEventListener('fetch', (event) => {
  const request = event.request
  const url = new URL(request.url)

  if (request.method !== 'GET') return
  if (url.origin !== self.location.origin) return

  // Data scan, saldo, dan voucher harus selalu dari server.
  if (url.pathname.startsWith('/api/')) return

  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request)
        .then((response) => {
          const copy = response.clone()
          caches.open(CACHE).then((cache) => cache.put('/app/', copy))
          return response
        })
        .catch(() => caches.match('/app/')),
    )
    return
  }

  event.respondWith(
    caches.match(request).then((cached) => {
      const network = fetch(request)
        .then((response) => {
          if (response.ok) {
            const copy = response.clone()
            caches.open(CACHE).then((cache) => cache.put(request, copy))
          }
          return response
        })
        .catch(() => cached)

      return cached || network
    }),
  )
})

// ---------- Web Push (FCM web) ----------
function parsePushPayload(event) {
  if (!event.data) return {}

  try {
    return event.data.json()
  } catch {
    try {
      return { notification: { body: event.data.text() } }
    } catch {
      return {}
    }
  }
}

self.addEventListener('push', (event) => {
  const payload = parsePushPayload(event)
  const notification = payload.notification || {}
  const data = payload.data || {}

  const title = notification.title || data.title || 'THETA'
  const body = notification.body || data.body || ''
  const url = data.url || notification.click_action || '/app/#/notifications'

  const options = {
    body,
    icon: notification.icon || '/app/icons/icon-192.png',
    badge: '/app/icons/icon-192.png',
    data: { ...data, url },
    tag: data.tag || notification.tag || undefined,
  }

  event.waitUntil(self.registration.showNotification(title, options))
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()

  const data = event.notification.data || {}
  const target = data.url || '/app/#/notifications'

  event.waitUntil(
    (async () => {
      const allClients = await clients.matchAll({ type: 'window', includeUncontrolled: true })

      for (const client of allClients) {
        const clientUrl = new URL(client.url)

        if (clientUrl.origin === self.location.origin) {
          await client.focus()

          if ('navigate' in client) {
            try {
              await client.navigate(new URL(target, self.location.origin).href)
            } catch {
              // abaikan
            }
          }

          return
        }
      }

      await clients.openWindow(new URL(target, self.location.origin).href)
    })(),
  )
})
