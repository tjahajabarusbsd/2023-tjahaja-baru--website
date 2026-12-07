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
const resultMessage = ref('')

const isValid = computed(() => result.value?.is_valid === true)

async function handleScan(code) {
  if (loading.value) return
  loading.value = true
  error.value = ''
  result.value = null
  resultMessage.value = ''

  try {
    const response = await api('/voucher-scans', {
      method: 'POST',
      body: { kode_voucher: code.trim() },
    })
    result.value = response.data
    resultMessage.value = response.message || ''
  } catch (err) {
    error.value = err?.message || 'Voucher tidak bisa diproses.'
  } finally {
    loading.value = false
  }
}

async function scanAgain() {
  result.value = null
  resultMessage.value = ''
  error.value = ''
  await nextTick()
  scanner.value?.start()
}
</script>

<template>
  <AppShell
    role="cashier"
    title="Scan Voucher"
    subtitle="Pindai QR voucher konsumen atau masukkan kode manual."
  >
    <p v-if="loading" class="alert alert-warning">Memeriksa voucher...</p>
    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="result" class="result-card">
      <div class="result-head">
        <div class="result-icon" :class="{ invalid: !isValid }">
          <Check v-if="isValid" :size="20" :stroke-width="2.5" />
          <X v-else :size="20" :stroke-width="2.5" />
        </div>
        <div>
          <h3>{{ isValid ? 'Voucher valid' : 'Voucher tidak valid' }}</h3>
          <p>{{ resultMessage || (isValid ? 'Voucher berhasil digunakan.' : 'Periksa kembali voucher konsumen.') }}</p>
        </div>
      </div>

      <ul class="result-list">
        <li><span>Voucher</span><strong>{{ result.voucher_name || '-' }}</strong></li>
        <li><span>Konsumen</span><strong>{{ result.user_name || '-' }}</strong></li>
        <li><span>Merchant</span><strong>{{ result.merchant_name || '-' }}</strong></li>
        <li><span>Kedaluwarsa</span><strong>{{ result.expired_at || '-' }}</strong></li>
        <li><span>Kode</span><strong>{{ result.voucher_code || '-' }}</strong></li>
      </ul>

      <div class="spacer"></div>
      <button class="button button-ghost button-block" type="button" @click="scanAgain">
        <ScanLine :size="16" /> Scan Lagi
      </button>
    </div>

    <template v-else>
      <QrScannerPanel ref="scanner" @scan="handleScan" />
      <div class="spacer"></div>
      <p class="small muted">
        Voucher hanya sah untuk merchant yang sedang login. Kamera berhenti otomatis setelah QR terbaca.
      </p>
    </template>
  </AppShell>
</template>
