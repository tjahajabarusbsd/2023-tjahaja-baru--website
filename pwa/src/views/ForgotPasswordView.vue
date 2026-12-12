<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { Phone } from 'lucide-vue-next'
import AuthFlowLayout from '../components/AuthFlowLayout.vue'
import { api } from '../lib/api'
import { backTo } from '../lib/nav'

const router = useRouter()
const phone = ref('')
const submitting = ref(false)
const error = ref('')

function validate() {
  if (!phone.value.trim()) return 'Nomor HP wajib diisi.'
  if (!/^(\+62|62|0)8[1-9][0-9]{7,10}$/.test(phone.value.trim())) return 'Format nomor HP tidak valid.'
  return ''
}

// Kembali ke login tanpa menambah entri history (hindari loop login ↔ lupa password).
function backToLogin() {
  backTo(router, '/login')
}

async function submit() {
  if (submitting.value) return
  error.value = validate()
  if (error.value) return

  submitting.value = true
  try {
    await api('/auth/forgot-password', {
      method: 'POST',
      auth: false,
      body: { phone_number: phone.value.trim() },
    })
    await router.push({ path: '/login/otp', query: { phone: phone.value.trim(), type: 'forgot' } })
  } catch (err) {
    error.value = err?.message || 'Gagal mengirim kode OTP. Coba lagi nanti.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <AuthFlowLayout title="Lupa Password">
    <form class="theta-auth-form" @submit.prevent="submit">
      <p class="theta-auth-lead">
        Pulihkan akses ke akun Anda dengan mudah. Kami akan mengirim kode OTP melalui
        WhatsApp ke nomor HP yang terdaftar — pastikan nomor Anda aktif.
      </p>

      <label class="theta-field">
        <span>Nomor HP</span>
        <div class="theta-field-row">
          <Phone :size="18" :stroke-width="1.9" />
          <input v-model="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="08xxxxxxxxxx" />
        </div>
      </label>

      <p v-if="error" class="alert">{{ error }}</p>

      <button class="theta-primary-button theta-auth-submit" type="submit" :disabled="submitting">
        {{ submitting ? 'Memproses...' : 'Kirim Kode OTP' }}
      </button>

      <p class="theta-auth-switch">
        Ingat password?
        <a href="#/login" @click.prevent="backToLogin">Kembali ke Login</a>
      </p>
    </form>
  </AuthFlowLayout>
</template>
