<script setup>
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { CheckCircle2, QrCode, X } from 'lucide-vue-next'
import QrcodeVue from 'qrcode.vue'
import { api } from '../lib/api'
import { stateClass } from '../lib/community'

const props = defineProps({
  activity: { type: Object, default: null },
  open: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'changed'])

const router = useRouter()

const loading = ref(false)
const error = ref('')
const data = ref(null)
const confirmCancel = ref(false)
const cancelling = ref(false)
const notice = ref('')

async function load() {
  if (!props.activity?.id) return

  loading.value = true
  error.value = ''
  data.value = null
  confirmCancel.value = false
  notice.value = ''

  try {
    const res = await api(`/community/activities/${props.activity.id}/manage`, { cache: false })
    data.value = res.data || null
  } catch (err) {
    error.value = err?.message || 'Gagal memuat acara.'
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
  if (cancelling.value) return
  emit('close')
}

function edit() {
  const id = props.activity?.id
  if (!id) return
  emit('close')
  router.push({ path: '/consumer/komunitas/acara-baru', query: { id } })
}

async function cancelActivity() {
  if (!props.activity?.id || cancelling.value) return

  cancelling.value = true
  error.value = ''

  try {
    await api(`/community/activities/${props.activity.id}/cancel`, { method: 'POST', body: {} })

    if (data.value) {
      data.value.status = 'cancelled'
      data.value.can_edit = false
      data.value.can_cancel = false
    }

    confirmCancel.value = false
    notice.value = 'Acara dibatalkan. Peserta terdaftar sudah diberi tahu.'
    emit('changed')
  } catch (err) {
    error.value = err?.message || 'Gagal membatalkan acara.'
  } finally {
    cancelling.value = false
  }
}

function participantClass(status) {
  if (status === 'active') return stateClass('member')
  if (status === 'pending') return stateClass('pending')
  return ''
}
</script>

<template>
  <div v-if="open && activity" class="kom-sheet-backdrop" @click.self="close">
    <div class="kom-sheet" role="dialog" aria-modal="true" aria-label="Acara saya">
      <div class="kom-sheet-head">
        <div>
          <p class="kom-eyebrow">ACARA KAMU</p>
          <h2>{{ data?.card?.title || activity.title }}</h2>
        </div>
        <button type="button" aria-label="Tutup" @click="close">
          <X :size="18" />
        </button>
      </div>

      <div v-if="loading" class="theta-loading">Memuat acara...</div>
      <p v-else-if="error && !data" class="alert">{{ error }}</p>

      <template v-else-if="data">
        <div class="kom-summary">
          <div class="kom-summary-row">
            <span>Dari</span>
            <b>{{ data.card.start_label }} · {{ data.card.meet_time }}</b>
          </div>
          <div class="kom-summary-row">
            <span>Sampai</span>
            <b>{{ data.card.end_label }}</b>
          </div>
          <div class="kom-summary-row">
            <span>Penyelenggara</span>
            <b>{{ data.card.club_name }}</b>
          </div>
          <div class="kom-summary-row">
            <span>Biaya</span>
            <b>{{ data.card.fee_text }}</b>
          </div>
          <div class="kom-summary-row">
            <span>Peserta</span>
            <b>{{ data.participants_text }}</b>
          </div>
        </div>

        <div v-if="data.checkin && data.status === 'published'" class="kom-checkin-box">
          <div class="kom-checkin-head">
            <QrCode :size="18" />
            <div>
              <strong>QR Check-in Peserta</strong>
              <span v-if="data.checkin.is_open">Check-in sedang dibuka — tunjukkan QR ini ke peserta.</span>
              <span v-else>QR bisa ditunjukkan pada tanggal acara ({{ data.card.start_label }} s.d. {{ data.card.end_label }}).</span>
            </div>
          </div>
          <div v-if="data.checkin.enabled && data.checkin.token" class="kom-qr">
            <QrcodeVue :value="data.checkin.token" :size="190" level="M" render-as="svg" />
          </div>
          <p class="kom-checkin-meta">{{ data.checkin.checked_in_count }} / {{ data.checkin.active_count }} peserta sudah check-in.</p>
          <p class="kom-note" style="margin: 0">{{ data.checkin.window_text }} Peserta scan lewat menu Scan di aplikasi THETA.</p>
        </div>

        <p v-if="notice" class="kom-note" style="color: var(--success); margin: 0">{{ notice }}</p>
        <p v-if="data.status === 'cancelled'" class="kom-note" style="color: var(--danger); margin: 0">
          Acara ini sudah dibatalkan.
        </p>

        <div>
          <span class="kom-section-label">PESERTA ({{ data.participants.length }})</span>

          <div v-if="data.participants.length" class="kom-rows">
            <div v-for="person in data.participants" :key="person.id" class="kom-row">
              <span class="kom-row-main">
                <span class="kom-row-name">{{ person.name }}</span>
                <span class="kom-row-meta">
                  {{ person.created_label }}
                  <template v-if="person.checked_in"> · check-in {{ person.checked_in_label }}</template>
                </span>
              </span>
              <span class="kom-badge kom-status-badge" :class="person.checked_in ? 'is-member' : participantClass(person.status)">
                <template v-if="person.checked_in">Hadir ✓</template>
                <template v-else>{{ person.status_label }}</template>
              </span>
            </div>
          </div>

          <p v-else class="kom-empty-line">Belum ada yang mendaftar.</p>
        </div>

        <p v-if="error" class="alert">{{ error }}</p>

        <div v-if="confirmCancel" class="kom-confirm">
          <p>Batalkan acara ini? Peserta terdaftar akan diberi tahu.</p>
          <div class="kom-actions">
            <button type="button" class="kom-btn-reject" @click="confirmCancel = false">Tidak</button>
            <button type="button" class="kom-btn-approve" :disabled="cancelling" @click="cancelActivity">
              {{ cancelling ? 'Membatalkan...' : 'Ya, batalkan' }}
            </button>
          </div>
        </div>

        <template v-if="data.can_edit || data.can_cancel">
          <button v-if="data.can_edit" type="button" class="kom-submit" @click="edit">
            Ubah acara
          </button>
          <button
            v-if="data.can_cancel"
            type="button"
            class="kom-submit kom-submit-outline"
            :disabled="cancelling"
            @click="confirmCancel = true"
          >
            Batalkan acara
          </button>
        </template>

        <p v-else-if="data.status !== 'cancelled'" class="kom-note" style="margin: 0">
          Acara sudah berlangsung, tidak bisa diubah atau dibatalkan.
        </p>
      </template>
    </div>
  </div>
</template>
