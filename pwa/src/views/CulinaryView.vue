<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Plus } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { getPosition } from '../lib/geo'

const router = useRouter()
const route = useRoute()

const seg = ref(route.query.seg === 'tempat' ? 'tempat' : 'menu')
const activeType = ref(typeof route.query.type === 'string' ? route.query.type : 'semua')
const sort = ref(typeof route.query.sort === 'string' ? route.query.sort : 'banyak')

const types = ref([])
const items = ref([])
const meta = ref(null)
const page = ref(1)
const location = ref(null)
const loading = ref(true)
const loadingMore = ref(false)
const error = ref('')
const notice = ref('')

let noticeTimer = null

const sortOptions = [
  { value: 'dekat', label: 'Terdekat' },
  { value: 'jauh', label: 'Terjauh' },
  { value: 'banyak', label: 'Ulasan terbanyak' },
  { value: 'sedikit', label: 'Ulasan tersedikit' },
  { value: 'tinggi', label: 'Bintang tertinggi' },
  { value: 'rendah', label: 'Bintang terendah' },
]

const hasMore = computed(() => {
  const m = meta.value
  return Boolean(m && m.page < m.last_page)
})

const locationNote = computed(() => {
  if (loading.value) return ''
  const radius = meta.value?.radius_km ?? 20
  return location.value?.isFallback
    ? 'Lokasi belum aktif — semua tempat ditampilkan. Aktifkan GPS untuk urutan terdekat.'
    : `Dalam radius ${radius} km dari lokasimu`
})

const emptyText = computed(() => (
  seg.value === 'menu'
    ? 'Belum ada menu untuk jenis ini. Jadilah yang pertama mengulas.'
    : 'Belum ada rumah makan untuk jenis ini.'
))

function fmtRating(value) {
  return Number(value || 0).toFixed(1).replace('.', ',')
}

function fmtDistance(km) {
  if (km === null || km === undefined) return ''
  return `${Number(km).toFixed(1).replace('.', ',')} km`
}

function menuMeta(item) {
  return [
    item.place?.name,
    fmtDistance(item.place?.distance_km),
    item.price_text,
  ].filter(Boolean).join(' · ')
}

function placeMeta(place) {
  return [
    fmtDistance(place.distance_km),
    `${place.review_count} ulasan`,
    `${place.menu_count} menu`,
  ].filter(Boolean).join(' · ')
}

async function loadTypes() {
  try {
    const response = await api('/culinary/types', { auth: false })
    types.value = Array.isArray(response.data) ? response.data : []
  } catch {
    // Chip jenis hanya pelengkap; daftar tetap tampil tanpa filter.
    types.value = []
  }
}

async function load(reset = true) {
  error.value = ''
  if (reset) {
    page.value = 1
    loading.value = true
  } else {
    loadingMore.value = true
  }

  try {
    const query = {
      lat: location.value?.lat,
      lng: location.value?.lng,
      sort: sort.value,
      page: page.value,
      per_page: 10,
    }
    if (activeType.value !== 'semua') query.type = activeType.value

    const path = seg.value === 'menu' ? '/culinary/menus' : '/culinary/places'
    const response = await api(path, { auth: false, query })
    const data = response.data || {}
    const rows = Array.isArray(data.items) ? data.items : []

    items.value = reset ? rows : items.value.concat(rows)
    meta.value = data.meta || null

    // Server bisa mengoreksi urutan (mis. "dekat" tanpa lokasi -> "banyak").
    if (data.meta?.sort) sort.value = data.meta.sort
  } catch (err) {
    error.value = err?.message || 'Daftar kuliner belum bisa dimuat.'
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

function syncQuery() {
  router.replace({
    query: {
      ...route.query,
      seg: seg.value,
      type: activeType.value === 'semua' ? undefined : activeType.value,
      sort: sort.value,
    },
  })
}

function changeSeg(value) {
  if (seg.value === value) return
  seg.value = value
  syncQuery()
  load(true)
}

function changeType(value) {
  if (activeType.value === value) return
  activeType.value = value
  syncQuery()
  load(true)
}

function changeSort(value) {
  if (sort.value === value) return
  sort.value = value
  syncQuery()
  load(true)
}

function loadMore() {
  if (!hasMore.value || loadingMore.value) return
  page.value += 1
  load(false)
}

function openPlace(id) {
  router.push({ name: 'consumer-culinary-place', params: { id: String(id) } })
}

function openReviewForm() {
  // Form ulasan berstruk dibangun pada tahap T6.
  notice.value = 'Form ulasan berstruk segera hadir.'
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => { notice.value = '' }, 4000)
}

onMounted(async () => {
  location.value = await getPosition()
  await Promise.all([loadTypes(), load(true)])
})
</script>

<template>
  <AppShell
    role="consumer"
    title="Kuliner"
    subtitle="Menu & rumah makan di sekitarmu"
    :show-back="false"
  >
    <template #headerTrailing>
      <button class="culinary-add" type="button" aria-label="Tulis ulasan" @click="openReviewForm">
        <Plus :size="19" :stroke-width="2.6" />
      </button>
    </template>

    <p v-if="notice" class="alert alert-warning">{{ notice }}</p>
    <p v-if="error" class="alert">{{ error }}</p>

    <div class="theta-segmented" role="tablist" aria-label="Jenis daftar kuliner">
      <button :class="{ active: seg === 'menu' }" type="button" @click="changeSeg('menu')">Menu</button>
      <button :class="{ active: seg === 'tempat' }" type="button" @click="changeSeg('tempat')">Rumah Makan</button>
    </div>

    <div v-if="types.length" class="store-filter" role="tablist" aria-label="Jenis tempat">
      <button
        v-for="type in types"
        :key="type.value"
        type="button"
        class="store-chip"
        :class="{ active: activeType === type.value }"
        @click="changeType(type.value)"
      >
        {{ type.label }}
        <span class="store-chip-count">{{ type.count }}</span>
      </button>
    </div>

    <div class="culinary-sort">
      <span class="culinary-sort-label">Urutkan</span>
      <div class="culinary-sort-row">
        <button
          v-for="option in sortOptions"
          :key="option.value"
          type="button"
          class="culinary-sort-chip"
          :class="{ active: sort === option.value }"
          @click="changeSort(option.value)"
        >
          {{ option.label }}
        </button>
      </div>
    </div>

    <p class="culinary-note">{{ locationNote }}</p>

    <div v-if="loading" class="theta-loading">Memuat kuliner...</div>

    <template v-else>
      <div v-if="!items.length" class="theta-empty-card">
        <strong>Belum ada data</strong>
        <span>{{ emptyText }}</span>
      </div>

      <div v-else class="culinary-list">
        <template v-if="seg === 'menu'">
          <button
            v-for="item in items"
            :key="item.id"
            type="button"
            class="culinary-menu-card"
            @click="openPlace(item.place?.id)"
          >
            <span class="culinary-thumb" :style="{ background: item.place?.color || '#5B6878' }">
              <img v-if="item.photo" :src="item.photo" :alt="item.menu_name" loading="lazy" />
              <span class="culinary-thumb-star">★ {{ fmtRating(item.rating) }}</span>
            </span>
            <span class="culinary-menu-body">
              <span class="culinary-badge">{{ item.place?.type_label }}</span>
              <span class="culinary-menu-name">{{ item.menu_name }}</span>
              <span class="culinary-menu-meta">{{ menuMeta(item) }}</span>
              <span class="culinary-menu-reviews">{{ item.review_count }} ulasan berstruk</span>
            </span>
          </button>
        </template>

        <template v-else>
          <button
            v-for="place in items"
            :key="place.id"
            type="button"
            class="culinary-place-card"
            @click="openPlace(place.id)"
          >
            <span class="culinary-avatar" :style="{ background: place.color }">{{ place.initial }}</span>
            <span class="culinary-place-body">
              <span class="culinary-place-tags">
                <span class="culinary-badge">{{ place.type_label }}</span>
                <span v-if="place.is_group_partner" class="culinary-group">MITRA GRUP</span>
              </span>
              <span class="culinary-place-name">{{ place.name }}</span>
              <span class="culinary-place-meta">{{ placeMeta(place) }}</span>
            </span>
            <span class="culinary-place-rating">★ {{ fmtRating(place.rating) }}</span>
          </button>
        </template>
      </div>

      <button
        v-if="hasMore"
        type="button"
        class="theta-outline-button culinary-more"
        :disabled="loadingMore"
        @click="loadMore"
      >
        {{ loadingMore ? 'Memuat...' : 'Muat lebih banyak' }}
      </button>
    </template>
  </AppShell>
</template>

<style scoped>
.culinary-add {
  display: grid;
  width: 38px;
  height: 38px;
  place-items: center;
  border: 0;
  border-radius: 50%;
  background: var(--navy);
  color: #fff;
}

/* Jarak antara segmen Menu/Rumah Makan dan baris chip jenis. */
.theta-segmented {
  margin-bottom: 14px;
}

.store-filter {
  margin-top: 0;
}

.culinary-sort {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 10px;
}

.culinary-sort-label {
  flex: 0 0 auto;
  color: var(--muted);
  font-size: 11px;
  font-weight: 700;
}

.culinary-sort-row {
  display: flex;
  min-width: 0;
  flex: 1;
  gap: 6px;
  overflow-x: auto;
  padding-bottom: 2px;
  scrollbar-width: none;
}

.culinary-sort-row::-webkit-scrollbar {
  display: none;
}

.culinary-sort-chip {
  flex: 0 0 auto;
  padding: 6px 11px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: #fff;
  color: var(--text);
  font-size: 11.5px;
  font-weight: 700;
  white-space: nowrap;
}

.culinary-sort-chip.active {
  border-color: var(--navy);
  background: var(--navy);
  color: #fff;
}

.culinary-note {
  margin: 10px 0 0;
  color: var(--muted);
  font-size: 11px;
}

.culinary-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 12px;
}

.culinary-menu-card,
.culinary-place-card {
  display: flex;
  width: 100%;
  align-items: center;
  gap: 12px;
  padding: 12px;
  border: 1px solid var(--line);
  border-radius: 18px;
  background: #fff;
  text-align: left;
}

.culinary-thumb {
  position: relative;
  display: flex;
  width: 72px;
  height: 72px;
  flex: 0 0 auto;
  align-items: flex-end;
  overflow: hidden;
  border-radius: 16px;
  padding: 6px;
}

.culinary-thumb img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.culinary-thumb-star {
  position: relative;
  border-radius: 6px;
  background: #fff;
  padding: 1px 5px;
  color: var(--text);
  font-size: 10.5px;
  font-weight: 800;
}

.culinary-menu-body,
.culinary-place-body {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 2px;
}

.culinary-badge {
  align-self: flex-start;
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

.culinary-place-tags {
  display: flex;
  align-items: center;
  gap: 5px;
}

.culinary-menu-name,
.culinary-place-name {
  color: var(--text);
  font-size: 14.5px;
  font-weight: 800;
  line-height: 1.25;
}

.culinary-menu-meta,
.culinary-place-meta {
  color: var(--muted);
  font-size: 11.5px;
  line-height: 1.4;
}

.culinary-menu-reviews {
  color: var(--success);
  font-size: 11px;
  font-weight: 600;
}

.culinary-avatar {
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

.culinary-place-rating {
  flex: 0 0 auto;
  color: #c25e0a;
  font-size: 14px;
  font-weight: 800;
}

.culinary-more {
  width: 100%;
  margin-top: 12px;
}
</style>
