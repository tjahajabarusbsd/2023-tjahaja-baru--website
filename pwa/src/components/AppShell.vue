<script setup>
import { computed } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { logout } from '../lib/auth'
import { session } from '../lib/session'

const props = defineProps({
  role: { type: String, default: 'guest' },
  title: { type: String, default: '' },
  subtitle: { type: String, default: '' },
  hideTopbar: { type: Boolean, default: false },
  flush: { type: Boolean, default: false },
})

const route = useRoute()
const router = useRouter()

const loggedIn = computed(() => Boolean(session.token))
const roleLabel = computed(() => (props.role === 'cashier' ? 'Kasir' : 'Konsumen'))
const displayName = computed(() => {
  const name = session.user?.name?.trim()
  if (!name) return roleLabel.value
  return name.split(' ')[0]
})

const navItems = computed(() =>
  props.role === 'cashier'
    ? [
        { to: '/cashier', label: 'Kasir', icon: '⌂' },
        { to: '/cashier/scan', label: 'Scan', icon: '⌗', center: true },
        { to: '/cashier/history', label: 'Riwayat', icon: '≡' },
      ]
    : [
        { to: '/', label: 'Beranda', icon: '⌂' },
        { to: '/consumer/motor', label: 'Motor', icon: '◉' },
        { to: '/consumer/scan', label: 'Scan', icon: '⌗', center: true },
        { to: '/consumer/vouchers', label: 'Voucher', icon: '◈' },
        { to: '/account', label: 'Akun', icon: '○' },
      ],
)

async function handleAuthAction() {
  if (!loggedIn.value) {
    router.push('/login')
    return
  }

  await logout()
  router.replace('/')
}
</script>

<template>
  <div class="app-shell">
    <header v-if="!hideTopbar" class="topbar topbar-dark">
      <RouterLink class="brand brand-light" to="/">
        <span class="brand-mark">θ</span>
        <span>
          theta
          <small>{{ roleLabel }}</small>
        </span>
      </RouterLink>
      <div class="top-actions">
        <span v-if="loggedIn" class="role-badge role-badge-dark">{{ displayName }}</span>
        <button v-if="loggedIn" class="icon-button topbar-action" type="button" @click="handleAuthAction">
          Keluar
        </button>
        <button v-else class="button button-small button-accent" type="button" @click="handleAuthAction">
          Masuk
        </button>
      </div>
    </header>

    <main class="app-content" :class="{ 'app-content-flush': flush }">
      <div v-if="title" class="page-heading">
        <h1>{{ title }}</h1>
        <p v-if="subtitle">{{ subtitle }}</p>
      </div>
      <slot />
    </main>

    <nav class="bottom-nav" aria-label="Navigasi utama">
      <div class="bottom-nav-inner">
        <template v-for="item in navItems" :key="item.to">
          <RouterLink
            v-if="item.center"
            :to="item.to"
            class="scan-fab"
            :class="{ active: route.path === item.to }"
            :aria-label="item.label"
          >
            <span aria-hidden="true">{{ item.icon }}</span>
          </RouterLink>
          <RouterLink
            v-else
            :to="item.to"
            class="nav-item"
            :class="{ active: route.path === item.to }"
          >
            <span class="nav-icon" aria-hidden="true">{{ item.icon }}</span>
            {{ item.label }}
          </RouterLink>
        </template>
      </div>
    </nav>
  </div>
</template>
