<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowUpDown, Bike, Check, Search, SlidersHorizontal, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const router = useRouter()
const route = useRoute()
// Tab disimpan di query (?tab=bekas) supaya saat kembali dari detail
// motor bekas, tab yang sama tetap aktif.
const segment = ref(route.query.tab === 'bekas' ? 1 : 0)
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

/* ---------- Motor bekas (mokas) ---------- */

const mokas = ref([])
const mokasBrands = ref([])
const mokasTahun = ref({ min: null, maks: null })
const mokasBrand = ref(null)
const mokasTahunMin = ref(null)
const mokasLoading = ref(false)
const mokasFetching = ref(false)
const mokasError = ref('')
const mokasLoaded = ref(false)

let mokasTimer = null
let mokasSkipWatch = false

async function fetchMokas({ initial = false } = {}) {
  if (initial) mokasLoading.value = true
  else mokasFetching.value = true

  mokasError.value = ''

  try {
    const response = await api('/mokas', {
      query: {
        merek: mokasBrand.value || undefined,
        tahun_min: mokasTahunMin.value || undefined,
      },
    })

    const data = response.data || {}
    mokas.value = Array.isArray(data.rows) ? data.rows : []
    mokasBrands.value = Array.isArray(data.brands) ? data.brands : []

    if (data.tahun) {
      mokasTahun.value = { min: data.tahun.min, maks: data.tahun.maks }
    }

    if (initial) {
      mokasTahunMin.value = data.tahun?.min ?? null
      mokasLoaded.value = true
      // Pengisian awal slider tidak perlu memicu request kedua.
      mokasSkipWatch = true
    }
  } catch (err) {
    mokasError.value = err?.message || 'Data motor bekas belum bisa dimuat.'
  } finally {
    mokasLoading.value = false
    mokasFetching.value = false
  }
}

function loadMokas() {
  if (mokasLoaded.value || mokasLoading.value) return
  fetchMokas({ initial: true })
}

function openMokas(unit) {
  router.push({ name: 'consumer-mokas-detail', params: { id: String(unit.id) } })
}

function formatKm(value) {
  const number = Number(value)
  if (!Number.isFinite(number) || number <= 0) return null
  return `${number.toLocaleString('id-ID')} km`
}

// Form "Pasang iklan motor bekas" (butuh login).
function openPasangIklan() {
  router.push({ name: 'consumer-mokas-ad' })
}

watch(segment, (value) => {
  const nextQuery = { ...route.query }

  if (value === 1) nextQuery.tab = 'bekas'
  else delete nextQuery.tab

  router.replace({ query: nextQuery })

  if (value === 1) loadMokas()
})

// Filter brand/tahun: hasil berubah otomatis, dengan indikator "mengambil data".
watch([mokasBrand, mokasTahunMin], () => {
  if (mokasSkipWatch) {
    mokasSkipWatch = false
    return
  }

  if (!mokasLoaded.value) return

  clearTimeout(mokasTimer)
  mokasFetching.value = true
  mokasTimer = setTimeout(() => fetchMokas(), 350)
})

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

onMounted(() => {
  load()
  if (segment.value === 1) loadMokas()
})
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
      <p v-if="mokasError" class="alert">{{ mokasError }}</p>

      <button type="button" class="mokas-promo" @click="openPasangIklan">
        <span class="mokas-promo-copy">
          <strong>Jual motormu di THETA</strong>
          <span>Pasang iklan langsung, bisa minta taksiran dealer</span>
        </span>
        <span class="mokas-promo-cta">Pasang Iklan</span>
      </button>

      <div v-if="mokasBrands.length" class="store-filter mokas-filter" role="tablist" aria-label="Filter brand">
        <button
          type="button"
          class="store-chip"
          :class="{ active: mokasBrand === null }"
          @click="mokasBrand = null"
        >
          Semua
        </button>
        <button
          v-for="brand in mokasBrands"
          :key="brand.nama"
          type="button"
          class="store-chip"
          :class="{ active: mokasBrand === brand.nama }"
          @click="mokasBrand = brand.nama"
        >
          {{ brand.nama }}
          <span class="store-chip-count">{{ brand.total }}</span>
        </button>
      </div>

      <div v-if="mokasTahun.min !== null" class="mokas-year">
        <div class="mokas-year-head">
          <span>Tahun</span>
          <strong>
            {{ mokasTahunMin <= mokasTahun.min ? 'Semua tahun' : `${mokasTahunMin} ke atas` }}
          </strong>
        </div>
        <input
          v-model.number="mokasTahunMin"
          class="store-range"
          type="range"
          :min="mokasTahun.min"
          :max="mokasTahun.maks"
          step="1"
          aria-label="Tahun minimum"
        />
        <div class="mokas-year-labels">
          <span>{{ mokasTahun.min }}</span>
          <span>{{ mokasTahun.maks }}</span>
        </div>
      </div>

      <p v-if="mokasFetching" class="mokas-fetching">
        <span class="mokas-dot" aria-hidden="true"></span> Mengambil data motor bekas...
      </p>

      <div v-if="mokasLoading" class="theta-loading">Memuat motor bekas...</div>

      <template v-else>
        <section v-if="mokas.length" class="store-grid" :class="{ 'is-loading': mokasFetching }">
          <button
            v-for="unit in mokas"
            :key="unit.id"
            type="button"
            class="store-card"
            @click="openMokas(unit)"
          >
            <span class="store-thumb">
              <img v-if="unit.gambar" :src="unit.gambar" :alt="unit.nama" loading="lazy" />
              <Bike v-else :size="26" :stroke-width="1.6" />
            </span>
            <span class="store-card-body">
              <strong class="store-name">{{ unit.nama }}</strong>
              <span v-if="unit.is_mine" class="store-mine-badge">Motor Anda</span>
              <span class="store-price" :class="{ muted: !unit.harga_tersedia }">
                {{ unit.harga_tersedia ? formatPrice(unit.harga) : 'Hubungi dealer' }}
              </span>
              <span class="store-meta">
                <span class="store-badge">{{ unit.merek || '—' }}</span>
                <span class="store-stock">{{ unit.tahun || '—' }} · {{ unit.warna || 'Warna tidak dicatat' }}</span>
                <span v-if="formatKm(unit.km)" class="store-stock">{{ formatKm(unit.km) }}</span>
              </span>
            </span>
          </button>
        </section>

        <div v-else class="theta-empty-card theta-used-card">
          <Bike :size="30" />
          <strong>Tidak ada unit yang cocok</strong>
          <span>Coba ganti brand atau turunkan batas tahun.</span>
          <button
            class="theta-outline-button"
            type="button"
            @click="mokasBrand = null; mokasTahunMin = mokasTahun.min"
          >
            Reset filter
          </button>
        </div>
      </template>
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

<style scoped>
.store-mine-badge {
  align-self: flex-start;
  display: inline-flex;
  margin: 1px 0 2px;
  padding: 2px 8px;
  border-radius: 999px;
  background: #e8f7ee;
  color: #15803d;
  font-size: 10.5px;
  font-weight: 700;
}
</style>
