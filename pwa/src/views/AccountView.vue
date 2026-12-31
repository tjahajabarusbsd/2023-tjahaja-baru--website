<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import {
  BadgeCheck,
  Bike,
  ChevronRight,
  CircleHelp,
  Gift,
  History,
  LogOut,
  Package,
  ScanLine,
  Settings,
  ShieldCheck,
  Sparkles,
  Ticket,
  UserRound,
  UtensilsCrossed,
  X,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { logout } from '../lib/auth'
import { api } from '../lib/api'
import { session } from '../lib/session'

const router = useRouter()
const user = ref(session.user)
const profile = ref(null)
const identity = ref(null)
const error = ref('')
const loading = ref(false)
const showLogoutConfirm = ref(false)
const avatarBroken = ref(false)

const loggedIn = computed(() => Boolean(session.token))
const role = computed(() => (session.role === 'cashier' ? 'cashier' : loggedIn.value ? 'consumer' : 'guest'))
const displayName = computed(() => profile.value?.name || user.value?.name || 'Akun THETA')
const phone = computed(() => profile.value?.no_handphone || user.value?.phone_number || user.value?.email || 'Akun terverifikasi')
const tier = computed(() => profile.value?.membership?.tier || '')
const avatarUrl = computed(() => {
  if (avatarBroken.value) return ''
  const url = String(profile.value?.foto_profil || '').trim()
  return url && !url.endsWith('/') ? url : ''
})
const initial = computed(() => (displayName.value || 'θ').trim().charAt(0).toUpperCase())
const merchantName = computed(() => user.value?.merchant?.name || 'Merchant THETA')

const identityStatus = computed(() => identity.value?.status || 'belum')
const identityTitle = computed(() => {
  if (identityStatus.value === 'verified') return 'Identitas terverifikasi'
  if (identityStatus.value === 'pending') return 'Menunggu verifikasi admin'
  if (identityStatus.value === 'rejected') return 'Verifikasi identitas ditolak'
  return 'Verifikasi identitas belum selesai'
})
const identityText = computed(() => {
  if (identityStatus.value === 'verified') return 'KTP dan swafoto Anda sudah diverifikasi.'
  if (identityStatus.value === 'pending') return 'Dokumen sedang diperiksa admin (maks. 1×24 jam).'
  if (identityStatus.value === 'rejected') return identity.value?.catatan_admin || 'Unggah ulang dokumen agar dapat memakai fitur yang membutuhkan verifikasi.'
  return 'Foto KTP + swafoto memegang KTP. Dibutuhkan untuk referral motor, jual motor bekas, Kredit Dana Tunai dan menjadi pengurus klub.'
})
const identityCtaLabel = computed(() => (identityStatus.value === 'rejected' ? 'Unggah ulang' : identityStatus.value === 'pending' ? 'Lihat status' : 'Verifikasi sekarang'))

function refreshIdentity() {
  if (!loggedIn.value || session.role === 'cashier') return
  api('/identity', { cache: false })
    .then((res) => { identity.value = res.data || null })
    .catch(() => {})
}

function onVisibilityChange() {
  if (document.visibilityState === 'visible') refreshIdentity()
}

async function load() {
  if (!loggedIn.value || session.role === 'cashier') return
  loading.value = true
  error.value = ''
  api('/identity', { cache: false })
    .then((res) => { identity.value = res.data || null })
    .catch(() => { identity.value = null })
  try {
    const response = await api('/account/profile')
    profile.value = response.data || null
    avatarBroken.value = false
    user.value = { ...(session.user || {}), ...(response.data || {}) }
  } catch (profileError) {
    try {
      const response = await api('/user')
      user.value = { ...(session.user || {}), ...(response.data || {}) }
    } catch (userError) {
      error.value = profileError?.message || userError?.message || 'Profil belum bisa dimuat.'
    }
  } finally {
    loading.value = false
  }
}

async function handleLogout() {
  showLogoutConfirm.value = false
  await logout()
  router.replace('/')
}

function openSoon(title, headline) {
  router.push({ path: '/consumer/soon', query: { title, headline } })
}

onMounted(() => {
  load()
  // Status verifikasi bisa berubah dari panel admin; segarkan saat tab kembali aktif.
  window.addEventListener('focus', refreshIdentity)
  document.addEventListener('visibilitychange', onVisibilityChange)
})

onUnmounted(() => {
  window.removeEventListener('focus', refreshIdentity)
  document.removeEventListener('visibilitychange', onVisibilityChange)
})
</script>

<template>
  <AppShell :role="role" title="Akun" subtitle="Kelola profil dan pengaturan akun Anda." hide-nav>
    <main class="account-content">
      <p v-if="error" class="alert">{{ error }}</p>

      <template v-if="!loggedIn">
        <div class="account-summary">
          <div class="account-avatar">?</div>
          <div>
            <strong>Belum masuk</strong>
            <span>Masuk untuk melihat voucher, motor, dan pengaturan akun.</span>
          </div>
        </div>
        <div class="account-login-actions">
          <RouterLink class="theta-primary-button" to="/login">Masuk Konsumen</RouterLink>
          <RouterLink class="theta-outline-button" to="/merchant/login">Masuk Merchant</RouterLink>
        </div>
      </template>

      <template v-else>
        <div class="account-summary">
          <div class="account-avatar">
            <img v-if="avatarUrl" :src="avatarUrl" alt="" @error="avatarBroken = true" />
            <span v-else>{{ initial }}</span>
          </div>
          <div>
            <strong>{{ displayName }}</strong>
            <span>{{ role === 'cashier' ? merchantName : phone }}</span>
          </div>
          <span v-if="tier" class="account-tier">{{ tier.toUpperCase() }}</span>
          <BadgeCheck v-else :size="20" class="account-verified" />
        </div>

        <template v-if="role === 'consumer'">
          <section class="account-menu-section">
            <div class="identity-card" :class="`is-${identityStatus}`">
              <div class="identity-card-head">
                <span class="identity-card-icon"><ShieldCheck :size="20" /></span>
                <div>
                  <strong>{{ identityTitle }}</strong>
                  <p>{{ identityText }}</p>
                </div>
              </div>
              <RouterLink
                v-if="identityStatus !== 'verified'"
                class="identity-card-cta"
                :class="`is-${identityStatus}`"
                to="/account/verifikasi"
              >
                {{ identityCtaLabel }}
              </RouterLink>
            </div>
          </section>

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
              <RouterLink class="account-menu-item" to="/consumer/pesanan">
                <span class="account-menu-icon blue"><Package :size="20" /></span>
                <span>Pesanan Saya</span>
                <ChevronRight :size="18" />
              </RouterLink>
              <RouterLink class="account-menu-item" to="/consumer/motor-saya">
                <span class="account-menu-icon blue"><Bike :size="20" /></span>
                <span>Motor Saya</span>
                <ChevronRight :size="18" />
              </RouterLink>
              <RouterLink class="account-menu-item" to="/account/ulasan-kuliner">
                <span class="account-menu-icon green"><UtensilsCrossed :size="20" /></span>
                <span>Ulasan Kuliner</span>
                <ChevronRight :size="18" />
              </RouterLink>
              <RouterLink class="account-menu-item" to="/account/verifikasi">
                <span class="account-menu-icon green"><ShieldCheck :size="20" /></span>
                <span>Verifikasi identitas</span>
                <ChevronRight :size="18" />
              </RouterLink>
              <RouterLink class="account-menu-item" to="/account/referral">
                <span class="account-menu-icon amber"><Gift :size="20" /></span>
                <span>Kode referral</span>
                <ChevronRight :size="18" />
              </RouterLink>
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
              <RouterLink class="account-menu-item" to="/account/settings">
                <span class="account-menu-icon neutral"><Settings :size="20" /></span>
                <span>Pengaturan</span>
                <ChevronRight :size="18" />
              </RouterLink>
            </div>
          </section>

          <section class="account-menu-section">
            <h2>DUKUNGAN</h2>
            <div class="account-menu-card">
              <RouterLink class="account-menu-item" to="/account/help">
                <span class="account-menu-icon neutral"><CircleHelp :size="20" /></span>
                <span>Bantuan</span>
                <ChevronRight :size="18" />
              </RouterLink>
            </div>
          </section>
        </template>

        <template v-else>
          <section class="account-menu-section">
            <h2>MERCHANT</h2>
            <div class="account-menu-card">
              <RouterLink class="account-menu-item" to="/merchant">
                <span class="account-menu-icon blue"><Ticket :size="20" /></span>
                <span>Voucher Berjalan</span>
                <ChevronRight :size="18" />
              </RouterLink>
              <RouterLink class="account-menu-item" to="/merchant/scan">
                <span class="account-menu-icon blue"><ScanLine :size="20" /></span>
                <span>QR Scan</span>
                <ChevronRight :size="18" />
              </RouterLink>
              <RouterLink class="account-menu-item" to="/merchant/logs">
                <span class="account-menu-icon neutral"><History :size="20" /></span>
                <span>Log Scan</span>
                <ChevronRight :size="18" />
              </RouterLink>
            </div>
          </section>
        </template>

        <section class="account-menu-section">
          <h2>SESI</h2>
          <div class="account-menu-card">
            <button class="account-menu-item danger" type="button" @click="showLogoutConfirm = true">
              <span class="account-menu-icon danger"><LogOut :size="20" /></span>
              <span>Keluar</span>
              <ChevronRight :size="18" />
            </button>
          </div>
        </section>
      </template>
    </main>

    <div v-if="showLogoutConfirm" class="theta-confirm-backdrop" @click.self="showLogoutConfirm = false">
      <div class="theta-confirm-card" role="dialog" aria-modal="true" aria-label="Konfirmasi keluar">
        <button class="theta-confirm-close" type="button" aria-label="Tutup" @click="showLogoutConfirm = false"><X :size="18" /></button>
        <h3>Keluar dari akun?</h3>
        <p>Anda perlu masuk kembali untuk mengakses voucher, motor, dan layanan akun.</p>
        <div class="theta-confirm-actions">
          <button class="theta-outline-button" type="button" @click="showLogoutConfirm = false">Batal</button>
          <button class="theta-primary-button" type="button" @click="handleLogout">Keluar</button>
        </div>
      </div>
    </div>
  </AppShell>
</template>
