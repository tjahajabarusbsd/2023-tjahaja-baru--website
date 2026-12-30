<script setup>
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { CalendarDays, Eye, EyeOff, Gift, LockKeyhole, Phone, UserRound } from 'lucide-vue-next'
import AuthFlowLayout from '../components/AuthFlowLayout.vue'
import { api } from '../lib/api'
import { backTo } from '../lib/nav'

const router = useRouter()
const route = useRoute()
const name = ref('')
const referralCode = ref('')
const birthDate = ref('')
const phone = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const showPassword = ref(false)
const showConfirmation = ref(false)
const submitting = ref(false)
const error = ref('')

function isoLocalDate(date) {
  const pad = (value) => String(value).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

// Batas umur: pendaftar wajib berusia minimal 18 tahun.
function minBirthDate() {
  const limit = new Date()
  limit.setHours(0, 0, 0, 0)
  limit.setFullYear(limit.getFullYear() - 18)
  return limit
}

const maxBirthDate = isoLocalDate(minBirthDate())

onMounted(() => {
  const fromQuery = String(route.query.ref || '').trim().toUpperCase().slice(0, 20)
  if (fromQuery) referralCode.value = fromQuery
})

function onReferralInput(event) {
  referralCode.value = String(event.target.value || '').replace(/\s+/g, '').toUpperCase().slice(0, 20)
}

// Backend menerima birth_date dd/mm/yyyy, sama seperti form Profil Saya.
function toBackendDate(isoDate) {
  const [year, month, day] = isoDate.split('-')
  return `${day}/${month}/${year}`
}

function validate() {
  const fullName = name.value.trim()
  if (!fullName) return 'Nama wajib diisi.'
  if (!/^(?=.*\p{L})[\p{L}\s.'-]+$/u.test(fullName)) return 'Nama hanya boleh berisi huruf, spasi, titik, tanda petik, dan tanda hubung.'
  if (fullName.length > 50) return 'Nama tidak boleh lebih dari 50 karakter.'
  if (!birthDate.value) return 'Tanggal lahir wajib diisi.'
  if (new Date(`${birthDate.value}T00:00:00`) > minBirthDate()) {
    return 'Anda harus berusia minimal 18 tahun untuk mendaftar.'
  }
  if (!phone.value.trim()) return 'Nomor HP wajib diisi.'
  if (!/^(\+62|62|0)8[1-9][0-9]{7,10}$/.test(phone.value.trim())) {
    return 'Format nomor HP tidak valid.'
  }
  if (referralCode.value.trim().length > 20) return 'Kode referral maksimal 20 karakter.'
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
        birth_date: toBackendDate(birthDate.value),
        phone_number: phone.value.trim(),
        password: password.value,
        password_confirmation: passwordConfirmation.value,
        ...(referralCode.value.trim() ? { referral_code: referralCode.value.trim() } : {}),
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
    <form class="theta-auth-form" novalidate @submit.prevent="submit">
      <label class="theta-field">
        <span>Nama</span>
        <div class="theta-field-row">
          <UserRound :size="18" :stroke-width="1.9" />
          <input v-model="name" type="text" autocomplete="name" placeholder="Nama lengkap" />
        </div>
      </label>

      <label class="theta-field">
        <span>Tanggal Lahir</span>
        <div class="theta-field-row">
          <CalendarDays :size="18" :stroke-width="1.9" />
          <input v-model="birthDate" type="date" autocomplete="bday" :max="maxBirthDate" />
        </div>
        <small class="theta-field-note">Calon member harus berusia minimal 18 tahun.</small>
      </label>

      <label class="theta-field">
        <span>Nomor HP Whatsapp</span>
        <div class="theta-field-row">
          <Phone :size="18" :stroke-width="1.9" />
          <input v-model="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="Nomor HP aktif" />
        </div>
      </label>

      <label class="theta-field">
        <span>Kode referral (opsional)</span>
        <div class="theta-field-row">
          <Gift :size="18" :stroke-width="1.9" />
          <input
            :value="referralCode"
            type="text"
            autocomplete="off"
            autocapitalize="characters"
            maxlength="20"
            placeholder="Kosongkan jika tidak ada"
            @input="onReferralInput"
          />
        </div>
        <small class="theta-field-note">Punya kode dari teman? Isi di sini. Jika kode tidak valid, kosongkan untuk melanjutkan pendaftaran.</small>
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

<style scoped>
.theta-field-note {
  display: block;
  margin-top: 6px;
  color: var(--muted);
  font-size: 11px;
}
</style>
