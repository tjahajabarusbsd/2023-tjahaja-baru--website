<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { Bike, CalendarDays, CheckCircle2, ChevronDown, Clock3, Store, Wrench } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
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
const timeOptions = [
  '08:00', '08:30', '09:00', '09:30', '10:00',
  '10:30', '11:00', '11:30', '12:00',
]
const serviceOptions = [
  { code: 'KSG', label: 'KSG', description: 'Servis gratis dengan kupon' },
  { code: 'KSB', label: 'KSB', description: 'Servis berbayar atau perbaikan' },
  { code: 'FASTPIT', label: 'Fast Pit', description: 'Ganti oli dan kampas rem' },
]

const selectedMotor = computed(() => motors.value.find((motor) => String(motor.motor_id) === String(selectedMotorId.value)) || null)

function localDateString(dateValue) {
  const year = dateValue.getFullYear()
  const month = String(dateValue.getMonth() + 1).padStart(2, '0')
  const day = String(dateValue.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

const minDate = computed(() => {
  const value = new Date()
  value.setDate(value.getDate() + 2)
  return localDateString(value)
})

const maxDate = computed(() => {
  const value = new Date()
  value.setDate(value.getDate() + 7)
  return localDateString(value)
})

function isDateInRange(value) {
  if (!value) return false
  const selected = new Date(`${value}T00:00:00`)
  const min = new Date(`${minDate.value}T00:00:00`)
  const max = new Date(`${maxDate.value}T00:00:00`)
  return !Number.isNaN(selected.getTime()) && selected >= min && selected <= max
}

const canSubmit = computed(() => Boolean(
  selectedMotor.value
  && selectedDealerId.value
  && isDateInRange(date.value)
  && service.value,
))

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [motorResult, dealerResult] = await Promise.allSettled([
      api('/user-motor'),
      api('/dealers', { auth: false, query: { feature: 'service' } }),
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

async function submit() {
  if (submitting.value) return
  error.value = ''
  if (!date.value) {
    error.value = 'Tanggal servis wajib dipilih.'
    return
  }
  if (!isDateInRange(date.value)) {
    error.value = 'Tanggal servis hanya bisa dipilih antara 2 sampai 7 hari dari hari ini.'
    return
  }
  if (!canSubmit.value) {
    error.value = 'Lengkapi motor, dealer, tanggal, dan jenis servis terlebih dahulu.'
    return
  }

  submitting.value = true
  try {
    const response = await api('/booking-servis', {
      method: 'POST',
      body: {
        type: 'dealer',
        motor_id: Number(selectedMotorId.value),
        dealer_id: Number(selectedDealerId.value),
        tanggal: date.value,
        jam: time.value,
        menu_layanan: service.value,
        permintaan_khusus: notes.value.trim(),
      },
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
            <div class="theta-booking-place active">
              <Store :size="18" />
              <div>
                <strong>Dealer Yamaha</strong>
                <small>Servis di dealer terdekat</small>
              </div>
              <span class="theta-booking-place-check"><CheckCircle2 :size="16" /></span>
            </div>
            <p class="theta-booking-note">Layanan SKY (servis di rumah) segera hadir di PWA.</p>
          </div>

          <label class="theta-field">
            <span>Dealer</span>
            <div class="theta-booking-select">
              <Store :size="18" />
              <select v-model="selectedDealerId">
                <option v-for="dealer in dealers" :key="dealer.id" :value="String(dealer.id)">{{ dealer.name }}</option>
              </select>
              <ChevronDown :size="17" />
            </div>
          </label>

          <label class="theta-field">
            <span>Tanggal servis</span>
            <div class="theta-booking-select">
              <CalendarDays :size="18" />
              <input v-model="date" type="date" :min="minDate" :max="maxDate" />
            </div>
          </label>

          <label class="theta-field">
            <span>Jam servis</span>
            <div class="theta-booking-select">
              <Clock3 :size="18" />
              <select v-model="time">
                <option v-for="option in timeOptions" :key="option" :value="option">{{ option }}</option>
              </select>
              <ChevronDown :size="17" />
            </div>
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
  </AppShell>
</template>
