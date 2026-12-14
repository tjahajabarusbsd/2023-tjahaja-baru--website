<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { CheckCircle2, Minus, Package, Plus, ShoppingBag, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { session } from '../lib/session'

const route = useRoute()
const router = useRouter()
const loading = ref(true)
const error = ref('')
const item = ref(null)
const showSheet = ref(false)
const submitting = ref(false)
const orderError = ref('')
const qty = ref(1)
const note = ref('')
const success = ref(null)

const loggedIn = computed(() => Boolean(session.token))
const accessoryId = computed(() => String(route.params.id || ''))
const stock = computed(() => Number(item.value?.stock || 0))
const totalPrice = computed(() => Number(item.value?.price || 0) * qty.value)

function formatRupiah(value) {
  return `Rp ${Number(value || 0).toLocaleString('id-ID')}`
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api(`/accessories/${accessoryId.value}`, { auth: false })
    item.value = response.data || null
  } catch (err) {
    error.value = err?.message || 'Detail aksesoris belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

function openSheet() {
  orderError.value = ''
  if (!loggedIn.value) {
    router.push({ path: '/login', query: { redirect: route.fullPath } })
    return
  }
  if (stock.value <= 0) return
  qty.value = 1
  showSheet.value = true
}

function closeSheet() {
  if (!submitting.value) showSheet.value = false
}

function changeQty(delta) {
  const next = qty.value + delta
  if (next < 1) return
  if (next > stock.value) return
  qty.value = next
}

async function submitOrder() {
  if (submitting.value) return
  orderError.value = ''

  submitting.value = true
  try {
    const response = await api(`/accessories/${accessoryId.value}/order`, {
      method: 'POST',
      body: { qty: qty.value, note: note.value.trim() || null },
    })
    success.value = response.data
    showSheet.value = false
    note.value = ''
  } catch (err) {
    orderError.value = err?.message || 'Pesanan gagal dikirim. Coba lagi nanti.'
  } finally {
    submitting.value = false
  }
}

function openOrderStatus() {
  const orderId = success.value?.id
  if (!orderId) {
    router.push({ name: 'consumer-orders', query: { seg: 'aksesoris' } })
    return
  }
  success.value = null
  router.push({ name: 'consumer-order-detail', params: { jenis: 'aksesoris', id: String(orderId) } })
}

function backToList() {
  // Detail biasanya dibuka dari katalog. Pakai history.back() supaya entri detail
  // ikut terbuang; kalau tidak, tombol back di katalog akan balik ke detail ini.
  const backEntry = String(window.history.state?.back || '')
  if (backEntry.includes('/consumer/aksesoris')) {
    router.back()
    return
  }
  // Fallback untuk deep link (detail dibuka langsung tanpa katalog di belakangnya).
  router.replace({ name: 'consumer-accessories' })
}

onMounted(load)

// Muat ulang kalau id berubah tanpa keluar halaman.
watch(accessoryId, (value) => {
  if (value) load()
})
</script>

<template>
  <AppShell title="Detail Aksesoris" subtitle="Aksesoris resmi Yamaha" hide-nav>
    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="loading" class="theta-loading">Memuat aksesoris...</div>

    <template v-else-if="item">
      <div class="store-hero">
        <img v-if="item.image" :src="item.image" :alt="item.name" />
        <Package v-else :size="52" :stroke-width="1.3" />
        <span class="store-hero-badge">{{ item.category_name || 'Umum' }}</span>
      </div>

      <section class="store-detail">
        <h1 class="store-detail-title">{{ item.name }}</h1>
        <strong class="store-detail-price">{{ formatRupiah(item.price) }}</strong>

        <div class="store-detail-facts">
          <div>
            <span>Kategori motor</span>
            <b>{{ item.category_name || 'Umum' }}</b>
          </div>
          <div>
            <span>Stok</span>
            <b :class="{ 'store-out': !item.in_stock }">
              {{ item.in_stock ? `${item.stock} pcs` : 'Stok habis' }}
            </b>
          </div>
        </div>

        <div class="store-detail-desc">
          <h2>Deskripsi</h2>
          <p>{{ item.description || 'Belum ada deskripsi untuk aksesoris ini.' }}</p>
        </div>

        <button class="theta-primary-button store-cta" type="button" :disabled="!item.in_stock" @click="openSheet">
          <ShoppingBag :size="17" />
          {{ item.in_stock ? 'Pesan Sekarang' : 'Stok Habis' }}
        </button>
        <p class="store-note">
          Produk dan harga contoh. Harga resmi dan stok dikonfirmasi sales sebelum pembayaran.
          Pembelian dapat Point 1%.
        </p>
      </section>
    </template>

    <div v-if="showSheet" class="theta-confirm-backdrop store-sheet-backdrop" @click.self="closeSheet">
      <div class="store-sheet" role="dialog" aria-modal="true" aria-label="Pesan aksesoris">
        <div class="store-sheet-head">
          <div>
            <p class="store-eyebrow">PESANAN AKSESORIS</p>
            <h2>{{ item?.name }}</h2>
          </div>
          <button type="button" aria-label="Tutup" @click="closeSheet"><X :size="18" /></button>
        </div>

        <div class="store-qty-row">
          <span>Jumlah</span>
          <div class="store-qty">
            <button type="button" aria-label="Kurangi" :disabled="qty <= 1" @click="changeQty(-1)">
              <Minus :size="15" />
            </button>
            <strong>{{ qty }}</strong>
            <button type="button" aria-label="Tambah" :disabled="qty >= stock" @click="changeQty(1)">
              <Plus :size="15" />
            </button>
          </div>
        </div>
        <p class="store-qty-hint">Stok tersedia {{ stock }} pcs · maksimal {{ stock }} per pesanan.</p>

        <label class="store-note-field">
          <span>Catatan (opsional)</span>
          <textarea v-model="note" rows="3" maxlength="500" placeholder="Contoh: ambil di dealer SKY Padang" />
        </label>

        <div class="store-summary">
          <div><span>Harga satuan</span><strong>{{ formatRupiah(item?.price) }}</strong></div>
          <div><span>Jumlah</span><strong>{{ qty }} pcs</strong></div>
          <div class="store-summary-total"><span>Total</span><strong>{{ formatRupiah(totalPrice) }}</strong></div>
        </div>

        <p v-if="orderError" class="alert">{{ orderError }}</p>

        <button class="theta-primary-button store-submit" type="button" :disabled="submitting" @click="submitOrder">
          {{ submitting ? 'Mengirim Pesanan...' : 'Kirim Pesanan' }}
        </button>
      </div>
    </div>

    <div v-if="success" class="theta-confirm-backdrop">
      <div class="theta-confirm-card store-success-card" role="dialog" aria-modal="true" aria-label="Pesanan terkirim">
        <span class="profile-success-icon"><CheckCircle2 :size="40" /></span>
        <h3>Pesanan terkirim</h3>
        <p>
          {{ success.order_no }} · {{ success.accessory_name }}
          <br />
          {{ success.qty }} pcs · {{ formatRupiah(success.total_price) }}
          <br />
          Petugas dealer akan menghubungi Anda untuk konfirmasi pengambilan.
        </p>
        <button class="theta-primary-button" type="button" @click="openOrderStatus">
          Lihat status pesanan
        </button>
        <button class="order-secondary-link" type="button" @click="success = null; backToList()">
          Kembali ke Katalog
        </button>
      </div>
    </div>
  </AppShell>
</template>
