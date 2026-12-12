<script setup>
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { ChevronRight, UtensilsCrossed } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const items = ref([])
const meta = ref(null)
const loading = ref(true)
const loadingMore = ref(false)
const error = ref('')

const STATUS_STYLE = {
  pending: { label: 'Menunggu pengecekan', className: 'pending' },
  approved: { label: 'Disetujui', className: 'approved' },
  rejected: { label: 'Ditolak', className: 'rejected' },
}

function statusOf(row) {
  return STATUS_STYLE[row.status] || { label: row.status_label || row.status, className: 'pending' }
}

function fmtRating(value) {
  if (value === null || value === undefined) return '—'
  return Number(value).toFixed(1).replace('.', ',')
}

async function load(reset = true) {
  if (reset) {
    loading.value = true
    meta.value = null
  } else {
    loadingMore.value = true
  }

  error.value = ''

  try {
    const page = reset ? 1 : (meta.value?.page || 1) + 1
    const response = await api('/culinary/reviews/mine', { query: { page, per_page: 10 } })
    const data = response.data || {}
    const rows = Array.isArray(data.items) ? data.items : []

    items.value = reset ? rows : items.value.concat(rows)
    meta.value = data.meta || null
  } catch (err) {
    error.value = err?.message || 'Ulasan belum bisa dimuat.'
  } finally {
    loading.value = false
    loadingMore.value = false
  }
}

function muatLagi() {
  if (loadingMore.value) return
  load(false)
}

onMounted(load)
</script>

<template>
  <AppShell role="consumer" title="Ulasan Kuliner Saya" subtitle="Status pengecekan dan Point" hide-nav>
    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="loading" class="theta-loading">Memuat ulasan...</div>

    <template v-else>
      <div v-if="!items.length" class="theta-empty-card">
        <strong>Belum ada ulasan kuliner</strong>
        <span>Ulas menu favoritmu dengan foto struk, dapatkan Point setelah disetujui admin.</span>
        <RouterLink class="theta-primary-button" to="/consumer/kuliner">Cari tempat makan</RouterLink>
      </div>

      <div v-else class="my-review-list">
        <article v-for="row in items" :key="row.id" class="my-review-card">
          <header>
            <span class="my-review-avatar" :style="{ background: row.place?.color || '#5B6878' }">
              {{ row.place?.initial || '?' }}
            </span>
            <span class="my-review-place">
              <strong>{{ row.place?.name || 'Tempat kuliner' }}</strong>
              <span>{{ row.place?.type_label }} · {{ row.receipt_date }}</span>
            </span>
            <span class="my-review-status" :class="statusOf(row).className">{{ statusOf(row).label }}</span>
          </header>

          <p v-if="row.comment" class="my-review-comment">{{ row.comment }}</p>

          <div v-if="row.menus?.length" class="my-review-menus">
            <span v-for="menu in row.menus" :key="menu.name" class="my-review-menu">
              ★ {{ fmtRating(menu.rating) }} {{ menu.name }}
              <em v-if="menu.price">{{ menu.price }}</em>
            </span>
          </div>

          <p v-if="row.status === 'rejected' && row.reject_reason" class="my-review-reason">
            Alasan: {{ row.reject_reason }}
          </p>

          <footer>
            <span v-if="row.status === 'approved'" class="my-review-points">+{{ row.points_awarded }} Point masuk</span>
            <span v-else-if="row.status === 'pending'" class="my-review-pending">
              Estimasi {{ row.points_estimate }} Point, menunggu admin
            </span>
            <span v-else class="my-review-none">Tidak ada Point</span>
          </footer>
        </article>
      </div>

      <button
        v-if="meta && meta.page < meta.last_page"
        type="button"
        class="theta-outline-button my-review-more"
        :disabled="loadingMore"
        @click="muatLagi"
      >{{ loadingMore ? 'Memuat...' : 'Muat lebih banyak' }}</button>

      <RouterLink class="my-review-cta" to="/consumer/kuliner">
        <span class="my-review-cta-icon"><UtensilsCrossed :size="18" /></span>
        <span>Ulas menu lain</span>
        <ChevronRight :size="17" />
      </RouterLink>
    </template>
  </AppShell>
</template>

<style scoped>
.my-review-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.my-review-card {
  padding: 12px 14px;
  border: 1px solid var(--line);
  border-radius: 16px;
  background: #fff;
}

.my-review-card header {
  display: flex;
  align-items: center;
  gap: 10px;
}

.my-review-avatar {
  display: grid;
  width: 38px;
  height: 38px;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 12px;
  color: #fff;
  font-size: 13px;
  font-weight: 800;
}

.my-review-place {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 1px;
}

.my-review-place strong {
  font-size: 13px;
  font-weight: 800;
}

.my-review-place span {
  color: var(--muted);
  font-size: 10.5px;
}

.my-review-status {
  flex: 0 0 auto;
  border-radius: 999px;
  padding: 3px 8px;
  font-size: 9.5px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.3px;
}

.my-review-status.pending {
  background: #fff3e6;
  color: #8a4b0b;
}

.my-review-status.approved {
  background: #e4f3eb;
  color: #1e7a4c;
}

.my-review-status.rejected {
  background: #fdeceb;
  color: #b3261e;
}

.my-review-comment {
  margin: 8px 0 0;
  color: var(--text);
  font-size: 12px;
  line-height: 1.5;
}

.my-review-menus {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin-top: 8px;
}

.my-review-menu {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  border-radius: 7px;
  background: #f4f6fa;
  padding: 3px 7px;
  color: var(--muted);
  font-size: 10.5px;
  font-weight: 600;
}

.my-review-menu em {
  color: var(--text);
  font-style: normal;
  font-weight: 700;
}

.my-review-reason {
  margin: 8px 0 0;
  border-radius: 8px;
  background: #fdeceb;
  padding: 7px 9px;
  color: #b3261e;
  font-size: 11px;
  line-height: 1.45;
}

.my-review-card footer {
  margin-top: 8px;
  font-size: 11px;
  font-weight: 700;
}

.my-review-points {
  color: var(--success);
}

.my-review-pending {
  color: #8a4b0b;
}

.my-review-none {
  color: var(--muted);
}

.my-review-more {
  width: 100%;
  margin-top: 12px;
}

.my-review-cta {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-top: 12px;
  padding: 12px 14px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: #fff;
  color: var(--text);
  font-size: 13px;
  font-weight: 700;
  text-decoration: none;
}

.my-review-cta-icon {
  display: grid;
  width: 32px;
  height: 32px;
  place-items: center;
  border-radius: 10px;
  background: var(--navy-soft);
  color: var(--navy);
}

.my-review-cta span:nth-child(2) {
  flex: 1;
}
</style>
