<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import {
  Bike,
  CalendarDays,
  CheckCircle2,
  ChevronDown,
  ChevronRight,
  Clock3,
  Home,
  MapPin,
  Store,
  Wrench,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import SkyMapPicker from '../components/SkyMapPicker.vue'
import { api } from '../lib/api'
import { motorStatusLabel } from '../lib/motor'

const route = useRoute()
const router = useRouter()
const motors = ref([])
const dealers = ref([])
const selectedMotorId = ref('')
const selectedDealerId = ref('')
const date = ref('')
const time = ref('08:00')
const service = ref('KSB')
const notes = ref('')
const loading = ref(true)
const submitting = ref(false)
const error = ref('')
const success = ref(null)
const servicePlace = ref('dealer')
const skyDealer = ref(null)
const skyLoading = ref(false)
const skyLat = ref(null)
const skyLng = ref(null)
const skyAddress = ref('')
const skyNote = ref('')
const skyFee = ref(null)
const skyDistance = ref(null)
const skyMessage = ref('')
const showSkyMap = ref(false)
const serviceOptions = [
  { code: 'KSG', label: 'KSG', description: 'Servis gratis dengan kupon' },
  { code: 'KSB', label: 'KSB', description: 'Servis berbayar atau perbaikan' },
  { code: 'FASTPIT', label: 'Fast Pit', description: 'Ganti oli dan kampas rem' },
]

const selectedMotor = computed(() => motors.value.find((motor) => String(motor.motor_id) === String(selectedMotorId.value)) || null)
const isSky = computed(() => servicePlace.value === 'sky')
const skyInRange = computed(() => (
  skyDistance.value !== null && Number(skyDistance.value) <= 10
))

function localDateString(dateValue) {
  const year = dateValue.getFullYear()
  const month = String(dateValue.getMonth() + 1).padStart(2, '0')
  const day = String(dateValue.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

const dateOpen = ref(false)

// Hanya 6 tanggal yang benar-benar bisa dipesan (H+2 sampai H+7) yang
// ditampilkan, supaya kalender tidak menawarkan tanggal di luar jendela.
const dateOptions = computed(() => {
  const daftar = []
  for (let i = 2; i <= 7; i += 1) {
    const value = new Date()
    value.setDate(value.getDate() + i)
    daftar.push({
      value: localDateString(value),
      weekday: value.toLocaleDateString('id-ID', { weekday: 'short' }),
      day: value.getDate(),
      month: value.toLocaleDateString('id-ID', { month: 'short' }),
      full: value.toLocaleDateString('id-ID', {
        weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
      }),
    })
  }
  return daftar
})

const dateLabel = computed(() => dateOptions.value.find((option) => option.value === date.value)?.full || '')

const dealerTimeOptions = [
  '08:00', '08:30', '09:00', '09:30', '10:00',
  '10:30', '11:00', '11:30', '12:00',
]
const skyTimeOptions = [...dealerTimeOptions, '12:30', '13:00', '13:30', '14:00', '14:30', '15:00']

// SKY melayani sampai 15:00; servis di dealer tetap sampai 12:00.
const timeOptions = computed(() => (isSky.value ? skyTimeOptions : dealerTimeOptions))

watch(servicePlace, () => {
  if (!timeOptions.value.includes(time.value)) time.value = timeOptions.value[0]
})

function pilihTanggal(value) {
  date.value = value
  dateOpen.value = false
}

function formatCurrency(value) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(Number(value) || 0)
}

const canSubmit = computed(() => Boolean(
  selectedMotor.value
  && date.value
  && service.value
  && (isSky.value
    ? (skyDealer.value && skyInRange.value && skyAddress.value.trim() && skyNote.value.trim())
    : selectedDealerId.value),
))

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [motorResult, dealerResult, skyResult] = await Promise.allSettled([
      api('/user-motor'),
      api('/dealers', { auth: false, query: { feature: 'service' } }),
      api('/dealers', { auth: false, query: { feature: 'sky' } }),
    ])

    if (motorResult.status === 'fulfilled') {
      motors.value = (Array.isArray(motorResult.value.data) ? motorResult.value.data : [])
        .filter((motor) => ['approved', 'verified'].includes(motor.status_verifikasi))
    } else if (motorResult.reason?.status !== 404) {
      error.value = motorResult.reason?.message || 'Gagal memuat data motor.'
    }

    if (dealerResult.status === 'fulfilled') {
      dealers.value = Array.isArray(dealerResult.value.data) ? dealerResult.value.data : []
    } else {
      error.value = error.value || 'Gagal memuat daftar dealer.'
    }

    if (skyResult.status === 'fulfilled') {
      skyDealer.value = Array.isArray(skyResult.value.data) ? (skyResult.value.data[0] || null) : null
    } else {
      skyMessage.value = 'Dealer SKY belum bisa dimuat.'
    }

    const requestedMotorId = String(route.query.motor || '')
    selectedMotorId.value = String(
      motors.value.find((motor) => String(motor.motor_id) === requestedMotorId)?.motor_id
      || motors.value[0]?.motor_id
      || '',
    )
    selectedDealerId.value = String(dealers.value[0]?.id || '')
  } finally {
    loading.value = false
  }
}

function selectPlace(place) {
  servicePlace.value = place
  error.value = ''
  skyMessage.value = ''
  if (place === 'sky' && !skyDealer.value) {
    skyMessage.value = 'Dealer SKY belum tersedia. Coba lagi nanti.'
  }
}

function openSkyMap() {
  if (!skyDealer.value) {
    skyMessage.value = 'Dealer SKY belum tersedia. Coba lagi nanti.'
    return
  }
  showSkyMap.value = true
}

async function estimateSkyFee() {
  if (skyLat.value === null || skyLng.value === null) return
  skyLoading.value = true
  skyMessage.value = ''
  skyFee.value = null
  skyDistance.value = null
  try {
    const response = await api('/booking-servis/sky-estimate', {
      method: 'POST',
      body: {
        location_lat: skyLat.value,
        location_lng: skyLng.value,
      },
    })
    const data = response.data || {}
    skyFee.value = Number(data.visit_fee) || 0
    skyDistance.value = Number(data.distance_km)
    skyMessage.value = data.message || ''
    if (data.serviceable === false) {
      error.value = data.message || 'Lokasi di luar jangkauan SKY.'
    }
  } catch (err) {
    error.value = err?.message || 'Gagal menghitung biaya kunjungan SKY.'
  } finally {
    skyLoading.value = false
  }
}

function onSkyLocation(location) {
  skyLat.value = Number(location.lat)
  skyLng.value = Number(location.lng)
  if (!skyAddress.value.trim() && location.address) {
    skyAddress.value = location.address
  }
  showSkyMap.value = false
  estimateSkyFee()
}

async function submit() {
  if (submitting.value) return
  error.value = ''
  if (!date.value) {
    error.value = 'Tanggal servis wajib dipilih.'
    return
  }
  if (!dateOptions.value.some((option) => option.value === date.value)) {
    error.value = 'Pilih tanggal servis yang tersedia (2 sampai 7 hari dari hari ini).'
    return
  }
  if (isSky.value && (skyLat.value === null || skyLng.value === null)) {
    error.value = 'Pilih lokasi rumah Anda di peta terlebih dahulu.'
    return
  }
  if (isSky.value && !skyInRange.value) {
    error.value = 'Lokasi harus berada dalam radius 10 km dari Sentral Yamaha Padang.'
    return
  }
  if (isSky.value && !skyAddress.value.trim()) {
    error.value = 'Alamat lengkap wajib diisi untuk SKY.'
    return
  }
  if (isSky.value && !skyNote.value.trim()) {
    error.value = 'Patokan rumah wajib diisi untuk SKY.'
    return
  }
  if (!canSubmit.value) {
    error.value = 'Lengkapi motor, dealer, tanggal, dan jenis servis terlebih dahulu.'
    return
  }

  submitting.value = true
  try {
    const payload = {
      type: servicePlace.value,
      motor_id: Number(selectedMotorId.value),
      tanggal: date.value,
      jam: time.value,
      menu_layanan: service.value,
      permintaan_khusus: notes.value.trim(),
    }

    if (isSky.value) {
      payload.dealer_id = skyDealer.value ? Number(skyDealer.value.id) : null
      payload.address = skyAddress.value.trim()
      payload.address_note = skyNote.value.trim()
      payload.location_lat = skyLat.value
      payload.location_lng = skyLng.value
    } else {
      payload.dealer_id = Number(selectedDealerId.value)
    }

    const response = await api('/booking-servis', {
      method: 'POST',
      body: payload,
    })
    success.value = response.data || {}
    notes.value = ''
  } catch (err) {
    error.value = err?.message || 'Booking servis gagal dibuat. Coba lagi nanti.'
  } finally {
    submitting.value = false
  }
}

function backToMotor() {
  router.push('/consumer/motor-saya')
}

onMounted(load)
</script>

<template>
  <AppShell title="Layanan Servis" subtitle="Booking servis motor Anda" hide-nav>
    <div v-if="loading" class="theta-my-motor-loading">
      <Wrench :size="22" class="spin" />
      <span>Memuat data booking...</span>
    </div>

    <div v-else class="theta-booking">
      <div v-if="success" class="theta-booking-success">
        <span class="theta-booking-success-icon"><CheckCircle2 :size="34" /></span>
        <h2>Booking Servis Berhasil!</h2>
        <p>Jadwal servis Anda sudah tercatat. Silakan datang sesuai tanggal dan jam yang dipilih.</p>
        <div v-if="success.booking_id" class="theta-booking-success-code">
          <span>Kode booking</span>
          <strong>{{ success.booking_id }}</strong>
        </div>
        <button class="theta-primary-button" type="button" @click="backToMotor">Kembali ke Motor Saya</button>
        <RouterLink class="theta-outline-button theta-booking-success-status" to="/consumer/booking-status">Lihat Status Booking</RouterLink>
      </div>

      <template v-else>
        <div class="theta-segmented theta-booking-tabs" role="tablist" aria-label="Menu layanan servis">
          <RouterLink to="/consumer/booking-service" role="tab" class="active" aria-selected="true">Booking Baru</RouterLink>
          <RouterLink to="/consumer/booking-status" role="tab">Status Booking</RouterLink>
        </div>

        <p class="theta-booking-lead">
          Pesan jadwal servis motor dengan mudah dan sesuai waktu luang Anda. Jangan tunggu
          hingga terlambat, motor Anda layak dirawat tepat waktu.
        </p>

        <div v-if="!motors.length" class="theta-booking-empty">
          <Bike :size="28" />
          <strong>Belum ada motor terverifikasi</strong>
          <p>Booking servis membutuhkan motor yang sudah terverifikasi. Daftarkan motor Anda melalui dealer terlebih dahulu.</p>
          <button class="theta-outline-button" type="button" @click="backToMotor">Kembali ke Motor Saya</button>
        </div>

        <template v-else>
          <label class="theta-field">
            <span>Motor yang diservis</span>
            <div class="theta-booking-select">
              <Bike :size="18" />
              <select v-model="selectedMotorId">
                <option v-for="motor in motors" :key="motor.motor_id" :value="String(motor.motor_id)">
                  {{ motor.nama_model }} · {{ motor.nomor_plat }} ({{ motorStatusLabel(motor.status_verifikasi) }})
                </option>
              </select>
              <ChevronDown :size="17" />
            </div>
          </label>

          <div class="theta-field">
            <span>Tempat servis</span>
            <div class="theta-booking-place-options">
              <button
                type="button"
                class="theta-booking-place-option"
                :class="{ active: servicePlace === 'dealer' }"
                @click="selectPlace('dealer')"
              >
                <Store :size="18" />
                <span><strong>Dealer</strong><small>Servis di dealer</small></span>
              </button>
              <button
                type="button"
                class="theta-booking-place-option"
                :class="{ active: servicePlace === 'sky' }"
                @click="selectPlace('sky')"
              >
                <Home :size="18" />
                <span><strong>SKY</strong><small>Servis di rumah</small></span>
              </button>
            </div>
          </div>

          <label v-if="!isSky" class="theta-field">
            <span>Dealer</span>
            <div class="theta-booking-select">
              <Store :size="18" />
              <select v-model="selectedDealerId">
                <option v-for="dealer in dealers" :key="dealer.id" :value="String(dealer.id)">{{ dealer.name }}</option>
              </select>
              <ChevronDown :size="17" />
            </div>
          </label>

          <template v-else>
            <div class="theta-field">
              <span>Dealer SKY</span>
              <div class="theta-booking-fixed-dealer">
                <Store :size="18" />
                <div>
                  <strong>{{ skyDealer?.name || 'Sentral Yamaha Padang' }}</strong>
                  <small>Hanya melayani area radius 10 km</small>
                </div>
                <CheckCircle2 :size="16" />
              </div>
              <p v-if="!skyDealer" class="theta-booking-note">
                Dealer SKY belum tersedia. Coba muat ulang halaman.
              </p>
            </div>

            <div class="theta-field">
              <span>Lokasi rumah</span>
              <button class="theta-sky-location-button" type="button" @click="openSkyMap">
                <MapPin :size="18" />
                <span>
                  <strong>{{ skyLat !== null ? 'Lokasi dipilih · Ubah' : 'Pilih lokasi di peta' }}</strong>
                  <small>Wajib berada dalam 10 km dari Sentral Yamaha Padang</small>
                </span>
                <ChevronRight :size="18" />
              </button>
              <div v-if="skyLat !== null" class="theta-sky-location-summary">
                <span>{{ skyLat.toFixed(6) }}, {{ skyLng.toFixed(6) }}</span>
                <strong v-if="skyLoading">Menghitung biaya...</strong>
                <strong v-else-if="skyDistance !== null">
                  {{ skyDistance.toFixed(2) }} km
                  <template v-if="skyInRange"> · Biaya kunjungan {{ formatCurrency(skyFee) }}</template>
                </strong>
              </div>
              <p v-if="skyMessage && !skyInRange" class="theta-sky-location-error">{{ skyMessage }}</p>
              <p v-else-if="skyMessage" class="theta-booking-note">{{ skyMessage }}</p>
            </div>

            <label class="theta-field">
              <span>Alamat lengkap</span>
              <textarea v-model="skyAddress" class="theta-booking-textarea" rows="2" placeholder="Jalan, nomor rumah, kelurahan"></textarea>
            </label>

            <label class="theta-field">
              <span>Patokan rumah</span>
              <textarea v-model="skyNote" class="theta-booking-textarea" rows="2" placeholder="Contoh: depan masjid, pagar hijau"></textarea>
            </label>
          </template>

          <div class="theta-field">
            <span>Tanggal servis</span>
            <button
              type="button"
              class="theta-booking-select theta-date-trigger"
              :class="{ 'is-empty': !date }"
              aria-haspopup="listbox"
              :aria-expanded="dateOpen"
              @click="dateOpen = true"
            >
              <CalendarDays :size="18" />
              <span class="theta-date-value">{{ date ? dateLabel : 'Pilih tanggal (hh/bb/tttt)' }}</span>
              <ChevronDown :size="17" />
            </button>
            <p class="theta-booking-date-hint">
              Hanya {{ dateOptions.length }} tanggal berikut yang bisa dipesan (2–7 hari dari hari ini):
              {{ dateOptions[0].day }} {{ dateOptions[0].month }} – {{ dateOptions[dateOptions.length - 1].day }} {{ dateOptions[dateOptions.length - 1].month }}.
            </p>
          </div>

          <label class="theta-field">
            <span>Jam servis</span>
            <div class="theta-booking-select">
              <Clock3 :size="18" />
              <select v-model="time">
                <option v-for="option in timeOptions" :key="option" :value="option">{{ option }}</option>
              </select>
              <ChevronDown :size="17" />
            </div>
            <p v-if="isSky" class="theta-booking-date-hint">Khusus SKY, jam servis tersedia sampai 15:00.</p>
          </label>

          <div class="theta-field">
            <span>Jenis servis</span>
            <div class="theta-booking-service-options">
              <button
                v-for="option in serviceOptions"
                :key="option.code"
                type="button"
                class="theta-booking-service-option"
                :class="{ active: service === option.code }"
                @click="service = option.code"
              >
                <span>{{ option.label }}</span>
                <small>{{ option.description }}</small>
              </button>
            </div>
          </div>

          <label class="theta-field">
            <span>Permintaan khusus <em>(opsional)</em></span>
            <textarea v-model="notes" class="theta-booking-textarea" maxlength="1000" placeholder="Tuliskan keluhan atau permintaan khusus"></textarea>
          </label>

          <p v-if="error" class="alert">{{ error }}</p>

          <button class="theta-primary-button theta-booking-submit" type="button" :disabled="!canSubmit || submitting" @click="submit">
            {{ submitting ? 'Memproses...' : 'Booking Sekarang' }}
          </button>
          <p class="theta-booking-date-note">Pilih tanggal antara 2 sampai 7 hari dari hari ini.</p>
        </template>
      </template>
    </div>

    <SkyMapPicker
      v-if="showSkyMap && skyDealer"
      :initial-lat="skyLat"
      :initial-lng="skyLng"
      :dealer-lat="Number(skyDealer.latitude)"
      :dealer-lng="Number(skyDealer.longitude)"
      :dealer-name="skyDealer.name"
      :radius-km="10"
      @close="showSkyMap = false"
      @select="onSkyLocation"
    />

    <div v-if="dateOpen" class="theta-date-sheet">
      <button type="button" class="theta-date-sheet-backdrop" aria-label="Tutup" @click="dateOpen = false"></button>
      <div class="theta-date-sheet-panel" role="listbox" aria-label="Pilih tanggal servis">
        <header>
          <div>
            <strong>Pilih tanggal servis</strong>
            <small>Hanya tanggal berikut yang bisa dipesan.</small>
          </div>
          <button type="button" class="theta-date-sheet-close" @click="dateOpen = false">Tutup</button>
        </header>
        <div class="theta-date-grid">
          <button
            v-for="option in dateOptions"
            :key="option.value"
            type="button"
            role="option"
            :aria-selected="option.value === date"
            class="theta-date-option"
            :class="{ active: option.value === date }"
            @click="pilihTanggal(option.value)"
          >
            <small>{{ option.weekday }}</small>
            <strong>{{ option.day }}</strong>
            <span>{{ option.month }}</span>
          </button>
        </div>
      </div>
    </div>
  </AppShell>
</template>
