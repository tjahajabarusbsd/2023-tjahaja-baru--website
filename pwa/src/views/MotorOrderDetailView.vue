<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { CheckCircle2 } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import MotorIcon from '../components/MotorIcon.vue'
import { api } from '../lib/api'

const route = useRoute()
const router = useRouter()

const order = ref(null)
const loading = ref(true)
const error = ref('')
const notice = ref('')
const actionError = ref('')
const submitting = ref(false)
const showCancel = ref(false)

const orderId = computed(() => String(route.params.orderId || ''))
const justCreated = computed(() => route.query.baru === '1')

const statusHint = computed(() => {
  switch (order.value?.status) {
    case 'pending':
      return 'Pesanan menunggu konfirmasi sales. Anda masih bisa membatalkan pesanan ini.'
    case 'confirmed':
      return 'Pesanan sudah dikonfirmasi sales. Hubungi dealer bila ada perubahan.'
    case 'completed':
      return 'Pesanan selesai diproses.'
    case 'cancelled':
      return 'Pesanan dibatalkan.'
    default:
      return ''
  }
})

function formatRupiah(value) {
  const number = Number(String(value ?? 0).replace(/[^\d]/g, ''))
  return `Rp ${number.toLocaleString('id-ID')}`
}

function formatDateTime(value) {
  if (!value) return '-'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '-'
  return date.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

async function load() {
  if (!orderId.value) return
  loading.value = true
  error.value = ''
  try {
    const response = await api(`/order-motor/${encodeURIComponent(orderId.value)}`)
    order.value = response.data || null
    if (!order.value) error.value = 'Pesanan tidak ditemukan.'
  } catch (err) {
    order.value = null
    error.value = err?.message || 'Detail pesanan belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

function openCancel() {
  actionError.value = ''
  notice.value = ''
  showCancel.value = true
}

async function confirmCancel() {
  if (submitting.value || !order.value) return
  submitting.value = true
  actionError.value = ''
  try {
    const response = await api(`/order-motor/${encodeURIComponent(orderId.value)}/cancel`, {
      method: 'POST',
    })
    order.value = response.data || order.value
    showCancel.value = false
    notice.value = 'Pesanan dibatalkan.'
  } catch (err) {
    actionError.value = err?.message || 'Pesanan gagal dibatalkan.'
  } finally {
    submitting.value = false
  }
}

function backToOrders() {
  const back = String(window.history.state?.back || '')
  if (back.includes('/consumer/pesanan')) {
    router.back()
    return
  }
  router.replace({ name: 'consumer-orders', query: { seg: 'motor' } })
}

watch(orderId, (value) => {
  if (value) load()
})

onMounted(load)
</script>

<template>
  <AppShell title="Status Pesanan" subtitle="Rincian pesanan motor" hide-nav>
    <p v-if="error" class="alert">{{ error }}</p>
    <div v-if="loading" class="theta-loading">Memuat pesanan...</div>

    <template v-else-if="order">
      <section class="order-detail-card">
        <div class="order-detail-head">
          <span class="order-thumb">
            <img v-if="order.image" :src="order.image" :alt="`${order.model} ${order.warna}`" />
            <MotorIcon v-else :size="24" />
          </span>
          <div>
            <strong>{{ order.model }}</strong>
            <span class="order-meta">{{ order.order_id }}</span>
          </div>
          <span class="order-status" :class="`tone-${order.status_tone}`">{{ order.status_label }}</span>
        </div>

        <p class="order-hint">{{ statusHint }}</p>

        <dl class="order-facts">
          <div><dt>Warna</dt><dd>{{ order.warna || '-' }}</dd></div>
          <div><dt>Tipe pembayaran</dt><dd>{{ order.tipe_pembayaran_label }}</dd></div>
          <div v-if="order.variant_name"><dt>Tipe motor</dt><dd>{{ order.variant_name }}</dd></div>
          <div v-if="order.price" class="order-facts-total">
            <dt>Harga OTR</dt><dd>{{ formatRupiah(order.price) }}</dd>
          </div>
          <div><dt>Dipesan</dt><dd>{{ formatDateTime(order.created_at) }}</dd></div>
          <div v-if="order.updated_at"><dt>Diperbarui</dt><dd>{{ formatDateTime(order.updated_at) }}</dd></div>
        </dl>

        <p v-if="justCreated && !notice && !actionError" class="order-notice">
          <CheckCircle2 :size="16" /> Pesanan berhasil dikirim. Sales akan menghubungi Anda.
        </p>
        <p v-if="notice" class="order-notice"><CheckCircle2 :size="16" /> {{ notice }}</p>
        <p v-if="actionError && !showCancel" class="alert">{{ actionError }}</p>

        <div v-if="order.can_cancel" class="order-actions">
          <button class="order-cancel-button" type="button" @click="openCancel">
            Batalkan pesanan
          </button>
        </div>

        <button class="order-back-link" type="button" @click="backToOrders">
          Kembali ke daftar pesanan
        </button>
      </section>
    </template>

    <div v-if="showCancel" class="theta-confirm-backdrop">
      <div class="theta-confirm-card" role="dialog" aria-modal="true" aria-label="Batalkan pesanan">
        <h3>Batalkan pesanan?</h3>
        <p>
          Pesanan {{ order?.order_id }} ({{ order?.model }} {{ order?.warna }}) akan dibatalkan
          dan tidak bisa dikembalikan.
        </p>
        <p v-if="actionError" class="alert">{{ actionError }}</p>
        <div class="order-confirm-actions">
          <button class="theta-outline-button" type="button" @click="showCancel = false">Tidak</button>
          <button class="order-cancel-button" type="button" :disabled="submitting" @click="confirmCancel">
            {{ submitting ? 'Membatalkan...' : 'Ya, batalkan' }}
          </button>
        </div>
      </div>
    </div>
  </AppShell>
</template>
