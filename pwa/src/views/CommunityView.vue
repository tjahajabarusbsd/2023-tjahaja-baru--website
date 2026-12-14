<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import {
  COMMUNITY_SEGMENTS,
  badgeClass,
  eventNote,
  readSegment,
  stateClass,
  stateLabel,
  touringNote,
} from '../lib/community'

const route = useRoute()
const router = useRouter()

const seg = ref(readSegment(route.query.seg))
const clubs = ref([])
const meta = ref(null)
const loading = ref(true)
const error = ref('')

const segNote = computed(() => (seg.value === 'event' ? eventNote() : touringNote()))

const emptyTitle = computed(() => (seg.value === 'event' ? 'Belum ada event klub' : 'Belum ada touring'))

async function loadClubs() {
  loading.value = true
  error.value = ''

  try {
    const res = await api('/community/clubs', { query: { sort: 'rating' } })
    clubs.value = res.data?.items || []
    meta.value = res.data?.meta || null
  } catch (err) {
    error.value = err?.message || 'Gagal memuat daftar klub.'
    clubs.value = []
    meta.value = null
  } finally {
    loading.value = false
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

onMounted(loadClubs)
</script>

<template>
  <AppShell
    role="consumer"
    title="Komunitas"
    subtitle="Touring, klub, dan event komunitas"
    :show-back="false"
  >
    <!-- Tombol `Kelola klub saya` (Draft) menyusul bersama halaman Kelola di T7,
         dan `+ Daftarkan klub baru` bersama form di T5. -->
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
      <div v-if="loading" class="theta-loading">Memuat klub...</div>

      <div v-else-if="!clubs.length" class="theta-empty-card">
        <strong>Belum ada klub</strong>
        <span>Klub yang sudah diverifikasi Tjahaja Baru akan tampil di sini.</span>
      </div>

      <div v-else class="kom-list">
        <button
          v-for="club in clubs"
          :key="club.id"
          type="button"
          class="kom-card"
          @click="openClub(club.id)"
        >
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

          <span v-if="stateLabel(club)" class="kom-state" :class="stateClass(club.btn_state)">
            {{ stateLabel(club) }}
          </span>
        </button>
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
  </AppShell>
</template>
