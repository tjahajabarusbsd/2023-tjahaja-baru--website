<script setup>
import { computed, onMounted } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { Check } from 'lucide-vue-next'
import { completeAuthSuccess } from '../lib/authFlow'

const route = useRoute()
const isPassword = computed(() => route.query.type === 'password')
const title = computed(() => (isPassword.value ? 'Password Berhasil Diganti!' : 'Akun Berhasil Dibuat!'))
const description = computed(() => (
  isPassword.value
    ? 'Password Anda telah berhasil diganti. Silakan lanjut ke halaman login untuk mulai menggunakan aplikasi.'
    : 'Selamat! Akun Anda telah berhasil terdaftar. Silakan lanjut ke halaman login untuk mulai menggunakan aplikasi.'
))

onMounted(completeAuthSuccess)
</script>

<template>
  <div class="theta-success-page">
    <div class="theta-success-icon"><Check :size="44" :stroke-width="2.4" /></div>
    <h1>{{ title }}</h1>
    <p>{{ description }}</p>
    <RouterLink class="theta-primary-button" replace to="/login">Kembali ke Login</RouterLink>
  </div>
</template>
