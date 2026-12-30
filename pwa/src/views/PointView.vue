<script setup>
import { computed, onMounted, ref } from 'vue'
import {
  BadgeCheck,
  Check,
  ChevronRight,
  Circle,
  Flame,
  Gift,
  History,
  ReceiptText,
  Sparkles,
  X,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const tab = ref(0)
const user = ref(null)
const tierData = ref(null)
const history = ref([])
const rewards = ref([])
const loading = ref(true)
const historyLoading = ref(true)
const rewardsLoading = ref(true)
const error = ref('')
const selectedReward = ref(null)
const detailReward = ref(null)
const redeemLoading = ref(false)
const toast = ref('')
const missions = ref([])
const weekly = ref(null)
const missionsLoading = ref(true)
const historyPage = ref(1)
const historyMeta = ref({
  current_page: 1,
  last_page: 1,
  per_page: 10,
  total: 0,
  from: null,
  to: null,
})

const points = computed(() => Number(user.value?.points || 0))
const currentTier = computed(() => tierData.value?.current_tier || null)
const tiers = computed(() => tierData.value?.tiers || [])
const nextTier = computed(() => {
  if (tierData.value?.next_tier) return tierData.value.next_tier
  if (!currentTier.value) return null
  const index = tiers.value.findIndex((tier) => tier.name === currentTier.value.name)
  return index >= 0 ? tiers.value[index + 1] || null : null
})
const progress = computed(() => Math.round(Number(currentTier.value?.progress || 0) * 100))
const tierReviewAt = computed(() => tierData.value?.review_at || currentTier.value?.review_at || null)
const pointsEarned12m = computed(() => Number(tierData.value?.points_earned_12m || 0))
const transactions12m = computed(() => Number(tierData.value?.transactions_12m || 0))
const ontimeServices12m = computed(() => Number(tierData.value?.ontime_services_12m || 0))
const nextShortageText = computed(() => {
  const shortages = nextTier.value?.shortages
  if (!shortages) return ''
  const parts = []
  if (Number(shortages.points) > 0) parts.push(`${formatPoints(shortages.points)} Point`)
  if (Number(shortages.transactions) > 0) parts.push(`${shortages.transactions} transaksi terverifikasi`)
  if (Number(shortages.services) > 0) parts.push(`${shortages.services} servis tepat waktu`)
  return parts.join(', ')
})

const tabs = [
  { label: 'Misi', icon: Flame },
  { label: 'Riwayat', icon: History },
  { label: 'Tukar', icon: Gift },
]

function formatPoints(value) {
  return Number(value || 0).toLocaleString('id-ID')
}

function formatDate(value) {
  if (!value) return '-'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return value
  return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(date)
}

function rewardPeriodText(reward) {
  const start = formatDate(reward?.period?.start_date)
  const end = formatDate(reward?.period?.end_date)
  const valid = (value) => value && value !== '-'
  if (valid(start) && valid(end)) return `Berlaku ${start} – ${end}`
  if (valid(end)) return `Berlaku s/d ${end}`
  if (valid(start)) return `Berlaku mulai ${start}`
  return 'Tanpa batas waktu'
}

function pointLabel(value) {
  const number = Number(value || 0)
  return number > 0 ? `+${formatPoints(number)}` : formatPoints(number)
}

function progressPercent(item) {
  const target = Math.max(1, Number(item?.target || 1))
  const value = Math.max(0, Number(item?.progress || 0))
  return Math.min(100, Math.round((value / target) * 100))
}

async function loadUser() {
  try {
    const response = await api('/user')
    user.value = response.data
  } catch (err) {
    error.value = err?.message || 'Profil belum bisa dimuat.'
  }
}

async function loadTier() {
  try {
    const response = await api('/loyalty-tiers')
    tierData.value = response.data
  } catch {
    tierData.value = null
  }
}

async function loadHistory(page = 1) {
  const targetPage = Math.max(1, Number(page) || 1)
  historyPage.value = targetPage
  historyLoading.value = true
  try {
    const response = await api('/activity', { query: { page: targetPage, per_page: 10 } })
    const payload = response.data

    if (Array.isArray(payload)) {
      // Fallback untuk backend lama yang belum mengembalikan { items, meta }.
      history.value = payload
      historyMeta.value = {
        current_page: 1,
        last_page: 1,
        per_page: payload.length,
        total: payload.length,
        from: payload.length ? 1 : null,
        to: payload.length ? payload.length : null,
      }
    } else {
      history.value = Array.isArray(payload?.items) ? payload.items : []
      const meta = payload?.meta || {}
      historyMeta.value = {
        current_page: Number(meta.current_page || targetPage),
        last_page: Math.max(1, Number(meta.last_page || 1)),
        per_page: Number(meta.per_page || 10),
        total: Number(meta.total || 0),
        from: meta.from ?? null,
        to: meta.to ?? null,
      }
    }
  } catch {
    history.value = []
    historyMeta.value = { current_page: 1, last_page: 1, per_page: 10, total: 0, from: null, to: null }
  } finally {
    historyLoading.value = false
  }
}

function goHistoryPage(page) {
  if (historyLoading.value) return
  const last = Number(historyMeta.value.last_page || 1)
  const next = Math.min(Math.max(1, page), last)
  if (next === historyPage.value) return
  loadHistory(next)
}

async function loadRewards() {
  rewardsLoading.value = true
  try {
    // Kirim token bila ada supaya server mengembalikan kuota klaim per pengguna.
    const response = await api('/rewards')
    rewards.value = Array.isArray(response.data) ? response.data : []
  } catch {
    rewards.value = []
  } finally {
    rewardsLoading.value = false
  }
}

async function loadMissions() {
  missionsLoading.value = true
  try {
    // Cache dimatikan karena GET /missions bisa memberi Point (state berubah).
    const response = await api('/missions', { cache: false })
    missions.value = Array.isArray(response.data?.missions) ? response.data.missions : []
    weekly.value = response.data?.weekly || null
  } catch {
    missions.value = []
    weekly.value = null
  } finally {
    missionsLoading.value = false
  }
}

async function load() {
  loading.value = true
  error.value = ''
  await loadMissions()
  await Promise.all([loadUser(), loadTier(), loadHistory(), loadRewards()])
  loading.value = false
}

function rewardUnavailable(reward) {
  return points.value < Number(reward.points_required || 0) || reward?.can_claim === false
}

function rewardButtonLabel(reward) {
  if (reward?.can_claim === false) return 'Batas klaim'
  return points.value < Number(reward.points_required || 0) ? 'Point kurang' : 'Tukar'
}

function openRedeem(reward) {
  if (rewardUnavailable(reward)) return
  selectedReward.value = reward
}

async function confirmRedeem() {
  if (!selectedReward.value || redeemLoading.value) return
  redeemLoading.value = true
  try {
    const response = await api(`/reward/${selectedReward.value.id}/claim`, { method: 'POST' })
    toast.value = response.message || 'Reward berhasil diklaim.'
    selectedReward.value = null
    await Promise.all([loadUser(), loadTier(), loadHistory(), loadRewards()])
    setTimeout(() => {
      toast.value = ''
    }, 4000)
  } catch (err) {
    toast.value = err?.message || 'Penukaran gagal. Coba lagi.'
  } finally {
    redeemLoading.value = false
  }
}

onMounted(load)
</script>

<template>
  <AppShell
    role="consumer"
    title="Point & Level"
    subtitle="1 Point = Rp 10 · berlaku 12 bulan"
    hide-nav
  >
    <p v-if="error" class="alert">{{ error }}</p>

    <div class="theta-balance-card">
      <div class="theta-balance-top">
        <span>Point kamu</span>
        <span v-if="currentTier" class="theta-tier-chip">
          <i aria-hidden="true"></i>{{ currentTier.name.toUpperCase() }}
        </span>
      </div>
      <strong class="theta-balance-value">{{ formatPoints(points) }} <small>Point</small></strong>
      <span class="theta-balance-rp">≈ Rp {{ formatPoints(points * 10) }}</span>
      <div v-if="currentTier" class="theta-tier-progress">
        <div class="theta-tier-progress-head">
          <span>{{ currentTier.name }}</span>
          <span v-if="nextTier">{{ nextTier.name }}</span>
          <span v-else>Level tertinggi</span>
        </div>
        <div class="theta-progress-track"><i :style="{ width: `${progress}%` }"></i></div>
        <small v-if="nextTier">{{ progress }}% menuju {{ nextTier.name }}</small>
        <small v-else>Semua benefit level sudah terbuka</small>
        <small v-if="tierReviewAt">Level dijamin s/d {{ formatDate(tierReviewAt) }}</small>
        <small>
          Point 12 bulan: {{ formatPoints(pointsEarned12m) }} · Transaksi terverifikasi: {{ transactions12m }}<template v-if="ontimeServices12m"> · Servis tepat waktu: {{ ontimeServices12m }}</template>
        </small>
        <small v-if="nextTier && nextShortageText" class="tier-shortage">Kurang: {{ nextShortageText }}</small>
      </div>
    </div>

    <div class="theta-point-tabs" role="tablist" aria-label="Point dan Level">
      <button
        v-for="(item, index) in tabs"
        :key="item.label"
        :class="{ active: tab === index }"
        type="button"
        role="tab"
        :aria-selected="tab === index"
        @click="tab = index"
      >
        <component :is="item.icon" :size="16" :stroke-width="1.9" />
        {{ item.label }}
      </button>
    </div>

    <template v-if="tab === 0">
      <div v-if="missionsLoading" class="theta-loading">Memuat misi...</div>
      <template v-else>
        <div v-for="mission in missions" :key="mission.key" class="theta-info-card mission-card">
          <div class="theta-info-head">
            <span class="theta-info-icon amber"><Flame :size="18" /></span>
            <strong>{{ mission.title }}</strong>
            <span v-if="mission.rewarded" class="theta-pill">Selesai</span>
            <span v-else class="theta-pill">+{{ mission.points }} Point</span>
          </div>
          <p>{{ mission.description }}</p>
          <div class="mission-steps">
            <div
              v-for="step in mission.steps"
              :key="step.key"
              class="mission-step"
              :class="{ done: step.done }"
            >
              <span class="mission-check">
                <Check v-if="step.done" :size="14" />
                <Circle v-else :size="14" />
              </span>
              <span>{{ step.label }}</span>
              <small>{{ step.done ? 'Selesai' : 'Belum' }}</small>
            </div>
          </div>
          <small v-if="mission.rewarded" class="mission-note">
            Point {{ mission.points }} sudah diterima.
          </small>
          <small v-else-if="mission.completed" class="mission-note">
            Semua langkah selesai. Point akan masuk saat batas Point harian tersedia.
          </small>
          <small v-else class="mission-note">
            Selesaikan kedua langkah untuk mendapatkan {{ mission.points }} Point (sekali saja).
          </small>
        </div>
        <div v-if="!missions.length" class="theta-info-card">
          <div class="theta-info-head">
            <span class="theta-info-icon amber"><Flame :size="18" /></span>
            <strong>Belum ada misi</strong>
          </div>
          <p>Misi akan muncul di sini.</p>
        </div>
        <div v-if="weekly" class="theta-info-card weekly-card">
          <div class="theta-info-head">
            <span class="theta-info-icon amber"><Flame :size="18" /></span>
            <strong>Misi mingguan</strong>
            <span class="theta-pill">{{ weekly.label }}</span>
          </div>
          <p>
            3 misi ringan tiap Senin. Progres dihitung otomatis dari aktivitas nyata.
          </p>
          <div class="weekly-list">
            <div v-for="item in weekly.missions || []" :key="item.key" class="weekly-item">
              <div class="weekly-item-head">
                <span class="mission-check" :class="{ done: item.done }">
                  <Check v-if="item.done" :size="14" />
                  <Circle v-else :size="14" />
                </span>
                <strong>{{ item.title }}</strong>
                <span class="weekly-reward" :class="{ done: item.rewarded }">
                  {{ item.rewarded ? 'Diterima' : `+${item.points} Point` }}
                </span>
              </div>
              <small>{{ item.description }}</small>
              <div class="weekly-progress">
                <div class="weekly-progress-track">
                  <i :style="{ width: `${progressPercent(item)}%` }"></i>
                </div>
                <span>{{ item.progress }}/{{ item.target }}</span>
              </div>
              <small v-if="item.rewarded" class="mission-note">
                Point {{ item.points }} sudah diterima.
              </small>
              <small v-else-if="item.done" class="mission-note">
                Target tercapai. Point akan masuk saat batas Point harian tersedia.
              </small>
            </div>
          </div>
        </div>
        <div v-else class="theta-info-card">
          <div class="theta-info-head">
            <span class="theta-info-icon amber"><Flame :size="18" /></span>
            <strong>Misi mingguan</strong>
            <span class="theta-pill">Segera hadir</span>
          </div>
          <p>
            Tiga misi ringan terbit setiap Senin: ulas 2 menu baru, belanja di Theta Mart,
            atau ajak 1 teman daftar. Progres dihitung otomatis dari aktivitas nyata.
          </p>
        </div>
      </template>
      <div class="theta-info-card">
        <small class="theta-label">CHECK-IN HARIAN</small>
        <p>
          Check-in harian sudah aktif: satu kali per hari, +5 Point, dan streak bertambah
          bila dilakukan berturut-turut. Point aktivitas dibatasi 1.000 per hari; Point
          belanja dan reward iklan tidak terkena batas itu.
        </p>
      </div>
    </template>

    <template v-else-if="tab === 1">
      <div v-if="historyLoading && history.length === 0" class="theta-loading">Memuat riwayat Point...</div>
      <div v-else-if="history.length === 0" class="theta-empty-card">
        <ReceiptText :size="30" />
        <strong>Belum ada riwayat Point</strong>
        <span>Aktivitas yang menghasilkan atau memakai Point akan tampil di sini.</span>
      </div>
      <template v-else>
        <div class="theta-history-list" :class="{ 'is-loading': historyLoading }">
          <div v-for="item in history" :key="item.id" class="theta-history-item">
            <span class="theta-history-icon"><History :size="17" /></span>
            <div>
              <strong>{{ item.title }}</strong>
              <small>{{ item.date || '-' }}<template v-if="item.description"> · {{ item.description }}</template></small>
            </div>
            <span class="theta-history-points" :class="{ plus: String(item.points).startsWith('+') }">{{ pointLabel(item.points) }}</span>
          </div>
        </div>
        <div class="history-pagination">
          <small>Menampilkan {{ historyMeta.from ?? 0 }}–{{ historyMeta.to ?? 0 }} dari {{ historyMeta.total }} riwayat</small>
          <div class="history-pager">
            <button
              class="history-page-btn"
              type="button"
              :disabled="historyLoading || historyPage <= 1"
              @click="goHistoryPage(historyPage - 1)"
            >
              Sebelumnya
            </button>
            <span>Halaman {{ historyPage }} dari {{ historyMeta.last_page }}</span>
            <button
              class="history-page-btn"
              type="button"
              :disabled="historyLoading || historyPage >= historyMeta.last_page"
              @click="goHistoryPage(historyPage + 1)"
            >
              Berikutnya
            </button>
          </div>
        </div>
      </template>
    </template>

    <template v-else>
      <div v-if="rewardsLoading" class="theta-loading">Memuat katalog penukaran...</div>
      <div v-else-if="rewards.length === 0" class="theta-empty-card">
        <Gift :size="30" />
        <strong>Belum ada reward</strong>
        <span>Katalog penukaran akan muncul di sini.</span>
      </div>
      <div v-else class="theta-reward-list">
        <div v-for="reward in rewards" :key="reward.id" class="theta-reward-card">
          <button class="theta-reward-main" type="button" :aria-label="`Lihat detail ${reward.title}`" @click="detailReward = reward">
            <div class="theta-reward-image">
              <img v-if="reward.image_url || reward.merchant_image_url" :src="reward.image_url || reward.merchant_image_url" :alt="reward.title" loading="lazy" />
              <Gift v-else :size="26" />
            </div>
            <div class="theta-reward-copy">
              <small>{{ reward.merchant_name || 'THETA' }}</small>
              <strong>{{ reward.title }}</strong>
              <span>{{ formatPoints(reward.points_required) }} Point</span>
            </div>
          </button>
          <button
            class="theta-reward-button"
            type="button"
            :disabled="rewardUnavailable(reward)"
            @click="openRedeem(reward)"
          >
            {{ rewardButtonLabel(reward) }}
          </button>
        </div>
      </div>
    </template>

    <div v-if="detailReward" class="theta-modal-backdrop" @click.self="detailReward = null">
      <div class="theta-sheet reward-detail-sheet" role="dialog" aria-modal="true" :aria-label="detailReward.title">
        <span class="theta-sheet-handle"></span>
        <button class="theta-modal-close" type="button" aria-label="Tutup" @click="detailReward = null">
          <X :size="18" />
        </button>
        <small class="theta-label">
          {{ detailReward.merchant_name || 'THETA' }} · {{ detailReward.discount_label || 'Voucher' }}
        </small>
        <h3>{{ detailReward.title }}</h3>

        <div v-if="detailReward.image_url || detailReward.merchant_image_url" class="reward-detail-image">
          <img :src="detailReward.image_url || detailReward.merchant_image_url" :alt="detailReward.title" />
        </div>

        <dl class="reward-detail-list">
          <div>
            <dt>Point penukaran</dt>
            <dd>{{ formatPoints(detailReward.points_required) }} Point</dd>
          </div>
          <div>
            <dt>Stok tersisa</dt>
            <dd>{{ detailReward.quantity ?? '-' }}</dd>
          </div>
          <div>
            <dt>Periode</dt>
            <dd>{{ rewardPeriodText(detailReward) }}</dd>
          </div>
          <div v-if="detailReward.max_per_user != null">
            <dt>Batas klaim</dt>
            <dd>{{ detailReward.claimed_count || 0 }} / {{ detailReward.max_per_user }} kali</dd>
          </div>
        </dl>

        <div v-if="detailReward.description || detailReward.detail" class="reward-detail-block">
          <strong>Deskripsi</strong>
          <p>{{ detailReward.description || detailReward.detail }}</p>
        </div>

        <div v-if="detailReward.terms_conditions" class="reward-detail-block">
          <strong>Syarat &amp; ketentuan</strong>
          <p>{{ detailReward.terms_conditions }}</p>
        </div>

        <div class="reward-detail-actions">
          <button class="theta-outline-button" type="button" @click="detailReward = null">Tutup</button>
          <button
            class="theta-primary-button"
            type="button"
            :disabled="rewardUnavailable(detailReward)"
            @click="openRedeem(detailReward); detailReward = null"
          >
            {{ rewardButtonLabel(detailReward) }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="selectedReward" class="theta-modal-backdrop" @click.self="selectedReward = null">
      <div class="theta-modal">
        <button class="theta-modal-close" type="button" aria-label="Tutup" @click="selectedReward = null">
          <X :size="18" />
        </button>
        <div class="theta-modal-icon"><Gift :size="26" /></div>
        <h3>Tukar Point?</h3>
        <p>{{ selectedReward.title }}</p>
        <div class="theta-modal-points">{{ formatPoints(selectedReward.points_required) }} Point akan dipotong dari saldo kamu.</div>
        <div class="theta-modal-actions">
          <button class="theta-outline-button" type="button" @click="selectedReward = null">Batal</button>
          <button class="theta-primary-button" type="button" :disabled="redeemLoading" @click="confirmRedeem">
            {{ redeemLoading ? 'Memproses...' : 'Tukar' }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="toast" class="theta-toast">{{ toast }}</div>
  </AppShell>
</template>


<style scoped>
.mission-steps {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-top: 10px;
}

.mission-step {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 13px;
  color: #6b7280;
}

.mission-step.done {
  color: #0f7a4b;
  font-weight: 600;
}

.mission-step small {
  margin-left: auto;
  font-size: 11px;
  font-weight: 500;
}

.mission-check {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: #eef1f5;
  color: #94a3b8;
  flex-shrink: 0;
}

.mission-step.done .mission-check {
  background: #e6f6ee;
  color: #0f7a4b;
}

.mission-note {
  display: block;
  margin-top: 10px;
  color: #6b7280;
  font-size: 12px;
}
.history-pagination {
  margin-top: 14px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.history-pagination small {
  color: #6b7280;
  font-size: 12px;
  text-align: center;
}

.history-pager {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.history-pager span {
  font-size: 12px;
  color: #4b5563;
  white-space: nowrap;
}

.history-page-btn {
  flex: 1;
  padding: 10px 12px;
  border: 1px solid #d1d5db;
  border-radius: 10px;
  background: #fff;
  font: inherit;
  font-size: 13px;
  font-weight: 600;
  color: #002E8A;
  cursor: pointer;
}

.history-page-btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.theta-history-list.is-loading {
  opacity: 0.55;
  pointer-events: none;
}

.mission-check.done {
  background: #e6f6ee;
  color: #0f7a4b;
}

.weekly-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-top: 12px;
}

.weekly-item {
  padding-top: 12px;
  border-top: 1px solid #eef1f5;
}

.weekly-item:first-child {
  padding-top: 0;
  border-top: 0;
}

.weekly-item-head {
  display: flex;
  align-items: center;
  gap: 8px;
}

.weekly-item-head strong {
  flex: 1;
  font-size: 13px;
}

.weekly-reward {
  font-size: 11px;
  font-weight: 600;
  color: #002E8A;
  white-space: nowrap;
}

.weekly-reward.done {
  color: #0f7a4b;
}

.weekly-item > small {
  display: block;
  margin: 4px 0 0 30px;
  color: #6b7280;
  font-size: 11px;
}

.weekly-progress {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 8px 0 0 30px;
}

.weekly-progress-track {
  flex: 1;
  height: 6px;
  border-radius: 999px;
  background: #eef1f5;
  overflow: hidden;
}

.weekly-progress-track i {
  display: block;
  height: 100%;
  border-radius: 999px;
  background: #002E8A;
}

.theta-tier-progress .tier-shortage {
  color: #b45309;
  font-weight: 600;
}

.weekly-progress span {
  min-width: 28px;
  font-size: 11px;
  color: #4b5563;
  text-align: right;
}

.weekly-item .mission-note {
  margin-left: 30px;
}

.theta-reward-main {
  display: flex;
  align-items: center;
  flex: 1;
  min-width: 0;
  gap: 11px;
  padding: 0;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.reward-detail-sheet {
  text-align: left;
}

.reward-detail-image {
  position: relative;
  height: 160px;
  margin-top: 14px;
  overflow: hidden;
  border-radius: 14px;
  background: #f8fafc;
}

.reward-detail-image img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: contain;
}

.reward-detail-list {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin: 14px 0 0;
}

.reward-detail-list div {
  min-width: 0;
  padding: 10px;
  border-radius: 12px;
  background: #f8fafc;
}

.reward-detail-list dt {
  color: #64748b;
  font-size: 10px;
  font-weight: 600;
}

.reward-detail-list dd {
  margin: 3px 0 0;
  font-size: 12px;
  font-weight: 600;
  word-break: break-word;
}

.reward-detail-block {
  margin-top: 14px;
}

.reward-detail-block strong {
  font-size: 12.5px;
}

.reward-detail-block p {
  margin: 4px 0 0;
  color: #475569;
  font-size: 12px;
  line-height: 1.55;
  white-space: pre-line;
}

.reward-detail-actions {
  display: flex;
  gap: 8px;
  margin-top: 16px;
}

.reward-detail-actions > button {
  flex: 1;
  margin: 0;
}
</style>
