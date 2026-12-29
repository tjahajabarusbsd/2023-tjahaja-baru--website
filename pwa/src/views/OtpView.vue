<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Clock3, RefreshCw } from 'lucide-vue-next'
import AuthFlowLayout from '../components/AuthFlowLayout.vue'
import { api } from '../lib/api'
import { beginAuthSuccess } from '../lib/authFlow'
import { backOr } from '../lib/nav'

const route = useRoute()
const router = useRouter()
const phone = computed(() => String(route.query.phone || ''))
const type = computed(() => (route.query.type === 'forgot' ? 'forgot' : 'register'))
const digits = ref(['', '', '', '', '', ''])
const inputs = ref([])
const seconds = ref(60)
const loading = ref(false)
const resending = ref(false)
const error = ref('')
const info = ref('')
let timer = null

const isForgot = computed(() => type.value === 'forgot')

function startTimer() {
  clearInterval(timer)
  seconds.value = 60
  timer = setInterval(() => {
    if (seconds.value <= 1) {
      seconds.value = 0
      clearInterval(timer)
      timer = null
    } else {
      seconds.value -= 1
    }
  }, 1000)
}

function focus(index) {
  nextTick(() => inputs.value[index]?.focus())
}

function handleInput(index, event) {
  const value = String(event.target.value || '').replace(/\D/g, '').slice(-1)
  digits.value[index] = value
  if (!value) return
  if (index < digits.value.length - 1) {
    focus(index + 1)
    return
  }
  verify()
}

function handleKeydown(index, event) {
  if (event.key === 'Backspace' && !digits.value[index] && index > 0) {
    focus(index - 1)
  }
}

function onPaste(event) {
  const text = event.clipboardData?.getData('text')?.replace(/\D/g, '').slice(0, 6) || ''
  if (!text) return
  event.preventDefault()
  digits.value = text.split('').concat(['', '', '', '', '', '']).slice(0, 6)
  focus(Math.min(text.length, 5))
  if (text.length === 6) verify()
}

async function verify() {
  if (loading.value) return
  const otp = digits.value.join('')
  if (otp.length < 6) {
    error.value = 'Kode OTP wajib diisi lengkap.'
    return
  }

  loading.value = true
  error.value = ''
  info.value = ''
  try {
    const endpoint = isForgot.value
      ? '/auth/verify-otp-forgot-password'
      : '/auth/verify-otp-register'
    const response = await api(endpoint, {
      method: 'POST',
      auth: false,
      body: { phone_number: phone.value, otp },
    })

    if (isForgot.value) {
      const resetToken = response.data?.reset_token
      if (!resetToken) {
        error.value = 'Token reset password tidak diterima. Silakan ulangi.'
        return
      }
      await router.replace({
        path: '/login/reset-password',
        query: { phone: phone.value, token: resetToken },
      })
    } else {
      beginAuthSuccess()
      await router.replace({ path: '/login/success', query: { type: 'register' } })
    }
  } catch (err) {
    error.value = err?.message || 'Kode OTP tidak valid.'
  } finally {
    loading.value = false
  }
}

async function resend() {
  if (seconds.value > 0 || resending.value) return
  resending.value = true
  error.value = ''
  info.value = ''
  try {
    const endpoint = isForgot.value ? '/resend-otp-forgot-password' : '/resend-otp-register'
    await api(endpoint, {
      method: 'POST',
      auth: false,
      body: { phone_number: phone.value },
    })
    digits.value = ['', '', '', '', '', '']
    info.value = 'Kode OTP baru sudah dikirim.'
    startTimer()
    focus(0)
  } catch (err) {
    error.value = err?.message || 'Gagal mengirim ulang kode OTP.'
  } finally {
    resending.value = false
  }
}

// "Ubah nomor" kembali ke form asal (Daftar / Lupa Password) lewat back(),
// bukan push, supaya history tidak menumpuk OTP ↔ form.
function changeNumber() {
  backOr(router, isForgot.value ? '/login/forgot' : '/login/register')
}

onMounted(() => {
  if (!phone.value) {
    router.replace({ path: isForgot.value ? '/login/forgot' : '/login/register' })
    return
  }
  startTimer()
  focus(0)
})

onBeforeUnmount(() => {
  clearInterval(timer)
})
</script>

<template>
  <AuthFlowLayout title="Verifikasi OTP">
    <div class="theta-otp-intro">
      <p>Kode verifikasi telah dikirim ke nomor</p>
      <strong>{{ phone }}</strong>
      <span v-if="isForgot">Masukkan kode untuk membuat password baru.</span>
      <span v-else>Silakan cek WhatsApp Anda dan masukkan 6 digit kode verifikasi di bawah ini.</span>
    </div>

    <div class="theta-otp-row" @keydown="error = ''" @paste="onPaste">
      <input
        v-for="(digit, index) in digits"
        :key="index"
        :ref="(el) => (inputs[index] = el)"
        :value="digit"
        type="text"
        inputmode="numeric"
        maxlength="1"
        autocomplete="one-time-code"
        :aria-label="`Digit OTP ${index + 1}`"
        @input="handleInput(index, $event)"
        @keydown="handleKeydown(index, $event)"
      />
    </div>

    <p v-if="error" class="alert">{{ error }}</p>
    <p v-if="info" class="theta-otp-info">{{ info }}</p>

    <button class="theta-primary-button theta-auth-submit" type="button" :disabled="loading" @click="verify">
      {{ loading ? 'Memverifikasi...' : 'Verifikasi' }}
    </button>

    <button class="theta-otp-resend" type="button" :disabled="seconds > 0 || resending" @click="resend">
      <RefreshCw :size="15" :class="{ spin: resending }" />
      <template v-if="seconds > 0">
        <Clock3 :size="14" /> Kirim ulang dalam {{ seconds }}s
      </template>
      <template v-else>{{ resending ? 'Mengirim...' : 'Kirim ulang kode OTP' }}</template>
    </button>

    <p class="theta-auth-switch">
      Salah nomor?
      <a :href="isForgot ? '#/login/forgot' : '#/login/register'" @click.prevent="changeNumber">Ubah nomor</a>
    </p>
  </AuthFlowLayout>
</template>
