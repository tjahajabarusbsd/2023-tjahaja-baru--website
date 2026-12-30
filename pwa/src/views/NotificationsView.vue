<script setup>
import { computed, onMounted, ref } from 'vue'
import { Bell, CheckCheck, ChevronRight, RefreshCw } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import PushNotificationToggle from '../components/PushNotificationToggle.vue'
import { api } from '../lib/api'

const notifications = ref([])
const loading = ref(true)
const error = ref('')
const filter = ref('')
const markingAll = ref(false)
const page = ref(1)
const meta = ref(null)

const categories = [
  { key: '', label: 'Semua' },
  { key: 'QR Scan', label: 'Scan QR' },
  { key: 'Order Motor', label: 'Order Motor' },
  { key: 'Booking Service', label: 'Booking Servis' },
  { key: 'Service Reminder', label: 'Pengingat Servis' },
  { key: 'Nomor Rangka', label: 'Motor' },
  { key: 'Dana Tunai', label: 'Dana Tunai' },
  { key: 'Verifikasi Identitas', label: 'Verifikasi' },
  { key: 'Referral', label: 'Referral' },
]

const hasMore = computed(() => meta.value && meta.value.current_page < meta.value.last_page)
const unreadCount = computed(() => notifications.value.filter((item) => !item.isRead).length)

function formatTime(item) {
  return item.relative_time || item.time || '-'
}

function categoryIcon(category) {
  if (category === 'QR Scan') return 'QR'
  if (category === 'Order Motor') return 'M'
  if (category === 'Booking Service' || category === 'Service Reminder') return 'S'
  if (category === 'Nomor Rangka') return 'M'
  if (category === 'Dana Tunai') return 'D'
  if (category === 'Verifikasi Identitas') return 'V'
  if (category === 'Referral') return 'R'
  return 'N'
}

async function load({ append = false } = {}) {
  if (!append) {
    loading.value = true
    page.value = 1
    notifications.value = []
  }
  error.value = ''

  try {
    const response = await api('/notifications', {
      query: { page: page.value, ...(filter.value ? { category: filter.value } : {}) },
    })
    const rows = Array.isArray(response.data) ? response.data : []
    notifications.value = append ? [...notifications.value, ...rows] : rows
    meta.value = response.meta || null
  } catch (err) {
    error.value = err?.message || 'Notifikasi belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

async function setFilter(value) {
  filter.value = value
  await load()
}

async function markRead(item) {
  if (item.isRead) return
  try {
    await api(`/notifications/${item.id}/read`, { method: 'POST' })
    item.isRead = true
  } catch (err) {
    error.value = err?.message || 'Gagal menandai notifikasi.'
  }
}

async function markAll() {
  if (markingAll.value || unreadCount.value === 0) return
  markingAll.value = true
  try {
    await api('/notifications/read-all', { method: 'POST' })
    notifications.value = notifications.value.map((item) => ({ ...item, isRead: true }))
  } catch (err) {
    error.value = err?.message || 'Gagal menandai semua notifikasi.'
  } finally {
    markingAll.value = false
  }
}

async function loadMore() {
  if (!hasMore.value || loading.value) return
  page.value += 1
  await load({ append: true })
}

onMounted(load)
</script>

<template>
  <AppShell
    role="consumer"
    title="Notifikasi"
    subtitle="Aktivitas, promo, dan pengingat servis kamu."
    hide-nav
  >
    <PushNotificationToggle />

    <div class="notification-actions">
      <div class="theta-segmented notification-tabs" role="tablist" aria-label="Kategori notifikasi">
        <button
          v-for="item in categories"
          :key="item.key || 'all'"
          :class="{ active: filter === item.key }"
          type="button"
          role="tab"
          :aria-selected="filter === item.key"
          @click="setFilter(item.key)"
        >
          {{ item.label }}
        </button>
      </div>
      <button class="notification-read-all" type="button" :disabled="markingAll || unreadCount === 0" @click="markAll">
        <CheckCheck :size="16" />
        {{ markingAll ? 'Memproses...' : 'Tandai dibaca' }}
      </button>
    </div>

    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="loading && notifications.length === 0" class="theta-loading">Memuat notifikasi...</div>

    <div v-else-if="notifications.length === 0" class="theta-empty-card">
      <Bell :size="32" />
      <strong>Belum ada notifikasi</strong>
      <span>Notifikasi scan QR, motor, order motor, dan booking servis akan muncul di sini.</span>
    </div>

    <div v-else class="notification-list">
      <button
        v-for="item in notifications"
        :key="item.id"
        class="notification-card"
        :class="{ unread: !item.isRead }"
        type="button"
        @click="markRead(item)"
      >
        <span class="notification-icon">{{ categoryIcon(item.category) }}</span>
        <span class="notification-copy">
          <strong>{{ item.title }}</strong>
          <span>{{ item.message }}</span>
          <small>{{ formatTime(item) }} · {{ item.category }}</small>
        </span>
        <ChevronRight :size="18" />
      </button>

      <button v-if="hasMore" class="notification-load-more" type="button" :disabled="loading" @click="loadMore">
        <RefreshCw :size="15" :class="{ spin: loading }" />
        {{ loading ? 'Memuat...' : 'Muat lagi' }}
      </button>
    </div>
  </AppShell>
</template>
