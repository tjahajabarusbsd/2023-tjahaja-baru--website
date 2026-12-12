<script setup>
import { computed, ref } from 'vue'
import { Crosshair, ExternalLink, Link2, MapPin, X } from 'lucide-vue-next'
import { api } from '../lib/api'

const props = defineProps({
  initialLat: { type: Number, default: null },
  initialLng: { type: Number, default: null },
  initialName: { type: String, default: '' },
})

const emit = defineEmits(['close', 'select'])

const lat = ref(props.initialLat)
const lng = ref(props.initialLng)
const name = ref(props.initialName)
const source = ref(props.initialLat !== null ? 'link' : null)
const accuracy = ref(null)
const linkInput = ref('')
const locating = ref(false)
const resolving = ref(false)
const error = ref('')

const mapsUrl = computed(() => {
  if (lat.value === null || lng.value === null) return null
  const latText = Number(lat.value).toFixed(7)
  const lngText = Number(lng.value).toFixed(7)
  return `https://www.google.com/maps/search/?api=1&query=${latText},${lngText}`
})

const hasPoint = computed(() => lat.value !== null && lng.value !== null)

function setPoint(newLat, newLng, pointName = '', pointAccuracy = null, pointSource = 'link') {
  lat.value = Number(newLat)
  lng.value = Number(newLng)
  accuracy.value = pointAccuracy
  source.value = pointSource
  name.value = pointName
  error.value = ''
}

function lokasiSaya() {
  if (!navigator.geolocation || locating.value) {
    error.value = 'Browser ini tidak mendukung GPS.'
    return
  }

  locating.value = true
  error.value = ''

  navigator.geolocation.getCurrentPosition(
    (position) => {
      locating.value = false
      setPoint(
        position.coords.latitude,
        position.coords.longitude,
        '',
        Math.round(position.coords.accuracy || 0),
        'gps',
      )
    },
    () => {
      locating.value = false
      error.value = 'Lokasi tidak terbaca. Izinkan GPS di browser, atau tempel link Google Maps.'
    },
    { enableHighAccuracy: true, timeout: 10000, maximumAge: 30000 },
  )
}

function parseLocalCoordinates(text) {
  const patterns = [
    /!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/,
    /@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/,
    /[?&](?:q|ll|query|destination)=(-?\d{1,2}\.\d+),\s*(-?\d{1,3}\.\d+)/i,
    /^\s*(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*$/,
  ]

  for (const pattern of patterns) {
    const match = text.match(pattern)
    if (!match) continue

    const parsedLat = Number(match[1])
    const parsedLng = Number(match[2])
    if (parsedLat < -90 || parsedLat > 90 || parsedLng < -180 || parsedLng > 180) continue

    const nameMatch = text.match(/\/place\/([^/@?]+)/)

    return {
      lat: parsedLat,
      lng: parsedLng,
      name: nameMatch ? decodeURIComponent(nameMatch[1].replace(/\+/g, ' ')) : '',
    }
  }

  return null
}

async function resolveLink(url) {
  let lastError = null

  // Google sesekali mengembalikan halaman tanpa koordinat; coba sekali lagi.
  for (let attempt = 0; attempt < 2; attempt += 1) {
    try {
      return await api('/culinary/map-resolve', { auth: false, query: { url } })
    } catch (err) {
      lastError = err
      const message = err?.message || ''
      const retryable = !err?.status
        || err.status >= 500
        || /tidak memuat koordinat|tidak bisa dibuka/i.test(message)

      if (attempt === 1 || !retryable) throw err
      await new Promise((resolve) => setTimeout(resolve, 800))
    }
  }

  throw lastError
}

async function ambilDariLink() {
  const raw = linkInput.value.trim()
  if (!raw) {
    error.value = 'Tempel link Google Maps atau angka "lat, lng".'
    return
  }

  // "Bagikan" di Google Maps/WhatsApp kadang menghasilkan teks
  // "Nama Tempat https://maps.app.goo.gl/..." — ambil URL-nya saja.
  const urlMatch = raw.match(/https?:\/\/\S+/i)
  const candidate = (urlMatch ? urlMatch[0] : raw).replace(/[)\].,;]+$/, '')

  const local = parseLocalCoordinates(candidate)
  if (local) {
    setPoint(local.lat, local.lng, local.name, null, 'link')
    linkInput.value = ''
    return
  }

  resolving.value = true
  error.value = ''

  try {
    const response = await resolveLink(candidate)
    const data = response.data || {}

    if (!data.lat || !data.lng) throw new Error('Koordinat tidak ditemukan')

    setPoint(Number(data.lat), Number(data.lng), data.name || '', null, 'link')
    linkInput.value = ''
  } catch (err) {
    const suffix = hasPoint.value && source.value === 'gps'
      ? ' Titik di atas masih lokasi GPS saat ini.'
      : ''
    error.value = (err?.message || 'Link tidak memuat koordinat. Salin angka "lat, lng" dari Google Maps.') + suffix
  } finally {
    resolving.value = false
  }
}

function konfirmasi() {
  if (!hasPoint.value) {
    error.value = 'Ambil titik lewat GPS atau tempel link Google Maps.'
    return
  }

  emit('select', {
    lat: Number(Number(lat.value).toFixed(7)),
    lng: Number(Number(lng.value).toFixed(7)),
    name: name.value || '',
  })
}
</script>

<template>
  <div class="loc-backdrop" @click.self="emit('close')">
    <div class="loc-modal" role="dialog" aria-modal="true" aria-label="Atur titik lokasi tempat">
      <div class="loc-head">
        <div>
          <h2>Titik lokasi tempat</h2>
          <p>Ambil dari GPS, atau tempel link Google Maps.</p>
        </div>
        <button type="button" aria-label="Tutup" @click="emit('close')"><X :size="19" /></button>
      </div>

      <button type="button" class="loc-gps" :disabled="locating" @click="lokasiSaya">
        <Crosshair :size="17" />
        <span>
          <strong>{{ locating ? 'Mendeteksi lokasi...' : 'Gunakan lokasi saya' }}</strong>
          <small>Paling cepat bila kamu sedang di tempatnya</small>
        </span>
      </button>

      <div class="loc-divider"><span>atau</span></div>

      <label class="loc-link-label">Tempel link Google Maps</label>
      <div class="loc-link">
        <Link2 :size="16" />
        <input
          v-model="linkInput"
          type="text"
          placeholder="https://maps.app.goo.gl/... atau -0.9420, 100.4222"
          aria-label="Link Google Maps"
          @keyup.enter="ambilDariLink"
        >
        <button type="button" :disabled="resolving" @click="ambilDariLink">
          {{ resolving ? '...' : 'Ambil' }}
        </button>
      </div>
      <p class="loc-hint">
        Di Google Maps: cari tempatnya → <b>Bagikan</b> → <b>Salin link</b> → tempel di atas.
        Bisa juga ketik koordinat langsung, mis. <code>-0.9420, 100.4222</code>.
      </p>

      <div v-if="hasPoint" class="loc-point">
        <span class="loc-point-icon"><MapPin :size="17" /></span>
        <span class="loc-point-body">
          <strong>{{ source === 'gps' ? 'Lokasi saat ini' : (name || 'Titik dari link') }}</strong>
          <span>
            {{ Number(lat).toFixed(5) }}, {{ Number(lng).toFixed(5) }}
            <template v-if="source === 'gps' && accuracy"> · akurasi ±{{ accuracy }} m</template>
            <template v-else-if="source === 'gps'"> · dari GPS</template>
            <template v-else> · dari link</template>
          </span>
        </span>
        <a v-if="mapsUrl" :href="mapsUrl" target="_blank" rel="noopener" class="loc-open" aria-label="Buka di Google Maps">
          <ExternalLink :size="16" />
        </a>
      </div>

      <p v-if="error" class="loc-error">{{ error }}</p>

      <div class="loc-actions">
        <button type="button" class="theta-outline-button" @click="emit('close')">Batal</button>
        <button type="button" class="theta-primary-button" :disabled="!hasPoint" @click="konfirmasi">
          Gunakan titik ini
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.loc-backdrop {
  position: fixed;
  inset: 0;
  z-index: 60;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  background: rgba(15, 27, 45, 0.55);
}

.loc-modal {
  width: 100%;
  max-width: 520px;
  padding: 16px;
  border-radius: 20px 20px 0 0;
  background: var(--bg);
}

.loc-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}

.loc-head h2 {
  margin: 0;
  font-size: 16px;
  font-weight: 800;
}

.loc-head p {
  margin: 2px 0 0;
  color: var(--muted);
  font-size: 11.5px;
}

.loc-head button {
  display: grid;
  width: 30px;
  height: 30px;
  place-items: center;
  border: 0;
  border-radius: 50%;
  background: #fff;
  color: var(--text);
}

.loc-gps {
  display: flex;
  width: 100%;
  align-items: center;
  gap: 10px;
  margin-top: 14px;
  padding: 12px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: #fff;
  color: var(--navy);
  text-align: left;
}

.loc-gps span {
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.loc-gps strong {
  font-size: 13px;
  font-weight: 800;
}

.loc-gps small {
  color: var(--muted);
  font-size: 10.5px;
}

.loc-divider {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 14px 0 8px;
  color: var(--muted);
  font-size: 10px;
  text-transform: uppercase;
  letter-spacing: 0.4px;
}

.loc-divider::before,
.loc-divider::after {
  content: '';
  height: 1px;
  flex: 1;
  background: var(--line);
}

.loc-link-label {
  display: block;
  margin-bottom: 4px;
  color: var(--muted);
  font-size: 11px;
  font-weight: 600;
}

.loc-link {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 0 10px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: #fff;
  color: var(--muted);
}

.loc-link input {
  min-width: 0;
  flex: 1;
  height: 42px;
  border: 0;
  background: transparent;
  color: var(--text);
  font-size: 12.5px;
  outline: none;
}

.loc-link button {
  flex: 0 0 auto;
  padding: 7px 12px;
  border: 0;
  border-radius: 9px;
  background: var(--navy);
  color: #fff;
  font-size: 11.5px;
  font-weight: 700;
}

.loc-hint {
  margin: 6px 0 0;
  color: var(--muted);
  font-size: 10.5px;
  line-height: 1.5;
}

.loc-hint code {
  border-radius: 4px;
  background: #eef1f5;
  padding: 1px 4px;
  font-size: 10px;
}

.loc-point {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-top: 12px;
  padding: 10px 12px;
  border: 1px solid #cfe3d7;
  border-radius: 12px;
  background: #f1f9f4;
}

.loc-point-icon {
  display: grid;
  width: 30px;
  height: 30px;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 9px;
  background: #e4f3eb;
  color: var(--success);
}

.loc-point-body {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 1px;
}

.loc-point-body strong {
  font-size: 12px;
  font-weight: 800;
}

.loc-point-body span {
  color: var(--muted);
  font-size: 10.5px;
}

.loc-open {
  display: grid;
  width: 30px;
  height: 30px;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 9px;
  background: #fff;
  color: var(--navy);
  border: 1px solid var(--line);
}

.loc-error {
  margin: 8px 0 0;
  color: #b3261e;
  font-size: 11.5px;
}

.loc-actions {
  display: flex;
  gap: 8px;
  margin-top: 14px;
}

.loc-actions button {
  flex: 1;
}
</style>
