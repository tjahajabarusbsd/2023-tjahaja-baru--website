<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { AlertCircle, CheckCircle2, Clock, ImagePlus, ShieldCheck, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { compressImageFile } from '../lib/image'
import { backTo } from '../lib/nav'

const router = useRouter()
const loading = ref(true)
const saving = ref(false)
const deleting = ref(false)
const error = ref('')
const success = ref('')
const identity = ref(null)

const form = reactive({
  nik: '',
  nama_ktp: '',
  setuju_data: false,
})

const files = reactive({ ktp: null, selfie: null })
const previews = reactive({ ktp: '', selfie: '' })
const processing = reactive({ ktp: false, selfie: false })

const status = computed(() => identity.value?.status || 'belum')
const canSubmit = computed(() => identity.value?.can_submit === true)
const nikValid = computed(() => {
  const nik = form.nik.replace(/\D/g, '')
  return /^\d{16}$/.test(nik) && !/^(\d)\1{15}$/.test(nik)
})
const namaValid = computed(() => /^(?=.*\p{L})[\p{L}\s.'-]{3,100}$/u.test(form.nama_ktp.trim()))
const formValid = computed(() => (
  nikValid.value
  && namaValid.value
  && Boolean(files.ktp)
  && Boolean(files.selfie)
  && form.setuju_data
))

function kembaliKeAkun() {
  // Kembali ke halaman asal bila memang Akun; kalau tidak, ganti entri
  // sekarang dengan /account supaya tombol back tidak memutar
  // Akun <-> Verifikasi identitas.
  backTo(router, '/account')
}

const statusTitle = computed(() => {
  if (status.value === 'pending') return 'Menunggu verifikasi admin'
  if (status.value === 'verified') return 'Identitas terverifikasi'
  if (status.value === 'rejected') return 'Verifikasi ditolak'
  return 'Verifikasi identitas belum selesai'
})

const statusIcon = computed(() => {
  if (status.value === 'verified') return CheckCircle2
  if (status.value === 'pending') return Clock
  if (status.value === 'rejected') return AlertCircle
  return ShieldCheck
})

async function load() {
  loading.value = true
  error.value = ''

  try {
    const response = await api('/identity', { cache: false })
    identity.value = response.data || null
  } catch (err) {
    error.value = err?.message || 'Status verifikasi belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

function onNikInput(event) {
  form.nik = String(event.target.value || '').replace(/\D/g, '').slice(0, 16)
}

async function pilihFoto(jenis, event) {
  const input = event.target
  const file = input.files?.[0] || null
  input.value = ''

  if (!file) return
  error.value = ''

  if (!file.type.startsWith('image/')) {
    error.value = 'Berkas harus berupa gambar JPG atau PNG.'
    return
  }

  processing[jenis] = true

  try {
    const compressed = await compressImageFile(file, {
      maxDimension: 1600,
      quality: 0.84,
      maxBytes: 5 * 1024 * 1024,
    })

    if (previews[jenis]) URL.revokeObjectURL(previews[jenis])
    files[jenis] = compressed
    previews[jenis] = URL.createObjectURL(compressed)
  } catch (err) {
    error.value = err?.message || 'Foto gagal diproses.'
  } finally {
    processing[jenis] = false
  }
}

function hapusFoto(jenis) {
  if (previews[jenis]) URL.revokeObjectURL(previews[jenis])
  previews[jenis] = ''
  files[jenis] = null
}

async function kirim() {
  if (!formValid.value || saving.value) return

  saving.value = true
  error.value = ''
  success.value = ''

  try {
    const body = new FormData()
    body.append('nik', form.nik.replace(/\D/g, ''))
    body.append('nama_ktp', form.nama_ktp.trim())
    body.append('foto_ktp', files.ktp)
    body.append('foto_selfie', files.selfie)
    body.append('setuju_data', '1')

    const response = await api('/identity', { method: 'POST', body })
    identity.value = response.data || { ...(identity.value || {}), status: 'pending', can_submit: false }
    success.value = response.message || 'Pengajuan verifikasi berhasil dikirim.'
    form.nik = ''
    form.nama_ktp = ''
    form.setuju_data = false
    hapusFoto('ktp')
    hapusFoto('selfie')
  } catch (err) {
    const firstError = err?.payload?.errors ? Object.values(err.payload.errors)[0]?.[0] : ''
    error.value = firstError || err?.message || 'Pengajuan verifikasi gagal dikirim. Coba lagi.'
  } finally {
    saving.value = false
  }
}

async function hapusDokumen() {
  if (deleting.value) return
  if (!window.confirm('Hapus foto KTP dan swafoto yang tersimpan? Status verifikasi tidak berubah.')) return

  deleting.value = true
  error.value = ''
  success.value = ''

  try {
    const response = await api('/identity/documents', { method: 'DELETE' })
    success.value = response.message || 'Dokumen verifikasi berhasil dihapus.'
    await load()
  } catch (err) {
    error.value = err?.message || 'Dokumen gagal dihapus.'
  } finally {
    deleting.value = false
  }
}

async function refreshStatus() {
  if (loading.value || saving.value) return
  try {
    const response = await api('/identity', { cache: false })
    identity.value = response.data || null
  } catch (err) {
    // Abaikan gagal jaringan saat refresh latar; pesan error utama dari load().
  }
}

function onVisibilityChange() {
  if (document.visibilityState === 'visible') refreshStatus()
}

onMounted(() => {
  load()
  // Admin bisa menyetujui/menolak kapan saja; segarkan saat tab kembali aktif.
  window.addEventListener('focus', refreshStatus)
  document.addEventListener('visibilitychange', onVisibilityChange)
})

onUnmounted(() => {
  window.removeEventListener('focus', refreshStatus)
  document.removeEventListener('visibilitychange', onVisibilityChange)
})
</script>

<template>
  <AppShell title="Verifikasi identitas" subtitle="KTP + swafoto memegang KTP" hide-nav>
    <p v-if="error" class="alert">{{ error }}</p>
    <p v-if="success" class="identity-success">{{ success }}</p>

    <div v-if="loading" class="theta-loading">Memuat status verifikasi...</div>

    <template v-else>
      <section v-if="identity" class="identity-card" :class="`is-${status}`">
        <div class="identity-card-head">
          <span class="identity-card-icon">
            <component :is="statusIcon" :size="20" />
          </span>
          <div>
            <strong>{{ statusTitle }}</strong>
            <p v-if="status === 'pending'">
              Dokumen Anda sedang diperiksa admin THETA. Proses pemeriksaan maksimal 1×24 jam.
            </p>
            <p v-else-if="status === 'verified'">
              Akun Anda sudah terverifikasi. Anda bisa memasang iklan motor bekas, mengajukan Kredit
              Dana Tunai, dan didaftarkan sebagai pengurus klub.
            </p>
            <p v-else-if="status === 'rejected'">
              {{ identity.catatan_admin || 'Dokumen belum memenuhi syarat. Silakan unggah ulang.' }}
            </p>
            <p v-else>
              Foto KTP + swafoto memegang KTP. Dibutuhkan untuk referral motor, jual motor bekas,
              Kredit Dana Tunai, dan menjadi pengurus klub.
            </p>
          </div>
        </div>

        <dl v-if="identity.submitted_at || identity.nik_masked" class="identity-meta">
          <template v-if="identity.nik_masked">
            <dt>NIK</dt>
            <dd>{{ identity.nik_masked }}</dd>
          </template>
          <template v-if="identity.submitted_at">
            <dt>Dikirim</dt>
            <dd>{{ new Date(identity.submitted_at).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) }}</dd>
          </template>
          <template v-if="identity.catatan_admin && status === 'rejected'">
            <dt>Catatan admin</dt>
            <dd>{{ identity.catatan_admin }}</dd>
          </template>
        </dl>

        <button
          v-if="identity.has_documents && status !== 'pending'"
          class="identity-delete-link"
          type="button"
          :disabled="deleting"
          @click="hapusDokumen"
        >
          {{ deleting ? 'Menghapus...' : 'Hapus dokumen saya' }}
        </button>

        <button
          v-if="status === 'pending'"
          class="theta-outline-button identity-home-link"
          type="button"
          @click="kembaliKeAkun"
        >
          Kembali ke Akun
        </button>
      </section>

      <form v-if="canSubmit" class="identity-form" novalidate @submit.prevent="kirim">
        <div class="identity-section">
          <h2>Data sesuai KTP</h2>

          <label class="theta-field">
            <span>NIK (16 digit)</span>
            <div class="theta-field-row">
              <input
                :value="form.nik"
                type="text"
                inputmode="numeric"
                maxlength="16"
                autocomplete="off"
                placeholder="Nomor Induk Kependudukan"
                @input="onNikInput"
              />
            </div>
            <small class="identity-hint">Lihat NIK di bagian atas KTP dan ketik 16 digit angkanya.</small>
          </label>

          <label class="theta-field">
            <span>Nama sesuai KTP</span>
            <div class="theta-field-row">
              <input v-model="form.nama_ktp" type="text" maxlength="100" autocomplete="name" placeholder="Nama lengkap di KTP" />
            </div>
          </label>
        </div>

        <div class="identity-section">
          <h2>Unggah dokumen</h2>
          <p class="identity-guide">
            KTP terlihat jelas dan tidak terpotong; swafoto memegang KTP dengan wajah dan KTP terbaca.
            Foto JPG/PNG otomatis dikompres sebelum dikirim. Data hanya untuk verifikasi, dibagikan ke
            PT BPR Tjahaja Baru <b>hanya</b> bila Anda mengajukan Kredit Dana Tunai, dan dapat diminta hapus.
          </p>

          <div class="identity-slots">
            <label class="identity-slot" :class="{ 'is-filled': previews.ktp }">
              <template v-if="previews.ktp">
                <img :src="previews.ktp" alt="Foto KTP" />
                <button type="button" class="identity-slot-remove" aria-label="Hapus foto KTP" @click.prevent.stop="hapusFoto('ktp')">
                  <X :size="14" />
                </button>
              </template>
              <template v-else>
                <ImagePlus :size="20" />
                <strong>Foto KTP</strong>
                <span>{{ processing.ktp ? 'Memproses...' : '+ Pilih foto' }}</span>
              </template>
              <input type="file" accept="image/*" hidden @change="pilihFoto('ktp', $event)" />
            </label>

            <label class="identity-slot" :class="{ 'is-filled': previews.selfie }">
              <template v-if="previews.selfie">
                <img :src="previews.selfie" alt="Swafoto memegang KTP" />
                <button type="button" class="identity-slot-remove" aria-label="Hapus swafoto" @click.prevent.stop="hapusFoto('selfie')">
                  <X :size="14" />
                </button>
              </template>
              <template v-else>
                <ImagePlus :size="20" />
                <strong>Swafoto memegang KTP</strong>
                <span>{{ processing.selfie ? 'Memproses...' : '+ Pilih foto' }}</span>
              </template>
              <input type="file" accept="image/*" hidden @change="pilihFoto('selfie', $event)" />
            </label>
          </div>
        </div>

        <label class="identity-consent">
          <input v-model="form.setuju_data" type="checkbox" />
          <span>
            Saya menyetujui data KTP dan swafoto saya digunakan untuk verifikasi identitas, dibagikan ke
            PT BPR Tjahaja Baru hanya bila saya mengajukan Kredit Dana Tunai, dan saya dapat meminta
            penghapusan dokumen.
          </span>
        </label>

        <p v-if="form.nik && !nikValid" class="identity-error">NIK harus 16 digit angka.</p>

        <button class="theta-primary-button identity-submit" type="submit" :disabled="!formValid || saving">
          {{ saving ? 'Mengirim...' : status === 'rejected' ? 'Unggah ulang verifikasi' : 'Kirim verifikasi' }}
        </button>
      </form>
    </template>
  </AppShell>
</template>
