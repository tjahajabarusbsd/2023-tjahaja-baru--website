<script setup>
import { computed, onMounted, ref } from 'vue'
import QrcodeVue from 'qrcode.vue'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const claims = ref([])
const loading = ref(true)
const error = ref('')
const selected = ref(null)
const filter = ref('aktif')

const filters = [
  { key: 'aktif', label: 'Aktif' },
  { key: 'semua', label: 'Semua' },
  { key: 'terpakai', label: 'Terpakai' },
  { key: 'kadaluarsa', label: 'Kedaluwarsa' },
]

const filteredClaims = computed(() => {
  if (filter.value === 'semua') return claims.value
  return claims.value.filter((claim) => claim.status === filter.value)
})

function formatDate(value) {
  if (!value) return '-'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '-'
  return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }).format(date)
}

function statusClass(status) {
  if (status === 'aktif') return 'badge-success'
  if (status === 'terpakai') return 'badge-muted'
  return 'badge-danger'
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api('/reward-claims')
    claims.value = Array.isArray(response.data) ? response.data : []
  } catch (err) {
    error.value = err?.message || 'Voucher belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <AppShell
    role="consumer"
    title="Voucher Saya"
    subtitle="Tunjukkan QR voucher ke kasir merchant."
  >
    <p v-if="error" class="alert">{{ error }}</p>

    <div class="role-tabs" style="margin-bottom: 14px">
      <button
        v-for="item in filters"
        :key="item.key"
        class="role-tab"
        :class="{ active: filter === item.key }"
        type="button"
        @click="filter = item.key"
      >
        {{ item.label }}
      </button>
    </div>

    <div v-if="loading" class="card muted small">Memuat voucher...</div>

    <div v-else-if="filteredClaims.length === 0" class="card empty">
      <div class="empty-icon">◈</div>
      <strong>Belum ada voucher</strong>
      <p>Voucher akan muncul di sini setelah kamu menukar Point.</p>
    </div>

    <div v-else class="card">
      <button
        v-for="claim in filteredClaims"
        :key="claim.id"
        class="voucher-mini"
        type="button"
        style="width: 100%; border: 0; background: transparent; text-align: left"
        @click="selected = claim"
      >
        <div class="voucher-logo">
          <img v-if="claim.logoUrl" :src="claim.logoUrl" alt="" />
          <span v-else>◈</span>
        </div>
        <div class="voucher-copy">
          <strong>{{ claim.promo }}</strong>
          <span>{{ claim.merchantName || 'Merchant THETA' }} · s.d. {{ formatDate(claim.expiredAt) }}</span>
        </div>
        <span class="badge" :class="statusClass(claim.status)">{{ claim.status }}</span>
      </button>
    </div>

    <div v-if="selected" class="modal-backdrop" @click.self="selected = null">
      <div class="modal-card">
        <h3>{{ selected.promo }}</h3>
        <p>{{ selected.merchantName || 'Merchant THETA' }}</p>

        <div class="qr-box">
          <QrcodeVue
            v-if="selected.kodeVoucher"
            :value="selected.kodeVoucher"
            :size="220"
            level="M"
          />
          <span v-else class="small muted">Kode voucher tidak tersedia.</span>
        </div>

        <div class="code-text">{{ selected.kodeVoucher || '-' }}</div>
        <p class="small muted" style="margin-top: 8px">
          Tunjukkan QR ini ke kasir. Voucher hanya bisa dipakai di merchant yang sesuai.
        </p>

        <div class="spacer"></div>
        <button class="button button-ghost button-block" type="button" @click="selected = null">Tutup</button>
      </div>
    </div>
  </AppShell>
</template>
