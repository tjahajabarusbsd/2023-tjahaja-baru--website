<script setup>
import { computed, nextTick, ref } from 'vue'
import { Check, ScanLine, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import QrScannerPanel from '../components/QrScannerPanel.vue'
import { api } from '../lib/api'

const scanner = ref(null)
const loading = ref(false)
const error = ref('')
const result = ref(null)

const isVoucher = computed(() => result.value?.type === 'voucher')
const isReceipt = computed(() => result.value?.type === 'receipt')
const voucherValid = computed(() => isVoucher.value && result.value?.is_valid === true)

function formatRupiah(value) {
  return `Rp ${Number(value || 0).toLocaleString('id-ID')}`
}

const resultTitle = computed(() => {
  if (!result.value) return ''
  if (result.value.type === 'event_checkin') return 'Check-in event berhasil'
  if (result.value.type === 'club_checkin') return 'Check-in acara klub berhasil'
  if (result.value.type === 'link') return 'QR berisi tautan'
  if (result.value.type === 'receipt') return result.value.title || 'Struk tercatat'
  if (result.value.type === 'voucher') {
    return voucherValid.value ? 'Voucher berhasil ditukar' : 'Voucher tidak valid'
  }
  return 'Scan berhasil'
})

const resultDescription = computed(() => {
  if (!result.value) return ''
  if (result.value.type === 'club_checkin') {
    return result.value.message || 'Kehadiranmu di acara klub sudah tercatat.'
  }
  if (result.value.type === 'event_checkin') {
    return result.value.points_capped
      ? 'Kehadiran tercatat, tetapi batas Point aktivitas harian sudah tercapai.'
      : 'Kehadiran kamu sudah tercatat.'
  }
  if (result.value.type === 'link') return 'Buka tautan di bawah untuk melanjutkan.'
  if (result.value.type === 'receipt') {
    return result.value.message || 'Point menunggu konfirmasi kasir.'
  }
  if (result.value.type === 'voucher') {
    return result.value.message
      || (voucherValid.value ? 'Voucher sudah ditandai terpakai.' : 'Periksa kembali voucher konsumen.')
  }
  return `QR ${result.value.nama_qrcode || 'merchant'} berhasil diproses.`
})

async function submitCode(code) {
  const trimmed = String(code || '').trim()
  if (!trimmed) return

  const response = await api('/qr/consumer-scan', {
    method: 'POST',
    body: { code: trimmed },
  })
  result.value = response.data
}

async function handleScan(code) {
  if (loading.value) return
  loading.value = true
  error.value = ''
  result.value = null

  try {
    await submitCode(code)
  } catch (err) {
    error.value = err?.message || 'QR atau kode tidak bisa diproses.'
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
    subtitle="Satu scan untuk QR promo, check-in event/klub, dan voucher THETA."
    hide-nav
  >
    <p v-if="loading" class="alert alert-warning">Memproses kode...</p>
    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="result && !isVoucher" class="result-card scan-result">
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
        <li v-if="result.activity_title"><span>Acara klub</span><strong>{{ result.activity_title }}</strong></li>
        <li v-if="result.club_name"><span>Klub</span><strong>{{ result.club_name }}</strong></li>
        <li v-if="result.location"><span>Lokasi</span><strong>{{ result.location }}</strong></li>
        <li v-if="result.checked_in_at"><span>Waktu check-in</span><strong>{{ result.checked_in_at }}</strong></li>
        <li v-if="result.type === 'club_checkin' && result.total_checkins !== undefined">
          <span>Peserta hadir</span><strong>{{ result.total_checkins }} / {{ result.participants_count || '-' }}</strong>
        </li>
        <li v-if="result.kode_transaksi"><span>Kode transaksi</span><strong class="is-code">{{ result.kode_transaksi }}</strong></li>
        <li v-if="result.kode_struk"><span>No. struk</span><strong>{{ result.kode_struk }}</strong></li>
        <li v-if="result.total_belanja"><span>Total belanja</span><strong>{{ formatRupiah(result.total_belanja) }}</strong></li>
        <li v-if="result.points_pending"><span>Point tertunda</span><strong>+{{ result.points_pending }}</strong></li>
        <li v-if="result.voucher_applied && result.voucher">
          <span>Voucher terpakai</span><strong>{{ result.voucher.title }}</strong>
        </li>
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

      <p v-if="isReceipt" class="scan-note">
        Point baru bisa dipakai setelah kasir menekan Transaksi selesai.
      </p>
    </div>

    <div v-else-if="result" class="result-card scan-result">
      <div class="scan-result-head">
        <div class="scan-result-icon" :class="{ 'is-invalid': !voucherValid }">
          <Check v-if="voucherValid" :size="20" :stroke-width="2.5" />
          <X v-else :size="20" :stroke-width="2.5" />
        </div>
        <div>
          <h3>{{ resultTitle }}</h3>
          <p>{{ resultDescription }}</p>
        </div>
      </div>

      <ul class="scan-result-list">
        <li><span>Voucher</span><strong>{{ result.voucher_name || '-' }}</strong></li>
        <li><span>Merchant</span><strong>{{ result.merchant_name || '-' }}</strong></li>
        <li><span>Konsumen</span><strong>{{ result.user_name || '-' }}</strong></li>
        <li><span>Kedaluwarsa</span><strong>{{ result.expired_at || '-' }}</strong></li>
        <li><span>Kode</span><strong class="is-code">{{ result.voucher_code || '-' }}</strong></li>
      </ul>

      <div class="scan-result-actions">
        <button class="scan-again" type="button" @click="scanAgain">
          <ScanLine :size="16" /> Scan Lagi
        </button>
      </div>
    </div>

    <template v-else>
      <QrScannerPanel ref="scanner" @scan="handleScan" />
    </template>
  </AppShell>
</template>
