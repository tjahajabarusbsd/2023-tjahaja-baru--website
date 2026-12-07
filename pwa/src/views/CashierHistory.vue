<script setup>
import { onMounted, ref } from 'vue'
import { History } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const scans = ref([])
const loading = ref(true)
const error = ref('')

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
    title="Riwayat Scan"
    subtitle="Semua voucher yang dipindai di merchant ini."
    :show-back="false"
  >
    <p v-if="error" class="alert">{{ error }}</p>

    <div class="card">
      <div v-if="loading" class="muted small">Memuat riwayat...</div>
      <div v-else-if="scans.length === 0" class="empty">
        <div class="empty-icon"><History :size="24" /></div>
        <strong>Belum ada riwayat</strong>
        <p>Setelah kasir memindai voucher, riwayat akan muncul di sini.</p>
      </div>
      <ul v-else class="list">
        <li v-for="(scan, index) in scans" :key="`${scan.date_time}-${index}`" class="list-item">
          <div>
            <strong>{{ scan.title || 'Voucher' }}</strong>
            <span>{{ scan.date_time || '-' }}</span>
          </div>
          <span class="badge" :class="scan.status === 'Valid' ? 'badge-success' : 'badge-danger'">
            {{ scan.status }}
          </span>
        </li>
      </ul>
    </div>
  </AppShell>
</template>
