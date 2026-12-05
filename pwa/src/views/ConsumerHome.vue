<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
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

const motor = computed(() => motors.value[motorIndex.value] || null)
const motorTabs = computed(() =>
  motors.value.map((item, index) => ({
    label: `${item.nama_model || 'Motor'} · ${(item.nomor_plat || '').split(' ').slice(1).join(' ')}`,
    index,
  })),
)
const motorService = computed(() => {
  const history = motor.value?.riwayat_servis
  if (!Array.isArray(history) || history.length === 0) return 'Belum ada data'
  const last = history[history.length - 1]
  return last?.milage ? `${Number(last.milage).toLocaleString('id-ID')} km` : (last?.tanggal_servis || 'Tercatat')
})
const motorStatus = computed(() => {
  if (!motor.value) return '-'
  if (motor.value.status_verifikasi === 'verified') return 'Terverifikasi'
  if (motor.value.status_verifikasi === 'pending') return 'Menunggu verifikasi'
  return 'Belum terverifikasi'
})
const streakBars = computed(() => Array.from({ length: 7 }, (_, index) => index < Math.min(Number(checkin.value.streak || 0), 7)))
const checkinTitle = computed(() =>
  checkin.value.checked_in ? `Streak ${checkin.value.streak || 1} hari` : 'Check-in hari ini',
)
const checkinSubtitle = computed(() => {
  if (checkinMessage.value) return checkinMessage.value
  if (checkin.value.checked_in) {
    return checkin.value.today_points > 0
      ? `+${checkin.value.today_points} Point hari ini`
      : 'Sudah tercatat hari ini'
  }
  return checkin.value.streak > 0
    ? `Streak ${checkin.value.streak} hari · +5 Point`
    : 'Check-in harian · +5 Point'
})

function formatDate(value) {
  if (!value) return '-'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '-'
  return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(date)
}

function rewardColor(reward) {
  const name = (reward?.merchant_name || '').toLowerCase()
  if (name.includes('kinol')) return '#c98b5a'
  if (name.includes('mart')) return '#3e8e6a'
  if (name.includes('hawker')) return '#c2553f'
  if (name.includes('dealer')) return '#1442c8'
  if (name.includes('atk')) return '#6a3fb5'
  return '#c25e0a'
}

function openSoon(title, headline) {
  router.push({ path: '/consumer/soon', query: { title, headline } })
}

function openAccount() {
  router.push(loggedIn.value ? '/account' : '/login')
}

function openReward(reward) {
  if (!loggedIn.value) {
    router.push({ path: '/login', query: { redirect: '/' } })
    return
  }
  openSoon(reward?.title || 'Tukar Point', 'Penukaran Point di PWA akan tersedia bertahap')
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
    const [userResult, motorResult, checkinResult, tierResult] = await Promise.allSettled([
      api('/user'),
      api('/user-motor'),
      api('/checkin'),
      api('/loyalty-tiers'),
    ])

    if (userResult.status === 'fulfilled') {
      user.value = userResult.value.data
    }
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
  }

  loading.value = false
}

onMounted(load)
</script>

<template>
  <AppShell :role="role" hide-topbar flush>
    <div class="home-hero">
      <div class="home-hero-top">
        <RouterLink class="home-brand" to="/">
          <span class="brand-mark">θ</span>
          <strong>theta</strong>
        </RouterLink>
        <button class="home-account" type="button" @click="openAccount">
          <span class="tier-dot"></span>
          <span class="account-name">{{ loggedIn ? (tier || 'MEMBER').toUpperCase() : 'Masuk' }}</span>
          <span class="avatar">{{ loggedIn ? initial : '?' }}</span>
        </button>
      </div>

      <div class="home-hero-copy">
        <p class="greeting">{{ loggedIn ? `${greeting}, ${firstName}` : 'Selamat datang di THETA' }}</p>

        <button v-if="loggedIn" class="home-points-button" type="button" @click="openSoon('Point & Level', 'Halaman Point & Level segera hadir')">
          <span class="home-points-label">Point kamu · lihat misi, riwayat, tukar ›</span>
          <span class="home-points-value">
            {{ loading ? '—' : pointsText }}
            <small>{{ pointsRp }}</small>
          </span>
        </button>

        <div v-else class="home-guest-actions">
          <RouterLink class="button button-light" to="/login">Masuk / Daftar</RouterLink>
          <RouterLink class="button" style="background: #22344a" to="/login?role=cashier">Kasir</RouterLink>
        </div>
      </div>
    </div>

    <div class="quick-actions-card">
      <div class="quick-grid-four">
        <button class="quick-tile" type="button" @click="openSoon('Aksesoris', 'Aksesoris resmi segera hadir')">
          <span class="quick-icon" style="background: #fff1e2; color: #c25e0a">✦</span>
          <strong>Aksesoris</strong>
        </button>
        <button class="quick-tile" type="button" @click="openSoon('Apparel', 'Apparel resmi segera hadir')">
          <span class="quick-icon" style="background: #f1eafb; color: #6a3fb5">♢</span>
          <strong>Apparel</strong>
        </button>
        <button class="quick-tile" type="button" @click="openSoon('Dana Tunai', 'Kredit Dana Tunai BPR segera hadir')">
          <span class="quick-icon" style="background: #e4f3eb; color: #1e7a4c">Rp</span>
          <strong>Dana Tunai</strong>
        </button>
        <RouterLink class="quick-tile" to="/consumer/vouchers">
          <span class="quick-icon" style="background: #e8eefc; color: #1442c8">◈</span>
          <strong>Voucher Saya</strong>
        </RouterLink>
      </div>
    </div>

    <div class="home-body">
      <p v-if="error" class="alert">{{ error }}</p>

      <div class="checkin-row">
        <div class="checkin-copy">
          <div class="streak-bars" aria-hidden="true">
            <span v-for="(filled, index) in streakBars" :key="index" :class="{ filled }"></span>
          </div>
          <div>
            <strong>{{ checkinTitle }}</strong>
            <small>{{ checkinSubtitle }}</small>
          </div>
        </div>
        <button
          v-if="!checkin.checked_in"
          class="checkin-button"
          type="button"
          :disabled="checkinLoading"
          @click="doCheckin"
        >
          {{ checkinLoading ? '...' : 'Check-in' }}
        </button>
        <span v-else class="checkin-button done">Selesai</span>
      </div>

      <div v-if="loggedIn && motor" class="motor-card">
        <div class="motor-tabs">
          <button
            v-for="tab in motorTabs"
            :key="tab.index"
            class="motor-tab"
            :class="{ active: tab.index === motorIndex }"
            type="button"
            @click="motorIndex = tab.index"
          >
            {{ tab.label }}
          </button>
          <button class="motor-add" type="button" aria-label="Tambah motor" @click="openSoon('Motor Saya', 'Tambah motor segera hadir')">+</button>
        </div>
        <div class="motor-detail">
          <p class="lbl">KARTU MOTOR · {{ motor.nomor_plat || '-' }}</p>
          <h3>{{ motor.nama_model || 'Motor Saya' }}</h3>
          <p>{{ motor.status_verifikasi === 'verified' ? 'Terverifikasi' : 'Menunggu verifikasi' }}</p>
        </div>
        <div class="motor-stats">
          <div class="motor-stat warm">
            <span>Servis terakhir</span>
            <strong>{{ motorService }}</strong>
          </div>
          <div class="motor-stat">
            <span>Status</span>
            <strong>{{ motorStatus }}</strong>
          </div>
          <div class="motor-stat">
            <span>Nomor rangka</span>
            <strong>{{ motor.nomor_rangka ? '••••' + String(motor.nomor_rangka).slice(-4) : '-' }}</strong>
          </div>
        </div>
        <div class="motor-cta">
          <button class="button button-block" type="button" @click="openSoon('Motor Saya', 'Detail motor segera hadir')">
            Lihat detail motor
          </button>
        </div>
      </div>

      <div v-else class="motor-card motor-empty">
        <p class="lbl">KARTU MOTOR</p>
        <strong>{{ loggedIn ? 'Belum ada motor terdaftar' : 'Masuk untuk melihat motor' }}</strong>
        <p class="small muted" style="margin: 4px 0 12px">
          {{ loggedIn ? 'Tambahkan motor untuk melihat riwayat servis dan pengingat.' : 'Motor dan riwayat servis tampil setelah masuk.' }}
        </p>
        <RouterLink v-if="!loggedIn" class="button button-block" to="/login">Masuk</RouterLink>
        <button v-else class="button button-block" type="button" @click="openSoon('Motor Saya', 'Tambah motor segera hadir')">
          Tambah motor
        </button>
      </div>

      <button class="dana-banner" type="button" @click="openSoon('Dana Tunai', 'Kredit Dana Tunai BPR segera hadir')">
        <span>
          <small>KREDIT DANA TUNAI · PT BPR TJAHAJA BARU</small>
          <strong>Dana tunai s/d Rp 25 juta</strong>
          <span>Jaminan BPKB motor atau mobil</span>
        </span>
        <span class="dana-cta">Hitung</span>
      </button>

      <div class="home-section">
        <div class="home-section-head">
          <h2>Deal hari ini</h2>
          <span>berganti tiap hari</span>
        </div>
        <div v-if="rewards.length" class="deal-row">
          <button
            v-for="reward in rewards.slice(0, 6)"
            :key="reward.id"
            class="deal-card"
            type="button"
            @click="openReward(reward)"
          >
            <div class="deal-cover" :style="{ background: rewardColor(reward) }">
              <span>{{ reward.merchant_name || 'THETA' }}</span>
            </div>
            <div class="deal-copy">
              <strong>{{ reward.title }}</strong>
              <small>{{ Number(reward.points_required || 0).toLocaleString('id-ID') }} Point</small>
            </div>
          </button>
        </div>
        <div v-else class="card empty" style="padding: 20px">
          <strong>Belum ada deal hari ini</strong>
          <p>Penawaran dari merchant akan muncul di sini.</p>
        </div>
      </div>
    </div>

    <p class="home-footnote">
      PWA ini memakai API THETA yang sama dengan aplikasi Android. Scan dan klaim voucher membutuhkan koneksi internet.
    </p>
  </AppShell>
</template>
