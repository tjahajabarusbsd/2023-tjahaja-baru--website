<script setup>
import { computed, nextTick, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Check, LogOut, ScanLine, X } from 'lucide-vue-next'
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
  router.replace({ path: '/login', query: { role: 'merchant' } })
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
      <button class="mrs-logout" type="button" aria-label="Keluar" @click="handleLogout">
        <LogOut :size="18" />
      </button>
    </template>

    <p v-if="loading" class="alert alert-warning">Memeriksa voucher...</p>
    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="result" class="result-card mrs-result">
      <div class="mrs-result-head">
        <div class="mrs-result-icon" :class="{ invalid: !isValid }">
          <Check v-if="isValid" :size="20" :stroke-width="2.5" />
          <X v-else :size="20" :stroke-width="2.5" />
        </div>
        <div>
          <h3>{{ isValid ? 'Voucher valid' : 'Voucher tidak valid' }}</h3>
          <p>{{ resultMessage || (isValid ? 'Voucher berhasil digunakan.' : 'Periksa kembali voucher konsumen.') }}</p>
        </div>
      </div>

      <ul class="mrs-result-list">
        <li><span>Voucher</span><strong>{{ result.voucher_name || '-' }}</strong></li>
        <li><span>Konsumen</span><strong>{{ result.user_name || '-' }}</strong></li>
        <li><span>Merchant</span><strong>{{ result.merchant_name || '-' }}</strong></li>
        <li><span>Kedaluwarsa</span><strong>{{ result.expired_at || '-' }}</strong></li>
        <li><span>Kode</span><strong class="mrs-code">{{ result.voucher_code || '-' }}</strong></li>
      </ul>

      <button class="mrs-scan-again" type="button" @click="scanAgain">
        <ScanLine :size="16" /> Scan Lagi
      </button>
    </div>

    <template v-else>
      <QrScannerPanel ref="scanner" @scan="handleScan" />
      <p class="mrs-note">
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
}

.mrs-result {
  padding: 16px;
  border-radius: 18px;
}

.mrs-result-head {
  display: flex;
  align-items: flex-start;
  gap: 12px;
}

.mrs-result-icon {
  display: grid;
  width: 42px;
  height: 42px;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 50%;
  background: var(--success-soft, #e7f6ee);
  color: var(--success, #15803d);
}

.mrs-result-icon.invalid {
  background: var(--danger-soft, #fdecec);
  color: var(--danger, #b91c1c);
}

.mrs-result-head h3 {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
}

.mrs-result-head p {
  margin: 3px 0 0;
  color: var(--muted, #64748b);
  font-size: 12px;
  line-height: 1.45;
}

.mrs-result-list {
  margin: 14px 0 0;
  padding: 0;
  list-style: none;
}

.mrs-result-list li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 9px 0;
  border-bottom: 1px solid var(--line, #e2e8f0);
  font-size: 12px;
}

.mrs-result-list li:last-child {
  border-bottom: 0;
}

.mrs-result-list span {
  color: var(--muted, #64748b);
}

.mrs-result-list strong {
  text-align: right;
  font-weight: 600;
}

.mrs-code {
  word-break: break-all;
}

.mrs-scan-again {
  display: inline-flex;
  width: 100%;
  align-items: center;
  justify-content: center;
  gap: 6px;
  margin-top: 14px;
  padding: 11px;
  border: 1px solid var(--line, #e2e8f0);
  border-radius: 12px;
  background: #ffffff;
  color: var(--navy, #002E8A);
  font-size: 13px;
  font-weight: 700;
}

.mrs-note {
  margin: 12px 0 0;
  color: var(--muted, #64748b);
  font-size: 11px;
  line-height: 1.5;
}
</style>
