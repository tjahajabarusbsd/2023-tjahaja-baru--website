<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, Check, ScanLine, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import QrScannerPanel from '../components/QrScannerPanel.vue'
import { api } from '../lib/api'
import { isVoucherSelfRedeemEnabled } from '../lib/appConfig'

const route = useRoute()
const router = useRouter()
const scanner = ref(null)
const loading = ref(false)
const error = ref('')
const result = ref(null)
const voucherResult = ref(null)
const voucherMessage = ref('')
const mode = ref('promo')
const selfRedeemEnabled = ref(false)

const resultTitle = computed(() => {
  if (!result.value) return ''
  if (result.value.type === 'event_checkin') return 'Check-in event berhasil'
  if (result.value.type === 'link') return 'QR berisi tautan'
  return 'Scan berhasil'
})

const resultDescription = computed(() => {
  if (!result.value) return ''
  if (result.value.type === 'event_checkin') {
    return result.value.points_capped
      ? 'Kehadiran tercatat, tetapi batas Point aktivitas harian sudah tercapai.'
      : 'Kehadiran kamu sudah tercatat.'
  }
  if (result.value.type === 'link') return 'Buka tautan di bawah untuk melanjutkan.'
  return `QR ${result.value.nama_qrcode || 'merchant'} berhasil diproses.`
})

const voucherValid = computed(() => voucherResult.value?.is_valid === true)

async function submitCode(code) {
  const trimmed = String(code || '').trim()
  if (!trimmed) return

  if (mode.value === 'voucher') {
    const response = await api('/vouchers/redeem', {
      method: 'POST',
      body: { kode_voucher: trimmed },
    })
    voucherResult.value = response.data
    voucherMessage.value = response.message || ''
    return
  }

  const response = await api('/qr/scan', {
    method: 'POST',
    body: { qr_code: trimmed },
  })
  result.value = response.data
}

async function handleScan(code) {
  if (loading.value) return
  loading.value = true
  error.value = ''
  result.value = null
  voucherResult.value = null
  voucherMessage.value = ''

  try {
    await submitCode(code)
  } catch (err) {
    error.value = err?.message || (mode.value === 'voucher' ? 'Voucher tidak bisa diproses.' : 'QR tidak bisa diproses.')
  } finally {
    loading.value = false
  }
}

async function scanAgain() {
  result.value = null
  voucherResult.value = null
  voucherMessage.value = ''
  error.value = ''
  await nextTick()
  scanner.value?.start()
}

async function setMode(next) {
  if (mode.value === next) return
  mode.value = next
  result.value = null
  voucherResult.value = null
  voucherMessage.value = ''
  error.value = ''
  await nextTick()
  scanner.value?.stop()
}

function goBack() {
  if (window.history.length > 1) router.back()
  else router.push('/')
}

onMounted(async () => {
  selfRedeemEnabled.value = await isVoucherSelfRedeemEnabled()
  if (selfRedeemEnabled.value && String(route.query.mode || '') === 'voucher') {
    mode.value = 'voucher'
  }
})
</script>

<template>
  <AppShell role="consumer" hide-topbar hide-nav>
    <div class="theta-scan-page">
      <header class="theta-scan-topbar">
        <button type="button" aria-label="Kembali" @click="goBack"><ArrowLeft :size="20" /></button>
        <strong>{{ mode === 'voucher' ? 'Tukar Voucher' : 'Scan QR' }}</strong>
        <span></span>
      </header>

      <div v-if="selfRedeemEnabled" class="theta-segmented scan-mode-tabs" role="tablist" aria-label="Mode scan">
        <button
          type="button"
          role="tab"
          :class="{ active: mode === 'promo' }"
          :aria-selected="mode === 'promo'"
          @click="setMode('promo')"
        >
          QR Promo
        </button>
        <button
          type="button"
          role="tab"
          :class="{ active: mode === 'voucher' }"
          :aria-selected="mode === 'voucher'"
          @click="setMode('voucher')"
        >
          Tukar Voucher
        </button>
      </div>

      <p v-if="loading" class="theta-scan-status">
        {{ mode === 'voucher' ? 'Memeriksa voucher...' : 'Memproses QR...' }}
      </p>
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

      <div v-else-if="voucherResult" class="theta-scan-result">
        <div class="theta-result-icon" :class="{ 'is-invalid': !voucherValid }">
          <Check v-if="voucherValid" :size="30" :stroke-width="2.3" />
          <X v-else :size="30" :stroke-width="2.3" />
        </div>
        <h2>{{ voucherValid ? 'Voucher berhasil ditukar' : 'Voucher tidak valid' }}</h2>
        <p>{{ voucherMessage || (voucherValid ? 'Voucher sudah ditandai terpakai.' : 'Periksa kembali voucher konsumen.') }}</p>

        <div class="theta-result-list">
          <div><span>Voucher</span><strong>{{ voucherResult.voucher_name || '-' }}</strong></div>
          <div><span>Merchant</span><strong>{{ voucherResult.merchant_name || '-' }}</strong></div>
          <div><span>Konsumen</span><strong>{{ voucherResult.user_name || '-' }}</strong></div>
          <div><span>Kedaluwarsa</span><strong>{{ voucherResult.expired_at || '-' }}</strong></div>
          <div><span>Kode</span><strong>{{ voucherResult.voucher_code || '-' }}</strong></div>
        </div>

        <button class="theta-outline-button" type="button" @click="scanAgain">
          <ScanLine :size="16" /> Scan Lagi
        </button>
      </div>

      <template v-else>
        <div class="theta-scanner-wrap">
          <QrScannerPanel ref="scanner" @scan="handleScan" />
        </div>
        <p v-if="mode === 'voucher'" class="theta-scan-hint">
          Pindai QR voucher milikmu atau masukkan 10 karakter kode voucher dari halaman Voucher Saya.
          Selama belum ada akun kasir, voucher ditandai terpakai tanpa verifikasi kasir.
        </p>
        <p v-else class="theta-scan-hint">
          Kamera akan berhenti otomatis setelah QR terbaca. Pastikan halaman dibuka lewat HTTPS
          atau localhost.
        </p>
      </template>
    </div>
  </AppShell>
</template>

<style scoped>
.scan-mode-tabs {
  margin-bottom: 14px;
}

.theta-result-icon.is-invalid {
  background: #fde8e6;
  color: #b3261e;
}
</style>
