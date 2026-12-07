<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { Phone, Send } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const router = useRouter()
const phone = ref('')
const saving = ref(false)
const error = ref('')

function validate() {
  const value = phone.value.trim()
  if (!value) return 'Nomor HP baru wajib diisi.'
  if (!/^(\+62|62|0)8[1-9][0-9]{7,10}$/.test(value)) return 'Format nomor HP tidak valid. Gunakan nomor Indonesia yang aktif.'
  return ''
}

async function submit() {
  if (saving.value) return
  error.value = validate()
  if (error.value) return

  saving.value = true
  try {
    const response = await api('/account/request-ganti-nomor-hp', {
      method: 'POST',
      body: { new_phone_number: phone.value.trim() },
    })
    const newPhone = response.data?.new_phone_number || phone.value.trim()
    router.push({ path: '/account/settings/phone/otp', query: { phone: newPhone } })
  } catch (err) {
    error.value = err?.message || 'Kode OTP gagal dikirim. Coba lagi nanti.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <AppShell title="Ganti Nomor HP" subtitle="Kami akan mengirim kode OTP ke nomor baru." hide-nav>
    <form class="account-form" @submit.prevent="submit">
      <p class="account-form-lead">
        Masukkan nomor HP baru yang aktif. Kode verifikasi akan dikirim melalui WhatsApp
        ke nomor tersebut.
      </p>

      <label class="theta-field">
        <span>Nomor HP Baru</span>
        <div class="theta-field-row">
          <Phone :size="18" :stroke-width="1.9" />
          <input v-model="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="Contoh: 08123456789" />
        </div>
      </label>

      <p v-if="error" class="alert">{{ error }}</p>

      <button class="theta-primary-button account-form-submit" type="submit" :disabled="saving">
        <Send :size="16" />
        {{ saving ? 'Mengirim OTP...' : 'Kirim Kode OTP' }}
      </button>
    </form>
  </AppShell>
</template>
