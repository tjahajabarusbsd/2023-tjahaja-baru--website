<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { badgeClass, stateClass, stateLabel } from '../lib/community'

const route = useRoute()

const club = ref(null)
const loading = ref(true)
const error = ref('')

const clubId = computed(() => route.params.id)
const subtitle = computed(() => (club.value ? club.value.meta_text : ''))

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
</script>

<template>
  <AppShell role="consumer" title="Klub" :subtitle="subtitle" hide-nav>
    <div v-if="loading" class="theta-loading">Memuat klub...</div>

    <div v-else-if="error" class="theta-empty-card">
      <strong>Klub tidak dapat dibuka</strong>
      <span>{{ error }}</span>
    </div>

    <template v-else-if="club">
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
        <span v-if="stateLabel(club)" class="kom-state kom-state-line" :class="stateClass(club.btn_state)">
          {{ stateLabel(club) }}
        </span>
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

      <!-- CTA gabung klub menyusul di T5 (sheet + POST /community/clubs/{id}/join);
           tombol "Tulis ulasan" menyusul di T9. -->

      <p class="kom-note">Ulasan hanya dari anggota yang mengikuti acara klub.</p>
    </template>
  </AppShell>
</template>
