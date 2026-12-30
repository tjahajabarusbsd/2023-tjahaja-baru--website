<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import {
  CheckCircle2,
  ChevronRight,
  FileText,
  Landmark,
  ShieldCheck,
  Wallet,
  X,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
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
  if (status === 'rejected') return 'is-rejected'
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
  return 'Pengajuan Anda sedang ditinjau. Petugas PT BPR Tjahaja Baru akan menghubungi Anda untuk survei jaminan.'
}

function openApply() {
  error.value = ''
  if (!loggedIn.value) {
    router.push({ path: '/login', query: { redirect: '/consumer/dana-tunai' } })
    return
  }
  showApply.value = true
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

  submitting.value = true
  try {
    const response = await api('/bpr/applications', {
      method: 'POST',
      body: {
        amount: amount.value,
        tenor: tenor.value,
        collateral_type: collateral.value,
        agree: agree.value,
      },
    })
    success.value = response.data
    applications.value = [response.data, ...applications.value]
    showApply.value = false
    agree.value = false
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

        <button class="dana-apply-button" type="button" @click="openApply">
          <Wallet :size="17" />
          {{ loggedIn ? 'Ajukan Dana Tunai' : 'Masuk untuk Mengajukan' }}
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
              :class="{ done: step.done, active: step.active, rejected: application.status === 'rejected' && step.done }"
            ></span>
          </div>
          <p class="dana-status-note">{{ statusNote(application) }}</p>
          <p v-if="application.notes" class="dana-status-note dana-status-notes">
            Catatan petugas: {{ application.notes }}
          </p>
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

        <p class="dana-doc-note">
          Siapkan foto BPKB, STNK, nota pajak, KTP, dan KK. Dokumen dapat dilengkapi saat petugas BPR menghubungi Anda.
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

          <button class="theta-primary-button dana-submit" type="button" :disabled="submitting" @click="submitApplication">
            {{ submitting ? 'Mengirim Pengajuan...' : 'Kirim ke PT BPR Tjahaja Baru' }}
          </button>
        </template>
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
