<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Eye, EyeOff, LockKeyhole } from 'lucide-vue-next'
import AuthFlowLayout from '../components/AuthFlowLayout.vue'
import { api } from '../lib/api'
import { beginAuthSuccess } from '../lib/authFlow'

const route = useRoute()
const router = useRouter()
const phone = computed(() => String(route.query.phone || ''))
const resetToken = computed(() => String(route.query.token || ''))
const password = ref('')
const confirmation = ref('')
const showPassword = ref(false)
const showConfirmation = ref(false)
const submitting = ref(false)
const error = ref('')

function validate() {
  if (!resetToken.value) return 'Token reset tidak ditemukan.'
  if (password.value.length < 8) return 'Password minimal 8 karakter.'
  if (password.value !== confirmation.value) return 'Konfirmasi password tidak cocok.'
  return ''
}

async function submit() {
  if (submitting.value) return
  error.value = validate()
  if (error.value) return

  submitting.value = true
  try {
    await api('/auth/reset-password', {
      method: 'POST',
      auth: false,
      body: {
        phone_number: phone.value,
        reset_token: resetToken.value,
        new_password: password.value,
        new_password_confirmation: confirmation.value,
      },
    })
    beginAuthSuccess()
    await router.replace({ path: '/login/success', query: { type: 'password' } })
  } catch (err) {
    error.value = err?.message || 'Password gagal diubah. Coba lagi nanti.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <AuthFlowLayout title="Buat Password Baru">
    <form class="theta-auth-form" @submit.prevent="submit">
      <p class="theta-auth-lead">
        Demi keamanan, buatlah password yang kuat dan mudah diingat. Pastikan password
        baru berbeda dari password sebelumnya.
      </p>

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
            v-model="confirmation"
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
        {{ submitting ? 'Menyimpan...' : 'Simpan Password' }}
      </button>
    </form>
  </AuthFlowLayout>
</template>
