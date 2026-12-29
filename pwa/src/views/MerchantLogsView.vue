<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { History, LogOut, UserRound } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { logout } from '../lib/auth'
import { session } from '../lib/session'

const router = useRouter()
const logs = ref([])
const meta = ref(null)
const loading = ref(true)
const loadingMore = ref(false)
const error = ref('')

const statusFilter = ref('')
const month = ref('')
const year = ref('')

const merchantName = computed(() => session.user?.merchant?.name || 'Merchant THETA')

const currentYear = new Date().getFullYear()
const years = Array.from({ length: 4 }, (_, index) => currentYear - index)
const months = [
  { value: 1, label: 'Januari' },
  { value: 2, label: 'Februari' },
  { value: 3, label: 'Maret' },
  { value: 4, label: 'April' },
  { value: 5, label: 'Mei' },
  { value: 6, label: 'Juni' },
  { value: 7, label: 'Juli' },
  { value: 8, label: 'Agustus' },
  { value: 9, label: 'September' },
  { value: 10, label: 'Oktober' },
  { value: 11, label: 'November' },
  { value: 12, label: 'Desember' },
]

const statuses = [
  { value: '', label: 'Semua' },
  { value: 'valid', label: 'Valid' },
  { value: 'used', label: 'Sudah terpakai' },
  { value: 'not_found', label: 'Tidak ditemukan' },
  { value: 'expired', label: 'Kadaluarsa' },
  { value: 'inactive', label: 'Tidak aktif' },
]

function statusTone(status) {
  if (status === 'valid') return 'good'
  if (status === 'used' || status === 'expired') return 'warn'
  if (['not_found', 'invalid_merchant', 'inactive', 'not_owner'].includes(status)) return 'bad'
  return 'neutral'
}

async function fetchPage(page) {
  const params = new URLSearchParams({
    page: String(page),
    per_page: '10',
  })
  if (statusFilter.value) params.set('status', statusFilter.value)
  if (month.value) params.set('month', String(month.value))
  if (year.value) params.set('year', String(year.value))

  const response = await api(`/voucher-scans?${params.toString()}`)
  const payload = response.data || {}
  return {
    items: Array.isArray(payload.items) ? payload.items : [],
    meta: payload.meta || null,
  }
}

async function load(reset = true) {
  if (reset) {
    loading.value = true
    error.value = ''
  } else {
    loadingMore.value = true
  }

  try {
    const page = reset ? 1 : Number(meta.value?.current_page || 1) + 1
    const result = await fetchPage(page)
    logs.value = reset ? result.items : [...logs.value, ...result.items]
    meta.value = result.meta
  } catch (err) {
    error.value = err?.message || 'Log scan belum bisa dimuat.'
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

async function handleLogout() {
  await logout()
  router.replace('/merchant/login')
}

watch([statusFilter, month, year], () => load(true))
onMounted(() => load(true))
</script>

<template>
  <AppShell
    role="cashier"
    title="Log Scan"
    :subtitle="`Riwayat scan voucher di ${merchantName}.`"
    :show-back="false"
  >
    <template #headerTrailing>
      <RouterLink class="mrl-logout" to="/merchant/profil" aria-label="Profil">
        <UserRound :size="18" />
      </RouterLink>
      <button class="mrl-logout" type="button" aria-label="Keluar" @click="handleLogout">
        <LogOut :size="18" />
      </button>
    </template>

    <p v-if="error" class="alert">{{ error }}</p>

    <div class="mrl-status-row" role="tablist" aria-label="Filter status scan">
      <button
        v-for="item in statuses"
        :key="item.value || 'all'"
        type="button"
        class="mrl-chip"
        :class="{ active: statusFilter === item.value }"
        @click="statusFilter = item.value"
      >
        {{ item.label }}
      </button>
    </div>

    <div class="mrl-filter-row">
      <label class="mrl-select">
        <span>Bulan</span>
        <select v-model="month">
          <option value="">Semua bulan</option>
          <option v-for="item in months" :key="item.value" :value="item.value">{{ item.label }}</option>
        </select>
      </label>
      <label class="mrl-select">
        <span>Tahun</span>
        <select v-model="year">
          <option value="">Semua tahun</option>
          <option v-for="item in years" :key="item" :value="item">{{ item }}</option>
        </select>
      </label>
    </div>

    <div class="mrl-summary">
      <span>Total scan</span>
      <strong>{{ loading ? '—' : (meta?.total ?? logs.length) }}</strong>
    </div>

    <div v-if="loading && !logs.length" class="mrl-empty">
      <strong>Memuat log scan...</strong>
    </div>

    <div v-else-if="!logs.length" class="mrl-empty">
      <History :size="26" />
      <strong>Belum ada log scan</strong>
      <span>Setelah merchant memindai voucher konsumen, riwayatnya akan muncul di sini.</span>
    </div>

    <div v-else class="mrl-list">
      <article v-for="log in logs" :key="log.id" class="mrl-card">
        <div class="mrl-card-main">
          <strong>{{ log.title || 'Voucher' }}</strong>
          <span v-if="log.customer_name">{{ log.customer_name }}</span>
          <small>{{ log.date_time || '-' }}</small>
        </div>
        <span class="mrl-badge" :class="statusTone(log.result_status)">{{ log.status }}</span>
      </article>

      <button
        v-if="meta && meta.current_page < meta.last_page"
        type="button"
        class="mrl-more"
        :disabled="loadingMore"
        @click="load(false)"
      >
        {{ loadingMore ? 'Memuat...' : 'Muat lebih banyak' }}
      </button>
    </div>
  </AppShell>
</template>

<style scoped>
.mrl-logout {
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

.mrl-status-row {
  display: flex;
  gap: 8px;
  margin-bottom: 12px;
  overflow-x: auto;
  padding-bottom: 2px;
  scrollbar-width: none;
}

.mrl-status-row::-webkit-scrollbar {
  display: none;
}

.mrl-chip {
  flex: 0 0 auto;
  padding: 7px 12px;
  border: 1px solid var(--line, #e2e8f0);
  border-radius: 999px;
  background: #ffffff;
  color: var(--muted, #64748b);
  font-size: 12px;
  font-weight: 600;
}

.mrl-chip.active {
  border-color: var(--navy, #002E8A);
  background: var(--navy, #002E8A);
  color: #ffffff;
}

.mrl-filter-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
  margin-bottom: 12px;
}

.mrl-select span {
  display: block;
  margin-bottom: 4px;
  color: var(--muted, #64748b);
  font-size: 10px;
  font-weight: 600;
}

.mrl-select select {
  width: 100%;
  padding: 9px 10px;
  border: 1px solid var(--line, #e2e8f0);
  border-radius: 11px;
  background: #ffffff;
  color: #0f172a;
  font-family: inherit;
  font-size: 12px;
}

.mrl-summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 10px;
  padding: 10px 12px;
  border-radius: 12px;
  background: #eef2fb;
  color: var(--navy, #002E8A);
  font-size: 12px;
}

.mrl-summary strong {
  font-size: 14px;
}

.mrl-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 34px 18px;
  border: 1px dashed var(--line, #e2e8f0);
  border-radius: 18px;
  background: #ffffff;
  color: var(--muted, #64748b);
  text-align: center;
}

.mrl-empty strong {
  color: #0f172a;
  font-size: 14px;
}

.mrl-empty span {
  max-width: 270px;
  font-size: 12px;
  line-height: 1.5;
}

.mrl-list {
  display: flex;
  flex-direction: column;
  gap: 9px;
}

.mrl-card {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
  padding: 12px;
  border: 1px solid var(--line, #e2e8f0);
  border-radius: 16px;
  background: #ffffff;
}

.mrl-card-main {
  min-width: 0;
  flex: 1;
}

.mrl-card-main strong {
  display: block;
  overflow: hidden;
  font-size: 13px;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.mrl-card-main span {
  display: block;
  margin-top: 2px;
  color: #475569;
  font-size: 11px;
}

.mrl-card-main small {
  display: block;
  margin-top: 4px;
  color: var(--muted, #64748b);
  font-size: 10px;
}

.mrl-badge {
  flex: 0 0 auto;
  max-width: 46%;
  padding: 4px 8px;
  border-radius: 8px;
  font-size: 10px;
  font-weight: 700;
  text-align: center;
}

.mrl-badge.good {
  background: var(--success-soft, #e7f6ee);
  color: var(--success, #15803d);
}

.mrl-badge.warn {
  background: #fff4e8;
  color: #b45309;
}

.mrl-badge.bad {
  background: var(--danger-soft, #fdecec);
  color: var(--danger, #b91c1c);
}

.mrl-badge.neutral {
  background: #f1f5f9;
  color: #64748b;
}

.mrl-more {
  width: 100%;
  margin-top: 4px;
  padding: 11px;
  border: 1px solid var(--line, #e2e8f0);
  border-radius: 12px;
  background: #ffffff;
  color: var(--navy, #002E8A);
  font-size: 12px;
  font-weight: 700;
}

.mrl-more:disabled {
  opacity: 0.6;
}
</style>
