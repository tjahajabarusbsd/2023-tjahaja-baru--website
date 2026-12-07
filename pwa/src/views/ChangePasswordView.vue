<script setup>
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { CheckCircle2, Eye, EyeOff, KeyRound } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const router = useRouter()
const oldPassword = ref('')
const newPassword = ref('')
const confirmation = ref('')
const showOld = ref(false)
const showNew = ref(false)
const showConfirmation = ref(false)
const saving = ref(false)
const error = ref('')
const success = ref(false)

const requirements = computed(() => ({
  minLength: newPassword.value.length >= 8,
  mixedCase: /[A-Z]/.test(newPassword.value) && /[a-z]/.test(newPassword.value),
  number: /[0-9]/.test(newPassword.value),
  symbol: /[!@#$%^&*(),.?":{}|<>_\-+=[\]\\/;~`]/.test(newPassword.value),
}))

const passwordValid = computed(() => Object.values(requirements.value).every(Boolean))

function validate() {
  if (!oldPassword.value || !newPassword.value || !confirmation.value) return 'Semua field wajib diisi.'
  if (!passwordValid.value) return 'Password baru belum memenuhi semua syarat.'
  if (newPassword.value !== confirmation.value) return 'Password baru dan konfirmasi tidak sama.'
  return ''
}

async function save() {
  if (saving.value) return
  error.value = validate()
  if (error.value) return

  saving.value = true
  try {
    await api('/account/profile/ganti-password', {
      method: 'POST',
      clearAuthOn401: false,
      body: {
        old_password: oldPassword.value,
        new_password: newPassword.value,
        new_password_confirmation: confirmation.value,
      },
    })
    success.value = true
  } catch (err) {
    error.value = err?.message || 'Password gagal diubah. Coba lagi nanti.'
  } finally {
    saving.value = false
  }
}

function done() {
  router.replace('/account/settings')
}
</script>

<template>
  <AppShell title="Ganti Password" subtitle="Jaga keamanan akun THETA Anda." hide-nav>
    <form class="account-form" @submit.prevent="save">
      <p class="account-form-lead">
        Demi keamanan, buatlah password yang kuat dan mudah diingat. Masukkan password lama,
        lalu password baru Anda.
      </p>

      <label class="theta-field">
        <span>Password Lama</span>
        <div class="theta-field-row">
          <KeyRound :size="18" :stroke-width="1.9" />
          <input v-model="oldPassword" :type="showOld ? 'text' : 'password'" autocomplete="current-password" placeholder="Password saat ini" />
          <button class="theta-field-icon" type="button" aria-label="Tampilkan password lama" @click="showOld = !showOld">
            <EyeOff v-if="showOld" :size="18" />
            <Eye v-else :size="18" />
          </button>
        </div>
      </label>

      <label class="theta-field">
        <span>Password Baru</span>
        <div class="theta-field-row">
          <KeyRound :size="18" :stroke-width="1.9" />
          <input v-model="newPassword" :type="showNew ? 'text' : 'password'" autocomplete="new-password" placeholder="Password baru" />
          <button class="theta-field-icon" type="button" aria-label="Tampilkan password baru" @click="showNew = !showNew">
            <EyeOff v-if="showNew" :size="18" />
            <Eye v-else :size="18" />
          </button>
        </div>
      </label>

      <div class="password-requirements">
        <span :class="{ met: requirements.minLength }"><CheckCircle2 :size="13" /> Minimal 8 karakter</span>
        <span :class="{ met: requirements.mixedCase }"><CheckCircle2 :size="13" /> Huruf besar dan kecil</span>
        <span :class="{ met: requirements.number }"><CheckCircle2 :size="13" /> Mengandung angka</span>
        <span :class="{ met: requirements.symbol }"><CheckCircle2 :size="13" /> Mengandung simbol</span>
      </div>

      <label class="theta-field">
        <span>Tulis Ulang Password Baru</span>
        <div class="theta-field-row">
          <KeyRound :size="18" :stroke-width="1.9" />
          <input v-model="confirmation" :type="showConfirmation ? 'text' : 'password'" autocomplete="new-password" placeholder="Ulangi password baru" />
          <button class="theta-field-icon" type="button" aria-label="Tampilkan konfirmasi password" @click="showConfirmation = !showConfirmation">
            <EyeOff v-if="showConfirmation" :size="18" />
            <Eye v-else :size="18" />
          </button>
        </div>
      </label>

      <p v-if="error" class="alert">{{ error }}</p>

      <button class="theta-primary-button account-form-submit" type="submit" :disabled="saving">
        {{ saving ? 'Menyimpan...' : 'Simpan Password' }}
      </button>
    </form>

    <div v-if="success" class="theta-confirm-backdrop">
      <div class="theta-confirm-card profile-success-card" role="dialog" aria-modal="true" aria-label="Password berhasil diubah">
        <span class="profile-success-icon"><CheckCircle2 :size="40" /></span>
        <h3>Password berhasil diubah</h3>
        <p>Gunakan password baru saat masuk berikutnya.</p>
        <button class="theta-primary-button" type="button" @click="done">OK</button>
      </div>
    </div>
  </AppShell>
</template>
