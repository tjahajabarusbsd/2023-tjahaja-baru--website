<script setup>
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { loginCashier, loginConsumer } from '../lib/auth'

const router = useRouter()
const route = useRoute()

const role = ref('consumer')
const phone = ref('')
const password = ref('')
const loading = ref(false)
const error = ref('')

onMounted(() => {
  if (route.query.role === 'cashier') role.value = 'cashier'
})

function switchRole(nextRole) {
  role.value = nextRole
  error.value = ''
}

async function submit() {
  if (loading.value) return
  error.value = ''

  if (!phone.value.trim() || !password.value) {
    error.value = 'Nomor HP dan password wajib diisi.'
    return
  }

  loading.value = true
  try {
    if (role.value === 'cashier') {
      await loginCashier(phone.value.trim(), password.value)
      await router.replace(route.query.redirect || '/cashier')
    } else {
      await loginConsumer(phone.value.trim(), password.value)
      await router.replace(route.query.redirect || '/consumer')
    }
  } catch (err) {
    error.value = err?.message || 'Login gagal. Silakan coba lagi.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="login-page">
    <div class="login-wrap">
      <div class="login-brand">
        <span class="brand-mark">T</span>
        <h1>Masuk ke THETA</h1>
        <p>Satu aplikasi untuk konsumen dan kasir.</p>
      </div>

      <form class="login-card" @submit.prevent="submit">
        <div class="role-tabs" role="tablist" aria-label="Pilih jenis akun">
          <button
            class="role-tab"
            :class="{ active: role === 'consumer' }"
            type="button"
            role="tab"
            :aria-selected="role === 'consumer'"
            @click="switchRole('consumer')"
          >
            Konsumen
          </button>
          <button
            class="role-tab"
            :class="{ active: role === 'cashier' }"
            type="button"
            role="tab"
            :aria-selected="role === 'cashier'"
            @click="switchRole('cashier')"
          >
            Kasir
          </button>
        </div>

        <p class="login-note">
          {{ role === 'cashier'
            ? 'Gunakan akun kasir yang sudah terhubung ke merchant dan memiliki role merchant_admin.'
            : 'Gunakan nomor HP dan password akun THETA kamu.' }}
        </p>

        <label class="field">
          <span>{{ role === 'cashier' ? 'Email / Nomor HP kasir' : 'Nomor HP' }}</span>
          <input
            v-model="phone"
            :type="role === 'cashier' ? 'text' : 'tel'"
            :inputmode="role === 'cashier' ? 'text' : 'tel'"
            :autocomplete="role === 'cashier' ? 'username' : 'tel'"
            :placeholder="role === 'cashier' ? 'email atau nomor HP kasir' : '08xxxxxxxxxx'"
          />
        </label>

        <label class="field">
          <span>Password</span>
          <input
            v-model="password"
            type="password"
            autocomplete="current-password"
            placeholder="Masukkan password"
          />
        </label>

        <p v-if="error" class="alert">{{ error }}</p>

        <div class="spacer"></div>
        <button class="button button-block" type="submit" :disabled="loading">
          {{ loading ? 'Memeriksa...' : `Masuk sebagai ${role === 'cashier' ? 'Kasir' : 'Konsumen'}` }}
        </button>
      </form>
    </div>
  </div>
</template>
