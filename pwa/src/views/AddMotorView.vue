<script setup>
import { onBeforeUnmount, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Check, FileImage, RefreshCw, ShieldCheck, Upload, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const router = useRouter()
const nomorRangka = ref('')
const phone = ref('')
const ktpInput = ref(null)
const kkInput = ref(null)
const ktpFile = ref(null)
const kkFile = ref(null)
const ktpPreview = ref('')
const kkPreview = ref('')
const submitting = ref(false)
const error = ref('')
const success = ref(false)
const successMessage = ref('')
const successMotorId = ref('')

function validatePhone(value) {
  return /^(\+62|62|0)8[1-9][0-9]{7,10}$/.test(String(value || '').trim())
}

function validateImage(file) {
  if (!file) return 'File wajib dipilih.'
  if (!['image/jpeg', 'image/png'].includes(file.type)) return 'File harus berformat JPG atau PNG.'
  if (file.size > 2 * 1024 * 1024) return 'Ukuran file maksimal 2MB.'
  return ''
}

function releasePreview(type) {
  const current = type === 'ktp' ? ktpPreview.value : kkPreview.value
  if (current) URL.revokeObjectURL(current)
}

function pickImage(type) {
  if (type === 'ktp') ktpInput.value?.click()
  else kkInput.value?.click()
}

function onFileChange(type, event) {
  const file = event.target.files?.[0] || null
  if (!file) return

  const fileError = validateImage(file)
  if (fileError) {
    error.value = `${type === 'ktp' ? 'KTP' : 'KK'}: ${fileError}`
    event.target.value = ''
    return
  }

  error.value = ''
  releasePreview(type)
  const preview = URL.createObjectURL(file)
  if (type === 'ktp') {
    ktpFile.value = file
    ktpPreview.value = preview
  } else {
    kkFile.value = file
    kkPreview.value = preview
  }
}

function clearImage(type) {
  releasePreview(type)
  if (type === 'ktp') {
    ktpFile.value = null
    ktpPreview.value = ''
    if (ktpInput.value) ktpInput.value.value = ''
  } else {
    kkFile.value = null
    kkPreview.value = ''
    if (kkInput.value) kkInput.value.value = ''
  }
}

function validate() {
  if (!nomorRangka.value.trim()) return 'Nomor rangka wajib diisi.'
  if (!phone.value.trim()) return 'Nomor HP wajib diisi.'
  if (!validatePhone(phone.value)) return 'Format nomor HP tidak valid.'
  if (!ktpFile.value) return 'Foto KTP wajib diunggah.'
  if (!kkFile.value) return 'Foto KK wajib diunggah.'
  return ''
}

async function submit() {
  if (submitting.value) return
  error.value = validate()
  if (error.value) return

  submitting.value = true
  try {
    const formData = new FormData()
    formData.append('nomor_rangka', nomorRangka.value.trim().toUpperCase())
    formData.append('phone_number', phone.value.trim())
    formData.append('ktp', ktpFile.value)
    formData.append('kk', kkFile.value)

    const response = await api('/motor-registration', {
      method: 'POST',
      body: formData,
    })
    successMessage.value = response.message || 'Motor berhasil didaftarkan'
    successMotorId.value = String(response.data?.motor_id || '')
    success.value = true
    clearImage('ktp')
    clearImage('kk')
  } catch (err) {
    error.value = err?.message || 'Gagal mendaftarkan motor. Coba lagi nanti.'
  } finally {
    submitting.value = false
  }
}

function backToMotor() {
  router.replace('/consumer/motor-saya')
}

onBeforeUnmount(() => {
  releasePreview('ktp')
  releasePreview('kk')
})
</script>

<template>
  <AppShell hide-nav :hide-topbar="success" title="Tambah Motor" subtitle="Daftarkan motor Anda">
    <div v-if="success" class="theta-add-success">
      <span class="theta-add-success-icon"><Check :size="46" :stroke-width="2.4" /></span>
      <h1>Motor Anda telah berhasil ditambahkan!</h1>
      <p>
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
        Silahkan upload KTP dan KK yang tercatat pada saat pembelian.
      </p>

      <div class="theta-add-upload-field">
        <span class="theta-add-upload-label">KTP</span>
        <button class="theta-add-upload" type="button" @click="pickImage('ktp')">
          <img v-if="ktpPreview" :src="ktpPreview" alt="Preview KTP" />
          <template v-else>
            <span class="theta-add-upload-icon"><FileImage :size="30" /></span>
            <strong>Pilih foto KTP</strong>
            <small>Tap untuk memilih gambar dari galeri</small>
          </template>
        </button>
        <button v-if="ktpPreview" class="theta-add-upload-remove" type="button" @click="clearImage('ktp')">
          <X :size="13" /> Hapus KTP
        </button>
        <input ref="ktpInput" class="theta-add-file-input" type="file" accept="image/jpeg,image/png" @change="onFileChange('ktp', $event)" />
      </div>

      <div class="theta-add-upload-field">
        <span class="theta-add-upload-label">KK</span>
        <button class="theta-add-upload" type="button" @click="pickImage('kk')">
          <img v-if="kkPreview" :src="kkPreview" alt="Preview KK" />
          <template v-else>
            <span class="theta-add-upload-icon"><Upload :size="30" /></span>
            <strong>Pilih foto KK</strong>
            <small>Tap untuk memilih gambar dari galeri</small>
          </template>
        </button>
        <button v-if="kkPreview" class="theta-add-upload-remove" type="button" @click="clearImage('kk')">
          <X :size="13" /> Hapus KK
        </button>
        <input ref="kkInput" class="theta-add-file-input" type="file" accept="image/jpeg,image/png" @change="onFileChange('kk', $event)" />
      </div>

      <p class="theta-add-file-note">
        <ShieldCheck :size="13" />
        Format JPG/PNG, maksimal 2MB per file.
      </p>

      <p v-if="error" class="alert">{{ error }}</p>

      <button class="theta-primary-button theta-add-submit" type="submit" :disabled="submitting">
        <RefreshCw v-if="submitting" :size="15" class="spin" />
        {{ submitting ? 'Mengirim...' : 'Selanjutnya' }}
      </button>
    </form>
  </AppShell>
</template>
