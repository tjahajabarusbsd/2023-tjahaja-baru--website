<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { CheckCircle2, ImagePlus, ShieldCheck, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { compressImageFile } from '../lib/image'

const SLOT_FOTO = [
  { key: 'depan', label: '+ Depan' },
  { key: 'samping_kiri', label: '+ Samping kiri' },
  { key: 'samping_kanan', label: '+ Samping kanan' },
  { key: 'belakang', label: '+ Belakang' },
  { key: 'odometer', label: '+ Odometer' },
  { key: 'mesin', label: '+ Mesin' },
]

const STATUS_LABEL = { pending: 'Menunggu tinjauan', gagal: 'Gagal', sukses: 'Sukses' }

const form = reactive({
  merek_tipe: '',
  tahun: '',
  km: '',
  pajak_stnk: '',
  harga: '',
  lokasi: '',
  bpkb_nama_sendiri: true,
  minta_taksiran: true,
  blur_plat: true,
  setuju_kepemilikan: false,
  setuju_data: false,
  setuju_tanggung_jawab: false,
  setuju_tanpa_dp: false,
})

const files = reactive(Object.fromEntries(SLOT_FOTO.map((slot) => [slot.key, null])))
const previews = reactive(Object.fromEntries(SLOT_FOTO.map((slot) => [slot.key, ''])))

const errMsg = ref('')
const submitting = ref(false)
const berhasil = ref(null)
const daftarIklan = ref([])
const memuatDaftar = ref(true)
const identityChecked = ref(false)
const identityBlocked = ref(false)

const fotoCount = computed(() => SLOT_FOTO.filter((slot) => files[slot.key]).length)
const pernyataanLengkap = computed(
  () => form.setuju_kepemilikan && form.setuju_data && form.setuju_tanggung_jawab && form.setuju_tanpa_dp,
)
const dataLengkap = computed(
  () => form.merek_tipe.trim() && form.tahun && form.km !== '' && form.harga !== '' && form.lokasi.trim(),
)
const bisaKirim = computed(() => fotoCount.value >= 3 && dataLengkap.value && pernyataanLengkap.value)
const labelTombol = computed(() => {
  if (fotoCount.value < 3) return `Tambah minimal 3 foto (${fotoCount.value}/3)`
  if (submitting.value) return 'Mengirim iklan...'
  return 'Kirim Iklan'
})

function formatRupiah(value) {
  return `Rp ${Number(value || 0).toLocaleString('id-ID')}`
}

async function pilihFoto(slot, event) {
  const input = event.target
  const file = input.files?.[0] || null
  input.value = ''

  if (!file) return

  if (!file.type.startsWith('image/')) {
    errMsg.value = 'Berkas harus berupa gambar.'
    return
  }

  try {
    // Kompres foto kamera (3-6 MB) supaya tidak melewati batas 5 MB server.
    const compressed = await compressImageFile(file, {
      maxDimension: 1600,
      quality: 0.82,
      maxBytes: 5 * 1024 * 1024,
    })
    if (previews[slot]) URL.revokeObjectURL(previews[slot])
    files[slot] = compressed
    previews[slot] = URL.createObjectURL(compressed)
    errMsg.value = ''
  } catch (err) {
    errMsg.value = err?.message || 'Foto gagal diproses.'
  }
}

function hapusFoto(slot) {
  if (previews[slot]) URL.revokeObjectURL(previews[slot])
  files[slot] = null
  previews[slot] = ''
}

async function muatDaftar() {
  memuatDaftar.value = true
  try {
    const response = await api('/mokas-ads/mine')
    daftarIklan.value = Array.isArray(response.data) ? response.data : []
  } catch (error) {
    // Daftar iklan bersifat pelengkap; kegagalan tidak memblokir form.
    daftarIklan.value = []
  } finally {
    memuatDaftar.value = false
  }
}

function resetForm() {
  Object.assign(form, {
    merek_tipe: '',
    tahun: '',
    km: '',
    pajak_stnk: '',
    harga: '',
    lokasi: '',
    bpkb_nama_sendiri: true,
    minta_taksiran: true,
    blur_plat: true,
    setuju_kepemilikan: false,
    setuju_data: false,
    setuju_tanggung_jawab: false,
    setuju_tanpa_dp: false,
  })
  SLOT_FOTO.forEach((slot) => hapusFoto(slot.key))
  errMsg.value = ''
}

async function kirim() {
  if (!bisaKirim.value || submitting.value) return

  submitting.value = true
  errMsg.value = ''

  try {
    const body = new FormData()
    body.append('merek_tipe', form.merek_tipe.trim())
    body.append('tahun', String(form.tahun))
    body.append('km', String(form.km))
    if (form.pajak_stnk) body.append('pajak_stnk', `${form.pajak_stnk}-01`)
    body.append('harga', String(form.harga))
    body.append('lokasi', form.lokasi.trim())
    body.append('bpkb_nama_sendiri', form.bpkb_nama_sendiri ? '1' : '0')
    body.append('minta_taksiran', form.minta_taksiran ? '1' : '0')
    body.append('blur_plat', form.blur_plat ? '1' : '0')
    body.append('setuju_kepemilikan', form.setuju_kepemilikan ? '1' : '0')
    body.append('setuju_data', form.setuju_data ? '1' : '0')
    body.append('setuju_tanggung_jawab', form.setuju_tanggung_jawab ? '1' : '0')
    body.append('setuju_tanpa_dp', form.setuju_tanpa_dp ? '1' : '0')

    SLOT_FOTO.forEach((slot) => {
      if (files[slot.key]) body.append(`foto[${slot.key}]`, files[slot.key])
    })

    const response = await api('/mokas-ads', { method: 'POST', body })
    berhasil.value = response.data
    resetForm()
    muatDaftar()
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } catch (error) {
    const firstError = error?.payload?.errors ? Object.values(error.payload.errors)[0]?.[0] : ''
    errMsg.value = firstError || error?.message || 'Iklan gagal dikirim. Coba lagi.'
  } finally {
    submitting.value = false
  }
}

function formatTanggal(value) {
  if (!value) return '-'
  try {
    return new Date(value).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
  } catch (error) {
    return '-'
  }
}

async function muatIdentitas() {
  try {
    const response = await api('/identity', { cache: false })
    identityBlocked.value = response.data?.status !== 'verified'
  } catch (err) {
    // Kalau cek gagal (gangguan jaringan), form tetap tampil; server tetap menjaga gerbang 403.
    identityBlocked.value = false
  } finally {
    identityChecked.value = true
  }
}

onMounted(() => {
  muatDaftar()
  muatIdentitas()
})
</script>

<template>
  <AppShell title="Pasang iklan motor bekas" hide-nav>
    <div v-if="berhasil" class="iklan-sukses">
      <CheckCircle2 :size="34" />
      <strong>Iklan terkirim</strong>
      <p>
        Nomor iklan <b>{{ berhasil.ad_no }}</b> sedang ditinjau tim THETA. Status dan catatan dari
        admin bisa dilihat di daftar "Iklan saya" di bawah.
      </p>
      <p v-if="berhasil.minta_taksiran" class="iklan-sukses-poin">
        Anda juga meminta taksiran dealer — 1.000 Point diberikan setelah iklan berstatus
        <b>Sukses</b>.
      </p>
      <button type="button" class="iklan-submit" @click="berhasil = null">Pasang iklan lain</button>
    </div>

    <template v-else>
      <div v-if="!identityChecked" class="theta-loading">Memeriksa status verifikasi...</div>
      <div v-else-if="identityBlocked" class="iklan-gate">
        <ShieldCheck :size="28" />
        <strong>Verifikasi identitas diperlukan</strong>
        <p>Verifikasi identitas (KTP + swafoto memegang KTP) dulu sebelum memasang iklan motor bekas.</p>
        <RouterLink class="iklan-submit iklan-gate-cta" to="/account/verifikasi">Verifikasi identitas</RouterLink>
      </div>
      <template v-else>
      <div class="iklan-disclaimer">
        Penting: iklan motor bekas dari pengguna adalah tanggung jawab penjual. Theta (CV. Tjahaja
        Baru) tidak memeriksa, menjamin atau menjadi pihak dalam transaksi ini.
      </div>

      <p v-if="errMsg" class="alert">{{ errMsg }}</p>

      <h2 class="iklan-section">FOTO MOTOR (MIN. 3, PLAT DIKABURKAN)</h2>
      <div class="iklan-photo-grid">
        <label
          v-for="slot in SLOT_FOTO"
          :key="slot.key"
          class="iklan-photo-slot"
          :class="{ 'is-filled': previews[slot.key] }"
        >
          <template v-if="previews[slot.key]">
            <img :src="previews[slot.key]" :alt="slot.label" />
            <button
              type="button"
              class="iklan-photo-hapus"
              aria-label="Hapus foto"
              @click.prevent.stop="hapusFoto(slot.key)"
            >
              <X :size="13" />
            </button>
          </template>
          <template v-else>
            <ImagePlus :size="16" />
            <span>{{ slot.label }}</span>
          </template>
          <input type="file" accept="image/*" hidden @change="pilihFoto(slot.key, $event)" />
        </label>
      </div>

      <label class="iklan-check">
        <input v-model="form.blur_plat" type="checkbox" />
        <span>Kaburkan plat nomor otomatis di semua foto (disarankan)</span>
      </label>

      <h2 class="iklan-section">DATA MOTOR</h2>
      <div class="iklan-fields">
        <input
          v-model="form.merek_tipe"
          class="iklan-input"
          type="text"
          maxlength="255"
          placeholder="Merek dan tipe, misal: Yamaha NMAX 155 Connected"
        />
        <div class="iklan-input-row">
          <input v-model="form.tahun" class="iklan-input" type="number" min="1950" :max="new Date().getFullYear() + 1" placeholder="Tahun" />
          <input v-model="form.km" class="iklan-input" type="number" min="0" max="2000000" placeholder="Kilometer" />
        </div>
        <input v-model="form.pajak_stnk" class="iklan-input" type="month" placeholder="Pajak STNK hidup s/d" />
        <input v-model="form.harga" class="iklan-input" type="number" min="100000" placeholder="Harga yang diminta (Rp)" />
        <input v-model="form.lokasi" class="iklan-input" type="text" maxlength="150" placeholder="Kota dan kecamatan, misal: Padang, Kuranji" />
      </div>
      <p class="iklan-hint">Pajak STNK: bulan dan tahun berlaku, misal Agustus 2027.</p>

      <h2 class="iklan-section">DOKUMEN</h2>
      <div class="iklan-doc-options">
        <button
          type="button"
          class="iklan-doc-option"
          :class="{ 'is-active': form.bpkb_nama_sendiri }"
          @click="form.bpkb_nama_sendiri = true"
        >
          BPKB atas nama sendiri
        </button>
        <button
          type="button"
          class="iklan-doc-option"
          :class="{ 'is-active': !form.bpkb_nama_sendiri }"
          @click="form.bpkb_nama_sendiri = false"
        >
          BPKB atas nama orang lain
        </button>
      </div>

      <label class="iklan-check iklan-check-poin">
        <input v-model="form.minta_taksiran" type="checkbox" />
        <span>
          Minta juga taksiran harga dan penawaran tukar tambah dari dealer
          <b>(+1.000 Point bila unit diperiksa)</b>
        </span>
      </label>

      <h2 class="iklan-section">PERNYATAAN PENJUAL</h2>
      <div class="iklan-statements">
        <label class="iklan-check">
          <input v-model="form.setuju_kepemilikan" type="checkbox" />
          <span>Motor ini milik saya atau saya diberi kuasa oleh pemiliknya, dan bukan barang curian atau sengketa.</span>
        </label>
        <label class="iklan-check">
          <input v-model="form.setuju_data" type="checkbox" />
          <span>Data dan foto sesuai kondisi sebenarnya.</span>
        </label>
        <label class="iklan-check">
          <input v-model="form.setuju_tanggung_jawab" type="checkbox" />
          <span>
            Saya memahami iklan ini tanggung jawab saya. Theta (CV. Tjahaja Baru) tidak memeriksa,
            menjamin, atau menjadi pihak dalam jual beli antara saya dan pembeli.
          </span>
        </label>
        <label class="iklan-check">
          <input v-model="form.setuju_tanpa_dp" type="checkbox" />
          <span>Saya tidak akan meminta pembayaran di muka sebelum pembeli melihat unit dan dokumen.</span>
        </label>
      </div>

      <button type="button" class="iklan-submit" :disabled="!bisaKirim || submitting" @click="kirim">
        {{ labelTombol }}
      </button>
      </template>

      <section class="iklan-daftar">
        <h2 class="iklan-section">IKLAN SAYA</h2>

        <div v-if="memuatDaftar" class="theta-loading">Memuat iklan...</div>
        <p v-else-if="!daftarIklan.length" class="iklan-kosong">Belum ada iklan. Iklan yang Anda kirim muncul di sini.</p>
        <div v-else class="iklan-daftar-list">
          <article v-for="iklan in daftarIklan" :key="iklan.id" class="iklan-daftar-item">
            <div class="iklan-daftar-head">
              <strong>{{ iklan.merek_tipe }}</strong>
              <span class="iklan-status" :class="`is-${iklan.status}`">{{ STATUS_LABEL[iklan.status] || iklan.status }}</span>
            </div>
            <p class="iklan-daftar-meta">
              {{ iklan.ad_no }} · {{ iklan.tahun }} · {{ formatRupiah(iklan.harga) }} · {{ iklan.lokasi }}
            </p>
            <p class="iklan-daftar-meta">
              Dikirim {{ formatTanggal(iklan.created_at) }}
              <template v-if="iklan.poin_diberikan"> · +1.000 Point diterima</template>
            </p>
            <p v-if="iklan.tampil_di_daftar" class="iklan-daftar-tampil">
              Motor Anda sudah tampil di daftar Motor Bekas.
            </p>
            <p v-else-if="iklan.status === 'sukses'" class="iklan-daftar-meta">
              Permohonan disetujui. Unit tampil di daftar setelah masuk sistem penjualan.
            </p>
            <p v-if="iklan.catatan_admin" class="iklan-daftar-catatan">Catatan admin: {{ iklan.catatan_admin }}</p>
          </article>
        </div>
      </section>
    </template>
  </AppShell>
</template>

<style scoped>
.iklan-gate {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  padding: 22px 16px;
  margin-bottom: 16px;
  border: 1px solid #f5c47c;
  border-radius: 14px;
  background: #fff8ec;
  text-align: center;
  color: #5b6475;
}

.iklan-gate strong {
  font-size: 15px;
  color: #1c2333;
}

.iklan-gate p {
  margin: 0;
  font-size: 12px;
  line-height: 1.5;
}

.iklan-gate-cta {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  text-decoration: none;
  margin-top: 4px;
}

.iklan-daftar-tampil {
  margin: 6px 0 0;
  color: #15803d;
  font-size: 11.5px;
  font-weight: 600;
}
</style>
