<script setup>
import { computed, nextTick, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowLeft, Check, ScanLine, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import QrScannerPanel from '../components/QrScannerPanel.vue'
import { api } from '../lib/api'

const router = useRouter()
const scanner = ref(null)
const loading = ref(false)
const error = ref('')
const result = ref(null)

const resultTitle = computed(() => {
  if (!result.value) return ''
  if (result.value.type === 'event_checkin') return 'Check-in event berhasil'
  if (result.value.type === 'link') return 'QR berisi tautan'
  return 'Scan berhasil'
})

const resultDescription = computed(() => {
  if (!result.value) return ''
  if (result.value.type === 'event_checkin') return 'Kehadiran kamu sudah tercatat.'
  if (result.value.type === 'link') return 'Buka tautan di bawah untuk melanjutkan.'
  return `QR ${result.value.nama_qrcode || 'merchant'} berhasil diproses.`
})

async function handleScan(code) {
  if (loading.value) return
  loading.value = true
  error.value = ''
  result.value = null

  try {
    const response = await api('/qr/scan', {
      method: 'POST',
      body: { qr_code: code },
    })
    result.value = response.data
  } catch (err) {
    error.value = err?.message || 'QR tidak bisa diproses.'
  } finally {
    loading.value = false
  }
}

async function scanAgain() {
  result.value = null
  error.value = ''
  await nextTick()
  scanner.value?.start()
}

function goBack() {
  if (window.history.length > 1) router.back()
  else router.push('/')
}
</script>

<template>
  <AppShell role="consumer" hide-topbar hide-nav>
    <div class="theta-scan-page">
      <header class="theta-scan-topbar">
        <button type="button" aria-label="Kembali" @click="goBack"><ArrowLeft :size="20" /></button>
        <strong>Scan QR</strong>
        <span></span>
      </header>

      <p v-if="loading" class="theta-scan-status">Memproses QR...</p>
      <p v-if="error" class="alert theta-scan-alert">{{ error }}</p>

      <div v-if="result" class="theta-scan-result">
        <div class="theta-result-icon"><Check :size="30" :stroke-width="2.3" /></div>
        <h2>{{ resultTitle }}</h2>
        <p>{{ resultDescription }}</p>

        <div class="theta-result-list">
          <div v-if="result.merchant_name"><span>Merchant</span><strong>{{ result.merchant_name }}</strong></div>
          <div v-if="result.event_name"><span>Event</span><strong>{{ result.event_name }}</strong></div>
          <div v-if="result.location"><span>Lokasi</span><strong>{{ result.location }}</strong></div>
          <div v-if="result.scan_id"><span>ID Scan</span><strong>{{ result.scan_id }}</strong></div>
          <div v-if="result.usage_count"><span>Pemakaian</span><strong>{{ result.usage_count }} / {{ result.max_usage || '-' }}</strong></div>
          <div v-if="result.points_awarded"><span>Point didapat</span><strong>+{{ result.points_awarded }}</strong></div>
          <div v-if="result.points_balance !== undefined && result.points_balance !== null">
            <span>Saldo Point</span><strong>{{ Number(result.points_balance).toLocaleString('id-ID') }}</strong>
          </div>
        </div>

        <a
          v-if="result.type === 'link' && result.redirect_url"
          class="theta-primary-button"
          :href="result.redirect_url"
          target="_blank"
          rel="noopener noreferrer"
        >
          Buka Tautan
        </a>
        <button class="theta-outline-button" type="button" @click="scanAgain">
          <ScanLine :size="16" /> Scan Lagi
        </button>
      </div>

      <template v-else>
        <div class="theta-scanner-wrap">
          <QrScannerPanel ref="scanner" @scan="handleScan" />
        </div>
        <p class="theta-scan-hint">
          Kamera akan berhenti otomatis setelah QR terbaca. Pastikan halaman dibuka lewat HTTPS
          atau localhost.
        </p>
      </template>
    </div>
  </AppShell>
</template>
