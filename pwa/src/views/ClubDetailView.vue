<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppShell from '../components/AppShell.vue'
import JoinClubSheet from '../components/JoinClubSheet.vue'
import { api } from '../lib/api'
import { session } from '../lib/session'
import { badgeClass, stateClass } from '../lib/community'

const route = useRoute()
const router = useRouter()

const club = ref(null)
const loading = ref(true)
const error = ref('')
const sheetOpen = ref(false)

const loggedIn = computed(() => Boolean(session.token))

const clubId = computed(() => route.params.id)
const subtitle = computed(() => (club.value ? club.value.meta_text : ''))

// Gate fokus motor: tampilkan alasan bila motor terverifikasi pengguna belum
// cocok — hanya saat tombol masih `Gabung` (anggota/pengunggu tidak terdampak).
const focusBlocked = computed(() => Boolean(
  club.value
  && club.value.focus_rule_text
  && club.value.my_focus_ok === false
  && club.value.btn_state === 'join',
))

async function load() {
  if (!clubId.value) return

  loading.value = true
  error.value = ''
  club.value = null

  try {
    const res = await api(`/community/clubs/${clubId.value}`)
    club.value = res.data
  } catch (err) {
    error.value = err?.message || 'Klub tidak ditemukan.'
  } finally {
    loading.value = false
  }
}

// Hash router memakai ulang komponen ini saat id berubah di tempat.
onMounted(load)
watch(clubId, (value) => {
  if (value) load()
})

function openJoin() {
  if (!club.value) return
  if (club.value.btn_state === 'member' || club.value.btn_state === 'pending') return

  if (!loggedIn.value) {
    router.push({ path: '/login', query: { redirect: route.fullPath } })
    return
  }

  sheetOpen.value = true
}

/** Status tombol langsung diperbarui dari respons gabung. */
function onJoined(data) {
  if (!club.value) return

  club.value.my_status = data?.status ?? club.value.my_status
  club.value.btn_label = data?.btn_label ?? club.value.btn_label
  club.value.btn_state = data?.btn_state ?? club.value.btn_state
  club.value.members_count = data?.members_count ?? club.value.members_count
  club.value.meta_text = String(club.value.meta_text || '').replace(
    /\d+ anggota$/,
    `${club.value.members_count} anggota`,
  )
}
</script>

<template>
  <AppShell role="consumer" title="Klub" :subtitle="subtitle" hide-nav>
    <div v-if="loading" class="theta-loading">Memuat klub...</div>

    <div v-else-if="error" class="theta-empty-card">
      <strong>Klub tidak dapat dibuka</strong>
      <span>{{ error }}</span>
    </div>

    <template v-else-if="club">
      <div v-if="route.query.baru || route.query.diubah" class="kom-success">
        <strong>{{ route.query.baru ? 'Pendaftaran terkirim' : 'Pengajuan diperbarui' }}</strong>
        <p v-if="club.status === 'pending'">
          {{ club.name }} menunggu verifikasi Tjahaja Baru. Pantau statusnya di Kelola klub →
          Pengajuan klub saya.
        </p>
        <p v-else>Data {{ club.name }} sudah diperbarui.</p>
        <p>
          <button type="button" class="kom-link" @click="router.push('/consumer/komunitas/kelola')">
            Lihat pengajuan saya
          </button>
        </p>
      </div>

      <div class="kom-block">
        <div class="kom-hero">
          <span class="kom-hero-avatar" :style="{ background: club.avatar_color }">
            {{ club.initials }}
          </span>
          <span class="kom-hero-body">
            <span class="kom-hero-name">{{ club.name }}</span>
            <span class="kom-badge" :class="badgeClass(club.badge_tone)">{{ club.badge_label }}</span>
          </span>
        </div>

        <p class="kom-hero-meta">{{ club.focus_label }} · {{ club.city }}</p>
        <p class="kom-hero-meta">
          Keanggotaan {{ club.mode_text }}<template v-if="club.fee_monthly > 0">
            · iuran {{ club.fee_text }}</template>
        </p>
      </div>

      <div class="kom-block">
        <div class="kom-block-head">
          <p class="kom-block-title">Ulasan anggota</p>
          <p class="kom-block-rating">
            ★ {{ club.rating }}
            <span>({{ club.reviews_count }} ulasan)</span>
          </p>
        </div>

        <div class="kom-aspects">
          <div v-for="aspect in club.aspects" :key="aspect.key" class="kom-aspect">
            <span class="kom-aspect-label">{{ aspect.label }}</span>
            <span class="kom-aspect-track">
              <span class="kom-aspect-fill" :style="{ width: `${aspect.width}%` }"></span>
            </span>
            <span class="kom-aspect-value">{{ aspect.value }}</span>
          </div>
        </div>
      </div>

      <div v-if="club.reviews_preview?.length" class="kom-reviews">
        <div v-for="review in club.reviews_preview" :key="review.id" class="kom-review">
          <div class="kom-review-head">
            <strong>{{ review.author }}</strong>
            <span class="kom-review-star">★ {{ review.rating }}</span>
          </div>
          <p v-if="review.context" class="kom-review-context">{{ review.context }}</p>
          <p v-if="review.body" class="kom-review-body">{{ review.body }}</p>
        </div>
      </div>

      <p v-else class="kom-empty-line">
        Belum ada ulasan. Ulasan muncul setelah anggota mengikuti acara klub.
      </p>

      <div class="kom-cta">
        <button
          v-if="club.status !== 'verified'"
          type="button"
          class="kom-btn-join is-pending"
          disabled
        >
          Menunggu verifikasi
        </button>
        <button
          v-else-if="club.btn_state === 'member' || club.btn_state === 'pending'"
          type="button"
          class="kom-btn-join"
          :class="stateClass(club.btn_state)"
          disabled
        >
          {{ club.btn_label }}
        </button>
        <button v-else type="button" class="kom-btn-join" @click="openJoin">
          {{ club.btn_label }}
        </button>
      </div>

      <p v-if="focusBlocked" class="kom-gate-note">{{ club.focus_gate_message }}</p>

      <!-- Tombol "Tulis ulasan" menyusul di T9. -->

      <p class="kom-note">Ulasan hanya dari anggota yang mengikuti acara klub.</p>

      <JoinClubSheet
        :club="club"
        :open="sheetOpen"
        @close="sheetOpen = false"
        @joined="onJoined"
      />
    </template>
  </AppShell>
</template>
