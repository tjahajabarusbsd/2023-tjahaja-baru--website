<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ChevronRight, ExternalLink, Shirt } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const router = useRouter()
const loading = ref(true)
const error = ref('')
const items = ref([])
const categories = ref([])
const activeCategory = ref(null)

function formatRupiah(value) {
  return `Rp ${Number(value || 0).toLocaleString('id-ID')}`
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api('/apparels', {
      auth: false,
      query: { apparel_category_id: activeCategory.value },
    })
    items.value = Array.isArray(response.data?.items) ? response.data.items : []
    categories.value = Array.isArray(response.data?.categories) ? response.data.categories : []
  } catch (err) {
    error.value = err?.message || 'Katalog apparel belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

function selectCategory(id) {
  if (activeCategory.value === id) return
  activeCategory.value = id
  load()
}

function openDetail(item) {
  router.push({ name: 'consumer-apparel-detail', params: { id: String(item.id) } })
}

onMounted(load)
</script>

<template>
  <AppShell title="Apparel" subtitle="Pakaian & perlengkapan riding resmi" hide-nav>
    <p v-if="error" class="alert">{{ error }}</p>

    <div class="store-filter" role="tablist" aria-label="Kategori apparel">
      <button
        type="button"
        class="store-chip"
        :class="{ active: activeCategory === null }"
        @click="selectCategory(null)"
      >
        Semua
      </button>
      <button
        v-for="category in categories"
        :key="category.id"
        type="button"
        class="store-chip"
        :class="{ active: activeCategory === category.id }"
        @click="selectCategory(category.id)"
      >
        {{ category.name }}
        <span class="store-chip-count">{{ category.total }}</span>
      </button>
    </div>

    <div v-if="loading" class="theta-loading">Memuat apparel...</div>

    <template v-else>
      <section v-if="items.length" class="store-grid">
        <button
          v-for="item in items"
          :key="item.id"
          type="button"
          class="store-card"
          @click="openDetail(item)"
        >
          <span class="store-thumb">
            <img v-if="item.image" :src="item.image" :alt="item.name" loading="lazy" />
            <Shirt v-else :size="26" :stroke-width="1.6" />
          </span>
          <span class="store-card-body">
            <strong class="store-name">{{ item.name }}</strong>
            <span class="store-price">{{ formatRupiah(item.price) }}</span>
            <span class="store-meta">
              <span class="store-badge">{{ item.category_name || 'Umum' }}</span>
              <span class="store-stock" :class="{ empty: !item.in_stock }">
                {{ item.in_stock ? `Stok ${item.stock}` : 'Stok habis' }}
              </span>
            </span>
          </span>
        </button>
      </section>

      <div v-else class="theta-empty-card store-empty">
        <Shirt :size="30" />
        <strong>Belum ada apparel</strong>
        <span>Kategori ini belum memiliki apparel. Coba pilih kategori lain.</span>
        <button
          v-if="activeCategory !== null"
          class="theta-outline-button"
          type="button"
          @click="selectCategory(null)"
        >
          Lihat semua apparel <ChevronRight :size="15" />
        </button>
      </div>

      <a
        class="store-more"
        href="https://www.yamaha-motor.co.id/part-accessories/apparel/"
        target="_blank"
        rel="noopener noreferrer"
      >
        <span class="store-more-copy">
          <strong>Tidak ada di daftar?</strong>
          <span>Katalog ini masih contoh. Lihat koleksi apparel resmi Yamaha selengkapnya di situs resmi.</span>
        </span>
        <span class="store-more-link">Cek katalog resmi <ExternalLink :size="14" /></span>
      </a>
    </template>
  </AppShell>
</template>
