<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { BadgeCheck, CalendarDays, Phone, UserRound } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const router = useRouter()
const profile = ref(null)
const loading = ref(true)
const error = ref('')

const initial = computed(() => (profile.value?.name || 'θ').trim().charAt(0).toUpperCase())
const avatarUrl = computed(() => {
  const url = String(profile.value?.foto_profil || '').trim()
  return url && !url.endsWith('/') ? url : ''
})
const points = computed(() => Number(profile.value?.membership?.points || 0).toLocaleString('id-ID'))
const tier = computed(() => profile.value?.membership?.tier || '')

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api('/account/profile')
    profile.value = response.data || null
  } catch (err) {
    error.value = err?.message || 'Profil belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <AppShell role="consumer" title="Profil Saya" subtitle="Data akun yang terdaftar di THETA." hide-nav>
    <p v-if="error" class="alert">{{ error }}</p>
    <div v-if="loading" class="theta-loading">Memuat profil...</div>

    <template v-else-if="profile">
      <div class="profile-hero">
        <div class="profile-avatar">
          <img v-if="avatarUrl" :src="avatarUrl" alt="" />
          <span v-else>{{ initial }}</span>
        </div>
        <strong>{{ profile.name || 'Akun THETA' }}</strong>
        <span>{{ profile.no_handphone || '-' }}</span>
        <span v-if="tier" class="account-tier">{{ tier.toUpperCase() }}</span>
      </div>

      <div class="profile-info-card">
        <div class="profile-info-row">
          <span class="profile-info-icon"><UserRound :size="18" /></span>
          <span><small>Nama lengkap</small><strong>{{ profile.name || '-' }}</strong></span>
        </div>
        <div class="profile-info-row">
          <span class="profile-info-icon"><Phone :size="18" /></span>
          <span><small>Nomor HP</small><strong>{{ profile.no_handphone || '-' }}</strong></span>
        </div>
        <div class="profile-info-row">
          <span class="profile-info-icon"><CalendarDays :size="18" /></span>
          <span><small>Tanggal lahir</small><strong>{{ profile.tanggal_lahir || '-' }}</strong></span>
        </div>
        <div class="profile-info-row">
          <span class="profile-info-icon"><BadgeCheck :size="18" /></span>
          <span><small>Level membership</small><strong>{{ tier || '-' }} · {{ points }} Point</strong></span>
        </div>
      </div>

      <button class="theta-outline-button profile-back" type="button" @click="router.back()">Kembali</button>
    </template>

    <div v-else class="theta-empty-card">
      <UserRound :size="32" />
      <strong>Profil tidak ditemukan</strong>
      <span>Silakan login ulang untuk memuat data akun.</span>
    </div>
  </AppShell>
</template>
