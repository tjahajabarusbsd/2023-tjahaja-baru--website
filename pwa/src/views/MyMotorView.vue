<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  Bike,
  Check,
  ChevronRight,
  Clock3,
  Plus,
  RefreshCw,
  ShieldCheck,
  Wrench,
  X,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { motorStatusLabel } from '../lib/motor'

const route = useRoute()
const router = useRouter()
const motors = ref([])
const selectedId = ref('')
const loading = ref(true)
const error = ref('')
const showPicker = ref(false)

const selectedMotor = computed(() => (
  motors.value.find((motor) => String(motor.motor_id) === String(selectedId.value)) || motors.value[0] || null
))

const selectedHistory = computed(() => {
  const history = Array.isArray(selectedMotor.value?.riwayat_servis)
    ? [...selectedMotor.value.riwayat_servis]
    : []
  return history.sort((a, b) => {
    const aTime = Date.parse(a?.tanggal_servis || '') || 0
    const bTime = Date.parse(b?.tanggal_servis || '') || 0
    return bTime - aTime
  })
})

const verifiedCount = computed(() => motors.value.filter(isVerified).length)
const pendingCount = computed(() => motors.value.filter((motor) => motor.status_verifikasi === 'pending').length)
const hasPending = computed(() => pendingCount.value > 0)
const canBook = computed(() => isVerified(selectedMotor.value))

function isVerified(motor) {
  return ['approved', 'verified'].includes(motor?.status_verifikasi)
}

function statusClass(motor) {
  if (isVerified(motor)) return 'is-verified'
  if (motor?.status_verifikasi === 'pending') return 'is-pending'
  return 'is-rejected'
}

function formatDate(value) {
  if (!value) return '-'
  const date = new Date(`${String(value).slice(0, 10)}T00:00:00`)
  if (Number.isNaN(date.getTime())) return String(value)
  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(date)
}

function chooseMotor(motor) {
  selectedId.value = String(motor.motor_id)
  showPicker.value = false
}

function openServiceDetail(service) {
  if (!selectedMotor.value?.nomor_rangka || !service?.service_id) return
  router.push({
    name: 'consumer-service-detail',
    params: {
      nomorRangka: selectedMotor.value.nomor_rangka,
      serviceId: service.service_id,
    },
  })
}

function goBooking() {
  if (!selectedMotor.value) return
  if (!canBook.value) {
    error.value = 'Motor ini masih menunggu verifikasi. Booking servis tersedia setelah motor terverifikasi.'
    return
  }
  router.push({
    name: 'consumer-booking-service',
    query: { motor: selectedMotor.value.motor_id },
  })
}

function goAddMotor() {
  if (hasPending.value) {
    error.value = 'Motor sedang dalam proses verifikasi. Tambah motor dinonaktifkan sementara.'
    return
  }
  router.push({ name: 'consumer-add-motor' })
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api('/user-motor')
    motors.value = Array.isArray(response.data) ? response.data : []
    const requestedId = String(route.query.motor || '')
    const requested = motors.value.find((motor) => String(motor.motor_id) === requestedId)
    const firstVerified = motors.value.find(isVerified)
    selectedId.value = String((requested || firstVerified || motors.value[0])?.motor_id || '')
  } catch (err) {
    if (err?.status === 404) {
      motors.value = []
      selectedId.value = ''
    } else {
      error.value = err?.message || 'Gagal memuat data motor. Coba lagi nanti.'
    }
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <AppShell title="Motor Saya" subtitle="Riwayat servis dan layanan motor Anda" hide-nav>
    <div v-if="loading" class="theta-my-motor-loading">
      <RefreshCw :size="22" class="spin" />
      <span>Memuat data motor...</span>
    </div>

    <div v-else-if="error && !motors.length" class="theta-my-motor-error">
      <p>{{ error }}</p>
      <button class="theta-outline-button" type="button" @click="load">Coba Lagi</button>
    </div>

    <div v-else class="theta-my-motor">
      <div class="theta-my-motor-heading">
        <h2>Motor Saya</h2>
        <span>{{ motors.length }} motor</span>
      </div>

      <div v-if="!motors.length" class="theta-my-motor-empty">
        <span class="theta-my-motor-empty-icon"><Bike :size="28" /></span>
        <strong>Belum ada motor terdaftar</strong>
        <p>Daftarkan motor Anda melalui dealer agar riwayat servis dan booking servis bisa digunakan.</p>
      </div>

      <template v-else>
        <button class="theta-my-motor-selector" type="button" @click="showPicker = motors.length > 1">
          <span class="theta-my-motor-bike"><Bike :size="22" /></span>
          <span class="theta-my-motor-copy">
            <strong>{{ selectedMotor?.nama_model || 'Motor Saya' }}</strong>
            <span>{{ selectedMotor?.nomor_plat || '-' }}</span>
          </span>
          <span class="theta-my-motor-status" :class="statusClass(selectedMotor)">
            {{ motorStatusLabel(selectedMotor?.status_verifikasi) }}
          </span>
          <span v-if="motors.length > 1" class="theta-my-motor-change">Ganti</span>
        </button>

        <p v-if="pendingCount" class="theta-my-motor-notice">
          <ShieldCheck :size="15" />
          {{ pendingCount }} motor sedang menunggu verifikasi dealer.
        </p>
        <p v-if="error" class="alert">{{ error }}</p>

        <button class="theta-service-cta" type="button" :disabled="!canBook" @click="goBooking">
          <span class="theta-service-cta-icon"><Wrench :size="27" /></span>
          <span class="theta-service-cta-copy">
            <strong>Layanan Servis</strong>
            <span>{{ canBook ? 'Booking servis & cek estimasi' : 'Menunggu verifikasi motor' }}</span>
          </span>
          <ChevronRight :size="20" />
        </button>

        <section class="theta-service-history">
          <div class="theta-service-history-head">
            <h3>Daftar Riwayat Servis</h3>
            <span v-if="selectedHistory.length">{{ selectedHistory.length }} kunjungan</span>
          </div>

          <button
            v-for="(service, index) in selectedHistory"
            :key="service.service_id || index"
            class="theta-service-row"
            type="button"
            @click="openServiceDetail(service)"
          >
            <span class="theta-service-number">{{ index + 1 }}</span>
            <span class="theta-service-row-copy">
              <strong>{{ formatDate(service.tanggal_servis) }}</strong>
            </span>
            <ChevronRight :size="18" />
          </button>

          <div v-if="!selectedHistory.length" class="theta-service-empty">
            <Clock3 :size="22" />
            <strong>Belum ada riwayat servis</strong>
            <span>Riwayat servis motor ini akan tampil setelah Anda melakukan servis di dealer.</span>
          </div>
        </section>
      </template>

      <div class="theta-my-motor-add">
        <button class="theta-primary-button" type="button" :disabled="hasPending" @click="goAddMotor">
          <Plus :size="17" />
          Tambah Motor
        </button>
        <p v-if="hasPending" class="theta-my-motor-add-note">
          <ShieldCheck :size="14" />
          Motor sedang dalam proses verifikasi. Tambah motor dinonaktifkan sementara.
        </p>
      </div>
    </div>

    <div v-if="showPicker" class="theta-motor-picker-backdrop" @click.self="showPicker = false">
      <div class="theta-motor-picker-sheet" role="dialog" aria-modal="true" aria-label="Pilih motor">
        <div class="theta-motor-picker-handle"></div>
        <div class="theta-motor-picker-head">
          <div>
            <h2>Pilih motor</h2>
            <p>{{ verifiedCount }} terverifikasi · {{ pendingCount }} menunggu</p>
          </div>
          <button type="button" aria-label="Tutup" @click="showPicker = false"><X :size="19" /></button>
        </div>
        <button
          v-for="motor in motors"
          :key="motor.motor_id"
          type="button"
          class="theta-motor-picker-option"
          :class="{ active: String(motor.motor_id) === String(selectedId) }"
          @click="chooseMotor(motor)"
        >
          <span class="theta-motor-picker-bike"><Bike :size="20" /></span>
          <span>
            <strong>{{ motor.nama_model }}</strong>
            <small>{{ motor.nomor_plat }} · {{ motorStatusLabel(motor.status_verifikasi) }}</small>
          </span>
          <Check v-if="String(motor.motor_id) === String(selectedId)" :size="18" />
        </button>
      </div>
    </div>
  </AppShell>
</template>
