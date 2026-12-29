<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { CheckCircle2, Clock3, Eye, EyeOff, KeyRound } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const router = useRouter()
const currentPassword = ref('')
const newPassword = ref('')
const confirmation = ref('')
const showCurrent = ref(false)
const showNew = ref(false)
const showConfirmation = ref(false)
const loadingProfile = ref(true)
const saving = ref(false)
const error = ref('')
const success = ref(false)
const profile = ref(null)

const requirements = computed(() => ({
  minLength: newPassword.value.length >= 8,
  mixedCase: /[A-Z]/.test(newPassword.value) && /[a-z]/.test(newPassword.value),
  number: /[0-9]/.test(newPassword.value),
  symbol: /[!@#$%^&*(),.?":{}|<>_\-+=[\]\\/;~`]/.test(newPassword.value),
}))

const passwordValid = computed(() => Object.values(requirements.value).every(Boolean))
const canChange = computed(() => profile.value?.can_change_password !== false)

function validate() {
  if (!currentPassword.value || !newPassword.value || !confirmation.value) return 'Semua field wajib diisi.'
  if (!passwordValid.value) return 'Password baru belum memenuhi semua syarat.'
  if (newPassword.value !== confirmation.value) return 'Password baru dan konfirmasi tidak sama.'
  if (newPassword.value === currentPassword.value) return 'Password baru tidak boleh sama dengan password saat ini.'
  return ''
}

async function loadProfile() {
  loadingProfile.value = true
  try {
    const response = await api('/merchant/profile')
    profile.value = response.data || null
  } catch (err) {
    error.value = err?.message || 'Status password belum bisa dimuat.'
  } finally {
    loadingProfile.value = false
  }
}

async function save() {
  if (saving.value || !canChange.value) return
  error.value = validate()
  if (error.value) return

  saving.value = true
  try {
    const response = await api('/merchant/change-password', {
      method: 'POST',
      clearAuthOn401: false,
      body: {
        current_password: currentPassword.value,
        password: newPassword.value,
        password_confirmation: confirmation.value,
      },
    })
    profile.value = { ...(profile.value || {}), ...(response.data || {}) }
    success.value = true
  } catch (err) {
    error.value = err?.message || 'Password gagal diubah. Coba lagi nanti.'
    // Bisa jadi server menolak karena batas 2×24 jam: segarkan status.
    if (err?.status === 422) loadProfile()
  } finally {
    saving.value = false
  }
}

function backToProfile() {
  router.replace('/merchant/profil')
}

onMounted(loadProfile)
</script>

<template>
  <AppShell
    role="cashier"
    title="Ganti Password"
    subtitle="Tanpa OTP, sekali setiap 2×24 jam."
  >
    <div v-if="success" class="mcpw-success">
      <span class="mcpw-success-icon"><CheckCircle2 :size="40" /></span>
      <h3>Password berhasil diubah</h3>
      <p>
        Gunakan password baru saat masuk berikutnya. Perubahan ini tercatat di log admin
        (waktu, IP, dan perangkat) tanpa menyimpan password Anda.
      </p>
      <button class="theta-primary-button" type="button" @click="backToProfile">
        Kembali ke Profil
      </button>
    </div>

    <template v-else>
      <p v-if="profile?.password_changed_at_label" class="mcpw-note">
        Password terakhir diubah: <strong>{{ profile.password_changed_at_label }}</strong>
      </p>

      <div v-if="!loadingProfile && !canChange" class="mcpw-cooldown">
        <Clock3 :size="20" />
        <div>
          <strong>Ganti password belum bisa dilakukan</strong>
          <p>
            Password hanya dapat diganti sekali setiap 2×24 jam. Silakan coba lagi mulai
            <strong>{{ profile?.password_next_change_at_label }}</strong>.
          </p>
        </div>
      </div>

      <form v-else class="account-form" @submit.prevent="save">
        <p class="account-form-lead">
          Masukkan password saat ini dan password baru. Proses ini tidak memakai kode OTP.
          Setelah berhasil, password baru tidak bisa diubah lagi selama 2×24 jam.
        </p>

        <label class="theta-field">
          <span>Password Saat Ini</span>
          <div class="theta-field-row">
            <KeyRound :size="18" :stroke-width="1.9" />
            <input
              v-model="currentPassword"
              :type="showCurrent ? 'text' : 'password'"
              autocomplete="current-password"
              placeholder="Password saat ini"
            />
            <button class="theta-field-icon" type="button" aria-label="Tampilkan password saat ini" @click="showCurrent = !showCurrent">
              <EyeOff v-if="showCurrent" :size="18" />
              <Eye v-else :size="18" />
            </button>
          </div>
        </label>

        <label class="theta-field">
          <span>Password Baru</span>
          <div class="theta-field-row">
            <KeyRound :size="18" :stroke-width="1.9" />
            <input
              v-model="newPassword"
              :type="showNew ? 'text' : 'password'"
              autocomplete="new-password"
              placeholder="Password baru"
            />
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
            <input
              v-model="confirmation"
              :type="showConfirmation ? 'text' : 'password'"
              autocomplete="new-password"
              placeholder="Ulangi password baru"
            />
            <button class="theta-field-icon" type="button" aria-label="Tampilkan konfirmasi password" @click="showConfirmation = !showConfirmation">
              <EyeOff v-if="showConfirmation" :size="18" />
              <Eye v-else :size="18" />
            </button>
          </div>
        </label>

        <p v-if="error" class="alert">{{ error }}</p>

        <button class="theta-primary-button account-form-submit" type="submit" :disabled="saving || loadingProfile">
          {{ saving ? 'Menyimpan...' : 'Simpan Password' }}
        </button>
      </form>
    </template>
  </AppShell>
</template>

<style scoped>
.mcpw-note {
  margin: 0 0 12px;
  padding: 10px 12px;
  border-radius: 12px;
  background: #f1f5f9;
  color: #475569;
  font-size: 12px;
}

.mcpw-cooldown {
  display: flex;
  gap: 12px;
  padding: 14px;
  border-radius: 16px;
  background: #fef3c7;
  color: #92400e;
}

.mcpw-cooldown svg {
  flex: 0 0 auto;
  margin-top: 2px;
}

.mcpw-cooldown strong {
  font-size: 13px;
}

.mcpw-cooldown p {
  margin: 4px 0 0;
  font-size: 12px;
  line-height: 1.55;
}

.mcpw-success {
  display: grid;
  gap: 10px;
  justify-items: center;
  padding: 28px 18px;
  border-radius: 18px;
  background: #ffffff;
  box-shadow: 0 2px 12px rgba(15, 23, 42, 0.06);
  text-align: center;
}

.mcpw-success-icon {
  display: grid;
  width: 72px;
  height: 72px;
  place-items: center;
  border-radius: 50%;
  background: #dcfce7;
  color: #15803d;
}

.mcpw-success h3 {
  margin: 0;
  color: #0f172a;
  font-size: 17px;
}

.mcpw-success p {
  margin: 0 0 6px;
  color: #475569;
  font-size: 12.5px;
  line-height: 1.55;
}
</style>
