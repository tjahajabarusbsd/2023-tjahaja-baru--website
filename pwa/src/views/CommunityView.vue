<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppShell from '../components/AppShell.vue'
import JoinClubSheet from '../components/JoinClubSheet.vue'
import JoinActivitySheet from '../components/JoinActivitySheet.vue'
import ActivityOwnerSheet from '../components/ActivityOwnerSheet.vue'
import { api } from '../lib/api'
import { session } from '../lib/session'
import {
  COMMUNITY_SEGMENTS,
  badgeClass,
  eventNote,
  readSegment,
  stateClass,
  touringNote,
} from '../lib/community'

const route = useRoute()
const router = useRouter()

const seg = ref(readSegment(route.query.seg))
const clubs = ref([])
const meta = ref(null)
const loading = ref(true)
const error = ref('')
const sheetClub = ref(null)

const activities = ref([])
const actMeta = ref(null)
const actLoading = ref(false)
const actError = ref('')
const canCreate = ref(false)
const sheetActivity = ref(null)
const ownerActivity = ref(null)

const loggedIn = computed(() => Boolean(session.token))

const kind = computed(() => (seg.value === 'event' ? 'event' : 'tour'))

const segNote = computed(() => (seg.value === 'event' ? eventNote() : touringNote()))

const emptyTitle = computed(() => (seg.value === 'event' ? 'Belum ada event klub' : 'Belum ada touring'))

const createdBanner = computed(() => {
  if (route.query.baru === '1') {
    return seg.value === 'event'
      ? { title: 'Event diterbitkan', body: 'Event sudah tampil di tab Event.' }
      : { title: 'Touring diterbitkan', body: 'Touring sudah tampil di tab Touring.' }
  }

  if (route.query.diubah === '1') {
    return { title: 'Acara diperbarui', body: 'Perubahan sudah tampil di daftar acara.' }
  }

  return null
})

async function loadClubs(silent = false) {
  if (!silent) loading.value = true
  error.value = ''

  try {
    const res = await api('/community/clubs', { query: { sort: 'rating' } })
    clubs.value = res.data?.items || []
    meta.value = res.data?.meta || null
  } catch (err) {
    error.value = err?.message || 'Gagal memuat daftar klub.'
    if (!silent) {
      clubs.value = []
      meta.value = null
    }
  } finally {
    if (!silent) loading.value = false
  }
}

async function loadActivities(silent = false) {
  if (seg.value === 'klub') return

  if (!silent) actLoading.value = true
  actError.value = ''

  try {
    const res = await api('/community/activities', { query: { kind: kind.value } })
    activities.value = res.data?.items || []
    actMeta.value = res.data?.meta || null
    canCreate.value = Boolean(res.data?.can_create)
  } catch (err) {
    actError.value = err?.message || 'Gagal memuat acara.'
    if (!silent) {
      activities.value = []
      actMeta.value = null
    }
  } finally {
    if (!silent) actLoading.value = false
  }
}

function changeSeg(next) {
  if (seg.value === next) return
  seg.value = next
  router.replace({ query: { seg: next } })
}

// Hash router memperlakukan perubahan query sebagai navigasi yang sama,
// jadi segmen perlu disinkronkan manual saat URL berubah.
watch(
  () => route.query.seg,
  (value) => {
    const next = readSegment(value)
    if (next !== seg.value) seg.value = next
  },
)

watch(seg, (value) => {
  if (value === 'klub') {
    if (!clubs.value.length && !loading.value) loadClubs()
  } else {
    loadActivities()
  }
})

function openClub(id) {
  router.push(`/consumer/komunitas/klub/${id}`)
}

function goCreateClub() {
  if (!loggedIn.value) {
    router.push({ path: '/login', query: { redirect: '/consumer/komunitas/klub-baru' } })
    return
  }
  router.push('/consumer/komunitas/klub-baru')
}

function goManageClub() {
  if (!loggedIn.value) {
    router.push({ path: '/login', query: { redirect: '/consumer/komunitas/kelola' } })
    return
  }
  router.push('/consumer/komunitas/kelola')
}

function goCreateActivity() {
  const target = {
    path: '/consumer/komunitas/acara-baru',
    query: { kind: seg.value === 'event' ? 'event' : 'tour' },
  }

  if (!loggedIn.value) {
    const redirect = `/consumer/komunitas/acara-baru?kind=${target.query.kind}`
    router.push({ path: '/login', query: { redirect } })
    return
  }

  router.push(target)
}

function openJoin(club) {
  if (club.btn_state === 'member' || club.btn_state === 'pending') return

  if (!loggedIn.value) {
    router.push({ path: '/login', query: { redirect: route.fullPath } })
    return
  }

  sheetClub.value = club
}

function closeSheet() {
  sheetClub.value = null
}

function openJoinActivity(activity) {
  if (['member', 'pending', 'mine'].includes(activity.btn_state)) return

  if (!loggedIn.value) {
    router.push({ path: '/login', query: { redirect: route.fullPath } })
    return
  }

  sheetActivity.value = activity
}

function closeActivitySheet() {
  sheetActivity.value = null
}

function openOwner(activity) {
  ownerActivity.value = activity
}

function closeOwner() {
  ownerActivity.value = null
}

function onOwnerChanged() {
  loadActivities(true)
}

/** Perbarui kartu di tempat, lalu sinkronkan ulang dari server. */
function onJoined(data) {
  const id = data?.club_id ?? sheetClub.value?.id
  const item = clubs.value.find((club) => club.id === id)

  if (item) {
    item.my_status = data?.status ?? item.my_status
    item.btn_label = data?.btn_label ?? item.btn_label
    item.btn_state = data?.btn_state ?? item.btn_state
    item.members_count = data?.members_count ?? item.members_count
    item.meta_text = item.meta_text.replace(/\d+ anggota$/, `${item.members_count} anggota`)
  }

  loadClubs(true)
}

function onActivityJoined(data) {
  const id = data?.activity_id ?? sheetActivity.value?.id
  const item = activities.value.find((activity) => activity.id === id)

  if (item) {
    item.btn_label = data?.btn_label ?? item.btn_label
    item.btn_state = data?.btn_state ?? item.btn_state
    item.participants_count = data?.participants_count ?? item.participants_count
    item.participants_text = data?.participants_text ?? item.participants_text
    item.is_joined = Boolean(data?.is_joined)
  }

  loadActivities(true)
}

onMounted(() => {
  loadClubs()
  if (seg.value !== 'klub') loadActivities()
})
</script>

<template>
  <AppShell
    role="consumer"
    title="Komunitas"
    subtitle="Touring, klub, dan event komunitas"
    :show-back="false"
  >
    <template #headerTrailing>
      <button type="button" class="kom-header-btn" @click="goManageClub">Kelola klub saya</button>
    </template>

    <!-- Tombol `Kelola klub saya` membuka halaman Kelola (T7). -->
    <p v-if="error" class="alert">{{ error }}</p>

    <div class="theta-segmented" role="tablist" aria-label="Bagian komunitas">
      <button
        v-for="item in COMMUNITY_SEGMENTS"
        :key="item.id"
        type="button"
        :class="{ active: seg === item.id }"
        @click="changeSeg(item.id)"
      >
        {{ item.label }}
      </button>
    </div>

    <template v-if="seg === 'klub'">
      <button type="button" class="kom-add-club" @click="goCreateClub">
        + Daftarkan klub baru
      </button>

      <div v-if="loading" class="theta-loading">Memuat klub...</div>

      <div v-else-if="!clubs.length" class="theta-empty-card">
        <strong>Belum ada klub</strong>
        <span>Klub yang sudah diverifikasi Tjahaja Baru akan tampil di sini.</span>
      </div>

      <div v-else class="kom-list">
        <div v-for="club in clubs" :key="club.id" class="kom-card">
          <button type="button" class="kom-open" @click="openClub(club.id)">
            <span class="kom-avatar" :style="{ background: club.avatar_color }">
              {{ club.initials }}
            </span>

            <span class="kom-card-body">
              <span class="kom-name">{{ club.name }}</span>
              <span class="kom-badge" :class="badgeClass(club.badge_tone)">{{ club.badge_label }}</span>
              <span class="kom-meta">{{ club.meta_text }}</span>
              <span class="kom-rating">
                ★ {{ club.rating }} · {{ club.mode_text }}<template v-if="club.fee_monthly > 0">
                  · iuran {{ club.fee_text }}</template>
              </span>
            </span>
          </button>

          <button
            v-if="club.btn_state === 'member' || club.btn_state === 'pending'"
            type="button"
            class="kom-state"
            :class="stateClass(club.btn_state)"
            disabled
          >
            {{ club.btn_label }}
          </button>
          <button v-else type="button" class="kom-state" @click="openJoin(club)">
            {{ club.btn_label }}
          </button>
        </div>
      </div>

      <p class="kom-note">Klub dikelola pengurusnya sendiri dan diverifikasi Tjahaja Baru.</p>

      <p v-if="meta && meta.total > clubs.length" class="kom-note">
        Menampilkan {{ clubs.length }} dari {{ meta.total }} klub.
      </p>
    </template>

    <template v-else>
      <div v-if="createdBanner" class="kom-success">
        <strong>{{ createdBanner.title }}</strong>
        <p>{{ createdBanner.body }}</p>
      </div>

      <button v-if="canCreate" type="button" class="kom-add-club" @click="goCreateActivity">
        + Buat touring atau event
      </button>

      <p v-if="actError" class="alert">{{ actError }}</p>

      <div v-if="actLoading" class="theta-loading">Memuat acara...</div>

      <div v-else-if="!activities.length" class="theta-empty-card">
        <strong>{{ emptyTitle }}</strong>
        <span>Acara hanya bisa dibuat oleh admin klub yang sudah terverifikasi.</span>
        <button type="button" class="kom-link" @click="changeSeg('klub')">Lihat klub</button>
      </div>

      <div v-else class="kom-list">
        <template v-if="seg === 'touring'">
          <article v-for="activity in activities" :key="activity.id" class="kom-tour">
            <div class="kom-tour-head" :style="{ background: activity.bg }">
              <svg class="kom-tour-hills" viewBox="0 0 320 70" preserveAspectRatio="none" aria-hidden="true">
                <path d="M0 70 L60 34 L104 54 L168 18 L222 50 L272 28 L320 58 L320 70 Z" fill="rgba(255,255,255,0.16)" />
                <path d="M0 70 L48 48 L96 62 L150 38 L206 60 L262 42 L320 64 L320 70 Z" fill="rgba(255,255,255,0.14)" />
              </svg>
              <span class="kom-tour-date">{{ activity.date_label }}</span>
              <span class="kom-tour-fee">{{ activity.fee_text }}</span>
            </div>

            <div class="kom-tour-body">
              <div class="kom-tour-title">{{ activity.title }}</div>
              <div class="kom-tour-meta">{{ activity.meta_text }}</div>

              <div v-if="activity.stops.length" class="kom-stops">
                <span v-for="stop in activity.stops" :key="stop" class="kom-stop">{{ stop }}</span>
              </div>

              <div class="kom-tour-bottom">
                <span class="kom-tour-count">
                  {{ activity.participants_text }} · {{ activity.mode_text }}
                </span>

                <button
                  v-if="activity.btn_state === 'mine'"
                  type="button"
                  class="kom-state is-mine"
                  @click="openOwner(activity)"
                >
                  {{ activity.btn_label }}
                </button>
                <button
                  v-else-if="activity.btn_state === 'member' || activity.btn_state === 'pending'"
                  type="button"
                  class="kom-state"
                  :class="stateClass(activity.btn_state)"
                  disabled
                >
                  {{ activity.btn_label }}
                </button>
                <button
                  v-else
                  type="button"
                  class="kom-state is-primary"
                  @click="openJoinActivity(activity)"
                >
                  {{ activity.btn_label }}
                </button>
              </div>

              <div v-if="activity.is_joined" class="kom-prep">
                <span>Persiapan: cek motor H-3</span>
                <button type="button" @click="router.push('/consumer/booking-service')">
                  Booking servis
                </button>
              </div>
            </div>
          </article>
        </template>

        <template v-else>
          <article v-for="activity in activities" :key="activity.id" class="kom-event">
            <div class="kom-event-top">
              <span class="kom-event-day">
                <strong>{{ activity.day_label }}</strong>
                <span>{{ activity.month_label }}</span>
              </span>
              <span class="kom-event-body">
                <span class="kom-event-title">{{ activity.title }}</span>
                <span class="kom-event-date">{{ activity.date_label }}</span>
                <span class="kom-event-meta">{{ activity.meta_text }}</span>
              </span>
            </div>

            <p class="kom-event-line">{{ activity.fee_text }} · {{ activity.mode_text }}</p>

            <button
              v-if="activity.btn_state === 'mine'"
              type="button"
              class="kom-event-btn is-mine"
              @click="openOwner(activity)"
            >
              {{ activity.btn_label }}
            </button>
            <button
              v-else-if="activity.btn_state === 'member' || activity.btn_state === 'pending'"
              type="button"
              class="kom-event-btn"
              :class="stateClass(activity.btn_state)"
              disabled
            >
              {{ activity.btn_label }}
            </button>
            <button
              v-else
              type="button"
              class="kom-event-btn is-primary"
              @click="openJoinActivity(activity)"
            >
              {{ activity.btn_label }}
            </button>
          </article>
        </template>
      </div>

      <p v-if="actMeta && actMeta.total" class="kom-note" style="margin-top: 10px">
        {{ actMeta.total }} {{ seg === 'event' ? 'event' : 'touring' }} mendatang.
      </p>
      <p class="kom-note">{{ segNote }}</p>
    </template>

    <JoinClubSheet
      :club="sheetClub"
      :open="Boolean(sheetClub)"
      @close="closeSheet"
      @joined="onJoined"
    />

    <JoinActivitySheet
      :activity="sheetActivity"
      :open="Boolean(sheetActivity)"
      @close="closeActivitySheet"
      @joined="onActivityJoined"
    />

    <ActivityOwnerSheet
      :activity="ownerActivity"
      :open="Boolean(ownerActivity)"
      @close="closeOwner"
      @changed="onOwnerChanged"
    />
  </AppShell>
</template>

<style scoped>
/* Jarak antara kelompok tab dan isi di bawahnya (segmen bersama tidak
   membawa margin bawah). */
.theta-segmented {
  margin-bottom: 16px;
}
</style>
