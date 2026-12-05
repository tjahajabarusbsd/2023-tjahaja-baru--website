<script setup>
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import AppShell from '../components/AppShell.vue'
import { session } from '../lib/session'

const route = useRoute()
const title = computed(() => String(route.query.title || route.meta.title || 'Segera Hadir'))
const headline = computed(() => String(route.query.headline || route.meta.headline || 'Fitur ini sedang disiapkan'))
const role = computed(() => (session.token ? (session.role === 'cashier' ? 'cashier' : 'consumer') : 'guest'))
</script>

<template>
  <AppShell :role="role" :title="title" subtitle="Status resmi: segera hadir.">
    <div class="card empty">
      <div class="empty-icon">✦</div>
      <strong>{{ headline }}</strong>
      <p>Kami sedang menyiapkan halaman ini. Sementara itu, kamu tetap bisa memakai Scan QR dan Voucher Saya.</p>
      <div class="spacer"></div>
      <RouterLink class="button button-block" to="/">Kembali ke Beranda</RouterLink>
    </div>
  </AppShell>
</template>
