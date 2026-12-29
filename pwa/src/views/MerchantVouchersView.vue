<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import {
  CalendarDays,
  ChevronRight,
  Gift,
  LogOut,
  RefreshCw,
  Ticket,
  UserRound,
  X,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { logout } from '../lib/auth'
import { session } from '../lib/session'

const router = useRouter()
const profile = ref(null)
const vouchers = ref([])
const loading = ref(true)
const error = ref('')
const selected = ref(null)
const brokenImages = ref({})

const merchantName = computed(
  () => profile.value?.name || session.user?.merchant?.name || 'Merchant THETA',
)
const total = computed(() => vouchers.value.length)

function formatDate(value) {
  if (!value) return ''
  const [year, month, day] = String(value).slice(0, 10).split('-')
  if (!year || !month || !day) return String(value)
  return new Date(Number(year), Number(month) - 1, Number(day)).toLocaleDateString('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  })
}

function periodText(voucher) {
  const start = formatDate(voucher?.period?.start_date)
  const end = formatDate(voucher?.period?.end_date)
  if (start && end) return `Berlaku ${start} – ${end}`
  if (end) return `Berlaku s/d ${end}`
  if (start) return `Berlaku mulai ${start}`
  return 'Tanpa batas waktu'
}

function handleImageError(id) {
  brokenImages.value = { ...brokenImages.value, [id]: true }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [profileResult, voucherResult] = await Promise.allSettled([
      api('/merchant/profile'),
      api('/merchant/vouchers'),
    ])

    if (profileResult.status === 'fulfilled') {
      profile.value = profileResult.value.data || null
    }

    if (voucherResult.status === 'fulfilled') {
      const payload = voucherResult.value.data || {}
      vouchers.value = Array.isArray(payload.items) ? payload.items : []
    } else {
      error.value = voucherResult.reason?.message || 'Daftar voucher belum bisa dimuat.'
    }
  } finally {
    loading.value = false
  }
}

async function handleLogout() {
  await logout()
  router.replace('/merchant/login')
}

onMounted(load)
</script>

<template>
  <AppShell
    role="cashier"
    :title="merchantName"
    subtitle="Voucher yang sedang berjalan di merchant Anda."
    :show-back="false"
  >
    <template #headerTrailing>
      <RouterLink class="mrc-logout" to="/merchant/profil" aria-label="Profil">
        <UserRound :size="18" />
      </RouterLink>
      <button class="mrc-logout" type="button" aria-label="Keluar" @click="handleLogout">
        <LogOut :size="18" />
      </button>
    </template>

    <p v-if="error" class="alert">{{ error }}</p>

    <section class="mrc-hero">
      <div class="mrc-hero-avatar">
        <img
          v-if="profile?.image_url"
          :src="profile.image_url"
          :alt="merchantName"
        />
        <Ticket v-else :size="24" />
      </div>
      <div class="mrc-hero-copy">
        <span>VOUCHER BERJALAN</span>
        <strong>{{ loading ? '—' : total }} voucher</strong>
        <small v-if="profile?.address">{{ profile.address }}</small>
        <small v-else>Voucher aktif dari Rewards merchant Anda.</small>
      </div>
    </section>

    <div class="mrc-section-head">
      <h2>Daftar Voucher</h2>
      <button type="button" class="mrc-refresh" :disabled="loading" @click="load">
        <RefreshCw :size="14" :class="{ spin: loading }" /> Muat ulang
      </button>
    </div>

    <div v-if="loading && !vouchers.length" class="mrc-empty">
      <Ticket :size="26" />
      <strong>Memuat voucher...</strong>
    </div>

    <div v-else-if="!vouchers.length" class="mrc-empty">
      <Ticket :size="26" />
      <strong>Belum ada voucher berjalan</strong>
      <span>Voucher dari Rewards yang aktif dan dalam periode berlaku akan tampil di sini.</span>
    </div>

    <div v-else class="mrc-list">
      <button
        v-for="voucher in vouchers"
        :key="voucher.id"
        type="button"
        class="mrc-card"
        @click="selected = voucher"
      >
        <div class="mrc-thumb">
          <img
            v-if="voucher.image_url && !brokenImages[voucher.id]"
            :src="voucher.image_url"
            :alt="voucher.title"
            loading="lazy"
            @error="handleImageError(voucher.id)"
          />
          <Gift v-else :size="22" />
        </div>
        <div class="mrc-card-copy">
          <span class="mrc-discount">{{ voucher.discount_label || 'Voucher' }}</span>
          <strong>{{ voucher.title }}</strong>
          <small>{{ voucher.point }} Point · Stok {{ voucher.quantity }}</small>
          <small class="mrc-period">
            <CalendarDays :size="12" /> {{ periodText(voucher) }}
          </small>
        </div>
        <ChevronRight :size="18" class="mrc-chevron" />
      </button>
    </div>

    <div v-if="selected" class="mrc-sheet-backdrop" @click.self="selected = null">
      <section class="mrc-sheet" role="dialog" aria-modal="true" :aria-label="selected.title">
        <header class="mrc-sheet-head">
          <div>
            <small>{{ selected.discount_label || 'Voucher' }}</small>
            <h3>{{ selected.title }}</h3>
          </div>
          <button type="button" class="mrc-sheet-close" aria-label="Tutup" @click="selected = null">
            <X :size="18" />
          </button>
        </header>

        <div class="mrc-sheet-image" v-if="selected.image_url && !brokenImages[selected.id]">
          <img :src="selected.image_url" :alt="selected.title" />
        </div>

        <dl class="mrc-detail-list">
          <div>
            <dt>Point penukaran</dt>
            <dd>{{ selected.point }} Point</dd>
          </div>
          <div>
            <dt>Stok tersisa</dt>
            <dd>{{ selected.quantity }}</dd>
          </div>
          <div>
            <dt>Periode</dt>
            <dd>{{ periodText(selected) }}</dd>
          </div>
        </dl>

        <div v-if="selected.description" class="mrc-sheet-block">
          <strong>Deskripsi</strong>
          <p>{{ selected.description }}</p>
        </div>

        <div v-if="selected.terms_conditions" class="mrc-sheet-block">
          <strong>Syarat &amp; ketentuan</strong>
          <p>{{ selected.terms_conditions }}</p>
        </div>

        <button type="button" class="mrc-sheet-done" @click="selected = null">Tutup</button>
      </section>
    </div>
  </AppShell>
</template>

<style scoped>
.mrc-logout {
  display: grid;
  width: 36px;
  height: 36px;
  place-items: center;
  border: 0;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.16);
  color: #ffffff;
  text-decoration: none;
}

.mrc-hero {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 18px;
  padding: 16px;
  border-radius: 20px;
  background: radial-gradient(circle at 92% 12%, rgba(242, 140, 40, 0.45), transparent 36%),
    linear-gradient(135deg, var(--navy, #002E8A), var(--navy-deep, #001B52));
  color: #ffffff;
}

.mrc-hero-avatar {
  position: relative;
  display: grid;
  width: 54px;
  height: 54px;
  flex: 0 0 auto;
  place-items: center;
  overflow: hidden;
  border-radius: 16px;
  background: rgba(255, 255, 255, 0.16);
}

.mrc-hero-avatar img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: contain;
}

.mrc-hero-copy span {
  display: block;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.08em;
  opacity: 0.78;
}

.mrc-hero-copy strong {
  display: block;
  margin-top: 2px;
  font-size: 21px;
  font-weight: 700;
}

.mrc-hero-copy small {
  display: block;
  margin-top: 3px;
  font-size: 11px;
  opacity: 0.85;
}

.mrc-section-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 10px;
}

.mrc-section-head h2 {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
}

.mrc-refresh {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  border: 0;
  background: transparent;
  color: var(--navy, #002E8A);
  font-size: 12px;
  font-weight: 600;
}

.mrc-refresh:disabled {
  opacity: 0.6;
}

.spin {
  animation: mrc-spin 0.9s linear infinite;
}

@keyframes mrc-spin {
  to {
    transform: rotate(360deg);
  }
}

.mrc-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 34px 18px;
  border: 1px dashed var(--line, #e2e8f0);
  border-radius: 18px;
  background: #ffffff;
  color: var(--muted, #64748b);
  text-align: center;
}

.mrc-empty strong {
  color: #0f172a;
  font-size: 14px;
}

.mrc-empty span {
  max-width: 270px;
  font-size: 12px;
  line-height: 1.5;
}

.mrc-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.mrc-card {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  padding: 12px;
  border: 1px solid var(--line, #e2e8f0);
  border-radius: 18px;
  background: #ffffff;
  color: #0f172a;
  text-align: left;
  box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
}

.mrc-thumb {
  position: relative;
  display: grid;
  width: 64px;
  height: 64px;
  flex: 0 0 auto;
  place-items: center;
  overflow: hidden;
  border-radius: 14px;
  background: #eef2fb;
  color: var(--navy, #002E8A);
}

.mrc-thumb img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: contain;
  background: #ffffff;
}

.mrc-card-copy {
  min-width: 0;
  flex: 1;
}

.mrc-discount {
  display: inline-block;
  margin-bottom: 4px;
  padding: 2px 7px;
  border-radius: 999px;
  background: #fff4e8;
  color: #b45309;
  font-size: 10px;
  font-weight: 700;
}

.mrc-card-copy strong {
  display: block;
  overflow: hidden;
  font-size: 14px;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.mrc-card-copy small {
  display: flex;
  align-items: center;
  gap: 4px;
  margin-top: 3px;
  color: var(--muted, #64748b);
  font-size: 11px;
}

.mrc-period {
  line-height: 1.35;
}

.mrc-chevron {
  flex: 0 0 auto;
  color: #94a3b8;
}

.mrc-sheet-backdrop {
  position: fixed;
  inset: 0;
  z-index: 80;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  background: rgba(15, 23, 42, 0.48);
}

.mrc-sheet {
  width: min(100%, 460px);
  max-height: 82vh;
  overflow-y: auto;
  padding: 18px 18px 24px;
  border-radius: 20px 20px 0 0;
  background: #ffffff;
  color: #0f172a;
  box-shadow: 0 -8px 28px rgba(15, 23, 42, 0.18);
}

.mrc-sheet-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.mrc-sheet-head small {
  color: #b45309;
  font-size: 11px;
  font-weight: 700;
}

.mrc-sheet-head h3 {
  margin: 3px 0 0;
  font-size: 18px;
}

.mrc-sheet-close {
  display: grid;
  width: 32px;
  height: 32px;
  flex: 0 0 auto;
  place-items: center;
  border: 0;
  border-radius: 50%;
  background: #f1f5f9;
  color: #475569;
}

.mrc-sheet-image {
  position: relative;
  height: 150px;
  margin-top: 14px;
  overflow: hidden;
  border-radius: 14px;
  background: #f8fafc;
}

.mrc-sheet-image img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: contain;
}

.mrc-detail-list {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin: 14px 0 0;
}

.mrc-detail-list div {
  padding: 10px;
  border-radius: 12px;
  background: #f8fafc;
}

.mrc-detail-list dt {
  color: #64748b;
  font-size: 10px;
  font-weight: 600;
}

.mrc-detail-list dd {
  margin: 3px 0 0;
  font-size: 12px;
  font-weight: 700;
  line-height: 1.35;
}

.mrc-sheet-block {
  margin-top: 14px;
}

.mrc-sheet-block strong {
  font-size: 12px;
  font-weight: 700;
}

.mrc-sheet-block p {
  margin: 4px 0 0;
  color: #475569;
  font-size: 13px;
  line-height: 1.5;
}

.mrc-sheet-done {
  width: 100%;
  margin-top: 18px;
  padding: 12px;
  border: 0;
  border-radius: 12px;
  background: var(--navy, #002E8A);
  color: #ffffff;
  font-weight: 700;
}
</style>
