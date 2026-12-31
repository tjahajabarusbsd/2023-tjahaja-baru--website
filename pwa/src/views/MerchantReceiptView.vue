<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import QrcodeVue from 'qrcode.vue'
import {
  Check,
  Clock,
  LogOut,
  ReceiptText,
  RefreshCw,
  RotateCcw,
  X,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { logout } from '../lib/auth'
import { session } from '../lib/session'

const router = useRouter()
const merchantName = computed(
  () => session.user?.merchant?.name || 'Merchant THETA',
)

const items = ref([])
const limit = ref({
  daily_limit: 20,
  daily_used: 0,
  min_total: 50000,
  max_total: 5000000,
  qr_ttl_minutes: 10,
})
const loadingList = ref(true)
const error = ref('')

const totalDigits = ref('')
const kodeStruk = ref('')
const tanpaNomor = ref(false)
const submitting = ref(false)

const activeReceipt = ref(null)
const now = ref(Date.now())

const dialog = ref(null)
const dialogError = ref('')
const actionBusy = ref(false)

let pollTimer = null
let tickTimer = null

const totalNumber = computed(() => Number(totalDigits.value || 0))
const totalDisplay = computed(() =>
  totalDigits.value ? Number(totalDigits.value).toLocaleString('id-ID') : '',
)
const pointsPreview = computed(() => Math.floor(totalNumber.value / 1000))
const countdown = computed(() => {
  if (!activeReceipt.value?.qr_expires_at) return 0
  const diff = Math.floor(
    (new Date(activeReceipt.value.qr_expires_at).getTime() - now.value) / 1000,
  )
  return Math.max(0, diff)
})
const countdownText = computed(() => {
  const seconds = countdown.value
  const minutes = Math.floor(seconds / 60)
  return `${minutes}:${String(seconds % 60).padStart(2, '0')}`
})

function formatRupiah(value) {
  return `Rp ${Number(value || 0).toLocaleString('id-ID')}`
}

function formatTime(value) {
  if (!value) return ''
  return new Date(value).toLocaleTimeString('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
  })
}

function onTotalInput(event) {
  totalDigits.value = String(event.target.value || '')
    .replace(/\D/g, '')
    .slice(0, 7)
}

function onKodeInput(event) {
  kodeStruk.value = String(event.target.value || '').toUpperCase().slice(0, 40)
}

watch(tanpaNomor, (checked) => {
  if (checked) kodeStruk.value = ''
})

function stopPolling() {
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
}

function startPolling() {
  stopPolling()
  if (activeReceipt.value?.status !== 'waiting') return
  pollTimer = setInterval(pollActive, 3000)
}

async function pollActive() {
  const current = activeReceipt.value
  if (!current || current.status !== 'waiting') {
    stopPolling()
    return
  }

  try {
    const response = await api(`/merchant/receipts/${current.id}`, { cache: false })
    const fresh = response.data?.receipt
    if (!fresh) return

    if (activeReceipt.value?.id === fresh.id) {
      activeReceipt.value = { ...activeReceipt.value, ...fresh }
    }

    if (fresh.status !== 'waiting') {
      stopPolling()
      loadList()
    }
  } catch (_) {
    // diamkan: coba lagi pada tick berikutnya
  }
}

async function loadList() {
  loadingList.value = true
  try {
    const response = await api('/merchant/receipts', { cache: false })
    items.value = Array.isArray(response.data?.items) ? response.data.items : []
    if (response.data?.limit) {
      limit.value = { ...limit.value, ...response.data.limit }
    }
  } catch (err) {
    error.value = err?.message || 'Daftar struk belum bisa dimuat.'
  } finally {
    loadingList.value = false
  }
}

async function submit() {
  if (submitting.value) return
  error.value = ''

  if (!totalDigits.value) {
    error.value = 'Total belanja wajib diisi.'
    return
  }
  if (totalNumber.value < 50000) {
    error.value = 'Minimal belanja Rp50.000 untuk mendapatkan Point.'
    return
  }
  if (totalNumber.value > 5000000) {
    error.value = 'Maksimal total belanja Rp5.000.000 per struk.'
    return
  }
  if (!tanpaNomor.value && !kodeStruk.value.trim()) {
    error.value = 'Isi nomor struk.'
    return
  }

  submitting.value = true
  try {
    const response = await api('/merchant/receipts', {
      method: 'POST',
      body: {
        total_belanja: totalNumber.value,
        kode_struk: tanpaNomor.value ? null : kodeStruk.value.trim(),
        tanpa_nomor_struk: tanpaNomor.value,
      },
    })
    activeReceipt.value = response.data?.receipt || null
    totalDigits.value = ''
    kodeStruk.value = ''
    tanpaNomor.value = false
    startPolling()
    loadList()
  } catch (err) {
    error.value = err?.message || 'QR struk gagal dibuat.'
  } finally {
    submitting.value = false
  }
}

function openReceipt(item) {
  error.value = ''
  activeReceipt.value = { ...item }
  startPolling()
}

function newQr() {
  stopPolling()
  activeReceipt.value = null
  error.value = ''
  loadList()
}

function askAction(kind, receipt) {
  dialogError.value = ''
  dialog.value = { kind, receipt }
}

async function runDialogAction() {
  if (!dialog.value || actionBusy.value) return
  const { kind, receipt } = dialog.value
  actionBusy.value = true
  dialogError.value = ''

  try {
    const path =
      kind === 'confirm'
        ? `/merchant/receipts/${receipt.id}/confirm`
        : `/merchant/receipts/${receipt.id}/cancel`
    const response = await api(path, {
      method: 'POST',
      body: kind === 'confirm' ? undefined : {},
    })
    const fresh = response.data?.receipt
    if (fresh && activeReceipt.value?.id === fresh.id) {
      activeReceipt.value = { ...activeReceipt.value, ...fresh }
    }
    dialog.value = null
    stopPolling()
    loadList()
  } catch (err) {
    dialogError.value = err?.message || 'Aksi gagal diproses.'
  } finally {
    actionBusy.value = false
  }
}

async function handleLogout() {
  await logout()
  router.replace('/merchant/login')
}

onMounted(() => {
  loadList()
  tickTimer = setInterval(() => {
    now.value = Date.now()
    if (activeReceipt.value?.status === 'waiting' && countdown.value === 0) {
      pollActive()
    }
  }, 1000)
})

onBeforeUnmount(() => {
  stopPolling()
  if (tickTimer) clearInterval(tickTimer)
})
</script>

<template>
  <AppShell
    role="cashier"
    title="QR Code Struk"
    subtitle="Buat QR untuk Point belanja konsumen."
    :show-back="false"
  >
    <template #headerTrailing>
      <button class="rcp-header-btn" type="button" aria-label="Keluar" @click="handleLogout">
        <LogOut :size="18" />
      </button>
    </template>

    <p v-if="error && !activeReceipt" class="alert">{{ error }}</p>

    <!-- Panel QR / transaksi aktif -->
    <section v-if="activeReceipt" class="rcp-card rcp-qr-panel">
      <template v-if="activeReceipt.status === 'waiting'">
        <span class="rcp-chip is-warning">Menunggu scan konsumen</span>
        <div class="rcp-qr-box">
          <QrcodeVue :value="activeReceipt.qr_token" :size="200" level="M" />
        </div>
        <p class="rcp-count">
          <Clock :size="13" /> Berlaku {{ countdownText }} lagi
        </p>
        <p class="rcp-panel-note">
          Tunjukkan QR ini ke konsumen untuk dipindai di menu Scan THETA.
          Point langsung aktif setelah Anda menekan Transaksi selesai.
        </p>

        <div class="rcp-detail">
          <div>
            <span>Kode transaksi</span>
            <strong class="is-code">{{ activeReceipt.kode_transaksi }}</strong>
          </div>
          <div>
            <span>No. struk</span>
            <strong>{{ activeReceipt.kode_struk || 'Dibuat otomatis' }}</strong>
          </div>
          <div>
            <span>Total belanja</span>
            <strong>{{ formatRupiah(activeReceipt.total_belanja) }}</strong>
          </div>
          <div>
            <span>Point</span>
            <strong>+{{ activeReceipt.poin }} Point</strong>
          </div>
        </div>

        <div class="rcp-panel-actions">
          <button class="rcp-btn is-ghost" type="button" @click="newQr">
            <RotateCcw :size="15" /> Buat QR baru
          </button>
        </div>
      </template>

      <template v-else-if="activeReceipt.status === 'scanned'">
        <span class="rcp-chip is-info">Menunggu konfirmasi</span>
        <div class="rcp-success-icon">
          <Check :size="30" :stroke-width="2.4" />
        </div>
        <h2 class="rcp-panel-title">Konsumen sudah scan</h2>
        <p class="rcp-panel-note">
          {{ activeReceipt.consumer_name || 'Konsumen' }} memindai QR ini.
          Poin masih tertunda sampai Anda menekan Transaksi selesai.
        </p>

        <div class="rcp-detail">
          <div>
            <span>Kode transaksi</span>
            <strong class="is-code">{{ activeReceipt.kode_transaksi }}</strong>
          </div>
          <div>
            <span>No. struk</span>
            <strong>{{ activeReceipt.kode_struk || 'Dibuat otomatis' }}</strong>
          </div>
          <div>
            <span>Total belanja</span>
            <strong>{{ formatRupiah(activeReceipt.total_belanja) }}</strong>
          </div>
          <div>
            <span>Point tertunda</span>
            <strong>+{{ activeReceipt.poin }} Point</strong>
          </div>
          <div v-if="activeReceipt.voucher_applied && activeReceipt.voucher_name">
            <span>Voucher terpakai</span>
            <strong>{{ activeReceipt.voucher_name }}</strong>
          </div>
        </div>

        <div class="rcp-panel-actions">
          <button
            class="rcp-btn is-success"
            type="button"
            @click="askAction('confirm', activeReceipt)"
          >
            <Check :size="15" /> Transaksi selesai
          </button>
          <button
            class="rcp-btn is-danger"
            type="button"
            @click="askAction('cancel', activeReceipt)"
          >
            <X :size="15" /> Batalkan
          </button>
        </div>
      </template>

      <template v-else-if="activeReceipt.status === 'confirmed'">
        <div class="rcp-success-icon">
          <Check :size="30" :stroke-width="2.4" />
        </div>
        <h2 class="rcp-panel-title">Transaksi selesai</h2>
        <p class="rcp-panel-note">
          +{{ activeReceipt.poin }} Point sudah aktif untuk
          {{ activeReceipt.consumer_name || 'konsumen' }}.
        </p>
        <div class="rcp-detail">
          <div>
            <span>Kode transaksi</span>
            <strong class="is-code">{{ activeReceipt.kode_transaksi }}</strong>
          </div>
          <div>
            <span>Total belanja</span>
            <strong>{{ formatRupiah(activeReceipt.total_belanja) }}</strong>
          </div>
          <div>
            <span>Point aktif</span>
            <strong>+{{ activeReceipt.poin }} Point</strong>
          </div>
          <div v-if="activeReceipt.voucher_applied && activeReceipt.voucher_name">
            <span>Voucher terpakai</span>
            <strong>{{ activeReceipt.voucher_name }}</strong>
          </div>
        </div>
        <div class="rcp-panel-actions">
          <button class="rcp-btn" type="button" @click="newQr">
            <ReceiptText :size="15" /> Buat QR baru
          </button>
        </div>
      </template>

      <template v-else>
        <span class="rcp-chip is-danger">
          {{ activeReceipt.status === 'cancelled' ? 'Dibatalkan' : 'Kedaluwarsa' }}
        </span>
        <h2 class="rcp-panel-title">
          {{ activeReceipt.status === 'cancelled' ? 'Struk dibatalkan' : 'QR sudah kedaluwarsa' }}
        </h2>
        <p class="rcp-panel-note">
          {{
            activeReceipt.status === 'cancelled'
              ? 'Point tertunda sudah dihapus. Buat QR baru bila transaksi masih berjalan.'
              : 'QR hanya berlaku 10 menit. Buat QR baru untuk transaksi ini.'
          }}
        </p>
        <div class="rcp-detail">
          <div>
            <span>Kode transaksi</span>
            <strong class="is-code">{{ activeReceipt.kode_transaksi }}</strong>
          </div>
          <div>
            <span>No. struk</span>
            <strong>{{ activeReceipt.kode_struk || 'Dibuat otomatis' }}</strong>
          </div>
        </div>
        <div class="rcp-panel-actions">
          <button class="rcp-btn" type="button" @click="newQr">
            <RotateCcw :size="15" /> Buat QR baru
          </button>
        </div>
      </template>
    </section>

    <!-- Form buat QR -->
    <form v-else class="rcp-card" @submit.prevent="submit">
      <p class="rcp-intro">
        Isi total belanja konsumen. Point dihitung otomatis: 1 Point per Rp1.000.
      </p>

      <label class="rcp-field">
        <span>Total Belanja</span>
        <div class="rcp-money">
          <span>Rp</span>
          <input
            :value="totalDisplay"
            type="text"
            inputmode="numeric"
            autocomplete="off"
            placeholder="0"
            @input="onTotalInput"
          />
        </div>
        <p class="rcp-hint">
          <span>Min Rp50.000 · maks Rp5.000.000</span>
          <strong v-if="pointsPreview > 0">+{{ pointsPreview }} Point</strong>
        </p>
      </label>

      <label class="rcp-field">
        <span>Nomor Struk</span>
        <div class="rcp-input" :class="{ 'is-disabled': tanpaNomor }">
          <input
            :value="tanpaNomor ? '' : kodeStruk"
            type="text"
            autocomplete="off"
            :disabled="tanpaNomor"
            :placeholder="tanpaNomor ? 'Dibuat otomatis oleh sistem' : 'Contoh: 2026-000123'"
            @input="onKodeInput"
          />
        </div>
        <label class="rcp-check">
          <input v-model="tanpaNomor" type="checkbox" />
          <span>Centang ini jika tidak ada nomor struk</span>
        </label>
      </label>

      <p v-if="error" class="alert">{{ error }}</p>

      <button class="rcp-btn rcp-submit" type="submit" :disabled="submitting">
        <RefreshCw v-if="submitting" :size="15" class="spin" />
        {{ submitting ? 'Membuat QR...' : 'Buat QR Code Struk' }}
      </button>

      <p class="rcp-stats">
        <span>Struk hari ini</span>
        <strong>{{ limit.daily_used }} / {{ limit.daily_limit }}</strong>
      </p>
    </form>

    <!-- Riwayat struk terbaru -->
    <div class="rcp-section-head">
      <h2>Struk Terbaru</h2>
      <button class="rcp-refresh" type="button" :disabled="loadingList" @click="loadList">
        <RefreshCw :size="13" :class="{ spin: loadingList }" /> Muat ulang
      </button>
    </div>

    <div v-if="loadingList && !items.length" class="rcp-empty">
      <RefreshCw :size="20" class="spin" />
      <span>Memuat struk...</span>
    </div>

    <div v-else-if="!items.length" class="rcp-empty">
      <ReceiptText :size="22" />
      <strong>Belum ada struk</strong>
      <span>QR struk yang Anda buat akan tampil di sini.</span>
    </div>

    <div v-else class="rcp-list">
      <article v-for="item in items" :key="item.id" class="rcp-item">
        <div class="rcp-item-top">
          <div>
            <span class="rcp-item-code">{{ item.kode_transaksi }}</span>
            <span class="rcp-item-meta">
              {{ item.kode_struk ? `No. struk ${item.kode_struk}` : 'Tanpa nomor struk' }}
              · {{ formatTime(item.created_at) }}
              <template v-if="item.consumer_name"> · {{ item.consumer_name }}</template>
              <template v-if="item.voucher_name"> · Voucher: {{ item.voucher_name }}</template>
            </span>
          </div>
          <span class="rcp-chip" :class="`is-${item.status_tone}`">{{ item.status_label }}</span>
        </div>

        <div class="rcp-item-bottom">
          <span class="rcp-item-amount">
            {{ formatRupiah(item.total_belanja) }}
            <small>+{{ item.poin }} Point</small>
          </span>

          <div class="rcp-item-actions">
            <button
              v-if="item.status === 'waiting'"
              class="rcp-btn is-small is-ghost"
              type="button"
              @click="openReceipt(item)"
            >
              Tampilkan QR
            </button>
            <button
              v-if="item.status === 'scanned'"
              class="rcp-btn is-small is-success"
              type="button"
              @click="askAction('confirm', item)"
            >
              Selesai
            </button>
            <button
              v-if="item.status === 'scanned'"
              class="rcp-btn is-small is-danger"
              type="button"
              @click="askAction('cancel', item)"
            >
              Batal
            </button>
            <button
              v-if="['confirmed', 'cancelled', 'expired'].includes(item.status)"
              class="rcp-btn is-small is-ghost"
              type="button"
              @click="openReceipt(item)"
            >
              Detail
            </button>
          </div>
        </div>
      </article>
    </div>

    <!-- Modal konfirmasi/batal -->
    <div v-if="dialog" class="rcp-modal-backdrop" @click.self="dialog = null">
      <section class="rcp-modal" role="dialog" aria-modal="true">
        <h3>{{ dialog.kind === 'confirm' ? 'Selesaikan transaksi?' : 'Batalkan transaksi struk?' }}</h3>
        <p v-if="dialog.kind === 'confirm'">
          Point +{{ dialog.receipt.poin }} akan langsung aktif untuk
          {{ dialog.receipt.consumer_name || 'konsumen' }}.
        </p>
        <p v-else>
          Point tertunda akan dihapus dan QR struk tidak bisa dipakai lagi.
        </p>
        <p v-if="dialogError" class="alert">{{ dialogError }}</p>
        <div class="rcp-modal-actions">
          <button
            class="rcp-btn is-ghost"
            type="button"
            :disabled="actionBusy"
            @click="dialog = null"
          >
            Kembali
          </button>
          <button
            class="rcp-btn"
            :class="dialog.kind === 'cancel' ? 'is-danger' : 'is-success'"
            type="button"
            :disabled="actionBusy"
            @click="runDialogAction"
          >
            {{ actionBusy ? 'Memproses...' : (dialog.kind === 'confirm' ? 'Ya, Selesaikan' : 'Ya, Batalkan') }}
          </button>
        </div>
      </section>
    </div>
  </AppShell>
</template>
