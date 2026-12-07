<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import {
  Bell,
  Bike,
  ChevronRight,
  Droplets,
  Gift,
  Shirt,
  Sparkles,
  Ticket,
  Wallet,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { formatKm, latestService, motorStatusLabel, visibleMotors } from '../lib/motor'
import { session } from '../lib/session'

const router = useRouter()

const user = ref(null)
const rewards = ref([])
const motors = ref([])
const motorIndex = ref(0)
const tier = ref('')
const checkin = ref({ checked_in: false, streak: 0, today_points: 0 })
const checkinLoading = ref(false)
const checkinMessage = ref('')
const hasUnread = ref(false)
const loading = ref(true)
const error = ref('')

const loggedIn = computed(() => Boolean(session.token))
const role = computed(() => (loggedIn.value ? 'consumer' : 'guest'))
const displayName = computed(() => user.value?.name || session.user?.name || 'Kamu')
const firstName = computed(() => displayName.value.trim().split(' ')[0])
const initial = computed(() => (firstName.value || 'K').charAt(0).toUpperCase())
const points = computed(() => Number(user.value?.points || 0))
const pointsText = computed(() => points.value.toLocaleString('id-ID'))
const pointsRp = computed(() => `≈ Rp ${(points.value * 10).toLocaleString('id-ID')}`)
const greeting = computed(() => {
  const hour = new Date().getHours()
  if (hour < 11) return 'Selamat pagi'
  if (hour < 15) return 'Selamat siang'
  if (hour < 19) return 'Selamat sore'
  return 'Selamat malam'
})

const visibleMotorList = computed(() => visibleMotors(motors.value))
const motor = computed(() => visibleMotorList.value[motorIndex.value] || null)
const motorDots = computed(() => visibleMotorList.value.map((_, index) => index))
const motorService = computed(() => {
  const last = latestService(motor.value)
  if (!last) return 'Belum ada riwayat servis'
  if (last.milage) return `${formatKm(last.milage)} km`
  return last.tanggal_servis || 'Tercatat'
})
const motorStatus = computed(() => motorStatusLabel(motor.value?.status_verifikasi))
const streakBars = computed(() =>
  Array.from({ length: 7 }, (_, index) => index < Math.min(Number(checkin.value.streak || 0), 7)),
)
const checkinTitle = computed(() => {
  if (checkin.value.checked_in) return `Streak ${checkin.value.streak || 1} hari`
  if (checkin.value.streak > 0) return `Lanjutkan streak ${checkin.value.streak} hari`
  return 'Check-in hari ini'
})
const checkinSubtitle = computed(() => {
  if (checkinMessage.value) return checkinMessage.value
  if (checkin.value.checked_in) {
    return checkin.value.today_points > 0
      ? `+${checkin.value.today_points} Point hari ini`
      : 'Sudah tercatat hari ini'
  }
  return 'Satu check-in per hari · +5 Point'
})

const quickActions = [
  { title: 'Aksesoris', icon: Sparkles, color: '#C25E0A', bg: '#FFF1E2', path: 'aksesoris' },
  { title: 'Apparel', icon: Shirt, color: '#6A3FB5', bg: '#F1EAFB', path: 'apparel' },
  { title: 'Dana Tunai', icon: Wallet, color: '#1E7A4C', bg: '#E4F3EB', path: 'dana' },
  { title: 'Voucher Saya', icon: Ticket, color: '#002E8A', bg: '#EEF2FB', path: 'voucher' },
]

function rewardColor(reward) {
  const name = (reward?.merchant_name || '').toLowerCase()
  if (name.includes('kinol')) return '#C98B5A'
  if (name.includes('mart')) return '#3E8E6A'
  if (name.includes('hawker')) return '#C2553F'
  if (name.includes('dealer')) return '#002E8A'
  if (name.includes('atk')) return '#6A3FB5'
  return '#C25E0A'
}

function initialOf(value) {
  return (value || 'θ').trim().charAt(0).toUpperCase()
}

function openSoon(title, headline) {
  router.push({ path: '/consumer/soon', query: { title, headline } })
}

function openQuick(path) {
  if (path === 'voucher') {
    router.push(loggedIn.value ? '/consumer/vouchers' : { path: '/login', query: { redirect: '/consumer/vouchers' } })
    return
  }
  if (path === 'dana') {
    openSoon('Kredit Dana Tunai', 'Kredit Dana Tunai BPR sedang disiapkan')
    return
  }
  openSoon(path === 'aksesoris' ? 'Aksesoris' : 'Apparel', `${path === 'aksesoris' ? 'Aksesoris' : 'Apparel'} resmi segera hadir`)
}

function openAccount() {
  router.push(loggedIn.value ? '/account' : '/login')
}

function openNotifications() {
  router.push(loggedIn.value ? '/account/notifications' : { path: '/login', query: { redirect: '/account/notifications' } })
}

function openPoint() {
  router.push(loggedIn.value ? '/account/point' : { path: '/login', query: { redirect: '/account/point' } })
}

function openMotor() {
  router.push(loggedIn.value ? '/consumer/motor-saya' : { path: '/login', query: { redirect: '/consumer/motor-saya' } })
}

function openReward() {
  router.push(loggedIn.value ? '/account/point' : { path: '/login', query: { redirect: '/account/point' } })
}

async function doCheckin() {
  if (!loggedIn.value) {
    router.push('/login')
    return
  }
  if (checkin.value.checked_in || checkinLoading.value) return

  checkinLoading.value = true
  checkinMessage.value = ''
  try {
    const response = await api('/checkin', { method: 'POST' })
    checkin.value = {
      checked_in: true,
      streak: response.data?.streak ?? checkin.value.streak,
      today_points: response.data?.points_awarded ?? 0,
    }
    checkinMessage.value = response.message || 'Check-in berhasil.'
    if (user.value) {
      user.value = { ...user.value, points: response.data?.balance ?? user.value.points }
    }
  } catch (err) {
    checkinMessage.value = err?.message || 'Check-in gagal.'
  } finally {
    checkinLoading.value = false
  }
}

async function load() {
  loading.value = true
  error.value = ''

  try {
    const rewardResponse = await api('/rewards', { auth: false })
    rewards.value = Array.isArray(rewardResponse.data) ? rewardResponse.data : []
  } catch (err) {
    error.value = err?.message || 'Katalog reward belum bisa dimuat.'
  }

  if (loggedIn.value) {
    const [userResult, motorResult, checkinResult, tierResult, unreadResult] = await Promise.allSettled([
      api('/user'),
      api('/user-motor'),
      api('/checkin'),
      api('/loyalty-tiers'),
      api('/notifications/unread-count'),
    ])

    if (userResult.status === 'fulfilled') user.value = userResult.value.data
    if (motorResult.status === 'fulfilled' && Array.isArray(motorResult.value.data)) {
      motors.value = motorResult.value.data
    }
    if (checkinResult.status === 'fulfilled') {
      checkin.value = {
        checked_in: Boolean(checkinResult.value.data?.checked_in),
        streak: Number(checkinResult.value.data?.streak || 0),
        today_points: Number(checkinResult.value.data?.today_points || 0),
      }
    }
    if (tierResult.status === 'fulfilled') {
      tier.value = tierResult.value.data?.current_tier?.name || ''
    }
    if (unreadResult.status === 'fulfilled') {
      hasUnread.value = Number(unreadResult.value.unread_count || 0) > 0
    }
  }

  loading.value = false
}

onMounted(load)
</script>

<template>
  <AppShell :role="role" hide-topbar flush>
    <section class="theta-home-hero">
      <div class="theta-home-top">
        <RouterLink class="theta-home-brand" to="/">
          <span class="theta-home-mark">θ</span>
          <strong>theta</strong>
        </RouterLink>
        <div class="theta-home-actions">
          <button class="theta-round-button" type="button" aria-label="Notifikasi" @click="openNotifications">
            <Bell :size="20" :stroke-width="2" />
            <span v-if="hasUnread" class="theta-unread-dot" aria-hidden="true"></span>
          </button>
          <button class="theta-avatar-button" type="button" aria-label="Buka akun" @click="openAccount">
            {{ loggedIn ? initial : '?' }}
          </button>
        </div>
      </div>

      <div class="theta-home-greeting">
        <p>{{ loggedIn ? `${greeting}, ${firstName}` : 'Selamat datang di THETA' }}</p>
        <span v-if="loggedIn && tier" class="theta-tier-chip">
          <i aria-hidden="true"></i>{{ tier.toUpperCase() }}
        </span>
      </div>

      <button v-if="loggedIn" class="theta-points" type="button" @click="openPoint">
        <span>Point kamu · lihat riwayat dan tukar</span>
        <strong>
          {{ loading ? '—' : pointsText }}
          <small>Point</small>
          <em>{{ pointsRp }}</em>
        </strong>
      </button>
      <div v-else class="theta-guest-login">
        <p>Masuk untuk mengumpulkan Point di semua unit Theta.</p>
        <RouterLink to="/login">Masuk</RouterLink>
      </div>
    </section>

    <div class="theta-home-body">
      <p v-if="error" class="alert">{{ error }}</p>

      <button class="theta-motor-card" :class="{ 'is-empty': !loggedIn || !motor }" type="button" @click="openMotor">
        <div class="theta-motor-head">
          <Bike :size="18" :stroke-width="2" />
          <span>KARTU MOTOR SAYA</span>
          <ChevronRight :size="20" class="theta-motor-chevron" />
        </div>
        <template v-if="loggedIn && motor">
          <strong class="theta-motor-name">{{ motor.nama_model || 'Motor Saya' }}</strong>
          <span class="theta-plate">{{ motor.nomor_plat || '-' }}</span>
          <div class="theta-motor-divider"></div>
          <div class="theta-motor-reminder">
            <span class="theta-motor-reminder-icon"><Droplets :size="18" :stroke-width="1.8" /></span>
            <span>
              <small>Servis terakhir · {{ motorStatus }}</small>
              <strong>{{ motorService }}</strong>
            </span>
          </div>
        </template>
        <template v-else>
          <strong class="theta-motor-empty-title">
            {{ loggedIn ? 'Belum ada motor terdaftar' : 'Masuk untuk melihat motor Anda' }}
          </strong>
          <span class="theta-motor-empty-copy">
            {{ loggedIn ? 'Daftarkan motor Anda untuk melihat kartu ini' : 'Ketuk kartu ini untuk login' }}
          </span>
        </template>
        <span v-if="visibleMotorList.length > 1" class="theta-motor-dots" aria-hidden="true">
          <i v-for="index in motorDots" :key="index" :class="{ active: index === motorIndex }" @click.stop="motorIndex = index"></i>
        </span>
      </button>

      <div class="theta-quick-card">
        <button
          v-for="action in quickActions"
          :key="action.title"
          class="theta-quick-item"
          type="button"
          @click="openQuick(action.path)"
        >
          <span class="theta-quick-icon" :style="{ background: action.bg, color: action.color }">
            <component :is="action.icon" :size="22" :stroke-width="1.9" />
          </span>
          <strong>{{ action.title }}</strong>
        </button>
      </div>

      <div v-if="loggedIn" class="theta-checkin-card">
        <div class="theta-streak" :title="`Streak ${checkin.streak} hari`">
          <span
            v-for="(filled, index) in streakBars"
            :key="index"
            :class="{ filled, today: !checkin.checked_in && index === Math.min(checkin.streak, 6) }"
          ></span>
        </div>
        <div class="theta-checkin-copy">
          <strong>{{ checkinTitle }}</strong>
          <small>{{ checkinSubtitle }}</small>
        </div>
        <button
          v-if="!checkin.checked_in"
          class="theta-checkin-button"
          type="button"
          :disabled="checkinLoading"
          @click="doCheckin"
        >
          {{ checkinLoading ? '...' : 'Check-in' }}
        </button>
        <span v-else class="theta-checkin-button done">Selesai</span>
      </div>

      <button class="theta-dana-banner" type="button" @click="openQuick('dana')">
        <span>
          <small>KREDIT DANA TUNAI · PT BPR TJAHAJA BARU</small>
          <strong>Dana tunai s/d Rp 25 juta</strong>
          <em>Jaminan BPKB motor atau mobil</em>
        </span>
        <span class="theta-dana-badge">Segera</span>
      </button>

      <section class="theta-deal-section">
        <div class="theta-section-head">
          <h2>Deal hari ini</h2>
          <span>berganti tiap hari</span>
        </div>
        <div v-if="rewards.length" class="theta-deal-row">
          <button
            v-for="reward in rewards.slice(0, 6)"
            :key="reward.id"
            class="theta-deal-card"
            type="button"
            @click="openReward(reward)"
          >
            <div class="theta-deal-cover" :style="{ background: rewardColor(reward) }">
              <span>{{ initialOf(reward.merchant_name) }}</span>
            </div>
            <div class="theta-deal-copy">
              <small>{{ reward.merchant_name || 'THETA' }}</small>
              <strong>{{ reward.title }}</strong>
              <span><Gift :size="12" /> {{ Number(reward.points_required || 0).toLocaleString('id-ID') }} Point</span>
            </div>
          </button>
        </div>
        <div v-else class="theta-empty-card">
          <Gift :size="24" />
          <strong>Belum ada deal hari ini</strong>
          <span>Penawaran dari merchant akan muncul di sini.</span>
        </div>
      </section>
    </div>
  </AppShell>
</template>
