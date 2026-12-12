<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { Eye, EyeOff, LockKeyhole, Phone, UserRound } from 'lucide-vue-next'
import AuthFlowLayout from '../components/AuthFlowLayout.vue'
import { api } from '../lib/api'
import { backTo } from '../lib/nav'

const router = useRouter()
const name = ref('')
const phone = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const showPassword = ref(false)
const showConfirmation = ref(false)
const submitting = ref(false)
const error = ref('')

function validate() {
  const fullName = name.value.trim()
  if (!fullName) return 'Nama wajib diisi.'
  if (!/^[a-zA-Z\s]+$/.test(fullName)) return 'Nama wajib menggunakan huruf.'
  if (fullName.length > 50) return 'Nama tidak boleh lebih dari 50 karakter.'
  if (!phone.value.trim()) return 'Nomor HP wajib diisi.'
  if (!/^(\+62|62|0)8[1-9][0-9]{7,10}$/.test(phone.value.trim())) {
    return 'Format nomor HP tidak valid.'
  }
  if (password.value.length < 8) return 'Password minimal 8 karakter.'
  if (password.value !== passwordConfirmation.value) return 'Konfirmasi password tidak cocok.'
  return ''
}

// "Masuk" kembali ke login lewat back() bila login memang satu entri di
// belakang; push di sini yang membuat history menumpuk daftar ↔ login.
function backToLogin() {
  backTo(router, '/login')
}

async function submit() {
  if (submitting.value) return
  error.value = validate()
  if (error.value) return

  submitting.value = true
  try {
    const response = await api('/auth/register', {
      method: 'POST',
      auth: false,
      body: {
        name: name.value.trim(),
        phone_number: phone.value.trim(),
        password: password.value,
        password_confirmation: passwordConfirmation.value,
      },
    })

    const registeredPhone = response.data?.phone_number || phone.value.trim()
    await router.push({ path: '/login/otp', query: { phone: registeredPhone, type: 'register' } })
  } catch (err) {
    error.value = err?.message || 'Pendaftaran gagal. Coba lagi nanti.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <AuthFlowLayout title="Daftar" subtitle="Silahkan daftar untuk bergabung">
    <form class="theta-auth-form" @submit.prevent="submit">
      <label class="theta-field">
        <span>Nama</span>
        <div class="theta-field-row">
          <UserRound :size="18" :stroke-width="1.9" />
          <input v-model="name" type="text" autocomplete="name" placeholder="Nama lengkap" />
        </div>
      </label>

      <label class="theta-field">
        <span>Nomor HP Whatsapp</span>
        <div class="theta-field-row">
          <Phone :size="18" :stroke-width="1.9" />
          <input v-model="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="Nomor HP aktif" />
        </div>
      </label>

      <label class="theta-field">
        <span>Password</span>
        <div class="theta-field-row">
          <LockKeyhole :size="18" :stroke-width="1.9" />
          <input
            v-model="password"
            :type="showPassword ? 'text' : 'password'"
            autocomplete="new-password"
            placeholder="Minimal 8 karakter"
          />
          <button class="theta-field-icon" type="button" aria-label="Tampilkan password" @click="showPassword = !showPassword">
            <EyeOff v-if="showPassword" :size="18" />
            <Eye v-else :size="18" />
          </button>
        </div>
      </label>

      <label class="theta-field">
        <span>Tulis Ulang Password</span>
        <div class="theta-field-row">
          <LockKeyhole :size="18" :stroke-width="1.9" />
          <input
            v-model="passwordConfirmation"
            :type="showConfirmation ? 'text' : 'password'"
            autocomplete="new-password"
            placeholder="Ulangi password"
          />
          <button class="theta-field-icon" type="button" aria-label="Tampilkan konfirmasi password" @click="showConfirmation = !showConfirmation">
            <EyeOff v-if="showConfirmation" :size="18" />
            <Eye v-else :size="18" />
          </button>
        </div>
      </label>

      <p v-if="error" class="alert">{{ error }}</p>

      <button class="theta-primary-button theta-auth-submit" type="submit" :disabled="submitting">
        {{ submitting ? 'Memproses...' : 'Daftar' }}
      </button>

      <p class="theta-auth-switch">
        Sudah punya akun?
        <a href="#/login" @click.prevent="backToLogin">Masuk</a>
      </p>
    </form>
  </AuthFlowLayout>
</template>
