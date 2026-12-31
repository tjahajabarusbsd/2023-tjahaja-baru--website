<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { Check, Star, X } from 'lucide-vue-next'
import { api } from '../lib/api'

const props = defineProps({
  club: { type: Object, required: true },
  open: { type: Boolean, default: false },
  reviewId: { type: Number, default: null },
})

const emit = defineEmits(['close', 'submitted'])

const STAR_ROWS = [
  { key: 'overall', label: 'Penilaian keseluruhan', required: true },
  { key: 'org', label: 'Koordinasi penyelenggara' },
  { key: 'safety', label: 'Keselamatan rute' },
  { key: 'cost', label: 'Transparansi biaya' },
  { key: 'punctuality', label: 'Ketepatan waktu' },
]

const loading = ref(false)
const error = ref('')
const options = ref(null)
const selectedActivityId = ref(null)
const editingId = ref(null)
const body = ref('')
const submitting = ref(false)
const done = ref(false)
const successMessage = ref('')

const form = reactive({ overall: 0, org: 0, safety: 0, cost: 0, punctuality: 0 })

const isEditing = computed(() => Boolean(editingId.value))
const existingSelected = computed(() => {
  if (!editingId.value || !options.value?.existing) return null
  return options.value.existing.find((item) => Number(item.id) === Number(editingId.value)) || null
})
const canSubmit = computed(() => !submitting.value && !loading.value && form.overall > 0)

function resetForm() {
  Object.keys(form).forEach((key) => { form[key] = 0 })
  body.value = ''
  selectedActivityId.value = null
  editingId.value = null
  error.value = ''
  done.value = false
  successMessage.value = ''
}

function fillForm(review) {
  editingId.value = review.id
  form.overall = Number(review.rating_overall || review.ratings?.overall || 0)
  form.org = Number(review.rating_org || review.ratings?.org || 0)
  form.safety = Number(review.rating_safety || review.ratings?.safety || 0)
  form.cost = Number(review.rating_cost || review.ratings?.cost || 0)
  form.punctuality = Number(review.rating_punctuality || review.ratings?.punctuality || 0)
  body.value = review.body || ''
}

async function load() {
  resetForm()
  loading.value = true
  options.value = null

  try {
    const res = await api(`/community/clubs/${props.club.id}/review-options`, { cache: false })
    options.value = res.data || { activities: [], existing: [] }

    const existing = options.value.existing || []
    const activities = options.value.activities || []

    if (props.reviewId) {
      const match = existing.find((item) => Number(item.id) === Number(props.reviewId))
      if (match) {
        fillForm(match)
      } else if (activities.length) {
        selectedActivityId.value = activities[0].id
      }
    } else if (activities.length) {
      selectedActivityId.value = activities[0].id
    } else {
      const editable = existing.find((item) => item.editable)
      if (editable) fillForm(editable)
    }
  } catch (err) {
    error.value = err?.message || 'Opsi ulasan gagal dimuat.'
  } finally {
    loading.value = false
  }
}

watch(
  () => props.open,
  (value) => {
    if (value) load()
  },
)

function close() {
  if (submitting.value) return
  emit('close')
}

function setStar(key, value) {
  form[key] = form[key] === value && key !== 'overall' ? 0 : value
}

function startEdit(review) {
  fillForm(review)
}

async function submit() {
  if (!canSubmit.value) return
  error.value = ''

  if (!form.overall || form.overall < 1) {
    error.value = 'Pilih bintang penilaian keseluruhan dulu.'
    return
  }
  if (!isEditing.value && !selectedActivityId.value) {
    error.value = 'Pilih acara yang diulas.'
    return
  }

  const payload = {
    rating_overall: form.overall,
    rating_org: form.org || undefined,
    rating_safety: form.safety || undefined,
    rating_cost: form.cost || undefined,
    rating_punctuality: form.punctuality || undefined,
    body: body.value.trim() || undefined,
  }

  submitting.value = true
  try {
    let res
    if (isEditing.value) {
      res = await api(`/community/clubs/${props.club.id}/reviews/${editingId.value}`, {
        method: 'PUT',
        body: payload,
      })
    } else {
      res = await api(`/community/clubs/${props.club.id}/reviews`, {
        method: 'POST',
        body: { ...payload, club_activity_id: selectedActivityId.value },
      })
    }
    successMessage.value = res?.message || (isEditing.value ? 'Ulasan diperbarui.' : 'Ulasan terkirim.')
    done.value = true
    emit('submitted', res?.data || {})
  } catch (err) {
    error.value = err?.message || 'Ulasan gagal dikirim.'
  } finally {
    submitting.value = false
  }
}

function editableExisting() {
  return (options.value?.existing || []).filter((item) => item.editable)
}
</script>

<template>
  <div v-if="open" class="kom-sheet-backdrop" @click.self="close">
    <div class="kom-sheet kom-review-sheet" role="dialog" aria-modal="true" aria-label="Tulis ulasan klub">
      <div class="kom-sheet-head">
        <div>
          <p class="kom-eyebrow">ULASAN ANGGOTA</p>
          <h2>{{ isEditing ? 'Ubah ulasan klub' : 'Tulis ulasan klub' }}</h2>
        </div>
        <button type="button" aria-label="Tutup" :disabled="submitting" @click="close">
          <X :size="18" />
        </button>
      </div>

      <div v-if="loading" class="theta-loading">Memuat opsi ulasan...</div>
      <p v-else-if="error && !options" class="alert">{{ error }}</p>

      <div v-else-if="done" class="kom-sheet-done">
        <span class="kom-done-icon"><Check :size="26" /></span>
        <strong>{{ successMessage }}</strong>
        <p>Ulasan tampil dengan nama depanmu. Terima kasih sudah berbagi pengalaman.</p>
        <button type="button" class="kom-submit" @click="close">Selesai</button>
      </div>

      <template v-else-if="options">
        <p v-if="error" class="alert">{{ error }}</p>

        <div v-if="!isEditing && options.activities?.length" class="kom-review-activity">
          <span class="kom-section-label">PILIH ACARA YANG DIULAS</span>
          <div class="kom-chips">
            <button
              v-for="activity in options.activities"
              :key="activity.id"
              type="button"
              class="kom-chip"
              :class="{ 'is-active': Number(selectedActivityId) === Number(activity.id) }"
              @click="selectedActivityId = activity.id"
            >
              {{ activity.title }} · {{ activity.label }}
            </button>
          </div>
        </div>

        <div v-else-if="isEditing && existingSelected" class="kom-review-activity">
          <span class="kom-section-label">ACARA</span>
          <p class="kom-hero-meta">{{ existingSelected.context || 'Acara klub' }}</p>
        </div>

        <div v-else-if="!isEditing && editableExisting().length && !options.activities?.length" class="kom-review-activity">
          <span class="kom-section-label">ULASAN KAMU</span>
          <div class="kom-chips">
            <button
              v-for="review in editableExisting()"
              :key="review.id"
              type="button"
              class="kom-chip"
              :class="{ 'is-active': Number(editingId) === Number(review.id) }"
              @click="startEdit(review)"
            >
              Ubah · {{ review.context || 'Acara klub' }}
            </button>
          </div>
        </div>

        <div class="kom-star-rows">
          <div v-for="row in STAR_ROWS" :key="row.key" class="kom-star-row">
            <span class="kom-star-label">
              {{ row.label }}
              <small v-if="row.required">wajib</small>
            </span>
            <div class="kom-stars" role="group" :aria-label="row.label">
              <button
                v-for="n in 5"
                :key="n"
                type="button"
                class="kom-star-btn"
                :class="{ 'is-active': form[row.key] >= n }"
                :aria-label="`${row.label} ${n} bintang`"
                @click="setStar(row.key, n)"
              >
                <Star :size="22" :fill="form[row.key] >= n ? 'currentColor' : 'none'" />
              </button>
            </div>
          </div>
        </div>

        <label class="kom-review-field">
          <span>Ceritakan pengalamanmu</span>
          <textarea
            v-model="body"
            rows="4"
            maxlength="1000"
            placeholder="Ceritakan pengalamanmu: koordinasi, keselamatan, transparansi biaya…"
          ></textarea>
          <small>{{ body.length }}/1000</small>
        </label>

        <p class="kom-note">Ulasan tampil dengan nama depanmu.</p>

        <button type="button" class="kom-submit" :disabled="!canSubmit" @click="submit">
          {{ submitting ? 'Mengirim...' : (isEditing ? 'Simpan ulasan' : 'Kirim ulasan') }}
        </button>
        <button v-if="isEditing" type="button" class="kom-submit kom-submit-outline" :disabled="submitting" @click="close">
          Batal
        </button>
      </template>
    </div>
  </div>
</template>
