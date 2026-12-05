<script setup>
import { computed, nextTick, ref } from 'vue'
import AppShell from '../components/AppShell.vue'
import QrScannerPanel from '../components/QrScannerPanel.vue'
import { api } from '../lib/api'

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
</script>

<template>
  <AppShell
    role="consumer"
    title="Scan QR"
    subtitle="Pindai QR merchant, QR event, atau kode promo."
  >
    <p v-if="loading" class="alert alert-warning">Memproses QR...</p>
    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="result" class="result-card">
      <div class="result-head">
        <div class="result-icon">✓</div>
        <div>
          <h3>{{ resultTitle }}</h3>
          <p>
            {{ result.type === 'event_checkin'
              ? 'Kehadiran kamu sudah tercatat.'
              : result.type === 'link'
                ? 'Buka tautan di bawah untuk melanjutkan.'
                : `QR ${result.nama_qrcode || 'merchant'} berhasil diproses.` }}
          </p>
        </div>
      </div>

      <ul class="result-list">
        <li v-if="result.merchant_name"><span>Merchant</span><strong>{{ result.merchant_name }}</strong></li>
        <li v-if="result.event_name"><span>Event</span><strong>{{ result.event_name }}</strong></li>
        <li v-if="result.location"><span>Lokasi</span><strong>{{ result.location }}</strong></li>
        <li v-if="result.scan_id"><span>ID Scan</span><strong>{{ result.scan_id }}</strong></li>
        <li v-if="result.usage_count"><span>Pemakaian</span><strong>{{ result.usage_count }} / {{ result.max_usage || '-' }}</strong></li>
        <li v-if="result.points_awarded"><span>Point didapat</span><strong>+{{ result.points_awarded }}</strong></li>
        <li v-if="result.points_balance !== undefined && result.points_balance !== null">
          <span>Saldo Point</span><strong>{{ Number(result.points_balance).toLocaleString('id-ID') }}</strong>
        </li>
      </ul>

      <div class="spacer"></div>
      <a
        v-if="result.type === 'link' && result.redirect_url"
        class="button button-block"
        :href="result.redirect_url"
        target="_blank"
        rel="noopener noreferrer"
      >
        Buka Tautan
      </a>
      <button class="button button-ghost button-block" type="button" @click="scanAgain">Scan Lagi</button>
    </div>

    <template v-else>
      <QrScannerPanel ref="scanner" @scan="handleScan" />
      <div class="spacer"></div>
      <p class="small muted">
        Kamera akan berhenti otomatis setelah QR terbaca. Pastikan halaman dibuka lewat HTTPS atau localhost.
      </p>
    </template>
  </AppShell>
</template>
