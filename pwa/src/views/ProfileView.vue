<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Camera, CheckCircle2, Phone, Save, UserRound, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import PushNotificationToggle from '../components/PushNotificationToggle.vue'
import { api } from '../lib/api'
import { compressImageFile } from '../lib/image'
import { session, setSession } from '../lib/session'

const router = useRouter()
const profile = ref(null)
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const success = ref(false)
const name = ref('')
const gender = ref('')
const birthDate = ref('')
const phone = ref('')
const photoInput = ref(null)
const photoFile = ref(null)
const photoPreview = ref('')
const photoBroken = ref(false)

const avatarUrl = computed(() => {
  if (photoPreview.value) return photoPreview.value
  if (photoBroken.value) return ''
  const url = String(profile.value?.foto_profil || '').trim()
  return url && !url.endsWith('/') ? url : ''
})
const initial = computed(() => (name.value || profile.value?.name || 'θ').trim().charAt(0).toUpperCase())

function normalizeDate(value) {
  const text = String(value || '').trim()
  if (!text) return ''
  if (/^\d{4}-\d{2}-\d{2}/.test(text)) return text.slice(0, 10)
  const match = text.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/)
  if (!match) return ''
  return `${match[3]}-${match[2].padStart(2, '0')}-${match[1].padStart(2, '0')}`
}

function backendDate(value) {
  if (!value) return ''
  const parts = value.split('-')
  if (parts.length !== 3) return ''
  return `${parts[2]}/${parts[1]}/${parts[0]}`
}

async function loadProfile() {
  loading.value = true
  error.value = ''
  try {
    const response = await api('/account/profile')
    const data = response.data || {}
    profile.value = data
    photoBroken.value = false
    name.value = data.name || ''
    gender.value = data.jenis_kelamin || ''
    birthDate.value = normalizeDate(data.tanggal_lahir)
    phone.value = data.no_handphone || ''
  } catch (err) {
    error.value = err?.message || 'Profil belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

function pickPhoto() {
  photoInput.value?.click()
}

async function onPhotoChange(event) {
  const file = event.target.files?.[0] || null
  event.target.value = ''
  if (!file) return
  if (!['image/jpeg', 'image/png'].includes(file.type)) {
    error.value = 'Foto profil harus berformat JPG atau PNG.'
    return
  }

  try {
    // Foto kamera HP bisa > 2 MB; kompres dulu sebelum dikirim ke server.
    const compressed = await compressImageFile(file, {
      maxDimension: 1200,
      quality: 0.82,
      maxBytes: 2 * 1024 * 1024,
    })
    if (photoPreview.value) URL.revokeObjectURL(photoPreview.value)
    photoFile.value = compressed
    photoPreview.value = URL.createObjectURL(compressed)
    photoBroken.value = false
    error.value = ''
  } catch (err) {
    error.value = err?.message || 'Foto profil tidak dapat diproses.'
  }
}

function clearPhoto() {
  if (photoPreview.value) URL.revokeObjectURL(photoPreview.value)
  photoPreview.value = ''
  photoFile.value = null
  if (photoInput.value) photoInput.value.value = ''
}

// Profil juga dijaga minimal 18 tahun (sama dengan form daftar).
function isoLocalDate(date) {
  const pad = (value) => String(value).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

function minBirthDate() {
  const limit = new Date()
  limit.setHours(0, 0, 0, 0)
  limit.setFullYear(limit.getFullYear() - 18)
  return limit
}

const maxBirthDate = isoLocalDate(minBirthDate())

function validate() {
  const trimmedName = name.value.trim()
  if (!trimmedName) return 'Nama lengkap wajib diisi.'
  if (!/^(?=.*\p{L})[\p{L}\s.'-]+$/u.test(trimmedName)) return 'Nama hanya boleh berisi huruf, spasi, titik, tanda petik, atau tanda hubung.'
  if (trimmedName.length > 50) return 'Nama maksimal 50 karakter.'
  if (!gender.value) return 'Jenis kelamin wajib dipilih.'
  if (!birthDate.value) return 'Tanggal lahir wajib diisi.'
  if (new Date(`${birthDate.value}T00:00:00`) > minBirthDate()) return 'Anda harus berusia minimal 18 tahun.'
  return ''
}

async function save() {
  if (saving.value) return
  error.value = validate()
  if (error.value) return

  saving.value = true
  try {
    const formData = new FormData()
    formData.append('full_name', name.value.trim())
    formData.append('gender', gender.value)
    formData.append('birth_date', backendDate(birthDate.value))
    if (photoFile.value) formData.append('photo_filename', photoFile.value)

    await api('/account/profile/edit', { method: 'POST', body: formData })
    await loadProfile()
    setSession(session.token, session.role, { ...(session.user || {}), name: name.value.trim() })
    success.value = true
    clearPhoto()
  } catch (err) {
    error.value = err?.message || 'Profil gagal diperbarui. Coba lagi nanti.'
  } finally {
    saving.value = false
  }
}

function closeSuccess() {
  success.value = false
  router.back()
}

onMounted(loadProfile)
onBeforeUnmount(() => {
  if (photoPreview.value) URL.revokeObjectURL(photoPreview.value)
})
</script>

<template>
  <AppShell title="Profil Saya" subtitle="Perbarui data akun Anda." hide-nav>
    <div v-if="loading" class="theta-my-motor-loading">
      <UserRound :size="22" class="spin" />
      <span>Memuat profil...</span>
    </div>

    <p v-else-if="error && !profile" class="alert">{{ error }}</p>

    <form v-else class="profile-edit" novalidate @submit.prevent="save">
      <PushNotificationToggle />

      <div class="profile-edit-avatar-wrap">
        <button class="profile-edit-avatar" type="button" aria-label="Pilih foto profil" @click="pickPhoto">
          <img v-if="avatarUrl" :src="avatarUrl" alt="Foto profil" @error="photoBroken = true" />
          <span v-else>{{ initial }}</span>
          <span class="profile-edit-camera"><Camera :size="15" /></span>
        </button>
        <span class="profile-edit-avatar-hint">Ketuk foto untuk mengganti</span>
        <input ref="photoInput" class="profile-edit-file-input" type="file" accept="image/jpeg,image/png" tabindex="-1" aria-hidden="true" @change="onPhotoChange" />
        <button v-if="photoPreview" class="profile-edit-remove-photo" type="button" @click="clearPhoto">
          <X :size="12" /> Batalkan foto baru
        </button>
      </div>

      <p class="profile-edit-note">Nomor HP tidak dapat diubah dari halaman ini. Gunakan Pengaturan → Ganti Nomor HP.</p>

      <label class="theta-field">
        <span>Nama Lengkap</span>
        <div class="theta-field-row">
          <UserRound :size="18" :stroke-width="1.9" />
          <input v-model="name" type="text" autocomplete="name" placeholder="Nama lengkap" />
        </div>
      </label>

      <label class="theta-field">
        <span>Tanggal Lahir</span>
        <div class="theta-field-row">
          <input v-model="birthDate" type="date" autocomplete="bday" :max="maxBirthDate" />
        </div>
        <small class="profile-edit-hint">Calon member harus berusia minimal 18 tahun.</small>
      </label>

      <label class="theta-field">
        <span>Jenis Kelamin</span>
        <div class="theta-field-row">
          <select v-model="gender" class="profile-edit-select">
            <option value="">Pilih jenis kelamin</option>
            <option value="L">Laki-laki</option>
            <option value="P">Perempuan</option>
          </select>
        </div>
      </label>

      <div class="theta-field">
        <span>Nomor HP</span>
        <div class="theta-field-row profile-edit-readonly">
          <Phone :size="18" :stroke-width="1.9" />
          <input :value="phone || '-'" type="tel" readonly />
        </div>
      </div>

      <p v-if="error" class="alert">{{ error }}</p>

      <button class="theta-primary-button profile-edit-submit" type="submit" :disabled="saving">
        <Save :size="16" />
        {{ saving ? 'Menyimpan...' : 'Simpan' }}
      </button>
    </form>

    <div v-if="success" class="theta-confirm-backdrop" @click.self="closeSuccess">
      <div class="theta-confirm-card profile-success-card" role="dialog" aria-modal="true" aria-label="Profil berhasil diperbarui">
        <span class="profile-success-icon"><CheckCircle2 :size="40" /></span>
        <h3>Profil berhasil diperbarui</h3>
        <p>Perubahan data profil Anda sudah tersimpan.</p>
        <button class="theta-primary-button" type="button" @click="closeSuccess">OK</button>
      </div>
    </div>
  </AppShell>
</template>

<style scoped>
.profile-edit-file-input {
  display: none;
}

.profile-edit-hint {
  display: block;
  margin-top: 6px;
  color: var(--muted);
  font-size: 11px;
}
</style>
