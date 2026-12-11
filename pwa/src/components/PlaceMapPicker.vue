<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { Crosshair, Link2, MapPin, Search, X } from 'lucide-vue-next'
import { PADANG_CENTER, getPosition } from '../lib/geo'
import { api } from '../lib/api'

const props = defineProps({
  initialLat: { type: Number, default: null },
  initialLng: { type: Number, default: null },
  initialName: { type: String, default: '' },
})

const emit = defineEmits(['close', 'select'])

const mapEl = ref(null)
const query = ref(props.initialName)
const linkInput = ref('')
const results = ref([])
const searching = ref(false)
const locating = ref(false)
const resolving = ref(false)
const error = ref('')
const userPos = ref(null)
const selected = ref(props.initialLat !== null && props.initialLng !== null
  ? { lat: props.initialLat, lng: props.initialLng, address: '' }
  : null)

let map = null
let marker = null
let userMarker = null
let accuracyCircle = null

function haversine(lat1, lng1, lat2, lng2) {
  const r = 6371
  const dLat = (lat2 - lat1) * Math.PI / 180
  const dLng = (lng2 - lng1) * Math.PI / 180
  const a = Math.sin(dLat / 2) ** 2
    + Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLng / 2) ** 2
  return r * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a))
}

function fmtDistance(km) {
  if (km === null || km === undefined) return ''
  if (km < 1) return `${Math.round(km * 1000)} m`
  return `${Number(km).toFixed(1).replace('.', ',')} km`
}

function center() {
  return userPos.value || PADANG_CENTER
}

function setMarker(lat, lng, address = '') {
  selected.value = { lat, lng, address }

  if (marker) {
    marker.setLatLng([lat, lng])
  } else {
    marker = L.circleMarker([lat, lng], {
      radius: 8,
      color: '#c25e0a',
      fillColor: '#f28c28',
      fillOpacity: 1,
      weight: 3,
    }).addTo(map)
  }

  map?.setView([lat, lng], Math.max(map.getZoom(), 15))
}

function showUser(lat, lng) {
  userPos.value = { lat, lng }

  if (!map) return

  if (userMarker) {
    userMarker.setLatLng([lat, lng])
    accuracyCircle?.setLatLng([lat, lng])
    return
  }

  userMarker = L.circleMarker([lat, lng], {
    radius: 8,
    color: '#1442c8',
    fillColor: '#1442c8',
    fillOpacity: 0.9,
    weight: 3,
  }).addTo(map).bindTooltip('Lokasi kamu')

  accuracyCircle = L.circle([lat, lng], {
    radius: 60,
    color: '#1442c8',
    fillColor: '#1442c8',
    fillOpacity: 0.08,
    weight: 0,
  }).addTo(map)
}

function lokasiSaya(pindah = true) {
  if (!navigator.geolocation || locating.value) return

  locating.value = true
  error.value = ''

  navigator.geolocation.getCurrentPosition(
    (position) => {
      locating.value = false
      const { latitude, longitude } = position.coords
      showUser(latitude, longitude)
      if (pindah) map?.setView([latitude, longitude], 16)
    },
    () => {
      locating.value = false
      error.value = 'Lokasi tidak terbaca. Izinkan GPS di browser, atau ketuk peta / tempel link Google Maps.'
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

    const lat = Number(match[1])
    const lng = Number(match[2])
    if (lat < -90 || lat > 90 || lng < -180 || lng > 180) continue

    const nameMatch = text.match(/\/place\/([^/@?]+)/)

    return {
      lat,
      lng,
      name: nameMatch ? decodeURIComponent(nameMatch[1].replace(/\+/g, ' ')) : '',
    }
  }

  return null
}

async function cari() {
  const term = query.value.trim()
  if (term.length < 3) {
    error.value = 'Ketik minimal 3 huruf nama tempat.'
    return
  }

  searching.value = true
  error.value = ''
  results.value = []

  try {
    const base = center()
    const dLat = 0.4
    const dLng = 0.4
    const params = new URLSearchParams({
      format: 'jsonv2',
      q: term,
      limit: '8',
      countrycodes: 'id',
      dedupe: '1',
      'accept-language': 'id',
      viewbox: `${base.lng - dLng},${base.lat + dLat},${base.lng + dLng},${base.lat - dLat}`,
      bounded: '0',
    })

    const response = await fetch(`https://nominatim.openstreetmap.org/search?${params}`, {
      headers: { Accept: 'application/json' },
    })

    if (!response.ok) throw new Error('Pencarian gagal')

    const payload = await response.json()
    const rows = (Array.isArray(payload) ? payload : []).map((row) => {
      const lat = Number(row.lat)
      const lng = Number(row.lon)
      return {
        name: row.display_name,
        shortName: row.name || String(row.display_name).split(',')[0],
        lat,
        lng,
        distance: haversine(base.lat, base.lng, lat, lng),
      }
    })

    results.value = rows.sort((a, b) => a.distance - b.distance).slice(0, 6)

    if (!results.value.length) {
      error.value = 'Tempat tidak ada di OpenStreetMap. Ketuk lokasi langsung di peta, atau tempel link Google Maps di bawah.'
    }
  } catch {
    error.value = 'Pencarian peta sedang tidak tersedia. Ketuk lokasi langsung di peta atau tempel link Google Maps.'
  } finally {
    searching.value = false
  }
}

function pilihHasil(row) {
  setMarker(row.lat, row.lng, row.name)
  results.value = []
}

function pilihLokasiMap(event) {
  setMarker(event.latlng.lat, event.latlng.lng)
  error.value = ''
}

async function ambilDariLink() {
  const text = linkInput.value.trim()
  if (!text) {
    error.value = 'Tempel link Google Maps atau angka "lat, lng".'
    return
  }

  const local = parseLocalCoordinates(text)
  if (local) {
    setMarker(local.lat, local.lng, local.name)
    linkInput.value = ''
    error.value = ''
    return
  }

  resolving.value = true
  error.value = ''

  try {
    const response = await api('/culinary/map-resolve', {
      auth: false,
      query: { url: text },
    })
    const data = response.data || {}

    if (!data.lat || !data.lng) throw new Error('Koordinat tidak ditemukan')

    setMarker(Number(data.lat), Number(data.lng), data.name || '')
    linkInput.value = ''
  } catch (err) {
    error.value = err?.message || 'Link tidak memuat koordinat. Salin angka "lat, lng" dari Google Maps.'
  } finally {
    resolving.value = false
  }
}

function konfirmasi() {
  if (!selected.value) {
    error.value = 'Tandai lokasi tempat di peta terlebih dahulu.'
    return
  }

  emit('select', {
    lat: Number(selected.value.lat.toFixed(7)),
    lng: Number(selected.value.lng.toFixed(7)),
    address: selected.value.address || '',
  })
}

onMounted(async () => {
  const position = await getPosition()
  const isFallback = !position || position.isFallback

  if (!isFallback) {
    userPos.value = { lat: position.lat, lng: position.lng }
  }

  map = L.map(mapEl.value, {
    center: [selected.value?.lat ?? center().lat, selected.value?.lng ?? center().lng],
    zoom: selected.value ? 16 : 14,
    zoomControl: true,
  })

  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors',
  }).addTo(map)

  map.on('click', pilihLokasiMap)

  if (userPos.value) {
    showUser(userPos.value.lat, userPos.value.lng)
    if (!selected.value) map.setView([userPos.value.lat, userPos.value.lng], 15)
  }

  if (selected.value) setMarker(selected.value.lat, selected.value.lng)

  // Minta GPS presisi sekali saat peta dibuka.
  if (!isFallback) lokasiSaya(false)
})

onBeforeUnmount(() => {
  map?.remove()
  map = null
})
</script>

<template>
  <div class="place-map-backdrop" @click.self="emit('close')">
    <div class="place-map-modal" role="dialog" aria-modal="true" aria-label="Cari lokasi tempat">
      <div class="place-map-head">
        <div>
          <h2>Cari lokasi tempat</h2>
          <p>Cari nama tempat, ketuk peta, atau tempel link Google Maps.</p>
        </div>
        <button type="button" aria-label="Tutup" @click="emit('close')"><X :size="19" /></button>
      </div>

      <div class="place-map-search">
        <Search :size="16" />
        <input
          v-model="query"
          type="search"
          placeholder="Contoh: Kinol Padang"
          aria-label="Cari nama tempat"
          @keyup.enter="cari"
        >
        <button type="button" :disabled="searching" @click="cari">{{ searching ? '...' : 'Cari' }}</button>
      </div>

      <ul v-if="results.length" class="place-map-results">
        <li v-for="(row, index) in results" :key="index">
          <button type="button" @click="pilihHasil(row)">
            <MapPin :size="14" />
            <span>
              <strong>{{ row.shortName }}</strong>
              <small>{{ fmtDistance(row.distance) }} · {{ row.name }}</small>
            </span>
            <em v-if="row.distance > 50">jauh</em>
          </button>
        </li>
      </ul>

      <div class="place-map-canvas-wrap">
        <div ref="mapEl" class="place-map-canvas"></div>
        <button type="button" class="place-map-locate" :disabled="locating" @click="lokasiSaya(true)">
          <Crosshair :size="15" /> {{ locating ? 'Mencari...' : 'Lokasi saya' }}
        </button>
      </div>

      <div class="place-map-link">
        <Link2 :size="16" />
        <input
          v-model="linkInput"
          type="text"
          placeholder="Tempel link Google Maps atau lat, lng"
          aria-label="Link Google Maps"
          @keyup.enter="ambilDariLink"
        >
        <button type="button" :disabled="resolving" @click="ambilDariLink">
          {{ resolving ? '...' : 'Ambil' }}
        </button>
      </div>

      <p class="place-map-hint">
        Pencarian memakai OpenStreetMap. Banyak tempat lokal belum terdaftar di sana — kalau tidak ketemu,
        buka tempatnya di Google Maps → Bagikan → Salin link, lalu tempel di kolom atas.
      </p>

      <p v-if="selected" class="place-map-selected">
        Titik dipilih: {{ selected.lat.toFixed(5) }}, {{ selected.lng.toFixed(5) }}
      </p>

      <p v-if="error" class="place-map-error">{{ error }}</p>

      <div class="place-map-actions">
        <button type="button" class="theta-outline-button" @click="emit('close')">Batal</button>
        <button type="button" class="theta-primary-button" :disabled="!selected" @click="konfirmasi">
          Gunakan lokasi ini
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.place-map-backdrop {
  position: fixed;
  inset: 0;
  z-index: 60;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  background: rgba(15, 27, 45, 0.55);
}

.place-map-modal {
  width: 100%;
  max-width: 520px;
  max-height: 92vh;
  overflow-y: auto;
  padding: 16px;
  border-radius: 20px 20px 0 0;
  background: var(--bg);
}

.place-map-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}

.place-map-head h2 {
  margin: 0;
  font-size: 16px;
  font-weight: 800;
}

.place-map-head p {
  margin: 2px 0 0;
  color: var(--muted);
  font-size: 11.5px;
}

.place-map-head button {
  display: grid;
  width: 30px;
  height: 30px;
  place-items: center;
  border: 0;
  border-radius: 50%;
  background: #fff;
  color: var(--text);
}

.place-map-search,
.place-map-link {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 10px;
  padding: 0 10px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: #fff;
  color: var(--muted);
}

.place-map-search input,
.place-map-link input {
  min-width: 0;
  flex: 1;
  height: 42px;
  border: 0;
  background: transparent;
  color: var(--text);
  font-size: 13px;
  outline: none;
}

.place-map-search button,
.place-map-link button {
  flex: 0 0 auto;
  padding: 7px 12px;
  border: 0;
  border-radius: 9px;
  background: var(--navy);
  color: #fff;
  font-size: 11.5px;
  font-weight: 700;
}

.place-map-results {
  margin: 8px 0 0;
  padding: 0;
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: #fff;
  list-style: none;
}

.place-map-results button {
  display: flex;
  width: 100%;
  align-items: flex-start;
  gap: 8px;
  padding: 9px 12px;
  border: 0;
  border-bottom: 1px solid #eef1f5;
  background: transparent;
  color: var(--text);
  font-size: 11.5px;
  line-height: 1.4;
  text-align: left;
}

.place-map-results li:last-child button {
  border-bottom: 0;
}

.place-map-results svg {
  margin-top: 2px;
  flex: 0 0 auto;
  color: var(--accent);
}

.place-map-results span {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 1px;
}

.place-map-results strong {
  font-size: 12px;
  font-weight: 700;
}

.place-map-results small {
  color: var(--muted);
  font-size: 10.5px;
  line-height: 1.35;
}

.place-map-results em {
  flex: 0 0 auto;
  border-radius: 5px;
  background: #fff3e6;
  padding: 1px 5px;
  color: #8a4b0b;
  font-size: 9px;
  font-style: normal;
  font-weight: 700;
}

.place-map-canvas-wrap {
  position: relative;
  margin-top: 10px;
}

.place-map-canvas {
  height: 240px;
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 14px;
}

.place-map-locate {
  position: absolute;
  right: 8px;
  bottom: 8px;
  z-index: 500;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 7px 10px;
  border: 0;
  border-radius: 9px;
  background: #fff;
  color: var(--navy);
  font-size: 11px;
  font-weight: 700;
  box-shadow: 0 2px 8px rgba(15, 27, 45, 0.18);
}

.place-map-hint {
  margin: 8px 0 0;
  color: var(--muted);
  font-size: 10.5px;
  line-height: 1.5;
}

.place-map-selected {
  margin: 6px 0 0;
  color: var(--success);
  font-size: 11px;
  font-weight: 600;
}

.place-map-error {
  margin: 8px 0 0;
  color: #b3261e;
  font-size: 11.5px;
}

.place-map-actions {
  display: flex;
  gap: 8px;
  margin-top: 12px;
}

.place-map-actions button {
  flex: 1;
}
</style>
