<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { MapPin } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { getPosition } from '../lib/geo'

const route = useRoute()

const place = ref(null)
const menus = ref([])
const reviews = ref([])
const reviewsTotal = ref(0)
const loading = ref(true)
const error = ref('')
const notice = ref('')

let noticeTimer = null

const hasAspects = computed(() => (place.value?.aspects || []).some((aspect) => aspect.value !== null))

const subtitle = computed(() => {
  if (!place.value) return 'Menu, harga, dan ulasan berstruk'
  return [place.value.type_label, distanceText(place.value.distance_km)].filter(Boolean).join(' · ')
})

function fmtRating(value) {
  if (value === null || value === undefined) return '—'
  return Number(value).toFixed(1).replace('.', ',')
}

function distanceText(km) {
  if (km === null || km === undefined) return ''
  return `${Number(km).toFixed(1).replace('.', ',')} km`
}

function aspectWidth(aspect) {
  return aspect.percent === null ? '0%' : `${aspect.percent}%`
}

async function load() {
  loading.value = true
  error.value = ''

  try {
    const position = await getPosition()
    const response = await api(`/culinary/places/${route.params.id}`, {
      auth: false,
      query: { lat: position.lat, lng: position.lng },
    })
    const data = response.data || {}

    place.value = data.place || null
    menus.value = Array.isArray(data.menus) ? data.menus : []
    reviews.value = Array.isArray(data.reviews) ? data.reviews : []
    reviewsTotal.value = Number(data.reviews_total || 0)
  } catch (err) {
    error.value = err?.message || 'Detail tempat belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

function openReviewForm() {
  // Form ulasan berstruk dibangun pada tahap T6.
  notice.value = 'Form ulasan berstruk segera hadir.'
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => { notice.value = '' }, 4000)
}

onMounted(load)
</script>

<template>
  <AppShell
    role="consumer"
    :title="place?.name || 'Rumah Makan'"
    :subtitle="subtitle"
    hide-nav
  >
    <p v-if="notice" class="alert alert-warning">{{ notice }}</p>
    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="loading" class="theta-loading">Memuat tempat...</div>

    <template v-else-if="place">
      <div class="culinary-hero">
        <span class="culinary-hero-avatar" :style="{ background: place.color }">{{ place.initial }}</span>
        <span class="culinary-hero-body">
          <span class="culinary-hero-tags">
            <span class="culinary-badge">{{ place.type_label }}</span>
            <span v-if="place.is_group_partner" class="culinary-group">MITRA GRUP</span>
          </span>
          <strong>{{ place.name }}</strong>
          <span class="culinary-hero-meta">{{ [place.kota, distanceText(place.distance_km)].filter(Boolean).join(' · ') }}</span>
          <span v-if="place.address" class="culinary-hero-address">{{ place.address }}</span>
        </span>
        <span class="culinary-hero-rating">★ {{ fmtRating(place.rating) }}</span>
      </div>

      <div v-if="place.maps_url" class="culinary-actions">
        <a class="theta-outline-button" :href="place.maps_url" target="_blank" rel="noopener">
          <MapPin :size="15" /> Buka di Maps
        </a>
      </div>

      <section class="culinary-card">
        <div class="culinary-card-head">
          <strong>Penilaian tempat</strong>
          <span>({{ place.review_count }} ulasan)</span>
        </div>

        <p v-if="!hasAspects" class="culinary-muted">Belum ada penilaian tempat dari ulasan berstruk.</p>

        <template v-else>
          <div v-for="aspect in place.aspects" :key="aspect.key" class="culinary-aspect">
            <span class="culinary-aspect-label">{{ aspect.label }}</span>
            <span class="culinary-aspect-bar">
              <span class="culinary-aspect-fill" :style="{ width: aspectWidth(aspect) }"></span>
            </span>
            <b>{{ fmtRating(aspect.value) }}</b>
          </div>
        </template>
      </section>

      <p class="culinary-section-label">MENU DAN HARGA</p>
      <section class="culinary-card culinary-menu-list">
        <div v-for="menu in menus" :key="menu.id" class="culinary-menu-row">
          <img v-if="menu.photo" class="culinary-menu-photo" :src="menu.photo" :alt="menu.menu_name" loading="lazy" />
          <span class="culinary-menu-copy">
            <strong>{{ menu.menu_name }}</strong>
            <span class="culinary-muted">{{ menu.price_note }}</span>
          </span>
          <span class="culinary-menu-price">
            <b>{{ menu.price_text || 'Belum ada harga' }}</b>
            <span v-if="menu.rating">★ {{ fmtRating(menu.rating) }} ({{ menu.review_count }})</span>
          </span>
        </div>
        <p v-if="!menus.length" class="culinary-muted">Belum ada menu yang terverifikasi dari struk.</p>
        <p class="culinary-footnote">
          Harga dari laporan struk pengguna terbaru. Bisa berbeda dengan harga di tempat.
        </p>
      </section>

      <div class="culinary-reviews-head">
        <strong>Ulasan pembeli</strong>
        <span>{{ reviewsTotal }} ulasan</span>
      </div>

      <div v-if="reviews.length" class="culinary-reviews">
        <article v-for="review in reviews" :key="review.id" class="culinary-review">
          <header>
            <strong>{{ review.user }}</strong>
            <span v-if="review.rating" class="culinary-review-rating">★ {{ fmtRating(review.rating) }}</span>
            <time>{{ review.date }}</time>
          </header>
          <p v-if="review.comment">{{ review.comment }}</p>
          <div v-if="review.menus?.length" class="culinary-review-menus">
            <span v-for="menu in review.menus" :key="menu.name">★ {{ fmtRating(menu.rating) }} {{ menu.name }}</span>
          </div>
        </article>
      </div>
      <div v-else class="theta-empty-card">
        <strong>Belum ada ulasan</strong>
        <span>Ulasan berstruk yang disetujui admin akan tampil di sini.</span>
      </div>

      <button type="button" class="theta-primary-button culinary-cta" @click="openReviewForm">
        Ulas tempat dan menu ini
      </button>
    </template>
  </AppShell>
</template>

<style scoped>
.culinary-hero {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 14px;
  border: 1px solid var(--line);
  border-radius: 18px;
  background: #fff;
}

.culinary-hero-avatar {
  display: grid;
  width: 56px;
  height: 56px;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 16px;
  color: #fff;
  font-size: 17px;
  font-weight: 800;
}

.culinary-hero-body {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 2px;
}

.culinary-hero-body strong {
  font-size: 16px;
  font-weight: 800;
}

.culinary-hero-tags {
  display: flex;
  align-items: center;
  gap: 5px;
}

.culinary-badge {
  border-radius: 6px;
  background: var(--accent-soft);
  padding: 2px 6px;
  color: #8a4b0b;
  font-size: 9.5px;
  font-weight: 800;
  letter-spacing: 0.3px;
  text-transform: uppercase;
}

.culinary-group {
  border: 1px solid #dbe6f7;
  border-radius: 6px;
  background: #f2f6fd;
  padding: 1px 5px;
  color: var(--navy);
  font-size: 9px;
  font-weight: 800;
  letter-spacing: 0.3px;
}

.culinary-hero-meta,
.culinary-hero-address {
  color: var(--muted);
  font-size: 11.5px;
  line-height: 1.45;
}

.culinary-hero-rating {
  flex: 0 0 auto;
  color: #c25e0a;
  font-size: 18px;
  font-weight: 800;
}

.culinary-actions {
  margin-top: 10px;
}

.culinary-actions .theta-outline-button {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.culinary-card {
  margin-top: 12px;
  padding: 12px 14px;
  border: 1px solid var(--line);
  border-radius: 18px;
  background: #fff;
}

.culinary-card-head {
  display: flex;
  align-items: baseline;
  gap: 6px;
  margin-bottom: 8px;
}

.culinary-card-head strong {
  font-size: 13.5px;
  font-weight: 800;
}

.culinary-card-head span {
  color: var(--muted);
  font-size: 11.5px;
}

.culinary-aspect {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 4px 0;
  font-size: 12px;
}

.culinary-aspect-label {
  width: 118px;
  flex: 0 0 auto;
  color: var(--muted);
}

.culinary-aspect-bar {
  height: 8px;
  flex: 1;
  overflow: hidden;
  border-radius: 4px;
  background: #edeff2;
}

.culinary-aspect-fill {
  display: block;
  height: 8px;
  border-radius: 4px;
  background: var(--accent);
}

.culinary-section-label {
  margin: 16px 0 0;
  color: var(--muted);
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.5px;
}

.culinary-menu-list {
  padding: 4px 14px;
}

.culinary-menu-row {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 0;
  border-bottom: 1px solid #edeff2;
}

.culinary-menu-row:last-of-type {
  border-bottom: 0;
}

.culinary-menu-photo {
  width: 44px;
  height: 44px;
  flex: 0 0 auto;
  border-radius: 10px;
  object-fit: cover;
}

.culinary-menu-copy {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 1px;
}

.culinary-menu-copy strong {
  font-size: 13.5px;
  font-weight: 700;
}

.culinary-menu-price {
  display: flex;
  flex: 0 0 auto;
  flex-direction: column;
  align-items: flex-end;
  gap: 1px;
}

.culinary-menu-price b {
  font-size: 13px;
  font-weight: 800;
}

.culinary-menu-price span {
  color: #c25e0a;
  font-size: 11.5px;
  font-weight: 700;
}

.culinary-footnote {
  margin: 8px 0 10px;
  color: var(--muted);
  font-size: 10.5px;
  line-height: 1.45;
}

.culinary-muted {
  color: var(--muted);
  font-size: 11.5px;
  line-height: 1.45;
}

.culinary-reviews-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  margin: 18px 0 8px;
}

.culinary-reviews-head strong {
  font-size: 14px;
  font-weight: 800;
}

.culinary-reviews-head span {
  color: var(--muted);
  font-size: 11.5px;
}

.culinary-reviews {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.culinary-review {
  padding: 12px 14px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: #fff;
}

.culinary-review header {
  display: flex;
  align-items: baseline;
  gap: 8px;
}

.culinary-review header strong {
  font-size: 12.5px;
  font-weight: 700;
}

.culinary-review-rating {
  color: #c25e0a;
  font-size: 12px;
  font-weight: 800;
}

.culinary-review time {
  margin-left: auto;
  color: var(--muted);
  font-size: 10.5px;
}

.culinary-review p {
  margin: 6px 0 0;
  color: var(--text);
  font-size: 12.5px;
  line-height: 1.5;
}

.culinary-review-menus {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin-top: 8px;
}

.culinary-review-menus span {
  border-radius: 6px;
  background: #f4f6fa;
  padding: 2px 6px;
  color: var(--muted);
  font-size: 10.5px;
  font-weight: 600;
}

.culinary-cta {
  width: 100%;
  margin-top: 14px;
}
</style>
