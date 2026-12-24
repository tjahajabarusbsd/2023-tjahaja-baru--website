<script setup>
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { Check, X } from 'lucide-vue-next'
import { api } from '../lib/api'
import { CLUB_JOIN_TERMS } from '../lib/community'

const props = defineProps({
  club: { type: Object, default: null },
  open: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'joined'])

const router = useRouter()

const agree = ref(false)
const submitting = ref(false)
const error = ref('')
const done = ref(null)

// Gate fokus motor: `my_focus_ok === false` artinya motor terverifikasi milik
// pengguna belum ada / kategorinya tidak cocok. Server tetap menolak dengan
// pesan yang sama bila request tetap dikirim (mis. data basi).
const focusBlocked = computed(() => Boolean(
  props.club && props.club.focus_rule_text && props.club.my_focus_ok === false,
))
const focusMessage = computed(() => props.club?.focus_gate_message || '')
const focusMotors = computed(() => (
  Array.isArray(props.club?.my_motors) ? props.club.my_motors : []
))

function goAddMotor() {
  emit('close')
  router.push('/consumer/motor-saya/tambah')
}

const needsApproval = computed(() => Boolean(
  props.club && (props.club.membership_mode === 'approval' || props.club.fee_monthly > 0),
))

const submitLabel = computed(() => {
  if (!agree.value) return 'Centang persetujuan dulu'
  return needsApproval.value ? 'Kirim permintaan bergabung' : 'Gabung sekarang'
})

watch(
  () => props.open,
  (value) => {
    if (!value) return
    agree.value = false
    submitting.value = false
    error.value = ''
    done.value = null
  },
)

function close() {
  if (submitting.value) return
  emit('close')
}

async function submit() {
  if (!props.club || !agree.value || submitting.value) return

  submitting.value = true
  error.value = ''

  try {
    const res = await api(`/community/clubs/${props.club.id}/join`, {
      method: 'POST',
      body: { agree_terms: 1 },
    })

    const data = res.data || {}

    done.value = data.status === 'active'
      ? { title: 'Kamu sudah bergabung', body: `Selamat datang di ${props.club.name}.` }
      : {
          title: 'Permintaan terkirim',
          body: `Admin ${props.club.name} akan meninjau permintaanmu. Kamu mendapat notifikasi saat disetujui.`,
        }

    emit('joined', data)
  } catch (err) {
    // 409/403 adalah jawaban server yang harus ditampilkan apa adanya.
    error.value = err?.message || 'Gagal mengirim permintaan.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div v-if="open && club" class="kom-sheet-backdrop" @click.self="close">
    <div class="kom-sheet" role="dialog" aria-modal="true" aria-label="Gabung klub">
      <div class="kom-sheet-head">
        <div>
          <p class="kom-eyebrow">GABUNG KLUB</p>
          <h2>{{ club.name }}</h2>
        </div>
        <button type="button" aria-label="Tutup" @click="close">
          <X :size="18" />
        </button>
      </div>

      <template v-if="done">
        <span class="kom-success-icon"><Check :size="30" :stroke-width="2.6" /></span>
        <div class="kom-sheet-done">
          <strong>{{ done.title }}</strong>
          <p>{{ done.body }}</p>
        </div>
        <button type="button" class="kom-submit" @click="close">Selesai</button>
      </template>

      <template v-else>
        <div class="kom-summary">
          <div class="kom-summary-row">
            <span>Penyelenggara</span>
            <b>{{ club.name }}</b>
          </div>
          <div class="kom-summary-row">
            <span>Biaya</span>
            <b>{{ club.fee_text }}</b>
          </div>
          <div class="kom-summary-row">
            <span>Pendaftaran</span>
            <b>{{ club.mode_text }}</b>
          </div>
        </div>

        <template v-if="focusBlocked">
          <div class="kom-gate">
            <p class="kom-gate-rule">{{ club.focus_rule_text }}</p>
            <p class="kom-gate-text">
              {{ focusMotors.length ? 'Motor terdaftarmu belum cocok dengan fokus klub ini:' : focusMessage }}
            </p>
            <ul v-if="focusMotors.length" class="kom-gate-motors">
              <li v-for="(motor, index) in focusMotors" :key="index">
                <span>{{ motor.nama_model }}</span>
                <span class="kom-gate-cat" :class="{ 'is-ok': motor.cocok }">
                  {{ motor.focus_label || motor.category_label || 'Kategori belum dikenali' }}
                </span>
              </li>
            </ul>
            <p v-if="club.focus_gate_hint" class="kom-gate-hint">{{ club.focus_gate_hint }}</p>
            <button type="button" class="kom-submit kom-gate-btn" @click="goAddMotor">
              Tambah motor
            </button>
          </div>
        </template>

        <template v-else>
        <div>
          <span class="kom-section-label">SYARAT DAN KETENTUAN</span>
          <div class="kom-terms">
            <p v-for="(term, index) in CLUB_JOIN_TERMS" :key="index">• {{ term }}</p>
          </div>
        </div>

        <button
          type="button"
          class="kom-check"
          :class="{ 'is-checked': agree }"
          :aria-pressed="agree"
          @click="agree = !agree"
        >
          <span class="kom-box">{{ agree ? '✓' : '' }}</span>
          <span>Saya sudah membaca dan menyetujui syarat dan ketentuan.</span>
        </button>

        <p v-if="error" class="alert">{{ error }}</p>

        <button
          type="button"
          class="kom-submit"
          :disabled="!agree || submitting"
          @click="submit"
        >
          {{ submitting ? 'Mengirim...' : submitLabel }}
        </button>
        </template>
      </template>
    </div>
  </div>
</template>
