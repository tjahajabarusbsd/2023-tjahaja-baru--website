<script setup>
import { onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { ArrowLeft, Eye, EyeOff, LockKeyhole, Phone } from 'lucide-vue-next'
import { loginCashier, loginConsumer } from '../lib/auth'
import { backToOrigin } from '../lib/nav'

const router = useRouter()
const route = useRoute()

const role = ref('consumer')
const phone = ref('')
const password = ref('')
const loading = ref(false)
const error = ref('')
const showPassword = ref(false)

onMounted(() => {
  if (route.query.role === 'cashier' || route.query.role === 'merchant') role.value = 'cashier'
})

function switchRole(nextRole) {
  role.value = nextRole
  error.value = ''
}

// Arrow back tidak boleh kembali ke halaman Daftar/Lupa Password: entri
// itu bisa tersisa di history setelah pengguna bolak-balik, dan kembali
// ke sana membuat loop login ↔ daftar.
function goBack() {
  backToOrigin(router, '/')
}

async function submit() {
  if (loading.value) return
  error.value = ''

  if (!phone.value.trim() || !password.value) {
    error.value = role.value === 'cashier'
      ? 'Email/nomor HP dan password wajib diisi.'
      : 'Nomor HP dan password wajib diisi.'
    return
  }

  loading.value = true
  try {
    if (role.value === 'cashier') {
      await loginCashier(phone.value.trim(), password.value)
      await router.replace(route.query.redirect || '/merchant')
    } else {
      await loginConsumer(phone.value.trim(), password.value)
      await router.replace(route.query.redirect || '/')
    }
  } catch (err) {
    error.value = err?.message || 'Login gagal. Silakan coba lagi.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="theta-login-page">
    <button class="theta-login-back" type="button" aria-label="Kembali" @click="goBack">
      <ArrowLeft :size="19" />
    </button>

    <div class="theta-login-wrap">
      <header class="theta-login-head">
        <span class="theta-login-mark">θ</span>
        <h1>Log In</h1>
        <p>Silakan masuk jika sudah memiliki akun.</p>
      </header>

      <form class="theta-login-card" @submit.prevent="submit">
        <div class="theta-role-tabs" role="tablist" aria-label="Pilih jenis akun">
          <button
            :class="{ active: role === 'consumer' }"
            type="button"
            role="tab"
            :aria-selected="role === 'consumer'"
            @click="switchRole('consumer')"
          >
            Konsumen
          </button>
          <button
            :class="{ active: role === 'cashier' }"
            type="button"
            role="tab"
            :aria-selected="role === 'cashier'"
            @click="switchRole('cashier')"
          >
            Merchant
          </button>
        </div>

        <p class="theta-login-note">
          {{ role === 'cashier'
            ? 'Gunakan akun merchant yang sudah terhubung ke merchant.'
            : 'Gunakan nomor HP dan password akun THETA kamu.' }}
        </p>

        <label class="theta-field">
          <span>{{ role === 'cashier' ? 'Email / Nomor HP merchant' : 'Nomor HP' }}</span>
          <div class="theta-field-row">
            <Phone :size="18" :stroke-width="1.9" />
            <input
              v-model="phone"
              :type="role === 'cashier' ? 'text' : 'tel'"
              :inputmode="role === 'cashier' ? 'text' : 'tel'"
              :autocomplete="role === 'cashier' ? 'username' : 'tel'"
              :placeholder="role === 'cashier' ? 'email atau nomor HP merchant' : 'Nomor HP aktif'"
            />
          </div>
        </label>

        <label class="theta-field">
          <span>Password</span>
          <div class="theta-field-row">
            <LockKeyhole :size="18" :stroke-width="1.9" />
            <input
              v-model="password"
              :type="showPassword ? 'text' : 'password'"
              autocomplete="current-password"
              placeholder="Password"
            />
            <button class="theta-field-icon" type="button" :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'" @click="showPassword = !showPassword">
              <EyeOff v-if="showPassword" :size="18" />
              <Eye v-else :size="18" />
            </button>
          </div>
        </label>

        <div class="theta-forgot-row">
          <RouterLink :to="{ path: '/login/forgot', query: { start: 1 } }">Lupa password?</RouterLink>
        </div>

        <p v-if="error" class="alert">{{ error }}</p>

        <button class="theta-primary-button" type="submit" :disabled="loading">
          {{ loading ? 'Memeriksa...' : 'Masuk' }}
        </button>

        <p class="theta-login-register">
          Belum memiliki akun?
          <RouterLink :to="{ path: '/login/register', query: { start: 1 } }">Daftar</RouterLink>
        </p>
      </form>
    </div>
  </div>
</template>
