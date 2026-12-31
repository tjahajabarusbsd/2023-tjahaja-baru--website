<script setup>
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { BarChart3, Home, QrCode, ReceiptText, Ticket, UserRound, Users, Utensils } from 'lucide-vue-next'
import ThetaPageHeader from './ThetaPageHeader.vue'
import MotorIcon from './MotorIcon.vue'

const props = defineProps({
  role: { type: String, default: 'guest' },
  title: { type: String, default: '' },
  subtitle: { type: String, default: '' },
  hideTopbar: { type: Boolean, default: false },
  hideNav: { type: Boolean, default: false },
  wide: { type: Boolean, default: false },
  flush: { type: Boolean, default: false },
  showBack: { type: Boolean, default: true },
})

const route = useRoute()

const navItems = computed(() =>
  props.role === 'cashier'
    ? [
        { to: '/merchant', label: 'Voucher', icon: Ticket },
        { to: '/merchant/struk', label: 'Struk', icon: ReceiptText },
        { to: '/merchant/scan', label: 'Scan', icon: QrCode, center: true },
        { to: '/merchant/laporan', label: 'Laporan', icon: BarChart3 },
        { to: '/merchant/profil', label: 'Profil', icon: UserRound },
      ]
    : [
        { to: '/', label: 'Beranda', icon: Home },
        { to: '/consumer/motor', label: 'Motor', icon: MotorIcon },
        { to: '/consumer/scan', label: 'Scan', icon: QrCode, center: true },
        { to: '/consumer/komunitas', label: 'Komunitas', icon: Users },
        { to: '/consumer/kuliner', label: 'Kuliner', icon: Utensils },
      ],
)

function isActive(item) {
  if (item.to === '/') return route.path === '/'
  if (item.to === '/merchant') {
    return route.path === '/merchant' || route.path === '/merchant/vouchers'
  }
  return route.path === item.to || route.path.startsWith(`${item.to}/`)
}
</script>

<template>
  <div class="app-shell" :class="{ 'app-shell-no-nav': hideNav, 'app-shell-wide': wide }">
    <ThetaPageHeader
      v-if="!hideTopbar"
      :title="title"
      :subtitle="subtitle"
      :show-back="showBack"
    >
      <template v-if="$slots.headerTrailing" #trailing>
        <slot name="headerTrailing" />
      </template>
    </ThetaPageHeader>

    <main class="app-content" :class="{ 'app-content-flush': flush }">
      <slot />
    </main>

    <nav v-if="!hideNav" class="bottom-nav" aria-label="Navigasi utama">
      <div class="bottom-nav-inner">
        <template v-for="item in navItems" :key="item.to">
          <RouterLink
            v-if="item.center"
            :to="item.to"
            class="scan-fab"
            :class="{ active: isActive(item) }"
            :aria-label="item.label"
          >
            <component :is="item.icon" :size="25" :stroke-width="2.2" />
          </RouterLink>
          <RouterLink
            v-else
            :to="item.to"
            class="nav-item"
            :class="{ active: isActive(item) }"
          >
            <span class="nav-icon"><component :is="item.icon" :size="21" :stroke-width="2" /></span>
            <span>{{ item.label }}</span>
            <span class="nav-dot" aria-hidden="true"></span>
          </RouterLink>
        </template>
      </div>
    </nav>
  </div>
</template>
