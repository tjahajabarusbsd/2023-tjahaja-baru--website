<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { CheckCircle2, Minus, Package, Plus, Shirt, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const route = useRoute()
const router = useRouter()

const order = ref(null)
const loading = ref(true)
const error = ref('')
const notice = ref('')
const actionError = ref('')
const submitting = ref(false)

const showEdit = ref(false)
const showCancel = ref(false)
const qty = ref(1)
const note = ref('')
const cancelReason = ref('')

const jenis = computed(() => (route.params.jenis === 'apparel' ? 'apparel' : 'aksesoris'))
const orderId = computed(() => String(route.params.id || ''))
const isApparel = computed(() => jenis.value === 'apparel')

const statusHint = computed(() => {
  switch (order.value?.status) {
    case 'pending':
      return 'Pesanan menunggu verifikasi sales. Anda masih bisa mengubah jumlah atau membatalkan.'
    case 'confirmed':
      return 'Pesanan sudah dikonfirmasi dan stok disiapkan. Hubungi sales bila perlu perubahan.'
    case 'completed':
      return 'Pesanan selesai. Point pembelian sudah masuk ke akun Anda.'
    case 'cancelled':
      return 'Pesanan dibatalkan.'
    default:
      return ''
  }
})

function endpointBase() {
  return isApparel.value ? '/apparels/orders' : '/accessories/orders'
}

function formatRupiah(value) {
  return `Rp ${Number(value || 0).toLocaleString('id-ID')}`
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
    const response = await api(`${endpointBase()}/${orderId.value}`)
    order.value = response.data?.order || null
    if (!order.value) error.value = 'Pesanan tidak ditemukan.'
    qty.value = order.value?.qty || 1
    note.value = order.value?.note || ''
  } catch (err) {
    order.value = null
    error.value = err?.message || 'Detail pesanan belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

function openEdit() {
  actionError.value = ''
  notice.value = ''
  qty.value = order.value?.qty || 1
  note.value = order.value?.note || ''
  showEdit.value = true
}

function changeQty(delta) {
  const next = qty.value + delta
  if (next < 1) return
  qty.value = next
}

async function saveEdit() {
  if (submitting.value || !order.value) return
  submitting.value = true
  actionError.value = ''
  try {
    const response = await api(`${endpointBase()}/${order.value.id}`, {
      method: 'PUT',
      body: { qty: qty.value, note: note.value.trim() || null },
    })
    order.value = response.data?.order || order.value
    showEdit.value = false
    notice.value = 'Pesanan berhasil diperbarui.'
  } catch (err) {
    actionError.value = err?.message || 'Pesanan gagal diperbarui.'
  } finally {
    submitting.value = false
  }
}

function openCancel() {
  actionError.value = ''
  notice.value = ''
  cancelReason.value = ''
  showCancel.value = true
}

async function confirmCancel() {
  if (submitting.value || !order.value) return
  submitting.value = true
  actionError.value = ''
  try {
    const response = await api(`${endpointBase()}/${order.value.id}/cancel`, {
      method: 'POST',
      body: { cancel_reason: cancelReason.value.trim() || null },
    })
    order.value = response.data?.order || order.value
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
  router.replace({ name: 'consumer-orders', query: { seg: jenis.value } })
}

watch(orderId, (value) => {
  if (value) load()
})

onMounted(load)
</script>

<template>
  <AppShell title="Status Pesanan" subtitle="Rincian & tindakan pesanan" hide-nav>
    <p v-if="error" class="alert">{{ error }}</p>
    <div v-if="loading" class="theta-loading">Memuat pesanan...</div>

    <template v-else-if="order">
      <section class="order-detail-card">
        <div class="order-detail-head">
          <span class="order-thumb">
            <img v-if="order.item_image" :src="order.item_image" :alt="order.item_name" />
            <Shirt v-else-if="isApparel" :size="24" :stroke-width="1.6" />
            <Package v-else :size="24" :stroke-width="1.6" />
          </span>
          <div>
            <strong>{{ order.item_name }}</strong>
            <span class="order-meta">{{ order.order_no }}</span>
          </div>
          <span class="order-status" :class="`tone-${order.status_tone}`">{{ order.status_label }}</span>
        </div>

        <p class="order-hint">{{ statusHint }}</p>

        <dl class="order-facts">
          <div><dt>Jumlah</dt><dd>{{ order.qty }} pcs</dd></div>
          <div><dt>Harga satuan</dt><dd>{{ formatRupiah(order.unit_price) }}</dd></div>
          <div class="order-facts-total"><dt>Total</dt><dd>{{ formatRupiah(order.total_price) }}</dd></div>
          <div><dt>Dipesan</dt><dd>{{ formatDateTime(order.created_at) }}</dd></div>
          <div v-if="order.note"><dt>Catatan Anda</dt><dd>{{ order.note }}</dd></div>
          <div v-if="order.catatan_admin"><dt>Catatan sales</dt><dd>{{ order.catatan_admin }}</dd></div>
          <div v-if="order.cancel_reason"><dt>Alasan batal</dt><dd>{{ order.cancel_reason }}</dd></div>
          <div v-if="order.cancelled_at"><dt>Dibatalkan</dt><dd>{{ formatDateTime(order.cancelled_at) }}</dd></div>
          <div v-if="order.poin_diberikan" class="order-facts-point">
            <dt>Point masuk</dt>
            <dd>+{{ Number(order.poin).toLocaleString('id-ID') }} Point</dd>
          </div>
        </dl>

        <p v-if="notice" class="order-notice"><CheckCircle2 :size="16" /> {{ notice }}</p>
        <p v-if="actionError && !showEdit && !showCancel" class="alert">{{ actionError }}</p>

        <div v-if="order.can_edit || order.can_cancel" class="order-actions">
          <button v-if="order.can_edit" class="theta-outline-button" type="button" @click="openEdit">
            Ubah pesanan
          </button>
          <button v-if="order.can_cancel" class="order-cancel-button" type="button" @click="openCancel">
            Batalkan pesanan
          </button>
        </div>

        <button class="order-back-link" type="button" @click="backToOrders">
          Kembali ke daftar pesanan
        </button>
      </section>
    </template>

    <div v-if="showEdit" class="theta-confirm-backdrop store-sheet-backdrop" @click.self="showEdit = false">
      <div class="store-sheet" role="dialog" aria-modal="true" aria-label="Ubah pesanan">
        <div class="store-sheet-head">
          <div>
            <p class="store-eyebrow">UBAH PESANAN</p>
            <h2>{{ order?.item_name }}</h2>
          </div>
          <button type="button" aria-label="Tutup" @click="showEdit = false"><X :size="18" /></button>
        </div>

        <div class="store-qty-row">
          <span>Jumlah</span>
          <div class="store-qty">
            <button type="button" aria-label="Kurangi" :disabled="qty <= 1" @click="changeQty(-1)">
              <Minus :size="15" />
            </button>
            <strong>{{ qty }}</strong>
            <button type="button" aria-label="Tambah" @click="changeQty(1)">
              <Plus :size="15" />
            </button>
          </div>
        </div>

        <label class="store-note-field">
          <span>Catatan (opsional)</span>
          <textarea v-model="note" rows="3" maxlength="500" placeholder="Contoh: ambil di dealer Sentral" />
        </label>

        <div class="store-summary">
          <div><span>Harga satuan</span><strong>{{ formatRupiah(order?.unit_price) }}</strong></div>
          <div><span>Jumlah</span><strong>{{ qty }} pcs</strong></div>
          <div class="store-summary-total">
            <span>Total</span>
            <strong>{{ formatRupiah((order?.unit_price || 0) * qty) }}</strong>
          </div>
        </div>

        <p v-if="actionError" class="alert">{{ actionError }}</p>

        <button class="theta-primary-button store-submit" type="button" :disabled="submitting" @click="saveEdit">
          {{ submitting ? 'Menyimpan...' : 'Simpan Perubahan' }}
        </button>
      </div>
    </div>

    <div v-if="showCancel" class="theta-confirm-backdrop">
      <div class="theta-confirm-card" role="dialog" aria-modal="true" aria-label="Batalkan pesanan">
        <h3>Batalkan pesanan?</h3>
        <p>
          Pesanan {{ order?.order_no }} akan dibatalkan dan tidak bisa dikembalikan.
          Point pembelian hanya diberikan untuk pesanan yang selesai.
        </p>
        <label class="store-note-field">
          <span>Alasan (opsional)</span>
          <textarea v-model="cancelReason" rows="2" maxlength="255" placeholder="Contoh: salah pilih ukuran" />
        </label>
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
