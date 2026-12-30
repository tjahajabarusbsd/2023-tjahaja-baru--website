<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, Eye, EyeOff, LockKeyhole, Phone } from 'lucide-vue-next'
import { loginCashier } from '../lib/auth'
import { backToOrigin } from '../lib/nav'

const router = useRouter()
const route = useRoute()

const login = ref('')
const password = ref('')
const loading = ref(false)
const error = ref(route.query.expired ? 'Sesi berakhir. Silakan masuk kembali.' : '')
const showPassword = ref(false)

// Arrow back tidak boleh kembali ke halaman auth lain: sama seperti login konsumen.
function goBack() {
  backToOrigin(router, '/')
}

function targetAfterLogin() {
  const redirect = String(route.query.redirect || '')
  if (redirect.startsWith('/merchant')) return redirect
  return '/merchant'
}

async function submit() {
  if (loading.value) return
  error.value = ''

  if (!login.value.trim() || !password.value) {
    error.value = 'Email/nomor HP merchant dan password wajib diisi.'
    return
  }

  loading.value = true
  try {
    await loginCashier(login.value.trim(), password.value)
    await router.replace(targetAfterLogin())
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
        <h1>Masuk Merchant</h1>
        <p>Khusus akun merchant THETA yang terdaftar.</p>
      </header>

      <form class="theta-login-card" @submit.prevent="submit">
        <p class="theta-login-note">
          Gunakan akun merchant yang sudah terhubung ke merchant.
        </p>

        <label class="theta-field">
          <span>Email / Nomor HP merchant</span>
          <div class="theta-field-row">
            <Phone :size="18" :stroke-width="1.9" />
            <input
              v-model="login"
              type="text"
              inputmode="text"
              autocomplete="username"
              placeholder="email atau nomor HP merchant"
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

        <p v-if="error" class="alert">{{ error }}</p>

        <button class="theta-primary-button" type="submit" :disabled="loading">
          {{ loading ? 'Memeriksa...' : 'Masuk' }}
        </button>

        <p class="merchant-login-help">
          Lupa password atau belum punya akun merchant? Pengajuan dilakukan melalui admin Tjahaja Baru.
        </p>
      </form>
    </div>
  </div>
</template>

<style scoped>
.merchant-login-help {
  margin: 14px 0 0;
  padding: 10px 12px;
  border-radius: 12px;
  background: #f1f5f9;
  color: #475569;
  font-size: 12px;
  line-height: 1.5;
  text-align: center;
}
</style>
