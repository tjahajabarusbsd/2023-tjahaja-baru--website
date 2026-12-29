<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { Check, RefreshCw, ShieldCheck } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const router = useRouter()
const nomorRangka = ref('')
const phone = ref('')
const nik = ref('')
const submitting = ref(false)
const error = ref('')
const success = ref(false)
const successVerified = ref(false)
const successMotorId = ref('')

function validatePhone(value) {
  return /^(\+62|62|0)8[1-9][0-9]{7,10}$/.test(String(value || '').trim())
}

function normalizedRangka() {
  return String(nomorRangka.value || '').replace(/\s+/g, '').toUpperCase()
}

function normalizedNik() {
  return String(nik.value || '').replace(/\D/g, '')
}

function validate() {
  if (!normalizedRangka()) return 'Nomor rangka wajib diisi.'
  if (!/^[A-Z0-9]{5,20}$/.test(normalizedRangka())) return 'Nomor rangka hanya huruf dan angka (5–20 karakter).'
  if (!phone.value.trim()) return 'Nomor HP wajib diisi.'
  if (!validatePhone(phone.value)) return 'Format nomor HP tidak valid.'
  if (!normalizedNik()) return 'NIK wajib diisi.'
  if (normalizedNik().length !== 16) return 'NIK harus terdiri dari 16 digit angka.'
  return ''
}

async function submit() {
  if (submitting.value) return
  error.value = validate()
  if (error.value) return

  submitting.value = true
  try {
    const response = await api('/motor-registration', {
      method: 'POST',
      body: {
        nomor_rangka: normalizedRangka(),
        phone_number: phone.value.trim(),
        nik: normalizedNik(),
      },
    })
    successMotorId.value = String(response.data?.motor_id || '')
    successVerified.value = response.data?.status_verifikasi === 'verified'
    success.value = true
  } catch (err) {
    error.value = err?.message || 'Gagal mendaftarkan motor. Coba lagi nanti.'
  } finally {
    submitting.value = false
  }
}

function backToMotor() {
  router.replace('/consumer/motor-saya')
}
</script>

<template>
  <AppShell hide-nav :hide-topbar="success" title="Tambah Motor" subtitle="Daftarkan motor Anda">
    <div v-if="success" class="theta-add-success">
      <span class="theta-add-success-icon"><Check :size="46" :stroke-width="2.4" /></span>
      <h1>{{ successVerified ? 'Motor Anda sudah terverifikasi!' : 'Motor Anda telah berhasil ditambahkan!' }}</h1>
      <p v-if="successVerified">
        Nomor rangka dan NIK cocok dengan data pembelian Tjahaja Baru Sumatera Barat.
        Motor Anda langsung terverifikasi.
      </p>
      <p v-else>
        Proses verifikasi memerlukan waktu paling lambat hingga 2 hari kerja.
        Anda akan menerima notifikasi setelah motor Anda berhasil diverifikasi.
      </p>
      <div v-if="successMotorId" class="theta-add-success-id">
        <span>ID pendaftaran</span>
        <strong>{{ successMotorId }}</strong>
      </div>
      <button class="theta-primary-button" type="button" @click="backToMotor">Kembali</button>
    </div>

    <form v-else class="theta-add-motor" @submit.prevent="submit">
      <p class="theta-add-copy">
        Silahkan masukkan nomor rangka motor Anda yang dapat ditemukan di STNK atau motor Anda.
      </p>

      <p class="theta-add-copy">Hanya motor pembelian di Tjahaja Baru Sumatera Barat.</p>

      <label class="theta-field">
        <span>Nomor Rangka</span>
        <div class="theta-field-row">
          <input
            v-model="nomorRangka"
            type="text"
            autocomplete="off"
            placeholder="Masukkan nomor rangka"
            @blur="nomorRangka = nomorRangka.toUpperCase()"
          />
        </div>
      </label>

      <p class="theta-add-copy">
        Silahkan masukkan nomor HP yang tercatat pada saat pembelian.
      </p>

      <label class="theta-field">
        <span>Nomor HP</span>
        <div class="theta-field-row">
          <input v-model="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="Nomor HP yang terdaftar" />
        </div>
      </label>

      <p class="theta-add-copy">
        Masukkan NIK pemilik yang tercatat pada saat pembelian untuk verifikasi otomatis.
      </p>

      <label class="theta-field">
        <span>NIK</span>
        <div class="theta-field-row">
          <input
            v-model="nik"
            type="text"
            inputmode="numeric"
            autocomplete="off"
            maxlength="16"
            placeholder="16 digit NIK"
            @input="nik = String(nik || '').replace(/\D/g, '').slice(0, 16)"
          />
        </div>
      </label>

      <p class="theta-add-file-note">
        <ShieldCheck :size="13" />
        NIK dipakai hanya untuk mencocokkan data pembelian dan tidak ditampilkan ke publik.
      </p>

      <p v-if="error" class="alert">{{ error }}</p>

      <button class="theta-primary-button theta-add-submit" type="submit" :disabled="submitting">
        <RefreshCw v-if="submitting" :size="15" class="spin" />
        {{ submitting ? 'Mengirim...' : 'Selanjutnya' }}
      </button>
    </form>
  </AppShell>
</template>
