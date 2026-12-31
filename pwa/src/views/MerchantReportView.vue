<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import {
  BarChart3,
  CheckCircle2,
  Download,
  LogOut,
  RefreshCw,
  ReceiptText,
  X,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { logout } from '../lib/auth'
import { session } from '../lib/session'

const router = useRouter()
const merchantName = computed(() => session.user?.merchant?.name || 'Merchant THETA')
const today = new Date().toLocaleDateString('en-CA')

const selectedDate = ref(today)
const report = ref(null)
const loading = ref(true)
const error = ref('')
const exporting = ref(false)

const showCloseModal = ref(false)
const closeNote = ref('')
const closeError = ref('')
const closing = ref(false)

const summary = computed(() => report.value?.summary || {})
const closure = computed(() => report.value?.closure || { closed: false })
const transactions = computed(() => Array.isArray(report.value?.transactions) ? report.value.transactions : [])
const vouchers = computed(() => Array.isArray(report.value?.vouchers) ? report.value.vouchers : [])

function formatRupiah(value) {
  return `Rp ${Number(value || 0).toLocaleString('id-ID')}`
}

function formatNumber(value) {
  return Number(value || 0).toLocaleString('id-ID')
}

function formatTime(value) {
  if (!value) return '-'
  return new Date(value).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })
}

function formatDateTime(value) {
  if (!value) return '-'
  return new Date(value).toLocaleString('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

function statusTone(status) {
  if (status === 'confirmed') return 'is-success'
  if (status === 'scanned') return 'is-info'
  if (status === 'waiting') return 'is-warning'
  return 'is-danger'
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api(`/merchant/reports/daily?date=${encodeURIComponent(selectedDate.value)}`, { cache: false })
    report.value = response.data || null
  } catch (err) {
    error.value = err?.message || 'Laporan belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

async function exportCsv() {
  if (exporting.value) return
  exporting.value = true
  error.value = ''
  try {
    const base = import.meta.env.VITE_API_BASE || '/api/v1'
    const response = await fetch(
      `${base}/merchant/reports/daily/export?date=${encodeURIComponent(selectedDate.value)}`,
      { headers: { Authorization: `Bearer ${session.token}`, Accept: 'text/csv' } },
    )
    if (!response.ok) {
      let message = 'Laporan gagal diekspor.'
      try {
        const json = await response.json()
        if (json?.message) message = json.message
      } catch (_) {}
      throw new Error(message)
    }
    const blob = await response.blob()
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = `laporan-kasir-${selectedDate.value}.csv`
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(url), 1000)
  } catch (err) {
    error.value = err?.message || 'Laporan gagal diekspor.'
  } finally {
    exporting.value = false
  }
}

function openCloseModal() {
  closeNote.value = ''
  closeError.value = ''
  showCloseModal.value = true
}

async function confirmClose() {
  if (closing.value) return
  closing.value = true
  closeError.value = ''
  try {
    await api('/merchant/reports/daily/close', {
      method: 'POST',
      body: { date: selectedDate.value, note: closeNote.value.trim() || undefined },
    })
    showCloseModal.value = false
    await load()
  } catch (err) {
    closeError.value = err?.message || 'Laporan gagal ditandai sudah dicek.'
  } finally {
    closing.value = false
  }
}

async function handleLogout() {
  await logout()
  router.replace('/merchant/login')
}

onMounted(load)
</script>

<template>
  <AppShell
    role="cashier"
    title="Laporan Harian"
    :subtitle="`Rekap transaksi & voucher ${merchantName}`"
    :show-back="false"
  >
    <template #headerTrailing>
      <button class="rpt-header-btn" type="button" aria-label="Keluar" @click="handleLogout">
        <LogOut :size="18" />
      </button>
    </template>

    <section class="rpt-card rpt-filter-card">
      <label class="rpt-field">
        <span>Tanggal laporan</span>
        <input v-model="selectedDate" type="date" :max="today" @change="load" />
      </label>
      <div class="rpt-filter-actions">
        <button class="rpt-btn is-ghost" type="button" :disabled="loading" @click="load">
          <RefreshCw :size="15" :class="{ spin: loading }" /> Muat ulang
        </button>
        <button class="rpt-btn" type="button" :disabled="exporting || loading" @click="exportCsv">
          <Download :size="15" /> {{ exporting ? 'Menyiapkan...' : 'Ekspor CSV' }}
        </button>
      </div>
    </section>

    <p v-if="error" class="alert">{{ error }}</p>
    <div v-if="loading && !report" class="theta-loading">Memuat laporan...</div>

    <template v-else-if="report">
      <section v-if="closure.closed" class="rpt-closure is-closed">
        <CheckCircle2 :size="18" />
        <div>
          <strong>Laporan sudah dicek</strong>
          <span>{{ closure.closed_by_name || 'Merchant' }} · {{ formatDateTime(closure.closed_at) }}</span>
          <span v-if="closure.note">Catatan: {{ closure.note }}</span>
        </div>
      </section>
      <section v-else class="rpt-closure is-open">
        <BarChart3 :size="18" />
        <div>
          <strong>Laporan belum ditandai sudah dicek</strong>
          <span>Cocokkan angka di bawah dengan laporan kasir/POS, lalu tandai selesai.</span>
        </div>
        <button class="rpt-btn is-success" type="button" @click="openCloseModal">
          Tandai sudah dicek
        </button>
      </section>

      <section class="rpt-summary-grid">
        <article class="rpt-summary-card">
          <small>Transaksi selesai</small>
          <strong>{{ summary.confirmed_count || 0 }} / {{ summary.total_transactions || 0 }}</strong>
          <span>Omzet: {{ formatRupiah(summary.confirmed_total) }}</span>
        </article>
        <article class="rpt-summary-card">
          <small>Point aktif diberikan</small>
          <strong>{{ formatNumber(summary.points_active) }}</strong>
          <span>Biaya Point: {{ formatRupiah(summary.point_cost_active) }}</span>
        </article>
        <article class="rpt-summary-card">
          <small>Menunggu selesai</small>
          <strong>{{ summary.scanned_count || 0 }} scan · {{ summary.waiting_count || 0 }} QR</strong>
          <span>Batal: {{ summary.cancelled_count || 0 }} · Kedaluwarsa: {{ summary.expired_count || 0 }}</span>
        </article>
        <article class="rpt-summary-card">
          <small>Voucher terpakai</small>
          <strong>{{ summary.voucher_used_count || 0 }}</strong>
          <span>Otomatis: {{ summary.voucher_auto_count || 0 }} · Manual: {{ summary.voucher_manual_count || 0 }}</span>
        </article>
      </section>

      <section v-if="vouchers.length" class="rpt-section">
        <h2>Voucher Terpakai</h2>
        <div class="rpt-list">
          <article v-for="(voucher, index) in vouchers" :key="`${voucher.voucher_code}-${index}`" class="rpt-voucher-row">
            <div>
              <strong>{{ voucher.voucher_name || 'Voucher' }}</strong>
              <span>
                {{ voucher.consumer_name || 'Konsumen' }}
                <template v-if="voucher.receipt_code"> · {{ voucher.receipt_code }}</template>
                · {{ formatTime(voucher.used_at) }}
              </span>
            </div>
            <span class="rpt-chip" :class="voucher.type === 'auto' ? 'is-auto' : 'is-manual'">
              {{ voucher.type === 'auto' ? 'Otomatis' : 'Manual' }}
            </span>
          </article>
        </div>
      </section>

      <section class="rpt-section">
        <div class="rpt-section-head">
          <h2>Transaksi Hari Ini</h2>
          <span>{{ transactions.length }} struk</span>
        </div>

        <div v-if="!transactions.length" class="rpt-empty">
          <ReceiptText :size="24" />
          <strong>Belum ada transaksi</strong>
          <span>Transaksi QR Code Struk pada tanggal ini akan tampil di sini.</span>
        </div>

        <div v-else class="rpt-list">
          <article v-for="item in transactions" :key="item.id" class="rpt-row">
            <div class="rpt-row-top">
              <div>
                <span class="rpt-code">{{ item.kode_transaksi }}</span>
                <span class="rpt-meta">
                  {{ formatTime(item.created_at) }}
                  <template v-if="item.kode_struk"> · No. struk {{ item.kode_struk }}</template>
                  <template v-if="item.consumer_name"> · {{ item.consumer_name }}</template>
                </span>
              </div>
              <span class="rpt-chip" :class="statusTone(item.status)">{{ item.status_label }}</span>
            </div>
            <div class="rpt-row-bottom">
              <span class="rpt-amount">
                {{ formatRupiah(item.total_belanja) }}
                <small>+{{ item.poin }} Point</small>
              </span>
              <span v-if="item.voucher_name" class="rpt-voucher-tag">Voucher: {{ item.voucher_name }}</span>
            </div>
          </article>
        </div>
      </section>

      <div class="rpt-footer-links">
        <RouterLink to="/merchant/logs" class="rpt-link">Lihat log scan voucher</RouterLink>
        <RouterLink to="/merchant/struk" class="rpt-link">Kembali ke QR Code Struk</RouterLink>
      </div>
    </template>

    <div v-if="showCloseModal" class="theta-confirm-backdrop" @click.self="showCloseModal = false">
      <div class="theta-confirm-card" role="dialog" aria-modal="true" aria-label="Tandai laporan sudah dicek">
        <button class="theta-confirm-close" type="button" aria-label="Tutup" :disabled="closing" @click="showCloseModal = false">
          <X :size="18" />
        </button>
        <h3>Tandai laporan sudah dicek?</h3>
        <p>
          Laporan tanggal {{ selectedDate }} akan ditandai sudah dicocokkan oleh {{ merchantName }}.
          Pastikan transaksi yang masih menunggu sudah ditindaklanjuti.
        </p>
        <label class="rpt-field">
          <span>Catatan (opsional)</span>
          <textarea v-model="closeNote" rows="2" maxlength="500" placeholder="Contoh: cocok dengan laporan kasir pagi"></textarea>
        </label>
        <p v-if="closeError" class="alert">{{ closeError }}</p>
        <div class="theta-confirm-actions">
          <button class="theta-outline-button" type="button" :disabled="closing" @click="showCloseModal = false">Batal</button>
          <button class="theta-primary-button" type="button" :disabled="closing" @click="confirmClose">
            {{ closing ? 'Memproses...' : 'Tandai sudah dicek' }}
          </button>
        </div>
      </div>
    </div>
  </AppShell>
</template>

<style scoped>
.rpt-header-btn {
  display: grid;
  width: 36px;
  height: 36px;
  place-items: center;
  border: 0;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.16);
  color: #ffffff;
}
.rpt-card,
.rpt-section,
.rpt-summary-card,
.rpt-closure {
  border: 1px solid var(--line, #e2e8f0);
  border-radius: 16px;
  background: #ffffff;
}
.rpt-filter-card {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 12px;
  margin-bottom: 12px;
}
.rpt-field {
  display: flex;
  flex-direction: column;
  gap: 5px;
  font-size: 12px;
  font-weight: 600;
  color: #445266;
}
.rpt-field input,
.rpt-field textarea {
  width: 100%;
  padding: 9px 10px;
  border: 1px solid #cfd8e3;
  border-radius: 10px;
  font: inherit;
  font-size: 13px;
  color: #13202e;
  background: #ffffff;
}
.rpt-filter-actions {
  display: flex;
  gap: 8px;
}
.rpt-btn {
  display: inline-flex;
  flex: 1;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 40px;
  padding: 0 12px;
  border: 0;
  border-radius: 10px;
  background: var(--navy, #002e8a);
  color: #ffffff;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
}
.rpt-btn.is-ghost {
  background: #eef2f8;
  color: #21324a;
}
.rpt-btn.is-success {
  background: #1e7a4c;
  flex: 0 0 auto;
  min-height: 36px;
  padding: 0 12px;
}
.rpt-btn:disabled {
  opacity: 0.6;
}
.rpt-closure {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 11px 12px;
  margin-bottom: 12px;
  font-size: 12px;
}
.rpt-closure > div {
  display: flex;
  flex-direction: column;
  flex: 1;
  gap: 2px;
  min-width: 0;
}
.rpt-closure span {
  color: #5b6878;
  line-height: 1.4;
}
.rpt-closure.is-closed {
  border-color: #b9dec9;
  background: #eef8f2;
  color: #175e3b;
}
.rpt-closure.is-open {
  border-color: #f5d49a;
  background: #fff8ea;
  color: #7a4b00;
}
.rpt-summary-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
  margin-bottom: 12px;
}
.rpt-summary-card {
  display: flex;
  flex-direction: column;
  gap: 3px;
  padding: 10px;
  min-width: 0;
}
.rpt-summary-card small {
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.02em;
  text-transform: uppercase;
  color: #6b7a90;
}
.rpt-summary-card strong {
  font-size: 14px;
  color: #13202e;
}
.rpt-summary-card span {
  font-size: 10.5px;
  line-height: 1.4;
  color: #5b6878;
}
.rpt-section {
  padding: 12px;
  margin-bottom: 12px;
}
.rpt-section h2 {
  margin: 0 0 8px;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  color: #6b7a90;
}
.rpt-section-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 8px;
}
.rpt-section-head h2 {
  margin: 0;
}
.rpt-section-head span {
  font-size: 11px;
  color: #6b7a90;
}
.rpt-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.rpt-row,
.rpt-voucher-row {
  padding: 10px;
  border: 1px solid #e8edf4;
  border-radius: 12px;
  background: #fbfcfe;
}
.rpt-voucher-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.rpt-voucher-row > div {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}
.rpt-voucher-row strong {
  font-size: 12px;
  color: #13202e;
}
.rpt-voucher-row span {
  font-size: 10.5px;
  line-height: 1.4;
  color: #5b6878;
}
.rpt-row-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 8px;
}
.rpt-row-top > div {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}
.rpt-code {
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 12px;
  font-weight: 700;
  color: #13202e;
}
.rpt-meta {
  font-size: 10.5px;
  line-height: 1.4;
  color: #5b6878;
}
.rpt-chip {
  flex: 0 0 auto;
  padding: 3px 7px;
  border-radius: 999px;
  font-size: 9.5px;
  font-weight: 700;
  background: #eef2f8;
  color: #445266;
}
.rpt-chip.is-success { background: #e6f5ec; color: #1e7a4c; }
.rpt-chip.is-info { background: #e7efff; color: #1d4ed8; }
.rpt-chip.is-warning { background: #fff4df; color: #9a5b00; }
.rpt-chip.is-danger { background: #fdecec; color: #b91c1c; }
.rpt-chip.is-auto { background: #efe8ff; color: #5b21b6; }
.rpt-chip.is-manual { background: #e8f1fb; color: #1d4ed8; }
.rpt-row-bottom {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-top: 8px;
}
.rpt-amount {
  font-size: 12px;
  font-weight: 700;
  color: #13202e;
}
.rpt-amount small {
  margin-left: 4px;
  font-weight: 600;
  color: #1e7a4c;
}
.rpt-voucher-tag {
  font-size: 10.5px;
  color: #5b21b6;
  text-align: right;
}
.rpt-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: 20px 10px;
  text-align: center;
  color: #6b7a90;
  font-size: 11.5px;
}
.rpt-empty strong {
  color: #13202e;
  font-size: 12.5px;
}
.rpt-footer-links {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin-bottom: 18px;
  text-align: center;
}
.rpt-link {
  color: var(--navy, #002e8a);
  font-size: 12px;
  font-weight: 700;
  text-decoration: none;
}
.spin {
  animation: rpt-spin 1s linear infinite;
}
@keyframes rpt-spin {
  to { transform: rotate(360deg); }
}
</style>
