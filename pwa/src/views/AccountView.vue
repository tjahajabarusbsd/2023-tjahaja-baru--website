<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import AppShell from '../components/AppShell.vue'
import { logout } from '../lib/auth'
import { api } from '../lib/api'
import { session } from '../lib/session'

const router = useRouter()
const user = ref(session.user)
const error = ref('')

const loggedIn = computed(() => Boolean(session.token))
const role = computed(() => (session.role === 'cashier' ? 'cashier' : loggedIn.value ? 'consumer' : 'guest'))
const points = computed(() => Number(user.value?.points || 0).toLocaleString('id-ID'))

async function load() {
  if (!loggedIn.value || session.role === 'cashier') return
  try {
    const response = await api('/user')
    user.value = { ...(session.user || {}), ...(response.data || {}) }
  } catch (err) {
    error.value = err?.message || 'Profil belum bisa dimuat.'
  }
}

async function handleLogout() {
  await logout()
  router.replace('/')
}

onMounted(load)
</script>

<template>
  <AppShell :role="role" title="Akun" subtitle="Profil dan akses akun THETA.">
    <p v-if="error" class="alert">{{ error }}</p>

    <template v-if="!loggedIn">
      <div class="card empty">
        <div class="empty-icon">○</div>
        <strong>Belum masuk</strong>
        <p>Masuk untuk melihat Point, voucher, dan riwayat akunmu.</p>
        <div class="home-actions" style="justify-content: center; margin-top: 16px">
          <RouterLink class="button" to="/login">Masuk Konsumen</RouterLink>
          <RouterLink class="button button-ghost" to="/login?role=cashier">Masuk Kasir</RouterLink>
        </div>
      </div>
    </template>

    <template v-else>
      <div class="card">
        <div class="result-head">
          <div class="result-icon">θ</div>
          <div>
            <h3>{{ user?.name || 'Akun THETA' }}</h3>
            <p>{{ user?.phone_number || user?.email || 'Akun terverifikasi' }}</p>
          </div>
        </div>
        <ul class="result-list">
          <li v-if="role === 'consumer'"><span>Point aktif</span><strong>{{ points }}</strong></li>
          <li v-if="user?.merchant?.name"><span>Merchant</span><strong>{{ user.merchant.name }}</strong></li>
          <li><span>Status</span><strong>Aktif</strong></li>
        </ul>
      </div>

      <div class="section-title">
        <h2>Akses cepat</h2>
      </div>

      <div class="card quick-grid-four">
        <RouterLink v-if="role === 'consumer'" class="quick-tile" to="/consumer/vouchers">
          <span class="quick-icon" style="color: var(--navy); background: var(--navy-soft)">◈</span>
          <strong>Voucher</strong>
        </RouterLink>
        <RouterLink v-if="role === 'consumer'" class="quick-tile" to="/consumer/scan">
          <span class="quick-icon" style="color: var(--navy); background: var(--navy-soft)">⌗</span>
          <strong>Scan</strong>
        </RouterLink>
        <RouterLink v-if="role === 'cashier'" class="quick-tile" to="/cashier/scan">
          <span class="quick-icon" style="color: var(--navy); background: var(--navy-soft)">⌗</span>
          <strong>Scan</strong>
        </RouterLink>
        <RouterLink v-if="role === 'cashier'" class="quick-tile" to="/cashier/history">
          <span class="quick-icon" style="color: var(--navy); background: var(--navy-soft)">≡</span>
          <strong>Riwayat</strong>
        </RouterLink>
      </div>

      <div class="spacer"></div>
      <button class="button button-danger button-block" type="button" @click="handleLogout">Keluar dari akun</button>
    </template>
  </AppShell>
</template>
