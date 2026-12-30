<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import {
  CheckCircle2,
  ChevronRight,
  FileText,
  Image as ImageIcon,
  Landmark,
  ShieldCheck,
  Wallet,
  X,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { compressImageFile } from '../lib/image'
import { session } from '../lib/session'

const router = useRouter()
const tab = ref('sim')
const amount = ref(5000000)
const tenor = ref(12)
const collateral = ref('motor')
const agree = ref(false)
const showApply = ref(false)
const submitting = ref(false)
const loadingApplications = ref(false)
const applications = ref([])
const error = ref('')
const applicationsError = ref('')
const success = ref(null)
const identityVerified = ref(null)
const cancelTarget = ref(null)
const cancelSubmitting = ref(false)
const cancelError = ref('')
const cancelNotice = ref('')

const DOC_FIELDS = [
  { key: 'bpkb', label: 'Foto BPKB' },
  { key: 'stnk', label: 'Foto STNK' },
  { key: 'nota_pajak', label: 'Nota pajak' },
  { key: 'ktp', label: 'KTP' },
  { key: 'kk', label: 'Kartu Keluarga' },
]
const DOC_KEYS = DOC_FIELDS.map((doc) => doc.key)
const docs = reactive(Object.fromEntries(DOC_KEYS.map((key) => [key, null])))
const docNames = reactive(Object.fromEntries(DOC_KEYS.map((key) => [key, ''])))
const docsReady = computed(() => DOC_KEYS.every((key) => Boolean(docs[key])))
const activeApplication = computed(() => applications.value.find((app) => (
  ['submitted', 'contacted', 'surveyed', 'approved'].includes(app.status)
)) || null)

const loggedIn = computed(() => Boolean(session.token))
const monthly = computed(() => Math.round((amount.value / tenor.value + amount.value * 0.20 / 12) / 100) * 100)
const adminFee = computed(() => 150000 * Math.ceil(tenor.value / 12))
const amountLabel = computed(() => formatRupiah(amount.value))
const tenorLabel = computed(() => `${tenor.value} bulan`)

const statusLabels = {
  submitted: 'Diajukan',
  contacted: 'Dihubungi',
  surveyed: 'Survei Jaminan',
  approved: 'Disetujui',
  disbursed: 'Dicairkan',
  rejected: 'Ditolak',
  cancelled: 'Dibatalkan',
}

function formatRupiah(value) {
  const number = Number(value || 0)
  return `Rp ${number.toLocaleString('id-ID')}`
}

function formatDate(value) {
  if (!value) return '-'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '-'
  return date.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
}

function statusLabel(value) {
  return statusLabels[value] || 'Diproses'
}

function applicationStatusLabel(application) {
  return application?.status_label || statusLabel(application?.status)
}

function statusTone(status) {
  if (status === 'rejected' || status === 'cancelled') return 'is-rejected'
  if (status === 'approved' || status === 'disbursed') return 'is-approved'
  return ''
}

function stepsOf(application) {
  if (Array.isArray(application?.steps) && application.steps.length) return application.steps
  const order = ['submitted', 'contacted', 'surveyed', 'approved', 'disbursed']
  const step = Math.max(1, Number(application?.progress_step || order.indexOf(application?.status) + 1 || 1))
  return order.map((key, index) => ({
    key,
    label: statusLabels[key],
    done: index + 1 <= step,
    active: application?.status !== 'rejected' && index + 1 === step,
  }))
}

function statusNote(application) {
  const status = application?.status
  if (status === 'contacted') return 'Petugas PT BPR Tjahaja Baru sudah menghubungi Anda. Siapkan BPKB untuk jadwal survei jaminan.'
  if (status === 'surveyed') return 'Survei jaminan selesai. Menunggu keputusan kredit dari PT BPR Tjahaja Baru.'
  if (status === 'approved') return 'Pengajuan disetujui. Petugas PT BPR Tjahaja Baru akan mengatur pencairan dana.'
  if (status === 'disbursed') return 'Dana tunai sudah dicairkan.'
  if (status === 'rejected') return 'Pengajuan tidak dapat disetujui. Hubungi petugas PT BPR Tjahaja Baru untuk informasi lebih lanjut.'
  if (status === 'cancelled') return 'Pengajuan sudah dibatalkan. Anda dapat membuat pengajuan baru sesuai batas bulanan.'
  return 'Pengajuan Anda sedang ditinjau. Petugas PT BPR Tjahaja Baru akan menghubungi Anda untuk survei jaminan.'
}

function openApply() {
  error.value = ''
  if (!loggedIn.value) {
    router.push({ path: '/login', query: { redirect: '/consumer/dana-tunai' } })
    return
  }
  if (activeApplication.value) {
    error.value = `Masih ada pengajuan ${activeApplication.value.application_no} yang sedang diproses. Batalkan pengajuan itu terlebih dahulu untuk membuat pengajuan baru.`
    tab.value = 'status'
    return
  }
  showApply.value = true
}

function resetDokumen() {
  DOC_KEYS.forEach((key) => {
    docs[key] = null
    docNames[key] = ''
  })
}

async function pilihDokumen(key, event) {
  const file = event.target.files?.[0] || null
  if (!file) return

  if (!file.type.startsWith('image/')) {
    error.value = 'Dokumen harus berupa foto (gambar).'
    event.target.value = ''
    return
  }

  error.value = ''
  try {
    const compressed = await compressImageFile(file, {
      maxBytes: 5 * 1024 * 1024,
      maxDimension: 1600,
      quality: 0.82,
    })
    docs[key] = compressed
    docNames[key] = file.name
  } catch (err) {
    error.value = 'Dokumen gagal diproses. Coba pilih foto lain.'
  } finally {
    event.target.value = ''
  }
}

function hapusDokumen(key) {
  docs[key] = null
  docNames[key] = ''
}

function askCancel(application) {
  cancelError.value = ''
  cancelTarget.value = application
}

async function confirmCancel() {
  if (!cancelTarget.value || cancelSubmitting.value) return
  cancelSubmitting.value = true
  cancelError.value = ''
  try {
    await api(`/bpr/applications/${cancelTarget.value.id}/cancel`, {
      method: 'POST',
      body: {},
    })
    const no = cancelTarget.value.application_no
    cancelTarget.value = null
    cancelNotice.value = `Pengajuan ${no} berhasil dibatalkan. Anda sudah bisa membuat pengajuan baru.`
    await loadApplications()
    setTimeout(() => { cancelNotice.value = '' }, 5000)
  } catch (err) {
    cancelError.value = err?.message || 'Pengajuan gagal dibatalkan.'
  } finally {
    cancelSubmitting.value = false
  }
}

function closeApply() {
  if (!submitting.value) showApply.value = false
}

async function submitApplication() {
  if (submitting.value) return
  error.value = ''
  if (!agree.value) {
    error.value = 'Centang persetujuan sebelum mengirim pengajuan.'
    return
  }
  if (!docsReady.value) {
    error.value = 'Unggah semua dokumen (BPKB, STNK, nota pajak, KTP, dan Kartu Keluarga) terlebih dahulu.'
    return
  }

  submitting.value = true
  try {
    const body = new FormData()
    body.append('amount', String(amount.value))
    body.append('tenor', String(tenor.value))
    body.append('collateral_type', collateral.value)
    body.append('agree', '1')
    DOC_FIELDS.forEach((doc) => body.append(`dokumen[${doc.key}]`, docs[doc.key]))

    const response = await api('/bpr/applications', { method: 'POST', body })
    success.value = response.data
    applications.value = [response.data, ...applications.value]
    showApply.value = false
    agree.value = false
    resetDokumen()
    tab.value = 'status'
    await loadApplications()
  } catch (err) {
    error.value = err?.message || 'Pengajuan gagal dikirim. Coba lagi nanti.'
  } finally {
    submitting.value = false
  }
}

async function loadApplications() {
  if (!loggedIn.value) return
  loadingApplications.value = true
  applicationsError.value = ''
  try {
    const response = await api('/bpr/applications/mine')
    applications.value = Array.isArray(response.data) ? response.data : []
  } catch (err) {
    applicationsError.value = err?.message || 'Status pengajuan belum bisa dimuat.'
  } finally {
    loadingApplications.value = false
  }
}

async function cekIdentitas() {
  if (!loggedIn.value) return
  try {
    const res = await api('/identity', { cache: false })
    identityVerified.value = res.data?.status === 'verified'
  } catch (err) {
    identityVerified.value = null
  }
}

onMounted(() => {
  loadApplications()
  cekIdentitas()
})
</script>

<template>
  <AppShell title="Dana Tunai" subtitle="Simulasi kredit PT BPR Tjahaja Baru" hide-nav>
    <div class="theta-segmented dana-tabs" role="tablist" aria-label="Dana tunai">
      <button :class="{ active: tab === 'sim' }" type="button" @click="tab = 'sim'">Simulasi & ajukan</button>
      <button :class="{ active: tab === 'status' }" type="button" @click="tab = 'status'; loadApplications()">Status pengajuan</button>
    </div>

    <template v-if="tab === 'sim'">
      <section class="dana-sim-card">
        <p class="dana-eyebrow">SIMULASI · PT BPR TJAHAJA BARU</p>

        <div class="dana-slider-block">
          <div class="dana-slider-head">
            <span>Jumlah pinjaman</span>
            <strong>{{ amountLabel }}</strong>
          </div>
          <input v-model.number="amount" class="dana-range" type="range" min="1000000" max="25000000" step="500000" aria-label="Jumlah pinjaman" />
          <div class="dana-range-labels"><span>Rp 1 jt</span><span>Rp 25 jt</span></div>
        </div>

        <div class="dana-slider-block">
          <div class="dana-slider-head">
            <span>Tenor</span>
            <strong>{{ tenorLabel }}</strong>
          </div>
          <input v-model.number="tenor" class="dana-range" type="range" min="3" max="36" step="1" aria-label="Tenor" />
          <div class="dana-range-labels"><span>3 bulan</span><span>36 bulan</span></div>
        </div>

        <div class="dana-result">
          <div>
            <span>Angsuran per bulan</span>
            <strong>{{ formatRupiah(monthly) }}</strong>
          </div>
          <div class="dana-result-note">
            <span>Bunga flat 1,67%/bulan</span>
            <span>Admin {{ formatRupiah(adminFee) }}</span>
          </div>
        </div>

        <div v-if="activeApplication" class="dana-active-notice">
          <strong>Pengajuan {{ activeApplication.application_no }} sedang diproses</strong>
          <p>Batalkan pengajuan tersebut terlebih dahulu untuk membuat pengajuan baru.</p>
          <button type="button" class="theta-outline-button" @click="tab = 'status'; loadApplications()">
            Lihat status pengajuan
          </button>
        </div>

        <button class="dana-apply-button" type="button" :disabled="Boolean(activeApplication)" @click="openApply">
          <Wallet :size="17" />
          {{ !loggedIn ? 'Masuk untuk Mengajukan' : activeApplication ? 'Pengajuan sedang diproses' : 'Ajukan Dana Tunai' }}
        </button>
        <p class="dana-disclaimer">
          Simulasi. Keputusan, plafon, dan biaya final oleh PT BPR Tjahaja Baru, berizin dan diawasi OJK.
        </p>
      </section>

      <section class="dana-requirements">
        <div class="dana-requirements-head">
          <span class="account-menu-icon green"><ShieldCheck :size="20" /></span>
          <div>
            <h2>Syarat pengajuan</h2>
            <p>Identitas terverifikasi, BPKB motor atau mobil, STNK, nota pajak, KTP, dan KK. Usia sesuai ketentuan BPR.</p>
          </div>
        </div>
      </section>
    </template>

    <template v-else>
      <p v-if="!loggedIn" class="dana-login-prompt">
        Masuk ke akun THETA untuk melihat status pengajuan dana tunai Anda.
        <button type="button" @click="router.push({ path: '/login', query: { redirect: '/consumer/dana-tunai' } })">Masuk</button>
      </p>

      <div v-if="cancelNotice" class="dana-cancel-notice">{{ cancelNotice }}</div>
      <p v-else-if="applicationsError" class="alert">{{ applicationsError }}</p>
      <div v-else-if="loadingApplications" class="theta-loading">Memuat pengajuan...</div>

      <div v-else-if="applications.length" class="dana-status-list">
        <article v-for="application in applications" :key="application.id || application.application_no" class="dana-status-card">
          <div class="dana-status-top">
            <div>
              <small>{{ application.application_no }}</small>
              <strong>{{ formatRupiah(application.amount) }} · {{ application.tenor }} bulan</strong>
            </div>
            <span class="dana-status-badge" :class="statusTone(application.status)">{{ applicationStatusLabel(application) }}</span>
          </div>
          <div class="dana-status-meta">
            <span>Angsuran {{ formatRupiah(application.monthly_installment) }}/bulan</span>
            <span>Jaminan BPKB {{ application.collateral_type === 'mobil' ? 'mobil' : 'motor' }}</span>
            <span>Diajukan {{ formatDate(application.submitted_at || application.created_at) }}</span>
          </div>
          <div class="dana-status-steps" aria-hidden="true">
            <span
              v-for="step in stepsOf(application)"
              :key="step.key"
              :class="{ done: step.done, active: step.active, rejected: (application.status === 'rejected' || application.status === 'cancelled') && step.done }"
            ></span>
          </div>
          <p class="dana-status-note">{{ statusNote(application) }}</p>
          <p v-if="application.cancel_reason" class="dana-status-note dana-status-notes">
            Alasan batal: {{ application.cancel_reason }}
          </p>
          <p v-if="application.notes" class="dana-status-note dana-status-notes">
            Catatan petugas: {{ application.notes }}
          </p>
          <button
            v-if="application.can_cancel"
            class="theta-outline-button dana-cancel-button"
            type="button"
            @click="askCancel(application)"
          >
            Batalkan pengajuan
          </button>
        </article>
      </div>

      <div v-else class="theta-empty-card dana-empty-card">
        <Landmark :size="30" />
        <strong>Belum ada pengajuan</strong>
        <span>Mulai dari simulasi, lalu ajukan dana tunai dengan jaminan BPKB.</span>
        <button class="theta-outline-button" type="button" @click="tab = 'sim'">Buat simulasi</button>
      </div>
    </template>

    <div v-if="showApply" class="theta-confirm-backdrop dana-sheet-backdrop" @click.self="closeApply">
      <div class="dana-sheet" role="dialog" aria-modal="true" aria-label="Ajukan Dana Tunai">
        <div class="dana-sheet-head">
          <div>
            <p class="dana-eyebrow">PENGAJUAN · PT BPR TJAHAJA BARU</p>
            <h2>Ajukan Dana Tunai</h2>
          </div>
          <button type="button" aria-label="Tutup" @click="closeApply"><X :size="18" /></button>
        </div>

        <div class="dana-summary">
          <div><span>Pinjaman</span><strong>{{ amountLabel }}</strong></div>
          <div><span>Tenor</span><strong>{{ tenorLabel }}</strong></div>
          <div><span>Angsuran/bulan</span><strong>{{ formatRupiah(monthly) }}</strong></div>
          <div><span>Admin (dipotong saat cair)</span><strong>{{ formatRupiah(adminFee) }}</strong></div>
        </div>

        <p class="dana-sheet-label">Jaminan</p>
        <div class="dana-collateral-options">
          <button :class="{ selected: collateral === 'motor' }" type="button" @click="collateral = 'motor'">
            <FileText :size="17" /> BPKB Motor
          </button>
          <button :class="{ selected: collateral === 'mobil' }" type="button" @click="collateral = 'mobil'">
            <FileText :size="17" /> BPKB Mobil
          </button>
        </div>

        <p class="dana-sheet-label">Dokumen pengajuan</p>
        <div class="dana-doc-grid">
          <div v-for="doc in DOC_FIELDS" :key="doc.key" class="dana-doc-item">
            <label class="dana-doc-upload" :class="{ done: Boolean(docs[doc.key]) }">
              <span class="dana-doc-label">
                <ImageIcon :size="16" />
                {{ doc.label }}
              </span>
              <span class="dana-doc-state">{{ docs[doc.key] ? 'Terunggah ✓' : '+ Unggah' }}</span>
              <input type="file" accept="image/*" @change="pilihDokumen(doc.key, $event)">
            </label>
            <button v-if="docs[doc.key]" type="button" class="dana-doc-remove" @click="hapusDokumen(doc.key)">
              Hapus {{ docNames[doc.key] ? `(${docNames[doc.key]})` : '' }}
            </button>
          </div>
        </div>

        <p class="dana-doc-note">
          Unggah foto BPKB, STNK, nota pajak, KTP, dan Kartu Keluarga (masing-masing maks. 5 MB). Semua dokumen wajib lengkap sebelum pengajuan dikirim.
        </p>

        <p v-if="error" class="alert">{{ error }}</p>

        <div v-if="identityVerified === false" class="dana-login-prompt">
          Verifikasi identitas dulu untuk mengajukan Kredit Dana Tunai.
          <RouterLink to="/account/verifikasi">Verifikasi sekarang</RouterLink>
        </div>

        <template v-else>
          <label class="dana-consent">
            <input v-model="agree" type="checkbox" />
            <span>Saya setuju data dan dokumen ini dikirim ke PT BPR Tjahaja Baru untuk diproses.</span>
          </label>

          <button class="theta-primary-button dana-submit" type="button" :disabled="submitting || !docsReady" @click="submitApplication">
            {{ submitting ? 'Mengirim Pengajuan...' : docsReady ? 'Kirim ke PT BPR Tjahaja Baru' : 'Lengkapi dokumen dulu' }}
          </button>
        </template>
      </div>
    </div>

    <div v-if="cancelTarget" class="theta-confirm-backdrop" @click.self="cancelTarget = null">
      <div class="theta-confirm-card" role="dialog" aria-modal="true" aria-label="Batalkan pengajuan">
        <button class="theta-confirm-close" type="button" aria-label="Tutup" @click="cancelTarget = null">
          <X :size="18" />
        </button>
        <h3>Batalkan pengajuan?</h3>
        <p>
          Pengajuan {{ cancelTarget.application_no }} ({{ formatRupiah(cancelTarget.amount) }}) akan dibatalkan.
          Setelah dibatalkan Anda bisa membuat pengajuan baru sesuai batas bulanan.
        </p>
        <p v-if="cancelError" class="alert">{{ cancelError }}</p>
        <div class="theta-confirm-actions">
          <button class="theta-outline-button" type="button" :disabled="cancelSubmitting" @click="cancelTarget = null">Kembali</button>
          <button class="theta-primary-button" type="button" :disabled="cancelSubmitting" @click="confirmCancel">
            {{ cancelSubmitting ? 'Memproses...' : 'Batalkan pengajuan' }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="success" class="theta-confirm-backdrop">
      <div class="theta-confirm-card dana-success-card" role="dialog" aria-modal="true" aria-label="Pengajuan terkirim">
        <span class="profile-success-icon"><CheckCircle2 :size="40" /></span>
        <h3>Pengajuan terkirim</h3>
        <p>
          {{ success.application_no }} · {{ formatRupiah(success.amount) }} · {{ success.tenor }} bulan
          <br />
          Petugas PT BPR Tjahaja Baru akan menghubungi Anda untuk survei jaminan.
        </p>
        <button class="theta-primary-button" type="button" @click="success = null; tab = 'status'">
          Lihat status pengajuan <ChevronRight :size="16" />
        </button>
      </div>
    </div>
  </AppShell>
</template>

<style scoped>
.dana-active-notice {
  margin: 12px 0;
  padding: 12px 14px;
  border: 1px solid #f5c26b;
  border-radius: 12px;
  background: #fff8e8;
  color: #6b4b18;
  font-size: 12px;
  line-height: 1.5;
}
.dana-active-notice strong {
  display: block;
  color: #4a3208;
  margin-bottom: 3px;
}
.dana-active-notice p {
  margin: 0 0 8px;
}
.dana-cancel-notice {
  margin-bottom: 10px;
  padding: 10px 12px;
  border-radius: 10px;
  background: #e7f6ee;
  color: #15803d;
  font-size: 12px;
  line-height: 1.45;
}
.dana-cancel-button {
  margin-top: 10px;
  width: 100%;
  color: #b91c1c;
  border-color: #f0b4b4;
}
.dana-doc-grid {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-bottom: 8px;
}
.dana-doc-item {
  display: flex;
  flex-direction: column;
  gap: 3px;
}
.dana-doc-upload {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 10px 12px;
  border: 1px dashed #9aa6b5;
  border-radius: 12px;
  background: #ffffff;
  color: #13202e;
  font-size: 12.5px;
  cursor: pointer;
}
.dana-doc-upload.done {
  border-color: #1e7a4c;
  background: #e4f3eb;
  color: #1e7a4c;
}
.dana-doc-upload input {
  display: none;
}
.dana-doc-label {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-weight: 600;
}
.dana-doc-state {
  font-size: 11.5px;
  font-weight: 700;
  color: #1442c8;
  flex-shrink: 0;
}
.dana-doc-upload.done .dana-doc-state {
  color: #1e7a4c;
}
.dana-doc-remove {
  align-self: flex-end;
  border: 0;
  background: transparent;
  color: #b91c1c;
  font-size: 10.5px;
  cursor: pointer;
  padding: 0 2px;
}
.dana-status-badge.is-rejected {
  background: #fdecec;
  color: #b91c1c;
}

.dana-status-badge.is-approved {
  background: #e7f6ee;
  color: #15803d;
}

.dana-status-steps span.active {
  background: var(--navy, #002E8A);
}

.dana-status-steps span.rejected {
  background: #b91c1c;
}

.dana-status-notes {
  color: #334155;
  font-weight: 600;
}
</style>
