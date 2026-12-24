<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { Check, ScanLine, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import QrScannerPanel from '../components/QrScannerPanel.vue'
import { api } from '../lib/api'
import { isVoucherSelfRedeemEnabled } from '../lib/appConfig'

const route = useRoute()
const scanner = ref(null)
const loading = ref(false)
const error = ref('')
const result = ref(null)
const voucherResult = ref(null)
const voucherMessage = ref('')
const mode = ref('promo')
const selfRedeemEnabled = ref(false)

const subtitle = computed(() => (
  mode.value === 'voucher'
    ? 'Tukar voucher THETA dengan QR voucher atau 10 karakter kode.'
    : 'Pindai QR promo atau check-in event THETA.'
))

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

onMounted(async () => {
  selfRedeemEnabled.value = await isVoucherSelfRedeemEnabled()
  if (selfRedeemEnabled.value && String(route.query.mode || '') === 'voucher') {
    mode.value = 'voucher'
  }
})
</script>

<template>
  <AppShell role="consumer" title="Scan QR" :subtitle="subtitle" hide-nav>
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

    <p v-if="loading" class="alert alert-warning">
      {{ mode === 'voucher' ? 'Memeriksa voucher...' : 'Memproses QR...' }}
    </p>
    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="result" class="result-card scan-result">
      <div class="scan-result-head">
        <div class="scan-result-icon">
          <Check :size="20" :stroke-width="2.5" />
        </div>
        <div>
          <h3>{{ resultTitle }}</h3>
          <p>{{ resultDescription }}</p>
        </div>
      </div>

      <ul class="scan-result-list">
        <li v-if="result.merchant_name"><span>Merchant</span><strong>{{ result.merchant_name }}</strong></li>
        <li v-if="result.event_name"><span>Event</span><strong>{{ result.event_name }}</strong></li>
        <li v-if="result.location"><span>Lokasi</span><strong>{{ result.location }}</strong></li>
        <li v-if="result.scan_id"><span>ID Scan</span><strong class="is-code">{{ result.scan_id }}</strong></li>
        <li v-if="result.usage_count">
          <span>Pemakaian</span><strong>{{ result.usage_count }} / {{ result.max_usage || '-' }}</strong>
        </li>
        <li v-if="result.points_awarded"><span>Point didapat</span><strong>+{{ result.points_awarded }}</strong></li>
        <li v-if="result.points_balance !== undefined && result.points_balance !== null">
          <span>Saldo Point</span><strong>{{ Number(result.points_balance).toLocaleString('id-ID') }}</strong>
        </li>
      </ul>

      <div class="scan-result-actions">
        <a
          v-if="result.type === 'link' && result.redirect_url"
          class="scan-link"
          :href="result.redirect_url"
          target="_blank"
          rel="noopener noreferrer"
        >
          Buka Tautan
        </a>
        <button class="scan-again" type="button" @click="scanAgain">
          <ScanLine :size="16" /> Scan Lagi
        </button>
      </div>
    </div>

    <div v-else-if="voucherResult" class="result-card scan-result">
      <div class="scan-result-head">
        <div class="scan-result-icon" :class="{ 'is-invalid': !voucherValid }">
          <Check v-if="voucherValid" :size="20" :stroke-width="2.5" />
          <X v-else :size="20" :stroke-width="2.5" />
        </div>
        <div>
          <h3>{{ voucherValid ? 'Voucher berhasil ditukar' : 'Voucher tidak valid' }}</h3>
          <p>{{ voucherMessage || (voucherValid ? 'Voucher sudah ditandai terpakai.' : 'Periksa kembali voucher konsumen.') }}</p>
        </div>
      </div>

      <ul class="scan-result-list">
        <li><span>Voucher</span><strong>{{ voucherResult.voucher_name || '-' }}</strong></li>
        <li><span>Merchant</span><strong>{{ voucherResult.merchant_name || '-' }}</strong></li>
        <li><span>Konsumen</span><strong>{{ voucherResult.user_name || '-' }}</strong></li>
        <li><span>Kedaluwarsa</span><strong>{{ voucherResult.expired_at || '-' }}</strong></li>
        <li><span>Kode</span><strong class="is-code">{{ voucherResult.voucher_code || '-' }}</strong></li>
      </ul>

      <div class="scan-result-actions">
        <button class="scan-again" type="button" @click="scanAgain">
          <ScanLine :size="16" /> Scan Lagi
        </button>
      </div>
    </div>

    <template v-else>
      <QrScannerPanel ref="scanner" @scan="handleScan" />
      <p v-if="mode === 'voucher'" class="scan-note">
        Pindai QR voucher milikmu atau masukkan 10 karakter kode voucher dari halaman Voucher Saya.
        Selama belum ada akun kasir, voucher ditandai terpakai tanpa verifikasi kasir.
      </p>
      <p v-else class="scan-note">
        Kamera akan berhenti otomatis setelah QR terbaca. Pastikan halaman dibuka lewat HTTPS atau localhost.
      </p>
    </template>
  </AppShell>
</template>
