<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppShell from '../components/AppShell.vue'
import JoinClubSheet from '../components/JoinClubSheet.vue'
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

const loggedIn = computed(() => Boolean(session.token))

const segNote = computed(() => (seg.value === 'event' ? eventNote() : touringNote()))

const emptyTitle = computed(() => (seg.value === 'event' ? 'Belum ada event klub' : 'Belum ada touring'))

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

function changeSeg(next) {
  if (seg.value === next) return
  seg.value = next
  router.replace({ query: { ...route.query, seg: next } })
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

onMounted(loadClubs)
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
      <div class="theta-empty-card">
        <strong>{{ emptyTitle }}</strong>
        <span>Acara hanya bisa dibuat oleh admin klub yang sudah terverifikasi.</span>
        <button type="button" class="kom-link" @click="changeSeg('klub')">Lihat klub</button>
      </div>
      <p class="kom-note">{{ segNote }}</p>
    </template>

    <JoinClubSheet
      :club="sheetClub"
      :open="Boolean(sheetClub)"
      @close="closeSheet"
      @joined="onJoined"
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
