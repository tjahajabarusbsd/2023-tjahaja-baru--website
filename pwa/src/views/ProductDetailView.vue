<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Bike, Check, ChevronDown, ChevronUp, ShoppingBag, Sparkles } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { session } from '../lib/session'

const route = useRoute()
const router = useRouter()
const product = ref(null)
const loading = ref(true)
const error = ref('')
const openSpec = ref(0)
const selectedGroupIndex = ref(0)
const selectedColorIndex = ref(0)

const variants = computed(() => product.value?.variants || [])
const features = computed(() => product.value?.features || [])
const specifications = computed(() => product.value?.specification || [])
const selectedGroup = computed(() => variants.value[selectedGroupIndex.value] || variants.value[0] || null)
const colors = computed(() => selectedGroup.value?.products || [])
const selectedColor = computed(() => colors.value[selectedColorIndex.value] || colors.value[0] || null)
const heroImage = computed(() => selectedColor.value?.image || '')
const price = computed(() => selectedColor.value?.price || '')
const selectedVariantName = computed(() => selectedGroup.value?.variant_name || product.value?.group_name || '')
const selectedColorName = computed(() => selectedColor.value?.color_name || 'Pilih warna')
const selectedPrice = computed(() => price.value)

function formatPrice(value) {
  const number = Number(String(value ?? '').replace(/[^\d]/g, ''))
  if (!number) return value || 'Harga belum tersedia'
  return `Rp ${number.toLocaleString('id-ID')}`
}

function selectGroup(index) {
  if (index === selectedGroupIndex.value) return
  selectedGroupIndex.value = index
  selectedColorIndex.value = 0
}

function selectColor(index) {
  selectedColorIndex.value = index
}

function openOrder() {
  if (!selectedColor.value) return
  const orderRoute = {
    name: 'consumer-motor-order',
    params: { id: product.value?.group_id || route.params.id },
    query: {
      variant_id: String(selectedColor.value.variant_id),
      model: selectedVariantName.value,
      color: selectedColorName.value,
      price: selectedPrice.value,
      image: heroImage.value || '',
    },
  }
  if (!session.token) {
    router.push({ name: 'login', query: { redirect: router.resolve(orderRoute).fullPath } })
    return
  }
  router.push(orderRoute)
}

function openCreditSimulation() {
  if (!selectedColor.value) return
  router.push({
    name: 'consumer-motor-credit',
    params: { id: product.value?.group_id || route.params.id },
    query: {
      variant_id: String(selectedColor.value.variant_id),
      model: selectedVariantName.value,
      color: selectedColorName.value,
      price: selectedPrice.value,
    },
  })
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api(`/products/${route.params.id}`, { auth: false })
    product.value = response.data || null
    selectedGroupIndex.value = 0
    selectedColorIndex.value = 0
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
        <img v-if="heroImage" :src="heroImage" :alt="`${product.group_name} ${selectedColorName}`" />
        <Bike v-else :size="54" />
      </div>

      <div class="product-detail-heading">
        <div>
          <small class="theta-label">MOTOR BARU · YAMAHA</small>
          <h2>{{ product.group_name }}</h2>
          <strong>{{ formatPrice(selectedPrice) }}</strong>
        </div>
        <span class="theta-pill">Katalog</span>
      </div>

      <div v-if="variants.length" class="product-variants">
        <h3>Pilih tipe motor</h3>
        <div class="product-variant-row">
          <button
            v-for="(variant, index) in variants"
            :key="variant.variant_name || index"
            type="button"
            class="product-variant-name"
            :class="{ selected: selectedGroupIndex === index }"
            @click="selectGroup(index)"
          >
            {{ variant.variant_name }}
          </button>
        </div>
      </div>

      <div v-if="colors.length" class="product-colors">
        <div class="product-colors-head">
          <h3>Pilih warna</h3>
          <span>{{ selectedColorName }}</span>
        </div>
        <div class="product-color-row">
          <button
            v-for="(color, index) in colors"
            :key="color.variant_id"
            type="button"
            class="product-color"
            :class="{ selected: selectedColorIndex === index }"
            :style="{ background: color.color_code || '#E3E6EB' }"
            :aria-label="color.color_name"
            :title="`${color.color_name || ''} · ${formatPrice(color.price)}`"
            @click="selectColor(index)"
          >
            <span aria-hidden="true"></span>
          </button>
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
        <button class="theta-primary-button" type="button" @click="openOrder">
          <ShoppingBag :size="16" /> Pesan Sekarang
        </button>
        <button class="theta-outline-button" type="button" @click="openCreditSimulation">
          <Sparkles :size="16" /> Simulasi Kredit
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
