<script setup>
import { ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { AlertTriangle, ChevronRight, KeyRound, LockKeyhole, Phone, Settings, Trash2, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { removePushToken } from '../lib/push'
import { clearSession } from '../lib/session'

const router = useRouter()
const showDeleteConfirm = ref(false)
const deletePassword = ref('')
const deleteConfirm = ref('')
const deleteError = ref('')
const deleting = ref(false)

function openDelete() {
  deletePassword.value = ''
  deleteConfirm.value = ''
  deleteError.value = ''
  showDeleteConfirm.value = true
}

function closeDelete() {
  if (!deleting.value) showDeleteConfirm.value = false
}

async function submitDelete() {
  if (deleting.value) return
  deleteError.value = ''

  if (!deletePassword.value) {
    deleteError.value = 'Password wajib diisi.'
    return
  }
  if (deleteConfirm.value.trim().toUpperCase() !== 'HAPUS') {
    deleteError.value = 'Ketik HAPUS untuk mengonfirmasi.'
    return
  }

  deleting.value = true
  try {
    await removePushToken().catch(() => {})
    await api('/account', {
      method: 'DELETE',
      body: { password: deletePassword.value, confirm: 'HAPUS' },
      clearAuthOn401: false,
    })
    clearSession()
    await router.replace({ path: '/login', query: { deleted: '1' } })
  } catch (err) {
    deleteError.value = err?.message || 'Akun gagal dinonaktifkan. Coba lagi nanti.'
  } finally {
    deleting.value = false
  }
}
</script>

<template>
  <AppShell title="Pengaturan" subtitle="Keamanan dan data akun Anda." hide-nav>
    <section class="account-menu-section settings-first-section">
      <h2>KEAMANAN AKUN</h2>
      <div class="account-menu-card">
        <RouterLink class="account-menu-item" to="/account/settings/password">
          <span class="account-menu-icon neutral"><KeyRound :size="20" /></span>
          <span>Ganti Password</span>
          <ChevronRight :size="18" />
        </RouterLink>
        <RouterLink class="account-menu-item" to="/account/settings/phone">
          <span class="account-menu-icon neutral"><Phone :size="20" /></span>
          <span>Ganti Nomor HP</span>
          <ChevronRight :size="18" />
        </RouterLink>
      </div>
    </section>

    <div class="settings-tip">
      <Settings :size="16" />
      <span>Nomor HP dipakai untuk masuk dan menerima kode OTP WhatsApp.</span>
    </div>

    <section class="account-menu-section">
      <h2>NONAKTIFKAN AKUN</h2>
      <div class="account-menu-card">
        <button class="account-menu-item danger" type="button" @click="openDelete">
          <span class="account-menu-icon danger"><Trash2 :size="20" /></span>
          <span>Nonaktifkan akun</span>
          <ChevronRight :size="18" />
        </button>
      </div>
    </section>
    <p class="settings-danger-note">
      Akun yang dinonaktifkan tidak bisa dipakai masuk lagi. Data akun dan riwayat transaksi Anda belum dihapus.
    </p>

    <div v-if="showDeleteConfirm" class="theta-confirm-backdrop" @click.self="closeDelete">
      <div class="theta-confirm-card settings-delete-card" role="dialog" aria-modal="true" aria-label="Nonaktifkan akun">
        <button class="theta-confirm-close" type="button" aria-label="Tutup" :disabled="deleting" @click="closeDelete">
          <X :size="18" />
        </button>
        <span class="settings-delete-icon"><AlertTriangle :size="28" /></span>
        <h3>Nonaktifkan akun?</h3>
        <p>
          Akun tidak bisa dipakai masuk lagi. Data akun dan riwayat transaksi tidak dihapus pada tahap ini.
          Akun tidak dapat dinonaktifkan bila masih ada transaksi aktif (booking, pesanan, pengajuan Dana Tunai, atau iklan motor bekas).
        </p>

        <p v-if="deleteError" class="alert">{{ deleteError }}</p>

        <label class="theta-field">
          <span>Password</span>
          <div class="theta-field-row">
            <LockKeyhole :size="18" :stroke-width="1.9" />
            <input
              v-model="deletePassword"
              type="password"
              autocomplete="current-password"
              placeholder="Password akun"
              :disabled="deleting"
            />
          </div>
        </label>

        <label class="theta-field">
          <span>Ketik HAPUS untuk konfirmasi</span>
          <div class="theta-field-row">
            <input
              v-model="deleteConfirm"
              type="text"
              autocomplete="off"
              placeholder="HAPUS"
              :disabled="deleting"
            />
          </div>
        </label>

        <div class="theta-confirm-actions">
          <button class="theta-outline-button" type="button" :disabled="deleting" @click="closeDelete">Batal</button>
          <button class="theta-primary-button settings-delete-submit" type="button" :disabled="deleting" @click="submitDelete">
            {{ deleting ? 'Memproses...' : 'Nonaktifkan akun' }}
          </button>
        </div>
      </div>
    </div>
  </AppShell>
</template>

<style scoped>
.settings-danger-note {
  margin: 8px 2px 0;
  color: #6b7280;
  font-size: 11px;
  line-height: 1.5;
}
.settings-delete-card {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.settings-delete-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 48px;
  height: 48px;
  border-radius: 50%;
  background: #fdecec;
  color: #b91c1c;
}
.settings-delete-submit {
  background: #b91c1c;
  border-color: #b91c1c;
}
</style>
