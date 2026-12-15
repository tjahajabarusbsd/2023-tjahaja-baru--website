<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { Check, Upload, X } from 'lucide-vue-next'
import { api } from '../lib/api'
import { ACTIVITY_JOIN_TERMS } from '../lib/community'

const props = defineProps({
  activity: { type: Object, default: null },
  open: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'joined'])

const agreeTerms = ref(false)
const agreeReady = ref(false)
const proof = ref(null)
const proofName = ref('')
const submitting = ref(false)
const error = ref('')
const done = ref(null)
const fileInput = ref(null)

const needsApproval = computed(() => Boolean(
  props.activity && (props.activity.mode_text === 'perlu persetujuan admin' || props.activity.fee_paid),
))

watch(
  () => props.open,
  (value) => {
    if (!value) return
    agreeTerms.value = false
    agreeReady.value = false
    proof.value = null
    proofName.value = ''
    submitting.value = false
    error.value = ''
    done.value = null
  },
)

const ready = computed(() => agreeTerms.value && agreeReady.value)

const submitLabel = computed(() => {
  if (!ready.value) return 'Centang persetujuan dulu'
  if (props.activity?.fee_paid && !proof.value) return 'Unggah bukti transfer dulu'
  return needsApproval.value ? 'Kirim permintaan bergabung' : 'Daftar sekarang'
})

function pickProof(event) {
  const file = event.target.files?.[0] || null
  proof.value = file
  proofName.value = file ? file.name : ''
}

function close() {
  if (submitting.value) return
  emit('close')
}

async function submit() {
  if (!props.activity || !ready.value || submitting.value) return
  if (props.activity.fee_paid && !proof.value) return

  submitting.value = true
  error.value = ''

  try {
    const form = new FormData()
    form.append('agree_1', '1')
    form.append('agree_2', '1')
    if (proof.value) form.append('proof', proof.value)

    const res = await api(`/community/activities/${props.activity.id}/join`, {
      method: 'POST',
      body: form,
    })

    const data = res.data || {}

    done.value = data.status === 'active'
      ? { title: 'Kamu sudah terdaftar', body: 'Sampai jumpa di titik kumpul.' }
      : {
          title: 'Permintaan terkirim',
          body: `Admin ${props.activity.club_name || 'klub'} akan meninjau permintaan dan bukti transfermu. Kamu mendapat notifikasi saat disetujui.`,
        }

    emit('joined', data)
  } catch (err) {
    error.value = err?.message || 'Gagal mengirim pendaftaran.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div v-if="open && activity" class="kom-sheet-backdrop" @click.self="close">
    <div class="kom-sheet" role="dialog" aria-modal="true" aria-label="Pendaftaran acara">
      <div class="kom-sheet-head">
        <div>
          <p class="kom-eyebrow">{{ activity.kind === 'tour' ? 'GABUNG TOURING' : 'DAFTAR EVENT' }}</p>
          <h2>{{ activity.title }}</h2>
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
            <b>{{ activity.club_name }}</b>
          </div>
          <div class="kom-summary-row">
            <span>Biaya</span>
            <b>{{ activity.fee_text }}</b>
          </div>
          <div class="kom-summary-row">
            <span>Pendaftaran</span>
            <b>{{ activity.mode_text }}</b>
          </div>
          <div class="kom-summary-row">
            <span>Dari</span>
            <b>{{ activity.start_label }} · {{ activity.meet_time }}</b>
          </div>
          <div class="kom-summary-row">
            <span>Sampai</span>
            <b>{{ activity.end_label }}</b>
          </div>
        </div>

        <div v-if="activity.fee_paid" class="kom-pay">
          <strong>Pembayaran langsung ke penyelenggara</strong>
          <p>{{ activity.bank_account }}</p>
          <p v-if="activity.bank_holder">a.n. {{ activity.bank_holder }}</p>
          <p v-if="activity.fee_usage">Rincian: {{ activity.fee_usage }}</p>
          <p v-if="activity.refund_policy_label">{{ activity.refund_policy_label }}</p>

          <label class="kom-proof" :class="{ 'is-uploaded': Boolean(proof) }">
            <input ref="fileInput" type="file" accept="image/*,application/pdf" @change="pickProof" />
            <Upload :size="15" />
            <span>{{ proof ? `Bukti transfer terunggah ✓ (${proofName})` : '+ Unggah bukti transfer' }}</span>
          </label>
          <p class="kom-note" style="margin: 6px 0 0">
            Theta tidak menerima, menyimpan atau menjamin dana pendaftaran.
          </p>
        </div>

        <div>
          <span class="kom-section-label">SYARAT DAN KETENTUAN</span>
          <div class="kom-terms">
            <p v-for="(term, index) in ACTIVITY_JOIN_TERMS" :key="index">• {{ term }}</p>
          </div>
        </div>

        <button
          type="button"
          class="kom-check"
          :class="{ 'is-checked': agreeTerms }"
          :aria-pressed="agreeTerms"
          @click="agreeTerms = !agreeTerms"
        >
          <span class="kom-box">{{ agreeTerms ? '✓' : '' }}</span>
          <span>Saya sudah membaca dan menyetujui syarat dan ketentuan.</span>
        </button>

        <button
          type="button"
          class="kom-check"
          :class="{ 'is-checked': agreeReady }"
          :aria-pressed="agreeReady"
          @click="agreeReady = !agreeReady"
        >
          <span class="kom-box">{{ agreeReady ? '✓' : '' }}</span>
          <span>Saya memiliki SIM, STNK aktif dan kontak darurat yang bisa dihubungi.</span>
        </button>

        <p v-if="error" class="alert">{{ error }}</p>

        <button
          type="button"
          class="kom-submit"
          :disabled="!ready || submitting || (activity.fee_paid && !proof)"
          @click="submit"
        >
          {{ submitting ? 'Mengirim...' : submitLabel }}
        </button>
      </template>
    </div>
  </div>
</template>
