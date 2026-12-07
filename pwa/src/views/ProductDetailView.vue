<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Bike, Check, ChevronDown, ChevronUp, Store } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const route = useRoute()
const router = useRouter()
const product = ref(null)
const loading = ref(true)
const error = ref('')
const openSpec = ref(0)

const variants = computed(() => product.value?.variants || [])
const features = computed(() => product.value?.features || [])
const specifications = computed(() => product.value?.specification || [])
const firstVariant = computed(() => variants.value[0]?.products?.[0] || null)
const heroImage = computed(() => firstVariant.value?.image || '')
const price = computed(() => firstVariant.value?.price || '')

function formatPrice(value) {
  const number = Number(String(value ?? '').replace(/[^\d]/g, ''))
  if (!number) return value || 'Harga belum tersedia'
  return `Rp ${number.toLocaleString('id-ID')}`
}

function openSoon(title, headline) {
  router.push({ path: '/consumer/soon', query: { title, headline } })
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api(`/products/${route.params.id}`, { auth: false })
    product.value = response.data || null
  } catch (err) {
    error.value = err?.message || 'Detail motor belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <AppShell
    role="consumer"
    :title="product?.group_name || 'Detail Motor'"
    subtitle="Spesifikasi dan varian resmi"
    hide-nav
  >
    <p v-if="error" class="alert">{{ error }}</p>
    <div v-if="loading" class="theta-loading">Memuat detail motor...</div>

    <template v-else-if="product">
      <div class="product-detail-hero">
        <img v-if="heroImage" :src="heroImage" :alt="product.group_name" />
        <Bike v-else :size="54" />
      </div>

      <div class="product-detail-heading">
        <div>
          <small class="theta-label">MOTOR BARU · YAMAHA</small>
          <h2>{{ product.group_name }}</h2>
          <strong>{{ formatPrice(price) }}</strong>
        </div>
        <span class="theta-pill">Katalog</span>
      </div>

      <div v-if="variants.length" class="product-variants">
        <h3>Varian warna</h3>
        <div class="product-variant-row">
          <div v-for="variant in variants" :key="variant.variant_name" class="product-variant">
            <span class="product-variant-name">{{ variant.variant_name }}</span>
            <div class="product-color-row">
              <span
                v-for="color in variant.products"
                :key="color.variant_id"
                class="product-color"
                :style="{ background: color.color_code || '#E3E6EB' }"
                :title="`${color.color_name || ''} · ${formatPrice(color.price)}`"
              ></span>
            </div>
          </div>
        </div>
      </div>

      <div v-if="features.length" class="product-features">
        <h3>Fitur unggulan</h3>
        <div v-for="feature in features" :key="feature.title" class="product-feature">
          <img v-if="feature.image" :src="feature.image" :alt="feature.title" loading="lazy" />
          <div>
            <strong>{{ feature.title }}</strong>
            <p>{{ feature.description }}</p>
          </div>
        </div>
      </div>

      <div v-if="specifications.length" class="product-specs">
        <h3>Spesifikasi</h3>
        <div v-for="(section, index) in specifications" :key="section.title" class="product-spec-group">
          <button type="button" @click="openSpec = openSpec === index ? -1 : index">
            <span>{{ section.title }}</span>
            <ChevronUp v-if="openSpec === index" :size="16" />
            <ChevronDown v-else :size="16" />
          </button>
          <div v-if="openSpec === index" class="product-spec-list">
            <div v-for="(value, key) in section.data" :key="key">
              <span>{{ key }}</span>
              <strong>{{ value || '-' }}</strong>
            </div>
          </div>
        </div>
      </div>

      <div class="product-detail-actions">
        <button class="theta-primary-button" type="button" @click="openSoon('Simulasi Kredit', 'Simulasi kredit segera hadir')">
          Simulasi Kredit
        </button>
        <button class="theta-outline-button" type="button" @click="openSoon('Hubungi Dealer', 'Fitur hubungi dealer segera hadir')">
          <Store :size="16" /> Hubungi Dealer
        </button>
      </div>
    </template>

    <div v-else class="theta-empty-card">
      <Bike :size="34" />
      <strong>Detail motor tidak ditemukan</strong>
      <span>Coba kembali ke katalog motor.</span>
      <router-link class="theta-outline-button" to="/consumer/motor"><Check :size="16" /> Kembali ke Katalog</router-link>
    </div>
  </AppShell>
</template>
