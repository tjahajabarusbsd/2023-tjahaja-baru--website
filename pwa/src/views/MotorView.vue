<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowUpDown, Bike, Check, Search, SlidersHorizontal, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const router = useRouter()
const segment = ref(0)
const query = ref('')
const categories = ref([])
const loading = ref(true)
const error = ref('')
const selectedCategory = ref('Semua')
const selectedSort = ref('price_desc')
const showFilter = ref(false)
const showSort = ref(false)
const draftCategory = ref('Semua')
const draftSort = ref('price_desc')

const sortOptions = [
  { value: 'price_desc', label: 'Harga tertinggi' },
  { value: 'price_asc', label: 'Harga terendah' },
  { value: 'name_asc', label: 'Nama A-Z' },
  { value: 'name_desc', label: 'Nama Z-A' },
]

const categoryOptions = computed(() => [
  'Semua',
  ...categories.value.map((category) => category.category).filter(Boolean),
])

const allProducts = computed(() => {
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
  const rows = allProducts.value.filter((product) => {
    const matchesCategory = selectedCategory.value === 'Semua' || product.category === selectedCategory.value
    const matchesSearch = !term || `${product.name || ''} ${product.category || ''}`.toLowerCase().includes(term)
    return matchesCategory && matchesSearch
  })

  return [...rows].sort((a, b) => {
    const priceA = priceNumber(a.price)
    const priceB = priceNumber(b.price)
    if (selectedSort.value === 'price_asc') return priceA - priceB
    if (selectedSort.value === 'price_desc') return priceB - priceA
    if (selectedSort.value === 'name_asc') return String(a.name || '').localeCompare(String(b.name || ''))
    return String(b.name || '').localeCompare(String(a.name || ''))
  })
})

const activeFilter = computed(() => selectedCategory.value !== 'Semua')
const sortLabel = computed(() => sortOptions.find((option) => option.value === selectedSort.value)?.label || 'Harga tertinggi')

function priceNumber(value) {
  return Number(String(value ?? '').replace(/[^\d]/g, '')) || 0
}

function formatPrice(value) {
  const number = priceNumber(value)
  if (!number) return value || '-'
  return `Rp ${number.toLocaleString('id-ID')}`
}

function openProduct(product) {
  router.push({ name: 'consumer-motor-detail', params: { id: product.id } })
}

function openFilter() {
  draftCategory.value = selectedCategory.value
  showFilter.value = true
}

function applyFilter() {
  selectedCategory.value = draftCategory.value
  showFilter.value = false
}

function openSort() {
  draftSort.value = selectedSort.value
  showSort.value = true
}

function applySort(value) {
  selectedSort.value = value
  draftSort.value = value
  showSort.value = false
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

      <div class="catalog-toolbar">
        <button class="catalog-tool" :class="{ active: activeFilter }" type="button" @click="openFilter">
          <SlidersHorizontal :size="15" />
          {{ activeFilter ? `Filter: ${selectedCategory}` : 'Filter' }}
        </button>
        <button class="catalog-tool" :class="{ active: selectedSort !== 'price_desc' }" type="button" @click="openSort">
          <ArrowUpDown :size="15" />
          Sortir: {{ sortLabel }}
        </button>
      </div>

      <p v-if="error" class="alert">{{ error }}</p>
      <div v-if="loading" class="theta-loading">Memuat katalog motor...</div>

      <template v-else-if="filtered.length">
        <div class="theta-motor-list">
          <button
            v-for="product in filtered"
            :key="product.id"
            class="theta-motor-card"
            type="button"
            :aria-label="`Lihat detail ${product.name}`"
            @click="openProduct(product)"
          >
            <span class="theta-motor-body">
              <span class="theta-motor-info">
                <span class="theta-motor-logo">
                  <img v-if="product.logo" :src="product.logo" :alt="product.name" loading="lazy" />
                </span>
                <span class="theta-motor-otr">OTR Sumatera Barat, mulai dari</span>
                <strong class="theta-motor-price">{{ formatPrice(product.price) }}</strong>
              </span>
              <span class="theta-motor-photo">
                <img v-if="product.image" :src="product.image" :alt="product.name" loading="lazy" />
                <Bike v-else :size="46" />
              </span>
            </span>
          </button>
        </div>
      </template>

      <div v-else class="theta-empty-card">
        <Bike :size="30" />
        <strong>Motor tidak ditemukan</strong>
        <span>Coba kata kunci, filter, atau sortir lain.</span>
        <button
          v-if="activeFilter || query"
          class="theta-outline-button"
          type="button"
          @click="selectedCategory = 'Semua'; query = ''"
        >
          Reset pencarian
        </button>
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

    <div v-if="showFilter" class="catalog-sheet-backdrop" @click.self="showFilter = false">
      <div class="catalog-sheet" role="dialog" aria-modal="true" aria-label="Filter produk">
        <div class="catalog-sheet-handle" aria-hidden="true"></div>
        <div class="catalog-sheet-title">
          <h2>Filter produk</h2>
          <button type="button" aria-label="Tutup filter" @click="showFilter = false"><X :size="18" /></button>
        </div>

        <p class="catalog-sheet-label">Kategori</p>
        <div class="catalog-category-list">
          <button
            v-for="category in categoryOptions"
            :key="category"
            type="button"
            class="catalog-category-chip"
            :class="{ selected: draftCategory === category }"
            @click="draftCategory = category"
          >
            {{ category }}
            <Check v-if="draftCategory === category" :size="14" />
          </button>
        </div>

        <button class="theta-primary-button catalog-apply" type="button" @click="applyFilter">Terapkan</button>
      </div>
    </div>

    <div v-if="showSort" class="catalog-sheet-backdrop" @click.self="showSort = false">
      <div class="catalog-sheet" role="dialog" aria-modal="true" aria-label="Sortir produk">
        <div class="catalog-sheet-handle" aria-hidden="true"></div>
        <div class="catalog-sheet-title">
          <h2>Sortir produk</h2>
          <button type="button" aria-label="Tutup sortir" @click="showSort = false"><X :size="18" /></button>
        </div>

        <div class="catalog-sort-list">
          <button
            v-for="option in sortOptions"
            :key="option.value"
            type="button"
            class="catalog-sort-option"
            :class="{ selected: selectedSort === option.value }"
            @click="applySort(option.value)"
          >
            {{ option.label }}
            <Check v-if="selectedSort === option.value" :size="17" />
          </button>
        </div>
      </div>
    </div>
  </AppShell>
</template>
