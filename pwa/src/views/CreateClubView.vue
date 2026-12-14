<script setup>
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { CLUB_FOCUS, CLUB_STATEMENTS, rupiah } from '../lib/community'
import { session } from '../lib/session'

const router = useRouter()

const form = reactive({
  name: '',
  city: '',
  focus: 'semua',
  membershipMode: 'open',
  paid: false,
  fee: '',
  bank: '',
  secretaryName: '',
  secretaryPhone: '',
  treasurerName: '',
  treasurerPhone: '',
})

const checks = ref(CLUB_STATEMENTS.map(() => false))
const submitting = ref(false)
const error = ref('')
const created = ref(null)

const memberName = computed(() => session.user?.name || 'Kamu')

const officerPairsOk = computed(() => {
  const filled = (name, phone) => name.trim() !== '' && phone.trim() !== ''
  const empty = (name, phone) => name.trim() === '' && phone.trim() === ''
  return [['secretaryName', 'secretaryPhone'], ['treasurerName', 'treasurerPhone']]
    .every(([n, p]) => filled(form[n], form[p]) || empty(form[n], form[p]))
})

const canSubmit = computed(() => (
  form.name.trim() !== ''
  && form.city.trim() !== ''
  && checks.value.every(Boolean)
  && officerPairsOk.value
  && (!form.paid || (Number(form.fee) > 0 && form.bank.trim() !== ''))
))

const submitLabel = computed(() => (
  canSubmit.value ? 'Ajukan pendaftaran klub' : 'Lengkapi data klub, pengurus dan pernyataan'
))

function toggleCheck(index) {
  checks.value[index] = !checks.value[index]
}

function setMode(mode) {
  form.membershipMode = mode
}

function setPaid(value) {
  form.paid = value
  if (value) form.membershipMode = 'approval'
}

async function submit() {
  if (!canSubmit.value || submitting.value) return

  submitting.value = true
  error.value = ''

  const payload = {
    name: form.name.trim(),
    city: form.city.trim(),
    focus: form.focus,
    membership_mode: form.membershipMode,
    fee_monthly: form.paid ? Number(form.fee) : 0,
    bank_account: form.paid ? form.bank.trim() : '',
    secretary_name: form.secretaryName.trim(),
    secretary_phone: form.secretaryPhone.trim(),
    treasurer_name: form.treasurerName.trim(),
    treasurer_phone: form.treasurerPhone.trim(),
  }

  checks.value.forEach((value, index) => {
    payload[`agree_${index + 1}`] = value ? 1 : 0
  })

  try {
    const res = await api('/community/clubs', { method: 'POST', body: payload })
    created.value = res.data || { name: payload.name }
  } catch (err) {
    error.value = err?.message || 'Gagal mengirim pendaftaran klub.'
  } finally {
    submitting.value = false
  }
}

function openClub() {
  if (created.value?.id) router.push(`/consumer/komunitas/klub/${created.value.id}`)
  else router.push('/consumer/komunitas')
}
</script>

<template>
  <AppShell
    role="consumer"
    title="Daftarkan klub"
    subtitle="Klub baru diverifikasi Tjahaja Baru"
    hide-nav
  >
    <div v-if="created" class="kom-success">
      <strong>Pendaftaran terkirim</strong>
      <p>
        {{ created.name }} menunggu verifikasi Tjahaja Baru. Klub tampil dengan label
        MENUNGGU VERIFIKASI TJAHAJA BARU dan belum bisa membuat acara sampai disetujui.
      </p>
    </div>

    <p v-if="error" class="alert">{{ error }}</p>

    <template v-if="!created">
      <div class="kom-block">
        <span class="kom-section-label">NAMA DAN KOTA</span>

        <label class="theta-field">
          <span>Nama klub</span>
          <div class="theta-field-row">
            <input v-model="form.name" type="text" maxlength="120" placeholder="Nama klub" />
          </div>
        </label>

        <label class="theta-field">
          <span>Kota basis, misal Padang</span>
          <div class="theta-field-row">
            <input v-model="form.city" type="text" maxlength="80" placeholder="Kota basis" />
          </div>
        </label>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">FOKUS MOTOR</span>
        <div class="kom-chips">
          <button
            v-for="item in CLUB_FOCUS"
            :key="item.value"
            type="button"
            class="kom-chip"
            :class="{ 'is-active': form.focus === item.value }"
            @click="form.focus = item.value"
          >
            {{ item.label }}
          </button>
        </div>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">KEANGGOTAAN</span>
        <div class="kom-chips">
          <button
            type="button"
            class="kom-chip is-wide"
            :class="{ 'is-active': form.membershipMode === 'open' }"
            :disabled="form.paid"
            @click="setMode('open')"
          >
            Terbuka
          </button>
          <button
            type="button"
            class="kom-chip is-wide"
            :class="{ 'is-active': form.membershipMode === 'approval' }"
            @click="setMode('approval')"
          >
            Persetujuan admin
          </button>
        </div>

        <span class="kom-section-label" style="margin-top: 14px">IURAN ANGGOTA</span>
        <div class="kom-chips">
          <button
            type="button"
            class="kom-chip is-wide"
            :class="{ 'is-active': !form.paid }"
            @click="setPaid(false)"
          >
            Gratis
          </button>
          <button
            type="button"
            class="kom-chip is-wide"
            :class="{ 'is-active': form.paid }"
            @click="setPaid(true)"
          >
            Ada iuran
          </button>
        </div>

        <template v-if="form.paid">
          <label class="theta-field">
            <span>Iuran per bulan</span>
            <div class="theta-field-row">
              <input v-model="form.fee" type="text" inputmode="numeric" placeholder="misal 20000" />
            </div>
          </label>

          <label class="theta-field">
            <span>Rekening klub atau bendahara</span>
            <div class="theta-field-row">
              <input v-model="form.bank" type="text" maxlength="120" placeholder="Bank dan nomor rekening" />
            </div>
          </label>

          <p class="kom-note" style="margin: 8px 0 0">
            Iuran dibayar langsung ke rekening klub. Klub berbayar otomatis memakai persetujuan admin.
            {{ form.fee ? rupiah(form.fee) + ' / bulan' : '' }}
          </p>
        </template>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">CALON ADMIN KLUB (MAKS. 3)</span>

        <p class="kom-note" style="margin: 0 0 8px">
          <b>Ketua:</b> {{ memberName }} (kamu)
        </p>

        <label class="theta-field">
          <span>Nama sekretaris</span>
          <div class="theta-field-row">
            <input v-model="form.secretaryName" type="text" maxlength="120" placeholder="Nama sekretaris" />
          </div>
        </label>

        <label class="theta-field">
          <span>No. HP sekretaris (akun Theta)</span>
          <div class="theta-field-row">
            <input v-model="form.secretaryPhone" type="tel" maxlength="20" placeholder="08xxxxxxxxxx" />
          </div>
        </label>

        <label class="theta-field">
          <span>Nama bendahara</span>
          <div class="theta-field-row">
            <input v-model="form.treasurerName" type="text" maxlength="120" placeholder="Nama bendahara" />
          </div>
        </label>

        <label class="theta-field">
          <span>No. HP bendahara (akun Theta)</span>
          <div class="theta-field-row">
            <input v-model="form.treasurerPhone" type="tel" maxlength="20" placeholder="08xxxxxxxxxx" />
          </div>
        </label>

        <p v-if="!officerPairsOk" class="kom-note" style="margin: 8px 0 0; color: var(--danger)">
          Lengkapi nama dan nomor HP untuk setiap pengurus, atau kosongkan keduanya.
        </p>

        <p class="kom-note" style="margin: 8px 0 0">
          Tjahaja Baru memverifikasi klub dan menunjuk ketiga admin ini. Sebelum terverifikasi, klub
          tampil dengan label menunggu dan belum bisa membuat acara.
        </p>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">PERNYATAAN PENGURUS</span>
        <button
          v-for="(statement, index) in CLUB_STATEMENTS"
          :key="index"
          type="button"
          class="kom-check"
          :class="{ 'is-checked': checks[index] }"
          :aria-pressed="checks[index]"
          @click="toggleCheck(index)"
        >
          <span class="kom-box">{{ checks[index] ? '✓' : '' }}</span>
          <span>{{ statement }}</span>
        </button>
      </div>

      <button
        type="button"
        class="kom-submit"
        :disabled="!canSubmit || submitting"
        @click="submit"
      >
        {{ submitting ? 'Mengirim...' : submitLabel }}
      </button>
    </template>

    <template v-else>
      <button type="button" class="kom-submit" @click="openClub">Lihat klub</button>
      <p class="kom-note" style="text-align: center">
        <button type="button" class="kom-link" @click="router.push('/consumer/komunitas')">
          Kembali ke Komunitas
        </button>
      </p>
    </template>
  </AppShell>
</template>
