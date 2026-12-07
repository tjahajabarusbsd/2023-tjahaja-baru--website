<script setup>
import { onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import {
  ChevronLeft,
  ChevronRight,
  Clock3,
  RefreshCw,
  X,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const router = useRouter()
const bookings = ref([])
const loading = ref(true)
const error = ref('')
const info = ref('')
const page = ref(1)
const lastPage = ref(1)
const total = ref(0)
const cancelTarget = ref(null)
const cancelling = ref(false)

function displayValue(value) {
  const text = String(value ?? '').trim()
  return text || '-'
}

function statusLabel(status) {
  const labels = {
    pending: 'Menunggu Konfirmasi',
    booking: 'Dijadwalkan',
    confirmed: 'Dikonfirmasi',
    approved: 'Dikonfirmasi',
    progress: 'Dikerjakan',
    done: 'Selesai',
    completed: 'Selesai',
    cancelled: 'Dibatalkan',
    rejected: 'Ditolak',
  }
  return labels[String(status || '').toLowerCase()] || (status || '-')
}

function statusClass(status) {
  const value = String(status || '').toLowerCase()
  if (['confirmed', 'approved', 'booking'].includes(value)) return 'is-confirmed'
  if (value === 'progress') return 'is-progress'
  if (['done', 'completed'].includes(value)) return 'is-done'
  if (['cancelled', 'rejected'].includes(value)) return 'is-cancelled'
  return 'is-pending'
}

function formatCurrency(value) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(Number(value) || 0)
}

function formatSchedule(booking) {
  const dateValue = String(booking?.tanggal || '').slice(0, 10)
  const timeValue = String(booking?.jam || '').slice(0, 5)
  if (!dateValue) return '-'

  const parsed = new Date(`${dateValue}T${timeValue || '00:00'}:00`)
  if (Number.isNaN(parsed.getTime())) return `${dateValue}${timeValue ? ` ${timeValue}` : ''}`

  return new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    hour: timeValue ? '2-digit' : undefined,
    minute: timeValue ? '2-digit' : undefined,
    hour12: false,
  }).format(parsed)
}

function formatDeadline(value) {
  if (!value) return ''
  const parsed = new Date(value)
  if (Number.isNaN(parsed.getTime())) return ''
  return new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  }).format(parsed)
}

function canCancel(booking) {
  if (typeof booking?.can_cancel === 'boolean') return booking.can_cancel
  return ['pending', 'booking', 'confirmed'].includes(String(booking?.status || '').toLowerCase())
}

async function loadBookings(targetPage = page.value) {
  loading.value = true
  error.value = ''
  try {
    const response = await api('/booking-servis/status', { query: { page: targetPage } })
    const payload = response.data
    let rows = []
    let currentPage = targetPage
    let finalPage = 1
    let count = 0

    if (Array.isArray(payload)) {
      rows = payload
      count = payload.length
    } else if (payload && Array.isArray(payload.data)) {
      rows = payload.data
      currentPage = Number(payload.current_page) || targetPage
      finalPage = Number(payload.last_page) || 1
      count = Number(payload.total) || rows.length
    }

    bookings.value = rows
    page.value = currentPage
    lastPage.value = Math.max(finalPage, 1)
    total.value = count
  } catch (err) {
    error.value = err?.message || 'Gagal memuat status booking.'
  } finally {
    loading.value = false
  }
}

function goPage(target) {
  if (target < 1 || target > lastPage.value || loading.value) return
  loadBookings(target)
}

function askCancel(booking) {
  if (!canCancel(booking)) return
  info.value = ''
  error.value = ''
  cancelTarget.value = booking
}

async function confirmCancel() {
  if (!cancelTarget.value || cancelling.value) return
  const target = cancelTarget.value
  cancelling.value = true
  error.value = ''
  try {
    const response = await api('/booking-servis/batal', {
      method: 'POST',
      body: { booking_id: target.id },
    })
    info.value = response.message || 'Booking berhasil dibatalkan.'
    cancelTarget.value = null
    await loadBookings(page.value)
  } catch (err) {
    error.value = err?.message || 'Gagal membatalkan booking.'
    cancelTarget.value = null
  } finally {
    cancelling.value = false
  }
}

onMounted(() => loadBookings(1))
</script>

<template>
  <AppShell title="Layanan Servis" subtitle="Status booking motor Anda" hide-nav>
    <div class="theta-segmented theta-booking-tabs" role="tablist" aria-label="Menu layanan servis">
      <RouterLink to="/consumer/booking-service" role="tab">Booking Baru</RouterLink>
      <RouterLink to="/consumer/booking-status" role="tab" class="active" aria-selected="true">Status Booking</RouterLink>
    </div>

    <section class="theta-booking-status">
      <div class="theta-booking-status-head">
        <div>
          <h2>Daftar Booking</h2>
          <p>Pantau jadwal servis dan status booking Anda.</p>
        </div>
        <button type="button" aria-label="Muat ulang status booking" :disabled="loading" @click="loadBookings(page)">
          <RefreshCw :size="16" :class="{ spin: loading }" />
        </button>
      </div>

      <p v-if="info" class="theta-booking-status-info">{{ info }}</p>
      <p v-if="error" class="alert">{{ error }}</p>

      <div v-if="loading" class="theta-booking-status-loading">
        <RefreshCw :size="18" class="spin" />
        <span>Memuat status booking...</span>
      </div>

      <div v-else-if="!bookings.length" class="theta-booking-status-empty">
        <Clock3 :size="28" />
        <strong>Belum ada status booking</strong>
        <p>Booking servis yang Anda buat akan muncul di sini.</p>
        <RouterLink class="theta-outline-button" to="/consumer/booking-service">Buat Booking</RouterLink>
      </div>

      <div v-else class="theta-booking-status-list">
        <article v-for="booking in bookings" :key="booking.id" class="theta-booking-card">
          <div class="theta-booking-card-head">
            <strong>{{ displayValue(booking.booking_id).toUpperCase() }}</strong>
            <span class="theta-booking-badge" :class="statusClass(booking.status)">{{ statusLabel(booking.status) }}</span>
          </div>

          <div class="theta-booking-card-rows">
            <div><span>Motor</span><strong>{{ displayValue(booking.model) }}</strong></div>
            <div><span>Nomor Plat</span><strong>{{ displayValue(booking.plat) }}</strong></div>
            <div><span>Jadwal</span><strong>{{ formatSchedule(booking) }}</strong></div>
            <div><span>Dealer</span><strong>{{ displayValue(booking.dealer) }}</strong></div>
            <div v-if="booking.type === 'sky'"><span>Alamat SKY</span><strong>{{ displayValue(booking.address) }}</strong></div>
            <div v-if="booking.type === 'sky'"><span>Patokan</span><strong>{{ displayValue(booking.address_note) }}</strong></div>
            <div v-if="booking.type === 'sky' && booking.visit_fee"><span>Biaya Kunjungan</span><strong>{{ formatCurrency(booking.visit_fee) }}</strong></div>
            <div><span>Layanan</span><strong>{{ displayValue(booking.menu_layanan) }}</strong></div>
            <div><span>Permintaan Khusus</span><strong>{{ displayValue(booking.permintaan_khusus) }}</strong></div>
          </div>

          <div v-if="canCancel(booking)" class="theta-booking-card-actions">
            <button class="theta-outline-button theta-booking-cancel" type="button" @click="askCancel(booking)">Batalkan Booking</button>
            <span v-if="booking.cancel_deadline">Batas pembatalan: {{ formatDeadline(booking.cancel_deadline) }}</span>
          </div>
          <p v-else-if="booking.cancel_reason" class="theta-booking-cancel-reason">{{ booking.cancel_reason }}</p>
        </article>

        <div v-if="lastPage > 1" class="theta-booking-pagination">
          <button type="button" :disabled="page <= 1 || loading" @click="goPage(page - 1)">
            <ChevronLeft :size="17" />
          </button>
          <span>Halaman {{ page }} dari {{ lastPage }} · {{ total }} booking</span>
          <button type="button" :disabled="page >= lastPage || loading" @click="goPage(page + 1)">
            <ChevronRight :size="17" />
          </button>
        </div>
      </div>
    </section>

    <div v-if="cancelTarget" class="theta-confirm-backdrop" @click.self="cancelTarget = null">
      <div class="theta-confirm-card" role="dialog" aria-modal="true" aria-label="Konfirmasi pembatalan booking">
        <button class="theta-confirm-close" type="button" aria-label="Tutup" @click="cancelTarget = null"><X :size="18" /></button>
        <h3>Batalkan booking?</h3>
        <p>
          Booking <strong>{{ displayValue(cancelTarget.booking_id) }}</strong> akan dibatalkan.
          Tindakan ini tidak dapat dibatalkan.
        </p>
        <div class="theta-confirm-actions">
          <button class="theta-outline-button" type="button" :disabled="cancelling" @click="cancelTarget = null">Tidak</button>
          <button class="theta-primary-button" type="button" :disabled="cancelling" @click="confirmCancel">
            {{ cancelling ? 'Membatalkan...' : 'Ya, Batalkan' }}
          </button>
        </div>
      </div>
    </div>
  </AppShell>
</template>
