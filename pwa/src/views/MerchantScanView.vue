<script setup>
import { computed, nextTick, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Check, LogOut, ScanLine, UserRound, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import QrScannerPanel from '../components/QrScannerPanel.vue'
import { api } from '../lib/api'
import { logout } from '../lib/auth'
import { session } from '../lib/session'

const router = useRouter()
const scanner = ref(null)
const loading = ref(false)
const error = ref('')
const result = ref(null)
const resultMessage = ref('')

const merchantName = computed(() => session.user?.merchant?.name || 'Merchant THETA')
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

async function handleLogout() {
  await logout()
  router.replace('/merchant/login')
}
</script>

<template>
  <AppShell
    role="cashier"
    title="QR Scan"
    :subtitle="`Pindai QR voucher konsumen di ${merchantName}.`"
    :show-back="false"
  >
    <template #headerTrailing>
      <RouterLink class="mrs-logout" to="/merchant/profil" aria-label="Profil">
        <UserRound :size="18" />
      </RouterLink>
      <button class="mrs-logout" type="button" aria-label="Keluar" @click="handleLogout">
        <LogOut :size="18" />
      </button>
    </template>

    <p v-if="loading" class="alert alert-warning">Memeriksa voucher...</p>
    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="result" class="result-card scan-result">
      <div class="scan-result-head">
        <div class="scan-result-icon" :class="{ 'is-invalid': !isValid }">
          <Check v-if="isValid" :size="20" :stroke-width="2.5" />
          <X v-else :size="20" :stroke-width="2.5" />
        </div>
        <div>
          <h3>{{ isValid ? 'Voucher valid' : 'Voucher tidak valid' }}</h3>
          <p>{{ resultMessage || (isValid ? 'Voucher berhasil digunakan.' : 'Periksa kembali voucher konsumen.') }}</p>
        </div>
      </div>

      <ul class="scan-result-list">
        <li><span>Voucher</span><strong>{{ result.voucher_name || '-' }}</strong></li>
        <li><span>Konsumen</span><strong>{{ result.user_name || '-' }}</strong></li>
        <li><span>Merchant</span><strong>{{ result.merchant_name || '-' }}</strong></li>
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
      <p class="scan-note">
        Voucher hanya sah untuk merchant yang sedang login. Kamu juga bisa memasukkan kode voucher secara manual di atas.
      </p>
    </template>
  </AppShell>
</template>

<style scoped>
.mrs-logout {
  display: grid;
  width: 36px;
  height: 36px;
  place-items: center;
  border: 0;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.16);
  color: #ffffff;
  text-decoration: none;
}
</style>
