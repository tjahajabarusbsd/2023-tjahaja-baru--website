<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import {
  Bell,
  CalendarDays,
  ChevronRight,
  Droplets,
  CheckCircle2,
  Gift,
  Lock,
  Plus,
  Shirt,
  Sparkles,
  Ticket,
  Wallet,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import MotorIcon from '../components/MotorIcon.vue'
import { api } from '../lib/api'
import {
  motorMeta,
  motorStatusLabel,
  oilText,
  pajakText,
  shortMotorName,
  visibleMotors,
} from '../lib/motor'
import { session } from '../lib/session'
import { homeCache, saveHomeCache } from '../lib/homeCache'

const router = useRouter()

// Tampilkan data terakhir dari cache (bila ada) supaya tidak ada jeda
// saat kembali ke Beranda; data tetap diperbarui di latar belakang.
const pakaiCache = Boolean(session.token)
  && homeCache.updatedAt > 0
  && homeCache.userId === (session.user?.id ?? null)

const user = ref(pakaiCache ? homeCache.user : null)
const deals = ref(pakaiCache && Array.isArray(homeCache.deals) ? homeCache.deals : [])
const selectedDeal = ref(null)
const dealSubmitting = ref(false)
const dealError = ref('')
const dealSuccess = ref(false)
const dealSuccessData = ref(null)
const motors = ref(pakaiCache && Array.isArray(homeCache.motors) ? homeCache.motors : [])
const motorIndex = ref(0)
const tier = ref(pakaiCache ? homeCache.tier : '')
const checkin = ref(
  pakaiCache && homeCache.checkin
    ? { ...homeCache.checkin }
    : { checked_in: false, streak: 0, today_points: 0 },
)
const checkinLoading = ref(false)
const checkinMessage = ref('')
const hasUnread = ref(pakaiCache ? Boolean(homeCache.hasUnread) : false)
const loading = ref(!pakaiCache)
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
const motorStatus = computed(() => motorStatusLabel(motor.value?.status_verifikasi))
const motorMetaText = computed(() => motorMeta(motor.value))
const oliLabel = computed(() => oilText(motor.value))
const pajakLabel = computed(() => pajakText(motor.value))
const bookingLabel = computed(() => `Booking servis ${shortMotorName(motor.value)}`)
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

function merchantColor(deal) {
  const name = `${deal?.merchant?.title || ''} ${deal?.title || ''}`.toLowerCase()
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

function formatDealDate(value) {
  if (!value) return ''
  const [year, month, day] = String(value).slice(0, 10).split('-')
  if (!year || !month || !day) return String(value)
  return new Date(Number(year), Number(month) - 1, Number(day))
    .toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })
}

function dealPeriod(deal) {
  const start = formatDealDate(deal?.period?.start_date)
  const end = formatDealDate(deal?.period?.end_date)
  if (start && end) return `${start} – ${end}`
  return start || end || ''
}

function formatDealDateTime(value) {
  if (!value) return '-'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '-'
  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date) + ' WIB'
}

function openDeal(deal) {
  dealError.value = ''
  dealSuccess.value = false
  dealSuccessData.value = null
  selectedDeal.value = deal
}

function closeDeal() {
  if (dealSubmitting.value) return
  selectedDeal.value = null
  dealError.value = ''
  dealSuccess.value = false
  dealSuccessData.value = null
}

async function redeemDeal() {
  const deal = selectedDeal.value
  if (!deal || dealSubmitting.value) return

  if (!loggedIn.value) {
    router.push({ path: '/login', query: { redirect: router.currentRoute.value.fullPath } })
    return
  }

  if (!deal.can_redeem) return

  dealSubmitting.value = true
  dealError.value = ''

  try {
    const response = await api(`/daily-deals/${deal.id}/redeem`, {
      method: 'POST',
      body: {},
      cache: false,
    })
    dealSuccessData.value = response.data || {}
    dealSuccess.value = true

    if (response.data?.points_balance !== undefined && user.value) {
      user.value = { ...user.value, points: response.data.points_balance }
    }

    const updated = {
      ...deal,
      can_redeem: false,
      redeem_block_reason: 'limit',
      redeem_block_message: 'Kamu sudah menukar deal ini hari ini.',
      my_redeemed_today: Number(deal.my_redeemed_today || 0) + 1,
      quota_left: deal.quota_left !== null && deal.quota_left !== undefined ? Math.max(0, deal.quota_left - 1) : deal.quota_left,
    }
    selectedDeal.value = updated
    deals.value = deals.value.map((item) => (item.id === updated.id ? updated : item))
    simpanCache()
  } catch (err) {
    dealError.value = err?.message || 'Deal gagal ditukar.'
  } finally {
    dealSubmitting.value = false
  }
}

function openQuick(path) {
  if (path === 'voucher') {
    router.push(loggedIn.value ? '/consumer/vouchers' : { path: '/login', query: { redirect: '/consumer/vouchers' } })
    return
  }
  if (path === 'dana') {
    router.push('/consumer/dana-tunai')
    return
  }
  if (path === 'aksesoris') {
    router.push('/consumer/aksesoris')
    return
  }
  if (path === 'apparel') {
    router.push('/consumer/apparel')
  }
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

function pilihMotor(index) {
  motorIndex.value = index

  nextTick(() => {
    const row = document.querySelector('.hm-plates')
    const chip = row?.querySelectorAll('.hm-plate')[index]
    if (!row || !chip) return

    row.scrollTo({ left: Math.max(0, chip.offsetLeft - 8), behavior: 'smooth' })
  })
}

function openBooking() {
  if (!motor.value) return

  if (!['approved', 'verified'].includes(motor.value.status_verifikasi)) {
    openMotor()
    return
  }

  router.push({
    name: 'consumer-booking-service',
    query: { motor: motor.value.motor_id },
  })
}

function openAddMotor() {
  router.push(
    loggedIn.value
      ? { name: 'consumer-add-motor' }
      : { path: '/login', query: { redirect: '/consumer/motor-saya/tambah' } },
  )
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
    simpanCache()
  } catch (err) {
    checkinMessage.value = err?.message || 'Check-in gagal.'
  } finally {
    checkinLoading.value = false
  }
}

function simpanCache() {
  if (!loggedIn.value) return

  saveHomeCache({
    userId: session.user?.id ?? null,
    user: user.value,
    motors: motors.value,
    checkin: { ...checkin.value },
    tier: tier.value,
    hasUnread: hasUnread.value,
    deals: deals.value,
  })
}

async function load() {
  if (!pakaiCache) loading.value = true
  error.value = ''

  // Deal harian publik dijalankan paralel dengan data user supaya muat pertama
  // tidak menunggu dua gelombang request.
  const permintaan = [api('/daily-deals')]

  if (loggedIn.value) {
    permintaan.push(
      api('/user'),
      api('/user-motor'),
      api('/checkin'),
      api('/loyalty-tiers'),
      api('/notifications/unread-count'),
    )
  }

  const [dealResult, userResult, motorResult, checkinResult, tierResult, unreadResult] =
    await Promise.allSettled(permintaan)

  if (dealResult.status === 'fulfilled') {
    const payload = dealResult.value.data
    deals.value = Array.isArray(payload?.deals) ? payload.deals : []
  } else {
    error.value = dealResult.reason?.message || 'Deal hari ini belum bisa dimuat.'
  }

  if (userResult?.status === 'fulfilled') user.value = userResult.value.data
  if (motorResult?.status === 'fulfilled' && Array.isArray(motorResult.value.data)) {
    motors.value = motorResult.value.data
  }
  if (checkinResult?.status === 'fulfilled') {
    checkin.value = {
      checked_in: Boolean(checkinResult.value.data?.checked_in),
      streak: Number(checkinResult.value.data?.streak || 0),
      today_points: Number(checkinResult.value.data?.today_points || 0),
    }
  }
  if (tierResult?.status === 'fulfilled') {
    tier.value = tierResult.value.data?.current_tier?.name || ''
  }
  if (unreadResult?.status === 'fulfilled') {
    hasUnread.value = Number(unreadResult.value.unread_count || 0) > 0
  }

  simpanCache()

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

      <section class="hm-card" :class="{ 'is-empty': !loggedIn || !motor }" aria-label="Kartu motor saya">
        <header class="hm-head">
          <span class="hm-head-icon"><MotorIcon :size="15" :stroke-width="2.2" /></span>
          <span class="hm-head-title">Kartu motor saya</span>
          <button class="hm-chevron" type="button" aria-label="Buka halaman Motor Saya" @click="openMotor">
            <ChevronRight :size="20" />
          </button>
        </header>

        <template v-if="loggedIn && motor">
          <div class="hm-hero">
            <div class="hm-hero-copy">
              <strong class="hm-name">{{ motor.nama_model || 'Motor Saya' }}</strong>
              <span class="hm-meta">{{ motorMetaText || motorStatus }}</span>
            </div>
          </div>

          <div class="hm-plates-row">
            <div class="hm-plates" role="tablist" aria-label="Pilih motor">
              <button
                v-for="(item, index) in visibleMotorList"
                :key="item.motor_id"
                class="hm-plate"
                :class="{ 'is-active': index === motorIndex }"
                type="button"
                role="tab"
                :aria-selected="index === motorIndex"
                @click="pilihMotor(index)"
              >
                {{ item.nomor_plat || item.nama_model }}
              </button>
            </div>
            <button class="hm-plate hm-plate-add" type="button" aria-label="Tambah motor" @click="openAddMotor">
              <Plus :size="14" :stroke-width="2.4" />
            </button>
          </div>

          <div class="hm-tiles">
            <div class="hm-tile">
              <span class="hm-tile-icon"><Droplets :size="14" :stroke-width="1.9" /></span>
              <small>Ganti oli</small>
              <strong>{{ oliLabel }}</strong>
            </div>
            <div class="hm-tile">
              <span class="hm-tile-icon"><CalendarDays :size="14" :stroke-width="1.9" /></span>
              <small>Pajak STNK</small>
              <strong>{{ pajakLabel }}</strong>
            </div>
          </div>

          <button class="hm-book" type="button" @click="openBooking">{{ bookingLabel }}</button>
        </template>

        <template v-else>
          <strong class="hm-empty-title">
            {{ loggedIn ? 'Belum ada motor terdaftar' : 'Masuk untuk melihat motor Anda' }}
          </strong>
          <span class="hm-empty-copy">
            {{ loggedIn ? 'Daftarkan motor Anda untuk melihat kartu ini.' : 'Ketuk chevron untuk login.' }}
          </span>
          <button class="hm-book" type="button" @click="openAddMotor">Tambah motor</button>
        </template>
      </section>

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
        <span class="theta-dana-badge">Hitung</span>
      </button>

      <section class="theta-deal-section">
        <div class="theta-section-head">
          <h2>Deal hari ini</h2>
          <span>berganti tiap hari · tukar pakai Point</span>
        </div>
        <div v-if="deals.length" class="theta-deal-row">
          <button
            v-for="deal in deals"
            :key="deal.id"
            class="theta-deal-card"
            :class="{ 'is-locked': deal.locked }"
            type="button"
            @click="openDeal(deal)"
          >
            <div class="theta-deal-cover" :style="{ background: merchantColor(deal) }">
              <img v-if="deal.image_url" :src="deal.image_url" :alt="deal.title" loading="lazy" />
              <span v-else>{{ initialOf(deal.merchant?.title || deal.title) }}</span>
              <em v-if="deal.min_level_label" class="theta-deal-level">
                <Lock v-if="deal.locked" :size="10" /> {{ deal.min_level_label }}
              </em>
            </div>
            <div class="theta-deal-copy">
              <small>{{ deal.merchant?.title || 'THETA' }}</small>
              <strong>{{ deal.title }}</strong>
              <span><Gift :size="12" /> {{ deal.discount_text || 'Deal spesial' }}</span>
              <em class="theta-deal-points">{{ deal.point_cost }} Point</em>
              <small v-if="deal.locked" class="theta-deal-locked-text">Terkunci · lihat syarat</small>
              <small v-else-if="deal.redeem_block_reason === 'points'" class="theta-deal-locked-text">
                Kurang {{ deal.points_shortfall }} Point
              </small>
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

    <div v-if="selectedDeal" class="deal-sheet-backdrop" @click.self="closeDeal">
      <section class="deal-sheet" role="dialog" aria-modal="true" :aria-label="selectedDeal.title">
        <header class="deal-sheet-head">
          <div>
            <small>{{ selectedDeal.merchant?.title || 'THETA' }}</small>
            <h3>{{ selectedDeal.title }}</h3>
          </div>
          <button type="button" class="deal-sheet-close" aria-label="Tutup" :disabled="dealSubmitting" @click="closeDeal">×</button>
        </header>

        <div v-if="dealSuccess" class="deal-success">
          <span class="deal-success-icon"><CheckCircle2 :size="28" /></span>
          <strong>Deal berhasil ditukar</strong>
          <p>Voucher berlaku <strong>sampai {{ formatDealDateTime(dealSuccessData?.expires_at) }}</strong>. Poin hangus bila voucher tidak dipakai.</p>
          <div class="deal-success-code">
            <small>Kode voucher</small>
            <code>{{ dealSuccessData?.kode_voucher }}</code>
          </div>
          <p class="deal-success-note">
            {{ dealSuccessData?.points_spent }} Point terpakai · saldo {{ Number(dealSuccessData?.points_balance || 0).toLocaleString('id-ID') }} Point
          </p>
          <button type="button" class="deal-sheet-done" @click="router.push('/consumer/vouchers'); closeDeal()">
            Lihat Voucher Saya
          </button>
          <button type="button" class="deal-sheet-secondary" @click="closeDeal">Tutup</button>
        </div>

        <template v-else>
          <div class="deal-sheet-badges">
            <span v-if="selectedDeal.min_level_label" class="theta-deal-badge" :class="{ 'is-locked': selectedDeal.locked }">
              <Lock v-if="selectedDeal.locked" :size="10" /> {{ selectedDeal.min_level_label }}
            </span>
            <span v-if="selectedDeal.can_redeem" class="theta-deal-badge is-ok">Bisa ditukar</span>
          </div>

          <div class="deal-sheet-price">
            <span>Harga tukar</span>
            <strong>{{ selectedDeal.point_cost }} Point</strong>
          </div>
          <strong v-if="selectedDeal.discount_text" class="deal-sheet-discount">{{ selectedDeal.discount_text }}</strong>
          <p v-if="selectedDeal.description">{{ selectedDeal.description }}</p>

          <p v-if="loggedIn" class="deal-sheet-balance">
            Saldo kamu: <strong>{{ pointsText }} Point</strong>
            <template v-if="selectedDeal.points_shortfall > 0">
              · <span class="deal-shortfall">kurang {{ Number(selectedDeal.points_shortfall).toLocaleString('id-ID') }} Point</span>
            </template>
          </p>

          <div v-if="selectedDeal.locked" class="deal-locked-box">
            <strong><Lock :size="14" /> Deal ini {{ selectedDeal.min_level_label }}</strong>
            <p v-if="selectedDeal.level_requirement">{{ selectedDeal.level_requirement }}</p>
            <p v-if="selectedDeal.points_to_level > 0">
              Kumpulkan <strong>{{ Number(selectedDeal.points_to_level).toLocaleString('id-ID') }} Point</strong> lagi dalam 12 bulan untuk mencapai level tersebut.
            </p>
            <p v-if="!loggedIn">Masuk dulu untuk mulai mengumpulkan Point dan membuka deal ini.</p>
          </div>

          <p v-if="selectedDeal.daily_quota !== null && selectedDeal.daily_quota !== undefined" class="deal-quota">
            Kuota hari ini: tersisa {{ selectedDeal.quota_left }} dari {{ selectedDeal.daily_quota }}
          </p>

          <p v-if="selectedDeal.redeem_block_message" class="deal-block-note">{{ selectedDeal.redeem_block_message }}</p>
          <p v-if="dealError" class="alert">{{ dealError }}</p>

          <small v-if="dealPeriod(selectedDeal)" class="deal-sheet-period">Periode: {{ dealPeriod(selectedDeal) }}</small>
          <div v-if="selectedDeal.terms" class="deal-sheet-terms">
            <strong>Syarat &amp; ketentuan</strong>
            <p>{{ selectedDeal.terms }}</p>
          </div>

          <p v-if="loggedIn && !selectedDeal.locked" class="deal-expiry-note">
            Setelah ditukar, voucher berlaku sampai <strong>{{ formatDealDateTime(selectedDeal.voucher_valid_until) }}</strong>
            (7 hari setelah akhir periode). Poin hangus bila tidak dipakai sebelum kedaluwarsa.
          </p>

          <button
            v-if="!loggedIn"
            type="button"
            class="deal-sheet-done"
            @click="router.push({ path: '/login', query: { redirect: router.currentRoute.value.fullPath } })"
          >
            Masuk untuk menukar
          </button>
          <button
            v-else-if="selectedDeal.can_redeem"
            type="button"
            class="deal-sheet-done"
            :disabled="dealSubmitting"
            @click="redeemDeal"
          >
            {{ dealSubmitting ? 'Memproses...' : `Tukar ${selectedDeal.point_cost} Point` }}
          </button>
          <button v-else type="button" class="deal-sheet-secondary" @click="closeDeal">Tutup</button>
        </template>
      </section>
    </div>
  </AppShell>
</template>

<style scoped>
.theta-deal-cover {
  overflow: hidden;
}
.theta-deal-cover img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.theta-deal-badge {
  display: inline-block;
  margin-left: 4px;
  padding: 1px 6px;
  border-radius: 999px;
  background: #EEF2FB;
  color: #002E8A;
  font-style: normal;
  font-size: 10px;
  font-weight: 700;
}
.deal-sheet-backdrop {
  position: fixed;
  inset: 0;
  z-index: 80;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  background: rgba(15, 23, 42, 0.48);
}
.deal-sheet {
  width: min(100%, 460px);
  max-height: 82vh;
  overflow-y: auto;
  border-radius: 20px 20px 0 0;
  background: #ffffff;
  color: #0f172a;
  padding: 18px 18px 24px;
  box-shadow: 0 -8px 28px rgba(15, 23, 42, 0.18);
}
.deal-sheet-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}
.deal-sheet-head small {
  color: #64748b;
  font-weight: 600;
}
.deal-sheet-head h3 {
  margin: 4px 0 0;
  font-size: 18px;
}
.deal-sheet-close {
  border: 0;
  background: transparent;
  color: #64748b;
  font-size: 26px;
  line-height: 1;
  padding: 0 4px;
}
.deal-sheet-discount {
  display: block;
  margin-top: 12px;
  color: #002E8A;
  font-size: 16px;
}
.deal-sheet p {
  margin: 8px 0;
  color: #475569;
  font-size: 14px;
  line-height: 1.5;
}
.deal-sheet-period {
  display: block;
  margin-top: 6px;
  color: #64748b;
}
.deal-sheet-terms {
  margin-top: 14px;
  padding: 12px;
  border-radius: 12px;
  background: #f8fafc;
}
.deal-sheet-terms strong {
  font-size: 13px;
}
.deal-sheet-done {
  width: 100%;
  margin-top: 18px;
  padding: 12px;
  border: 0;
  border-radius: 12px;
  background: #002E8A;
  color: #ffffff;
  font-weight: 700;
}
.deal-sheet-done:disabled {
  opacity: 0.6;
}
.deal-sheet-secondary {
  width: 100%;
  margin-top: 8px;
  padding: 11px;
  border: 1px solid #cbd5e1;
  border-radius: 12px;
  background: #ffffff;
  color: #0f172a;
  font-weight: 700;
}
.deal-sheet-badges {
  margin-top: 8px;
}
.theta-deal-badge {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  margin-left: 4px;
  padding: 1px 6px;
  border-radius: 999px;
  background: #eef2fb;
  color: #002e8a;
  font-style: normal;
  font-size: 10px;
  font-weight: 700;
}
.theta-deal-badge.is-locked {
  background: #f3e8ff;
  color: #6b21a8;
}
.theta-deal-badge.is-ok {
  background: #e6f5ec;
  color: #1e7a4c;
}
.theta-deal-card.is-locked {
  opacity: 0.92;
}
.theta-deal-cover {
  position: relative;
}
.theta-deal-level {
  position: absolute;
  left: 4px;
  bottom: 4px;
  display: inline-flex;
  align-items: center;
  gap: 2px;
  max-width: calc(100% - 8px);
  padding: 2px 5px;
  border-radius: 6px;
  background: rgba(15, 23, 42, 0.72);
  color: #ffffff;
  font-style: normal;
  font-size: 8.5px;
  font-weight: 700;
  line-height: 1.2;
}
.theta-deal-points {
  display: inline-block;
  margin-top: 2px;
  color: #002e8a;
  font-style: normal;
  font-size: 11px;
  font-weight: 800;
}
.theta-deal-locked-text {
  display: block;
  margin-top: 1px;
  color: #8a4b0b;
  font-size: 9px;
}
.deal-sheet-price {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 10px;
  margin-top: 12px;
  padding: 10px 12px;
  border-radius: 12px;
  background: #eef2fb;
}
.deal-sheet-price span {
  color: #475569;
  font-size: 12px;
  font-weight: 600;
}
.deal-sheet-price strong {
  color: #002e8a;
  font-size: 18px;
}
.deal-sheet-balance {
  margin: 8px 0 0 !important;
  font-size: 12.5px !important;
  color: #334155 !important;
}
.deal-shortfall {
  color: #b45309;
  font-weight: 700;
}
.deal-locked-box {
  margin-top: 10px;
  padding: 12px;
  border: 1px solid #e9d5ff;
  border-radius: 12px;
  background: #faf5ff;
}
.deal-locked-box strong {
  display: flex;
  align-items: center;
  gap: 5px;
  color: #6b21a8;
  font-size: 12.5px;
}
.deal-locked-box p {
  margin: 6px 0 0;
  color: #5b4a75;
  font-size: 12px;
  line-height: 1.5;
}
.deal-quota {
  margin: 8px 0 0 !important;
  color: #64748b !important;
  font-size: 12px !important;
}
.deal-block-note {
  margin: 10px 0 0 !important;
  padding: 8px 10px;
  border-radius: 10px;
  background: #fff7ea;
  color: #8a4b0b !important;
  font-size: 12px !important;
  font-weight: 600;
}
.deal-expiry-note {
  margin: 10px 0 0 !important;
  color: #64748b !important;
  font-size: 11.5px !important;
  line-height: 1.5;
}
.deal-success {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  margin-top: 12px;
  text-align: center;
}
.deal-success-icon {
  display: grid;
  width: 48px;
  height: 48px;
  place-items: center;
  border-radius: 50%;
  background: #e6f5ec;
  color: #1e7a4c;
}
.deal-success strong {
  font-size: 17px;
}
.deal-success p {
  margin: 0;
  color: #475569;
  font-size: 12.5px;
  line-height: 1.5;
}
.deal-success-code {
  width: 100%;
  margin-top: 6px;
  padding: 10px;
  border: 1px dashed #94a3b8;
  border-radius: 12px;
  background: #f8fafc;
}
.deal-success-code small {
  display: block;
  color: #64748b;
  font-size: 10px;
}
.deal-success-code code {
  display: block;
  margin-top: 4px;
  color: #0f172a;
  font-size: 18px;
  font-weight: 800;
  letter-spacing: 0.05em;
}
.deal-success-note {
  font-size: 11px !important;
  color: #64748b !important;
}
</style>
