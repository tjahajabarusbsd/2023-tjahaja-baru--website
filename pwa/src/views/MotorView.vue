<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Bike, ChevronRight, Search } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const router = useRouter()
const segment = ref(0)
const query = ref('')
const categories = ref([])
const loading = ref(true)
const error = ref('')

const products = computed(() => {
  const rows = []
  for (const category of categories.value) {
    for (const product of category.products || []) {
      rows.push({ ...product, category: category.category })
    }
  }
  return rows
})

const filtered = computed(() => {
  const term = query.value.trim().toLowerCase()
  if (!term) return products.value
  return products.value.filter((product) =>
    `${product.name || ''} ${product.category || ''}`.toLowerCase().includes(term),
  )
})

function formatPrice(value) {
  const number = Number(String(value ?? '').replace(/[^\d]/g, ''))
  if (!number) return value || '-'
  return `Rp ${number.toLocaleString('id-ID')}`
}

function openProduct(product) {
  router.push({ name: 'consumer-motor-detail', params: { id: product.id } })
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api('/products', { auth: false })
    categories.value = Array.isArray(response.data?.categories) ? response.data.categories : []
  } catch (err) {
    error.value = err?.message || 'Katalog motor belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <AppShell
    role="consumer"
    title="Motor"
    subtitle="Katalog resmi dealer & motor bekas terinspeksi"
    :show-back="false"
  >
    <div class="theta-segmented" role="tablist" aria-label="Jenis motor">
      <button :class="{ active: segment === 0 }" type="button" @click="segment = 0">Motor Baru</button>
      <button :class="{ active: segment === 1 }" type="button" @click="segment = 1">Motor Bekas</button>
    </div>

    <template v-if="segment === 0">
      <label class="theta-search">
        <Search :size="18" :stroke-width="2" />
        <input v-model="query" type="search" placeholder="Cari motor" />
      </label>

      <p v-if="error" class="alert">{{ error }}</p>
      <div v-if="loading" class="theta-loading">Memuat katalog motor...</div>

      <div v-else-if="filtered.length" class="theta-product-grid">
        <button
          v-for="product in filtered"
          :key="product.id"
          class="theta-product-card"
          type="button"
          @click="openProduct(product)"
        >
          <div class="theta-product-image">
            <img v-if="product.image" :src="product.image" :alt="product.name" loading="lazy" />
            <Bike v-else :size="34" />
          </div>
          <div class="theta-product-copy">
            <small>{{ product.category }}</small>
            <strong>{{ product.name }}</strong>
            <span>{{ formatPrice(product.price) }}</span>
          </div>
          <ChevronRight :size="18" class="theta-product-chevron" />
        </button>
      </div>

      <div v-else class="theta-empty-card">
        <Bike :size="30" />
        <strong>Motor tidak ditemukan</strong>
        <span>Coba kata kunci lain atau lihat semua katalog.</span>
      </div>
    </template>

    <template v-else>
      <div class="theta-empty-card theta-used-card">
        <Bike :size="30" />
        <strong>Motor bekas terinspeksi segera hadir</strong>
        <span>
          Stok motor bekas dari dealer dan iklan pengguna akan tampil terpisah.
          Sementara itu, motor baru tetap bisa dilihat dari katalog.
        </span>
        <button class="theta-outline-button" type="button" @click="segment = 0">Lihat motor baru</button>
      </div>
    </template>
  </AppShell>
</template>
