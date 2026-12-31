<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppShell from '../components/AppShell.vue'
import ActivityOwnerSheet from '../components/ActivityOwnerSheet.vue'
import AdminChangeSheet from '../components/AdminChangeSheet.vue'
import { api } from '../lib/api'
import { badgeClass } from '../lib/community'

const router = useRouter()

const clubs = ref([])
const activeId = ref(null)
const loading = ref(true)
const error = ref('')

const tab = ref('menunggu')
const members = ref([])
const membersLoading = ref(false)
const membersNote = ref('')
const search = ref('')
const requests = ref([])
const requestsLoading = ref(false)
const actingId = ref(null)
const actionError = ref('')

const reviews = ref([])
const reviewsLoading = ref(false)
const adminData = ref(null)
const adminLoading = ref(false)
const adminSheetOpen = ref(false)
const adminNotice = ref('')

const submissions = ref([])
const submissionsLoading = ref(false)
const confirmWithdraw = ref(null)
const withdrawing = ref(false)
const notice = ref('')

const activeClub = computed(() => clubs.value.find((club) => club.id === activeId.value) || null)
const adminOfficers = computed(() => adminData.value?.officers || activeClub.value?.admins || [])
const adminOfficerTotal = computed(() => Number(adminData.value?.officer_total ?? adminOfficers.value.length))
const adminHistory = computed(() => adminData.value?.history || [])

const tabs = computed(() => [
  { id: 'anggota', label: 'Anggota', value: String(activeClub.value?.members_count ?? 0) },
  { id: 'menunggu', label: 'Menunggu', value: String(activeClub.value?.pending_count ?? 0), tone: 'warn' },
  { id: 'rating', label: 'Rating', value: '★ ' + (activeClub.value?.rating ?? 'baru') },
])

async function loadClubs(silent = false) {
  if (!silent) loading.value = true
  error.value = ''

  try {
    const res = await api('/community/manage/clubs')
    clubs.value = res.data?.items || []

    if (!clubs.value.some((club) => club.id === activeId.value)) {
      activeId.value = clubs.value[0]?.id ?? null
    }
  } catch (err) {
    error.value = err?.message || 'Gagal memuat klub yang kamu kelola.'
    clubs.value = []
  } finally {
    if (!silent) loading.value = false
  }
}

async function loadMembers() {
  if (!activeClub.value) return

  membersLoading.value = true

  try {
    const res = await api(`/community/manage/clubs/${activeClub.value.id}/members`, {
      query: { q: search.value.trim() },
    })
    members.value = res.data?.items || []
    membersNote.value = res.data?.note || ''
  } catch (err) {
    actionError.value = err?.message || 'Gagal memuat anggota.'
    members.value = []
  } finally {
    membersLoading.value = false
  }
}

async function loadReviews() {
  if (!activeClub.value) return
  reviewsLoading.value = true
  try {
    const res = await api(`/community/manage/clubs/${activeClub.value.id}/reviews`, { cache: false })
    reviews.value = res.data?.items || []
  } catch (err) {
    actionError.value = err?.message || 'Gagal memuat ulasan.'
    reviews.value = []
  } finally {
    reviewsLoading.value = false
  }
}

async function loadAdminData() {
  if (!activeClub.value) return
  adminLoading.value = true
  try {
    const res = await api(`/community/manage/clubs/${activeClub.value.id}/admin-requests`, { cache: false })
    adminData.value = res.data || null
  } catch (err) {
    adminData.value = null
  } finally {
    adminLoading.value = false
  }
}

function onAdminSubmitted() {
  adminNotice.value = 'Pengajuan perubahan admin terkirim dan menunggu persetujuan Tjahaja Baru.'
  loadAdminData()
}

function adminStatusClass(status) {
  if (status === 'approved') return 'is-verified'
  if (status === 'rejected') return 'is-muted'
  return 'is-pending'
}

async function loadRequests() {
  if (!activeClub.value) return

  requestsLoading.value = true

  try {
    const res = await api(`/community/manage/clubs/${activeClub.value.id}/requests`)
    requests.value = res.data?.items || []
  } catch (err) {
    actionError.value = err?.message || 'Gagal memuat permintaan.'
    requests.value = []
  } finally {
    requestsLoading.value = false
  }
}

function refreshTab() {
  actionError.value = ''

  if (tab.value === 'anggota') loadMembers()
  if (tab.value === 'menunggu') loadRequests()
  if (tab.value === 'rating') loadReviews()
}

function goCreateActivity(kind = 'tour') {
  if (!activeClub.value) return
  router.push({
    path: '/consumer/komunitas/acara-baru',
    query: { kind, club: activeClub.value.id },
  })
}

const ownerActivity = ref(null)

function onOwnerChanged() {
  loadClubs(true)
}

async function loadSubmissions() {
  submissionsLoading.value = true

  try {
    const res = await api('/community/my-submissions')
    submissions.value = res.data?.items || []
  } catch (err) {
    actionError.value = err?.message || 'Gagal memuat pengajuan klub.'
  } finally {
    submissionsLoading.value = false
  }
}

function editSubmission(submission) {
  router.push({ path: '/consumer/komunitas/klub-baru', query: { id: submission.id } })
}

async function withdrawSubmission(submission) {
  if (!submission || withdrawing.value) return

  withdrawing.value = true
  actionError.value = ''
  notice.value = ''

  try {
    await api(`/community/clubs/${submission.id}/withdraw`, { method: 'POST', body: {} })
    notice.value = 'Pengajuan dibatalkan. Kamu bisa mendaftar klub lagi kapan saja.'
    confirmWithdraw.value = null
    await loadSubmissions()
  } catch (err) {
    actionError.value = err?.message || 'Gagal membatalkan pengajuan.'
  } finally {
    withdrawing.value = false
  }
}

function pickClub(id) {
  if (activeId.value === id) return
  activeId.value = id
  refreshTab()
}

function requestKey(request) {
  return request.type === 'activity' ? `a-${request.participant_id}` : `m-${request.member_id}`
}

async function decide(member, action) {
  if (!activeClub.value || actingId.value) return

  const key = requestKey(member)

  actingId.value = key
  actionError.value = ''

  try {
    const path = member.type === 'activity'
      ? `/community/manage/clubs/${activeClub.value.id}/participants/${member.participant_id}/${action}`
      : `/community/manage/clubs/${activeClub.value.id}/requests/${member.member_id}/${action}`

    await api(path, { method: 'POST', body: action === 'reject' ? { reason: '' } : {} })

    requests.value = requests.value.filter((item) => requestKey(item) !== key)
    await loadClubs(true)

    if (tab.value === 'anggota') await loadMembers()
  } catch (err) {
    actionError.value = err?.message || 'Gagal memproses permintaan.'
  } finally {
    actingId.value = null
  }
}

let searchTimer = null
watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(loadMembers, 350)
})

watch(tab, refreshTab)
watch(activeId, () => {
  search.value = ''
  adminData.value = null
  adminNotice.value = ''
  refreshTab()
  loadAdminData()
})

onMounted(async () => {
  await Promise.all([loadClubs(), loadSubmissions()])
  refreshTab()
  loadAdminData()
})

/** "Bergabung 3 Mar 2026 · NMAX · hadir 4 acara" */
function memberMeta(member) {
  const parts = [member.joined_label]
  if (member.motor) parts.push(member.motor)
  parts.push(`hadir ${member.attended_count} acara`)

  return parts.filter(Boolean).join(' · ')
}
</script>

<template>
  <AppShell
    role="consumer"
    title="Kelola klub"
    :subtitle="activeClub ? activeClub.name : 'Klub yang kamu kelola'"
    hide-nav
  >
    <div v-if="loading" class="theta-loading">Memuat klub...</div>

    <div v-else-if="error" class="theta-empty-card">
      <strong>Gagal memuat</strong>
      <span>{{ error }}</span>
    </div>

    <div v-else-if="!clubs.length && !submissions.length" class="theta-empty-card">
      <strong>Kamu belum mengelola klub</strong>
      <span>Halaman ini untuk pengurus klub yang ditunjuk Tjahaja Baru.</span>
      <button type="button" class="kom-link" @click="router.push('/consumer/komunitas')">
        Lihat daftar klub
      </button>
    </div>

    <template v-else>
      <div v-if="submissions.length" class="kom-block">
        <span class="kom-section-label">PENGAJUAN KLUB SAYA</span>

        <p v-if="notice" class="kom-note" style="color: var(--success)">{{ notice }}</p>
        <div v-if="submissionsLoading" class="theta-loading">Memuat pengajuan...</div>

        <div v-else class="kom-rows">
          <div v-for="submission in submissions" :key="submission.id" class="kom-row kom-sub-row">
            <span class="kom-row-main">
              <span class="kom-row-name">{{ submission.name }}</span>
              <span class="kom-badge" :class="badgeClass(submission.badge_tone)">
                {{ submission.badge_label }}
              </span>
              <span class="kom-row-meta">
                {{ submission.city }} · diajukan {{ submission.created_label }}
              </span>
              <span v-if="submission.reject_reason" class="kom-row-meta" style="color: var(--danger)">
                Alasan: {{ submission.reject_reason }}
              </span>
            </span>

            <span class="kom-row-actions">
              <button
                v-if="submission.can_edit"
                type="button"
                class="kom-btn-link"
                @click="editSubmission(submission)"
              >
                Ubah
              </button>
              <button
                v-if="submission.can_withdraw"
                type="button"
                class="kom-btn-link is-danger"
                @click="confirmWithdraw = submission.id"
              >
                Batalkan
              </button>
            </span>
          </div>
        </div>

        <div v-if="confirmWithdraw" class="kom-confirm">
          <p>Batalkan pengajuan klub ini? Datanya tetap tersimpan sebagai riwayat.</p>
          <div class="kom-actions">
            <button type="button" class="kom-btn-reject" @click="confirmWithdraw = null">Tidak</button>
            <button
              type="button"
              class="kom-btn-approve"
              :disabled="withdrawing"
              @click="withdrawSubmission(submissions.find((item) => item.id === confirmWithdraw))"
            >
              {{ withdrawing ? 'Membatalkan...' : 'Ya, batalkan' }}
            </button>
          </div>
        </div>

        <p class="kom-note" style="margin-bottom: 0">
          Pengajuan bisa diubah atau dibatalkan selama masih menunggu verifikasi Tjahaja Baru.
        </p>
      </div>

      <template v-if="clubs.length">
        <div v-if="clubs.length > 1" class="kom-chips" style="margin-bottom: 12px">
        <button
          v-for="club in clubs"
          :key="club.id"
          type="button"
          class="kom-chip"
          :class="{ 'is-active': club.id === activeId }"
          @click="pickClub(club.id)"
        >
          {{ club.name }}
        </button>
      </div>

      <div v-if="activeClub" class="kom-block">
        <div class="kom-hero">
          <span class="kom-hero-avatar" :style="{ background: activeClub.avatar_color }">
            {{ activeClub.initials }}
          </span>
          <span class="kom-hero-body">
            <span class="kom-hero-name">{{ activeClub.name }}</span>
            <span class="kom-badge" :class="badgeClass(activeClub.status === 'verified' ? 'verified' : 'pending')">
              {{ activeClub.status_label }}
            </span>
            <span class="kom-hero-meta">Peranmu: {{ activeClub.my_role_label }}</span>
          </span>
        </div>
      </div>

      <div class="kom-stats">
        <button
          v-for="item in tabs"
          :key="item.id"
          type="button"
          class="kom-stat"
          :class="{ 'is-active': tab === item.id }"
          @click="tab = item.id"
        >
          <span class="kom-stat-label">{{ item.label }}</span>
          <span class="kom-stat-value" :class="{ 'is-warn': item.tone === 'warn' }">{{ item.value }}</span>
          <span class="kom-stat-link">Lihat detail ›</span>
        </button>
      </div>

      <p v-if="actionError" class="alert">{{ actionError }}</p>

      <div v-if="tab === 'anggota'" class="kom-block">
        <span class="kom-section-label">DAFTAR ANGGOTA</span>

        <label class="theta-field" style="margin-top: 0">
          <div class="theta-field-row">
            <input v-model="search" type="search" placeholder="Cari nama anggota" />
          </div>
        </label>

        <div v-if="membersLoading" class="theta-loading">Memuat anggota...</div>

        <div v-else class="kom-rows">
          <div v-for="member in members" :key="member.member_id" class="kom-row">
            <span class="kom-row-main">
              <span class="kom-row-name">{{ member.name }}</span>
              <span class="kom-row-meta">{{ memberMeta(member) }}</span>
            </span>
            <span class="kom-role">{{ member.role_label }}</span>
          </div>

          <p v-if="!members.length" class="kom-empty-line">Belum ada anggota yang cocok.</p>
        </div>

        <p class="kom-note" style="margin-bottom: 0">{{ membersNote }}</p>
      </div>

      <div v-if="tab === 'menunggu'" class="kom-block">
        <span class="kom-section-label">PERMINTAAN BERGABUNG</span>

        <div v-if="requestsLoading" class="theta-loading">Memuat permintaan...</div>

        <template v-else>
          <div v-for="request in requests" :key="requestKey(request)" class="kom-request">
            <div class="kom-row">
              <span class="kom-row-main">
                <span class="kom-row-name">{{ request.name }}</span>
                <span class="kom-row-meta">
                  {{ request.type === 'activity' ? `Daftar acara · ${request.what}` : request.what }}
                  · {{ request.created_label }}
                </span>
                <span v-if="request.meta" class="kom-row-meta">{{ request.meta }}</span>
                <a
                  v-if="request.proof_url"
                  class="kom-btn-link"
                  :href="request.proof_url"
                  target="_blank"
                  rel="noopener"
                >
                  Lihat bukti transfer
                </a>
              </span>
            </div>

            <div class="kom-actions">
              <button
                type="button"
                class="kom-btn-reject"
                :disabled="actingId === requestKey(request)"
                @click="decide(request, 'reject')"
              >
                Tolak
              </button>
              <button
                type="button"
                class="kom-btn-approve"
                :disabled="actingId === requestKey(request)"
                @click="decide(request, 'approve')"
              >
                Setujui
              </button>
            </div>
          </div>

          <p v-if="!requests.length" class="kom-empty-line">Tidak ada permintaan baru.</p>
        </template>
      </div>

      <div v-if="tab === 'rating'" class="kom-block">
        <span class="kom-section-label">RATING DAN ULASAN ANGGOTA</span>

        <div class="kom-aspects">
          <div v-for="aspect in activeClub.aspects" :key="aspect.key" class="kom-aspect">
            <span class="kom-aspect-label">{{ aspect.label }}</span>
            <span class="kom-aspect-track">
              <span class="kom-aspect-fill" :style="{ width: `${aspect.width}%` }"></span>
            </span>
            <span class="kom-aspect-value">{{ aspect.value }}</span>
          </div>
        </div>

        <div v-if="reviewsLoading" class="theta-loading">Memuat ulasan...</div>

        <div v-else-if="reviews.length" class="kom-reviews" style="margin-top: 10px">
          <div v-for="review in reviews" :key="review.id" class="kom-review">
            <div class="kom-review-head">
              <strong>{{ review.author }}</strong>
              <span class="kom-review-star">★ {{ review.rating }}</span>
            </div>
            <p v-if="review.context" class="kom-review-context">{{ review.context }}</p>
            <p v-if="review.body" class="kom-review-body">{{ review.body }}</p>
            <small class="kom-review-date">{{ review.created_label }}</small>
          </div>
        </div>

        <p v-else class="kom-empty-line" style="margin-top: 10px">
          Belum ada ulasan. Ulasan muncul setelah anggota check-in QR di acara klub.
        </p>

        <p class="kom-note" style="margin-bottom: 0">
          Ulasan tidak bisa dihapus oleh pengurus. Ulasan yang melanggar ketentuan bisa dilaporkan ke
          Tjahaja Baru.
        </p>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">ACARA KLUB</span>

        <div v-if="activeClub.activities && activeClub.activities.length" class="kom-rows">
          <div v-for="activity in activeClub.activities" :key="activity.id" class="kom-row kom-act-row">
            <span class="kom-row-main">
              <span class="kom-row-name">{{ activity.title }}</span>
              <span class="kom-row-meta">{{ activity.date_label }} · {{ activity.participants_text }}</span>
              <span class="kom-row-meta">{{ activity.fund_text }}</span>
            </span>
            <span class="kom-row-actions">
              <button type="button" class="kom-btn-link" @click="ownerActivity = activity">Kelola</button>
            </span>
          </div>
        </div>

        <p v-else class="kom-empty-line">Belum ada acara untuk klub ini.</p>

        <button type="button" class="kom-add-club" style="margin-top: 10px" @click="goCreateActivity('tour')">
          + Buat touring atau event untuk klub ini
        </button>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">ADMIN KLUB (DITUNJUK TJAHAJA BARU, MAKS. 3)</span>
        <div v-if="adminLoading && !adminOfficers.length" class="theta-loading">Memuat pengurus...</div>
        <div v-else class="kom-rows">
          <div v-for="admin in adminOfficers" :key="admin.role" class="kom-row">
            <span class="kom-row-main">
              <span class="kom-row-meta">{{ admin.role_label }}</span>
              <span class="kom-row-name">{{ admin.name }}</span>
            </span>
          </div>
          <p v-if="!adminOfficers.length" class="kom-empty-line">Belum ada pengurus aktif.</p>
        </div>

        <p v-if="adminNotice" class="kom-note" style="color: var(--success)">{{ adminNotice }}</p>

        <button type="button" class="kom-submit kom-submit-outline" @click="adminSheetOpen = true">
          Ajukan perubahan admin ke Tjahaja Baru
        </button>

        <div v-if="adminHistory.length" class="kom-admin-history">
          <span class="kom-section-label" style="margin-top: 10px">RIWAYAT PENGAJUAN</span>
          <div v-for="row in adminHistory" :key="row.id" class="kom-admin-history-row">
            <div class="kom-admin-history-head">
              <strong>{{ row.action_label }} {{ row.role_label }}
                <template v-if="row.new_name"> · {{ row.new_name }}</template>
              </strong>
              <span class="kom-badge" :class="adminStatusClass(row.status)">{{ row.status_label }}</span>
            </div>
            <p class="kom-row-meta">
              <template v-if="row.current_name">Saat ini: {{ row.current_name }} · </template>
              Diajukan {{ row.created_label }}
            </p>
            <p class="kom-row-meta">Alasan: {{ row.reason }}</p>
            <p v-if="row.decision_note" class="kom-row-meta">Catatan Tjahaja Baru: {{ row.decision_note }}</p>
            <a v-if="row.doc_url" :href="row.doc_url" target="_blank" rel="noopener" class="kom-btn-link">
              Lihat berita acara
            </a>
          </div>
        </div>

        <p class="kom-note" style="margin-bottom: 0">
          Perubahan pengurus diajukan ke Tjahaja Baru dan berlaku setelah disetujui.
        </p>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">PENGATURAN KLUB</span>
        <p class="kom-hero-meta">Status: {{ activeClub.status_label }}</p>
        <p class="kom-hero-meta">
          Keanggotaan: {{ activeClub.membership_mode_label }}<template v-if="activeClub.fee_monthly > 0">
            · {{ activeClub.fee_text }} / bulan</template>
        </p>
        <p class="kom-hero-meta">
          Rekening klub: {{ activeClub.bank_account || 'belum diisi' }}
        </p>
      </div>
      </template>
    </template>

    <ActivityOwnerSheet
      :activity="ownerActivity"
      :open="Boolean(ownerActivity)"
      @close="ownerActivity = null"
      @changed="onOwnerChanged"
    />

    <AdminChangeSheet
      v-if="activeClub"
      :club="activeClub"
      :officers="adminOfficers"
      :officer-total="adminOfficerTotal"
      :open="adminSheetOpen"
      @close="adminSheetOpen = false"
      @submitted="onAdminSubmitted"
    />
  </AppShell>
</template>
