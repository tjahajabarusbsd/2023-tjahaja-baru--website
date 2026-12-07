<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { Crosshair, MapPin, Navigation, X } from 'lucide-vue-next'

const props = defineProps({
  initialLat: { type: Number, default: null },
  initialLng: { type: Number, default: null },
  dealerLat: { type: Number, required: true },
  dealerLng: { type: Number, required: true },
  dealerName: { type: String, default: 'Sentral Yamaha Padang' },
  radiusKm: { type: Number, default: 10 },
})

const emit = defineEmits(['close', 'select'])
const mapEl = ref(null)
const selected = ref(null)
const address = ref('')
const error = ref('')
const locating = ref(false)
const geocoding = ref(false)
let map = null
let selectedMarker = null
let dealerMarker = null
let locateTimer = null

const distance = computed(() => {
  if (!selected.value) return null
  return haversine(
    props.dealerLat,
    props.dealerLng,
    selected.value.lat,
    selected.value.lng,
  )
})

const distanceLabel = computed(() => (
  distance.value === null ? '' : `${distance.value.toFixed(2)} km dari ${props.dealerName}`
))

const inRange = computed(() => distance.value !== null && distance.value <= props.radiusKm)

function haversine(lat1, lng1, lat2, lng2) {
  const earthRadius = 6371
  const dLat = (lat2 - lat1) * Math.PI / 180
  const dLng = (lng2 - lng1) * Math.PI / 180
  const a = Math.sin(dLat / 2) ** 2
    + Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLng / 2) ** 2
  return earthRadius * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a))
}

function setSelected(lat, lng) {
  selected.value = { lat, lng }
  error.value = ''

  if (selectedMarker) {
    selectedMarker.setLatLng([lat, lng])
  } else {
    selectedMarker = L.circleMarker([lat, lng], {
      radius: 8,
      color: '#c25e0a',
      fillColor: '#f28c28',
      fillOpacity: 1,
      weight: 3,
    }).addTo(map)
  }

  if (!inRange.value) {
    error.value = `Lokasi di luar jangkauan ${props.radiusKm} km dari ${props.dealerName}.`
    return
  }

  reverseGeocode(lat, lng)
}

async function reverseGeocode(lat, lng) {
  geocoding.value = true
  address.value = ''
  try {
    const response = await fetch(
      `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}`,
      { headers: { Accept: 'application/json' } },
    )
    if (!response.ok) return
    const payload = await response.json()
    address.value = payload.display_name || ''
  } catch {
    // Alamat bisa diisi manual kalau reverse geocoding tidak tersedia.
  } finally {
    geocoding.value = false
  }
}

function useMyLocation(auto = false) {
  if (!navigator.geolocation || locating.value) return
  locating.value = true
  error.value = ''
  clearTimeout(locateTimer)
  locateTimer = setTimeout(() => {
    if (!locating.value) return
    locating.value = false
    error.value = 'Lokasi GPS tidak merespons. Pilih titik di peta secara manual atau coba lagi.'
  }, 8000)

  navigator.geolocation.getCurrentPosition(
    (position) => {
      clearTimeout(locateTimer)
      locating.value = false
      const lat = position.coords.latitude
      const lng = position.coords.longitude
      map?.setView([lat, lng], Math.max(map.getZoom(), 15))
      setSelected(lat, lng)
    },
    () => {
      clearTimeout(locateTimer)
      locating.value = false
      error.value = auto
        ? 'GPS belum aktif atau izin lokasi ditolak. Pilih titik di peta secara manual.'
        : 'Lokasi tidak dapat diambil. Anda bisa memilih titik di peta secara manual.'
    },
    { enableHighAccuracy: true, timeout: 8000, maximumAge: 30000 },
  )
}

async function autoSelectCurrentLocation() {
  if (props.initialLat !== null && props.initialLng !== null) return
  if (!navigator.geolocation) return

  if (navigator.permissions?.query) {
    try {
      const permission = await navigator.permissions.query({ name: 'geolocation' })
      if (permission.state === 'denied') {
        error.value = 'Izin lokasi ditolak. Pilih titik di peta secara manual.'
        return
      }
    } catch {
      // Browser tidak mendukung query permission; tetap coba geolocation.
    }
  }

  useMyLocation(true)
}

function confirm() {
  if (!selected.value) {
    error.value = 'Pilih titik rumah Anda di peta terlebih dahulu.'
    return
  }
  if (!inRange.value) {
    error.value = `Lokasi harus dalam radius ${props.radiusKm} km dari ${props.dealerName}.`
    return
  }
  emit('select', {
    lat: selected.value.lat,
    lng: selected.value.lng,
    address: address.value,
  })
}

onMounted(() => {
  map = L.map(mapEl.value, {
    center: [props.dealerLat, props.dealerLng],
    zoom: 13,
    zoomControl: true,
  })

  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors',
  }).addTo(map)

  L.circle([props.dealerLat, props.dealerLng], {
    radius: props.radiusKm * 1000,
    color: '#c25e0a',
    fillColor: '#f28c28',
    fillOpacity: 0.1,
    weight: 1.5,
  }).addTo(map)

  dealerMarker = L.circleMarker([props.dealerLat, props.dealerLng], {
    radius: 7,
    color: '#002e8a',
    fillColor: '#ffffff',
    fillOpacity: 1,
    weight: 2,
  }).addTo(map).bindTooltip(props.dealerName)

  map.on('click', (event) => {
    setSelected(event.latlng.lat, event.latlng.lng)
  })

  if (props.initialLat !== null && props.initialLng !== null) {
    setSelected(props.initialLat, props.initialLng)
    map.setView([props.initialLat, props.initialLng], 15)
  } else {
    autoSelectCurrentLocation()
  }
})

onBeforeUnmount(() => {
  clearTimeout(locateTimer)
  map?.remove()
  map = null
})
</script>

<template>
  <div class="sky-map-backdrop" @click.self="emit('close')">
    <div class="sky-map-modal" role="dialog" aria-modal="true" aria-label="Pilih lokasi SKY">
      <div class="sky-map-head">
        <div>
          <h2>Pilih lokasi rumah</h2>
          <p>Radius layanan {{ radiusKm }} km dari {{ dealerName }}</p>
        </div>
        <button type="button" aria-label="Tutup" @click="emit('close')"><X :size="19" /></button>
      </div>

      <div class="sky-map-canvas-wrap">
        <div ref="mapEl" class="sky-map-canvas"></div>
        <button class="sky-map-locate" type="button" :disabled="locating" @click="useMyLocation(false)">
          <Crosshair :size="16" />
          {{ locating ? 'Mencari...' : 'Lokasi saya' }}
        </button>
      </div>

      <div class="sky-map-summary">
        <div class="sky-map-summary-icon"><MapPin :size="18" /></div>
        <div class="sky-map-summary-copy">
          <strong>{{ selected ? distanceLabel : (locating ? 'Mendeteksi lokasi saat ini...' : 'Ketuk peta untuk memilih titik rumah') }}</strong>
          <span>
            {{ selected
              ? (geocoding ? 'Mencari alamat...' : (address || 'Alamat akan diisi manual di form.'))
              : `Area hijau/oranye adalah radius ${radiusKm} km dari dealer.` }}
          </span>
        </div>
      </div>

      <p v-if="error" class="sky-map-error">{{ error }}</p>

      <div class="sky-map-actions">
        <button class="theta-outline-button" type="button" @click="emit('close')">Batal</button>
        <button class="theta-primary-button" type="button" :disabled="!selected || !inRange" @click="confirm">
          <Navigation :size="15" /> Gunakan lokasi ini
        </button>
      </div>
    </div>
  </div>
</template>
