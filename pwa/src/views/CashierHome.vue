<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { QrCode, ScanLine } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { session } from '../lib/session'

const scans = ref([])
const loading = ref(true)
const error = ref('')

const merchantName = computed(() => session.user?.merchant?.name || 'Merchant')
const validCount = computed(() => scans.value.filter((scan) => scan.status === 'Valid').length)

function formatDateTime(value) {
  if (!value) return '-'
  return value
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api('/voucher-scans')
    scans.value = Array.isArray(response.data) ? response.data : []
  } catch (err) {
    error.value = err?.message || 'Riwayat scan belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <AppShell
    role="cashier"
    :title="merchantName"
    subtitle="Panel kasir untuk memeriksa voucher konsumen."
    :show-back="false"
  >
    <p v-if="error" class="alert">{{ error }}</p>

    <div class="hero-card">
      <span class="hero-label"><QrCode :size="13" /> Kasir THETA</span>
      <h2>Scan voucher konsumen</h2>
      <p>Minta konsumen menunjukkan QR voucher, lalu pindai atau masukkan kodenya secara manual.</p>
      <div class="hero-actions">
        <RouterLink class="button button-light" to="/cashier/scan">Mulai Scan</RouterLink>
        <RouterLink class="button" style="background: rgba(255, 255, 255, 0.16)" to="/cashier/history">
          Riwayat
        </RouterLink>
      </div>
    </div>

    <div class="stats-row section">
      <div class="stat">
        <strong>{{ loading ? '—' : scans.length }}</strong>
        <span>Total scan tercatat</span>
      </div>
      <div class="stat">
        <strong>{{ loading ? '—' : validCount }}</strong>
        <span>Voucher valid</span>
      </div>
    </div>

    <div class="section-title">
      <h2>Scan terbaru</h2>
      <RouterLink to="/cashier/history">Lihat semua</RouterLink>
    </div>

    <div class="card">
      <div v-if="loading" class="muted small">Memuat riwayat...</div>
      <div v-else-if="scans.length === 0" class="empty">
        <div class="empty-icon"><ScanLine :size="24" /></div>
        <strong>Belum ada scan</strong>
        <p>Scan voucher konsumen akan muncul di sini.</p>
      </div>
      <ul v-else class="list">
        <li v-for="(scan, index) in scans.slice(0, 4)" :key="`${scan.date_time}-${index}`" class="list-item">
          <div>
            <strong>{{ scan.title || 'Voucher' }}</strong>
            <span>{{ formatDateTime(scan.date_time) }}</span>
          </div>
          <span class="badge" :class="scan.status === 'Valid' ? 'badge-success' : 'badge-danger'">
            {{ scan.status }}
          </span>
        </li>
      </ul>
    </div>
  </AppShell>
</template>
