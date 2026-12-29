<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { CheckCircle2, MessageCircle, ShieldCheck } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { session, setSession } from '../lib/session'

const route = useRoute()
const router = useRouter()
const phone = computed(() => String(route.query.phone || '').trim())
const digits = ref(['', '', '', '', '', ''])
const inputs = ref([])
const saving = ref(false)
const error = ref('')
const success = ref(false)
const resending = ref(false)
const seconds = ref(60)
let timer = null

const code = computed(() => digits.value.join(''))

function startTimer() {
  clearInterval(timer)
  seconds.value = 60
  timer = setInterval(() => {
    if (seconds.value <= 1) {
      seconds.value = 0
      clearInterval(timer)
    } else {
      seconds.value -= 1
    }
  }, 1000)
}

function focusInput(index) {
  nextTick(() => inputs.value[index]?.focus())
}

function onInput(index, event) {
  const value = event.target.value.replace(/\D/g, '').slice(-1)
  digits.value[index] = value
  event.target.value = value
  if (value && index < digits.value.length - 1) focusInput(index + 1)
  if (digits.value.every(Boolean)) verify()
}

function onKeydown(index, event) {
  if (event.key === 'Backspace' && !digits.value[index] && index > 0) focusInput(index - 1)
}

function onPaste(event) {
  const text = event.clipboardData?.getData('text')?.replace(/\D/g, '').slice(0, 6) || ''
  if (!text) return
  event.preventDefault()
  digits.value = text.split('').concat(['', '', '', '', '', '']).slice(0, 6)
  focusInput(Math.min(text.length, 5))
  if (text.length === 6) verify()
}

async function verify() {
  if (saving.value || code.value.length !== 6 || !phone.value) return
  saving.value = true
  error.value = ''
  try {
    const response = await api('/account/verify-ganti-nomor-hp', {
      method: 'POST',
      body: { phone_number: phone.value, otp: code.value },
    })
    setSession(session.token, session.role, { ...(session.user || {}), phone_number: response.data?.phone_number || phone.value })
    success.value = true
  } catch (err) {
    error.value = err?.message || 'Kode OTP tidak valid.'
    digits.value = ['', '', '', '', '', '']
    focusInput(0)
  } finally {
    saving.value = false
  }
}

async function resend() {
  if (resending.value || seconds.value > 0 || !phone.value) return
  resending.value = true
  error.value = ''
  try {
    await api('/account/resend-otp-change-number', {
      method: 'POST',
      body: { new_phone_number: phone.value },
    })
    startTimer()
  } catch (err) {
    error.value = err?.message || 'Kode OTP gagal dikirim ulang.'
  } finally {
    resending.value = false
  }
}

function closeSuccess() {
  success.value = false
  router.replace('/account')
}

onMounted(() => {
  if (!phone.value) router.replace('/account/settings/phone')
  else {
    startTimer()
    focusInput(0)
  }
})
onBeforeUnmount(() => clearInterval(timer))
</script>

<template>
  <AppShell title="Verifikasi Nomor HP" subtitle="Masukkan 6 digit kode dari WhatsApp." hide-nav>
    <div v-if="success" class="account-success-state">
      <span class="profile-success-icon"><CheckCircle2 :size="44" /></span>
      <h2>Nomor HP berhasil diganti</h2>
      <p>Nomor baru <strong>{{ phone }}</strong> sudah tersimpan di akun Anda.</p>
      <button class="theta-primary-button" type="button" @click="closeSuccess">Kembali ke Akun</button>
    </div>

    <template v-else>
      <div class="account-form account-form-lead-block">
        <span class="account-otp-icon"><MessageCircle :size="24" /></span>
        <p class="account-form-lead">
          Kode OTP telah dikirim ke <strong>{{ phone }}</strong>. Masukkan kode 6 digit untuk
          menyelesaikan perubahan nomor HP.
        </p>
      </div>

      <div class="account-otp-boxes" @paste="onPaste">
        <input
          v-for="(digit, index) in digits"
          :key="index"
          ref="inputs"
          :value="digit"
          type="text"
          inputmode="numeric"
          maxlength="1"
          autocomplete="one-time-code"
          :aria-label="`Digit ${index + 1}`"
          @input="onInput(index, $event)"
          @keydown="onKeydown(index, $event)"
        />
      </div>

      <p v-if="error" class="alert">{{ error }}</p>

      <button class="theta-primary-button account-form-submit" type="button" :disabled="saving || code.length !== 6" @click="verify">
        <ShieldCheck :size="16" />
        {{ saving ? 'Memverifikasi...' : 'Verifikasi' }}
      </button>

      <p class="account-otp-resend">
        <template v-if="seconds > 0">Kirim ulang kode dalam {{ seconds }} detik</template>
        <template v-else>
          Belum menerima kode?
          <button type="button" :disabled="resending" @click="resend">
            {{ resending ? 'Mengirim...' : 'Kirim ulang' }}
          </button>
        </template>
      </p>
    </template>
  </AppShell>
</template>
