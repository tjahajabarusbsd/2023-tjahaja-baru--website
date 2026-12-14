<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ChevronRight, Package, Shirt, Ticket } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const route = useRoute()
const router = useRouter()

const seg = ref(route.query.seg === 'apparel' ? 'apparel' : 'aksesoris')
const loading = ref(true)
const error = ref('')
const orders = ref([])

const isApparel = computed(() => seg.value === 'apparel')
const catalogPath = computed(() => (isApparel.value ? '/consumer/apparel' : '/consumer/aksesoris'))

function endpoint() {
  return isApparel.value ? '/apparels/orders/mine' : '/accessories/orders/mine'
}

function formatRupiah(value) {
  return `Rp ${Number(value || 0).toLocaleString('id-ID')}`
}

function formatDate(value) {
  if (!value) return ''
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  return date.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api(endpoint())
    const data = response.data || {}
    orders.value = Array.isArray(data.data) ? data.data : []
  } catch (err) {
    orders.value = []
    error.value = err?.message || 'Pesanan belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

function selectSeg(value) {
  if (seg.value === value) return
  seg.value = value
  // Segmen aktif disimpan di URL supaya kembali dari detail tetap di tab yang sama.
  router.replace({ query: { ...route.query, seg: value } })
  load()
}

function openOrder(order) {
  router.push({
    name: 'consumer-order-detail',
    params: { jenis: order.jenis, id: String(order.id) },
  })
}

watch(
  () => route.query.seg,
  (value) => {
    const next = value === 'apparel' ? 'apparel' : 'aksesoris'
    if (next === seg.value) return
    seg.value = next
    load()
  },
)

onMounted(load)
</script>

<template>
  <AppShell title="Pesanan Saya" subtitle="Status pesanan aksesoris & apparel" hide-nav>
    <div class="theta-segmented order-tabs" role="tablist" aria-label="Jenis pesanan">
      <button
        type="button"
        :class="{ active: !isApparel }"
        role="tab"
        :aria-selected="!isApparel"
        @click="selectSeg('aksesoris')"
      >
        Aksesoris
      </button>
      <button
        type="button"
        :class="{ active: isApparel }"
        role="tab"
        :aria-selected="isApparel"
        @click="selectSeg('apparel')"
      >
        Apparel
      </button>
    </div>

    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="loading" class="theta-loading">Memuat pesanan...</div>

    <template v-else>
      <section v-if="orders.length" class="order-list">
        <button
          v-for="order in orders"
          :key="order.id"
          type="button"
          class="order-card"
          @click="openOrder(order)"
        >
          <span class="order-thumb">
            <img v-if="order.item_image" :src="order.item_image" :alt="order.item_name" loading="lazy" />
            <Shirt v-else-if="order.jenis === 'apparel'" :size="24" :stroke-width="1.6" />
            <Package v-else :size="24" :stroke-width="1.6" />
          </span>

          <span class="order-body">
            <span class="order-top">
              <strong class="order-name">{{ order.item_name }}</strong>
              <span class="order-status" :class="`tone-${order.status_tone}`">{{ order.status_label }}</span>
            </span>
            <span class="order-meta">{{ order.order_no }} · {{ order.qty }} pcs</span>
            <span class="order-foot">
              <span class="order-total">{{ formatRupiah(order.total_price) }}</span>
              <span class="order-date">{{ formatDate(order.created_at) }}</span>
            </span>
            <span v-if="order.poin_diberikan" class="order-point">
              +{{ Number(order.poin).toLocaleString('id-ID') }} Point masuk
            </span>
          </span>

          <ChevronRight :size="16" class="order-chevron" />
        </button>

        <RouterLink class="order-all-link" :to="catalogPath">
          <Ticket :size="15" /> Pesan lagi dari katalog
        </RouterLink>
      </section>

      <div v-else class="theta-empty-card store-empty">
        <Package :size="30" />
        <strong>Belum ada pesanan {{ isApparel ? 'apparel' : 'aksesoris' }}</strong>
        <span>
          Semua pesanan yang Anda kirim dari katalog akan muncul di sini beserta statusnya.
        </span>
        <RouterLink class="theta-outline-button" :to="catalogPath">
          Buka katalog <ChevronRight :size="15" />
        </RouterLink>
      </div>
    </template>
  </AppShell>
</template>
