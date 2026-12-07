<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import {
  ArrowLeft,
  BadgeCheck,
  Bike,
  ChevronRight,
  CircleHelp,
  History,
  LogOut,
  ScanLine,
  Settings,
  ShieldCheck,
  Sparkles,
  Ticket,
  UserRound,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { logout } from '../lib/auth'
import { api } from '../lib/api'
import { session } from '../lib/session'

const router = useRouter()
const user = ref(session.user)
const profile = ref(null)
const error = ref('')

const loggedIn = computed(() => Boolean(session.token))
const role = computed(() => (session.role === 'cashier' ? 'cashier' : loggedIn.value ? 'consumer' : 'guest'))
const displayName = computed(() => profile.value?.name || user.value?.name || 'Akun THETA')
const phone = computed(() => profile.value?.no_handphone || user.value?.phone_number || user.value?.email || 'Akun terverifikasi')
const points = computed(() => Number(profile.value?.membership?.points ?? user.value?.points ?? 0).toLocaleString('id-ID'))
const tier = computed(() => profile.value?.membership?.tier || '')
const avatarUrl = computed(() => {
  const url = String(profile.value?.foto_profil || '').trim()
  return url && !url.endsWith('/') ? url : ''
})
const initial = computed(() => (displayName.value || 'θ').trim().charAt(0).toUpperCase())
const merchantName = computed(() => user.value?.merchant?.name || 'Merchant THETA')

async function load() {
  if (!loggedIn.value || session.role === 'cashier') return
  try {
    const response = await api('/account/profile')
    profile.value = response.data || null
    user.value = { ...(session.user || {}), ...(response.data || {}) }
  } catch (profileError) {
    try {
      const response = await api('/user')
      user.value = { ...(session.user || {}), ...(response.data || {}) }
    } catch (userError) {
      error.value = profileError?.message || userError?.message || 'Profil belum bisa dimuat.'
    }
  }
}

async function handleLogout() {
  await logout()
  router.replace('/')
}

function goBack() {
  if (window.history.length > 1) router.back()
  else router.push('/')
}

function openSoon(title, headline) {
  router.push({ path: '/consumer/soon', query: { title, headline } })
}

onMounted(load)
</script>

<template>
  <AppShell :role="role" hide-topbar hide-nav>
    <header class="account-header">
      <button class="account-back" type="button" aria-label="Kembali" @click="goBack">
        <ArrowLeft :size="18" />
      </button>
      <h1>Akun</h1>
      <span class="account-header-space"></span>
    </header>

    <main class="account-content">
      <p v-if="error" class="alert">{{ error }}</p>

      <template v-if="!loggedIn">
        <div class="account-summary">
          <div class="account-avatar">?</div>
          <div>
            <strong>Belum masuk</strong>
            <span>Masuk untuk melihat Point, voucher, dan riwayat akunmu.</span>
          </div>
        </div>
        <div class="account-login-actions">
          <RouterLink class="theta-primary-button" to="/login">Masuk Konsumen</RouterLink>
          <RouterLink class="theta-outline-button" to="/login?role=cashier">Masuk Kasir</RouterLink>
        </div>
      </template>

      <template v-else>
        <div class="account-summary">
          <div class="account-avatar">
            <img v-if="avatarUrl" :src="avatarUrl" alt="" />
            <span v-else>{{ initial }}</span>
          </div>
          <div>
            <strong>{{ displayName }}</strong>
            <span>{{ role === 'cashier' ? merchantName : phone }}</span>
          </div>
          <span v-if="tier" class="account-tier">{{ tier.toUpperCase() }}</span>
          <BadgeCheck v-else :size="20" class="account-verified" />
        </div>

        <div v-if="role === 'consumer'" class="account-points">
          <span>Point aktif</span>
          <strong>{{ points }}</strong>
        </div>

        <template v-if="role === 'consumer'">
          <section class="account-menu-section">
            <h2>THETA</h2>
            <div class="account-menu-card">
              <RouterLink class="account-menu-item" to="/account/point">
                <span class="account-menu-icon amber"><Sparkles :size="20" /></span>
                <span>Point & Level</span>
                <ChevronRight :size="18" />
              </RouterLink>
              <RouterLink class="account-menu-item" to="/consumer/vouchers">
                <span class="account-menu-icon blue"><Ticket :size="20" /></span>
                <span>Voucher Saya</span>
                <ChevronRight :size="18" />
              </RouterLink>
              <RouterLink class="account-menu-item" to="/consumer/motor-saya">
                <span class="account-menu-icon blue"><Bike :size="20" /></span>
                <span>Motor Saya</span>
                <ChevronRight :size="18" />
              </RouterLink>
              <button class="account-menu-item" type="button" @click="openSoon('Verifikasi identitas', 'Verifikasi identitas segera hadir')">
                <span class="account-menu-icon green"><ShieldCheck :size="20" /></span>
                <span>Verifikasi identitas</span>
                <ChevronRight :size="18" />
              </button>
            </div>
          </section>

          <section class="account-menu-section">
            <h2>ACCOUNT</h2>
            <div class="account-menu-card">
              <RouterLink class="account-menu-item" to="/account/profile">
                <span class="account-menu-icon neutral"><UserRound :size="20" /></span>
                <span>Profil Saya</span>
                <ChevronRight :size="18" />
              </RouterLink>
              <button class="account-menu-item" type="button" @click="openSoon('Pengaturan', 'Pengaturan segera hadir di PWA')">
                <span class="account-menu-icon neutral"><Settings :size="20" /></span>
                <span>Pengaturan</span>
                <ChevronRight :size="18" />
              </button>
            </div>
          </section>

          <section class="account-menu-section">
            <h2>DUKUNGAN</h2>
            <div class="account-menu-card">
              <button class="account-menu-item" type="button" @click="openSoon('Bantuan', 'Bantuan segera hadir di PWA')">
                <span class="account-menu-icon neutral"><CircleHelp :size="20" /></span>
                <span>Bantuan</span>
                <ChevronRight :size="18" />
              </button>
            </div>
          </section>
        </template>

        <template v-else>
          <section class="account-menu-section">
            <h2>KASIR</h2>
            <div class="account-menu-card">
              <RouterLink class="account-menu-item" to="/cashier/scan">
                <span class="account-menu-icon blue"><ScanLine :size="20" /></span>
                <span>Scan Voucher</span>
                <ChevronRight :size="18" />
              </RouterLink>
              <RouterLink class="account-menu-item" to="/cashier/history">
                <span class="account-menu-icon neutral"><History :size="20" /></span>
                <span>Riwayat Scan</span>
                <ChevronRight :size="18" />
              </RouterLink>
            </div>
          </section>
        </template>

        <section class="account-menu-section">
          <h2>SESI</h2>
          <div class="account-menu-card">
            <button class="account-menu-item danger" type="button" @click="handleLogout">
              <span class="account-menu-icon danger"><LogOut :size="20" /></span>
              <span>Keluar</span>
              <ChevronRight :size="18" />
            </button>
          </div>
        </section>
      </template>
    </main>
  </AppShell>
</template>
