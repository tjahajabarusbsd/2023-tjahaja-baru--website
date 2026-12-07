<script setup>
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { Sparkles, Ticket } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { session } from '../lib/session'

const route = useRoute()
const title = computed(() => String(route.query.title || route.meta.title || 'Segera Hadir'))
const headline = computed(() => String(route.query.headline || route.meta.headline || 'Fitur ini sedang disiapkan'))
const role = computed(() => (session.token ? (session.role === 'cashier' ? 'cashier' : 'consumer') : 'guest'))
const description = computed(() => String(
  route.query.description
  || 'Kami sedang menyiapkan halaman ini. Sementara itu, kamu tetap bisa memakai Scan QR dan Voucher Saya.',
))
</script>

<template>
  <AppShell :role="role" :title="title" subtitle="Status resmi: segera hadir.">
    <div class="theta-coming-card">
      <div class="theta-coming-icon"><Sparkles :size="30" :stroke-width="1.8" /></div>
      <span class="theta-pill">SEGERA HADIR</span>
      <h2>{{ headline }}</h2>
      <p>{{ description }}</p>
      <div class="theta-coming-actions">
        <RouterLink class="theta-primary-button" to="/">Kembali ke Beranda</RouterLink>
        <RouterLink v-if="role !== 'cashier'" class="theta-outline-button" to="/consumer/vouchers">
          <Ticket :size="16" /> Voucher Saya
        </RouterLink>
      </div>
    </div>
  </AppShell>
</template>
