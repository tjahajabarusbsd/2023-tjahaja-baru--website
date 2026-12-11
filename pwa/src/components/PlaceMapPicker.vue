<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { MapPin, Search, X } from 'lucide-vue-next'
import { PADANG_CENTER } from '../lib/geo'

const props = defineProps({
  initialLat: { type: Number, default: null },
  initialLng: { type: Number, default: null },
  initialName: { type: String, default: '' },
})

const emit = defineEmits(['close', 'select'])

const mapEl = ref(null)
const query = ref(props.initialName)
const results = ref([])
const searching = ref(false)
const error = ref('')
const selected = ref(props.initialLat !== null && props.initialLng !== null
  ? { lat: props.initialLat, lng: props.initialLng, address: '' }
  : null)

let map = null
let marker = null
let searchTimer = null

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
    const params = new URLSearchParams({
      format: 'jsonv2',
      q: term,
      limit: '6',
      countrycodes: 'id',
      'accept-language': 'id',
    })
    const response = await fetch(`https://nominatim.openstreetmap.org/search?${params}`, {
      headers: { Accept: 'application/json' },
    })

    if (!response.ok) throw new Error('Pencarian gagal')

    const payload = await response.json()
    results.value = (Array.isArray(payload) ? payload : []).map((row) => ({
      name: row.display_name,
      lat: Number(row.lat),
      lng: Number(row.lon),
    }))

    if (!results.value.length) error.value = 'Tempat tidak ditemukan. Coba kata kunci lain atau ketuk peta.'
  } catch {
    error.value = 'Pencarian peta sedang tidak tersedia. Ketuk lokasi langsung di peta.'
  } finally {
    searching.value = false
  }
}

function pilihHasil(row) {
  setMarker(row.lat, row.lng, row.name)
  results.value = []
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

onMounted(() => {
  map = L.map(mapEl.value, {
    center: [props.initialLat ?? PADANG_CENTER.lat, props.initialLng ?? PADANG_CENTER.lng],
    zoom: 14,
    zoomControl: true,
  })

  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors',
  }).addTo(map)

  map.on('click', (event) => {
    const { lat, lng } = event.latlng
    setMarker(lat, lng)
    error.value = ''
  })

  if (selected.value) setMarker(selected.value.lat, selected.value.lng)
})

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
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
          <p>Gunakan nama tempat atau ketuk peta.</p>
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
            <span>{{ row.name }}</span>
          </button>
        </li>
      </ul>

      <div ref="mapEl" class="place-map-canvas"></div>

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

.place-map-search {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 12px 0 8px;
  padding: 0 10px;
  border: 1px solid var(--line);
  border-radius: 12px;
  background: #fff;
  color: var(--muted);
}

.place-map-search input {
  min-width: 0;
  flex: 1;
  height: 42px;
  border: 0;
  background: transparent;
  color: var(--text);
  font-size: 13px;
  outline: none;
}

.place-map-search button {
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
  margin: 0 0 8px;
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

.place-map-canvas {
  height: 240px;
  overflow: hidden;
  border: 1px solid var(--line);
  border-radius: 14px;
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
