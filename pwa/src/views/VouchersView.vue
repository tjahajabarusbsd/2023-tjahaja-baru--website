<script setup>
import { computed, onMounted, ref } from 'vue'
import QrcodeVue from 'qrcode.vue'
import { RouterLink } from 'vue-router'
import { ChevronRight, Ticket, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { isVoucherSelfRedeemEnabled } from '../lib/appConfig'

const claims = ref([])
const loading = ref(true)
const error = ref('')
const selected = ref(null)
const filter = ref('aktif')
const selfRedeemEnabled = ref(false)

const filters = [
  { key: 'aktif', label: 'Aktif' },
  { key: 'terpakai', label: 'Terpakai' },
  { key: 'kadaluarsa', label: 'Kedaluwarsa' },
]

const activeCount = computed(() => claims.value.filter((claim) => normalize(claim.status) === 'aktif').length)
const filteredClaims = computed(() => claims.value.filter((claim) => normalize(claim.status) === filter.value))

function normalize(status) {
  return String(status || '').toLowerCase()
}

function formatDate(value) {
  if (!value) return ''
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(date)
}

function expiryLabel(claim) {
  const date = formatDate(claim.expiredAt)
  if (normalize(claim.status) === 'terpakai') return date ? `Dipakai · ${date}` : 'Sudah dipakai'
  if (normalize(claim.status) === 'kadaluarsa') return date ? `Berakhir ${date}` : 'Kedaluwarsa'
  return date ? `Berlaku s/d ${date}` : 'Berlaku 12 bulan'
}

function statusLabel(status) {
  const value = normalize(status)
  if (value === 'aktif') return 'Aktif'
  if (value === 'terpakai') return 'Terpakai'
  return 'Kedaluwarsa'
}

function statusClass(status) {
  const value = normalize(status)
  if (value === 'aktif') return 'is-active'
  if (value === 'terpakai') return 'is-used'
  return 'is-expired'
}

function initials(value) {
  const words = String(value || 'THETA').trim().split(/\s+/).filter(Boolean)
  if (!words.length) return 'θ'
  if (words.length === 1) return words[0].slice(0, 1).toUpperCase()
  return `${words[0][0]}${words[1][0]}`.toUpperCase()
}

function colorFor(value) {
  const palette = ['#002E8A', '#3E8E6A', '#C25E0A', '#6A3FB5', '#B3261E', '#2C7A7B']
  const name = String(value || '')
  if (!name) return palette[0]
  const hash = [...name].reduce((sum, char) => sum + char.charCodeAt(0), 0)
  return palette[hash % palette.length]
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

onMounted(() => {
  load()
  isVoucherSelfRedeemEnabled().then((enabled) => {
    selfRedeemEnabled.value = enabled
  })
})
</script>

<template>
  <AppShell
    role="consumer"
    title="Voucher Saya"
    :subtitle="activeCount > 0
      ? `${activeCount} voucher aktif · tunjukkan QR ke kasir untuk ditukarkan`
      : 'Tukar Point menjadi voucher lalu tunjukkan QR-nya ke kasir'"
    hide-nav
  >
    <p v-if="error" class="alert">{{ error }}</p>

    <p v-if="selfRedeemEnabled" class="voucher-self-note">
      Belum ada akun kasir? Buka <RouterLink :to="{ path: '/consumer/scan', query: { mode: 'voucher' } }">Scan → Tukar Voucher</RouterLink>
      untuk menukarkan voucher milikmu sendiri.
    </p>

    <div class="theta-segmented theta-voucher-tabs" role="tablist" aria-label="Status voucher">
      <button
        v-for="item in filters"
        :key="item.key"
        :class="{ active: filter === item.key }"
        type="button"
        role="tab"
        :aria-selected="filter === item.key"
        @click="filter = item.key"
      >
        {{ item.label }}
      </button>
    </div>

    <div v-if="loading" class="theta-loading">Memuat voucher...</div>

    <div v-else-if="filteredClaims.length === 0" class="theta-empty-card">
      <Ticket :size="32" />
      <strong>{{ filter === 'aktif' ? 'Belum ada voucher aktif' : 'Tidak ada voucher' }}</strong>
      <span>
        {{ filter === 'aktif'
          ? 'Tukar Point di halaman Point & Level untuk mendapatkan voucher.'
          : 'Voucher yang sudah dipakai atau kedaluwarsa akan tampil di sini.' }}
      </span>
    </div>

    <div v-else class="theta-voucher-list">
      <button
        v-for="claim in filteredClaims"
        :key="claim.id"
        class="theta-voucher-card"
        :class="{ 'is-muted': normalize(claim.status) !== 'aktif' }"
        type="button"
        @click="normalize(claim.status) === 'aktif' ? (selected = claim) : null"
      >
        <span class="theta-voucher-ribbon" :style="{ background: colorFor(claim.merchantName) }">
          {{ initials(claim.merchantName) }}
        </span>
        <span class="theta-voucher-body">
          <strong>{{ claim.promo || 'Voucher' }}</strong>
          <small>{{ claim.merchantName || 'Unit Theta' }}</small>
          <span class="theta-voucher-meta">
            <em class="theta-status-chip" :class="statusClass(claim.status)">{{ statusLabel(claim.status) }}</em>
            <span>{{ expiryLabel(claim) }}</span>
          </span>
        </span>
        <ChevronRight v-if="normalize(claim.status) === 'aktif'" :size="18" class="theta-voucher-chevron" />
      </button>
    </div>

    <div v-if="selected" class="theta-modal-backdrop" @click.self="selected = null">
      <div class="theta-sheet">
        <span class="theta-sheet-handle"></span>
        <button class="theta-modal-close" type="button" aria-label="Tutup" @click="selected = null">
          <X :size="18" />
        </button>
        <small class="theta-label">{{ selected.merchantName || 'Unit Theta' }}</small>
        <h3>{{ selected.promo || 'Voucher' }}</h3>
        <p>{{ expiryLabel(selected) }}</p>

        <div class="theta-qr-box">
          <QrcodeVue
            v-if="selected.kodeVoucher"
            :value="selected.kodeVoucher"
            :size="150"
            level="M"
          />
          <span v-else>Kode voucher belum tersedia. Tunjukkan halaman ini ke kasir.</span>
        </div>

        <strong v-if="selected.kodeVoucher" class="theta-voucher-code">{{ selected.kodeVoucher }}</strong>
        <p class="theta-sheet-note">
          Tunjukkan QR ini ke kasir untuk ditukarkan. Setelah ditukar, status voucher berubah
          menjadi Terpakai.
        </p>
        <RouterLink
          v-if="selfRedeemEnabled"
          class="theta-outline-button voucher-self-link"
          :to="{ path: '/consumer/scan', query: { mode: 'voucher' } }"
          @click="selected = null"
        >
          Tukar lewat Scan QR
        </RouterLink>
        <button class="theta-primary-button" type="button" @click="selected = null">Tutup</button>
      </div>
    </div>
  </AppShell>
</template>

<style scoped>
.voucher-self-note {
  margin: 0 0 12px;
  padding: 10px 12px;
  border-radius: 12px;
  background: #eef2fb;
  color: #1d3557;
  font-size: 11.5px;
  line-height: 1.5;
}

.voucher-self-note a {
  color: #002e8a;
  font-weight: 600;
  text-decoration: underline;
}

.voucher-self-link {
  display: block;
  margin-bottom: 8px;
  text-align: center;
}
</style>
