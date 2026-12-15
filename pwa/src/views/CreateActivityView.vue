<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Minus, Plus } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import MonthCalendar from '../components/MonthCalendar.vue'
import { api } from '../lib/api'
import { activityStatements, daysBetween, isoDate } from '../lib/community'

const route = useRoute()
const router = useRouter()

const editId = ref(route.query.id ? Number(route.query.id) : null)
const isEdit = computed(() => Boolean(editId.value))

const loading = ref(true)
const error = ref('')
const submitting = ref(false)
const prefilling = ref(false)

const options = ref(null)
const routes = ref([])
const organizerClubs = ref([])
const meetTimes = ref([])
const refundPolicies = ref([])

const kind = ref(route.query.kind === 'event' ? 'event' : 'tour')
const clubId = ref(null)
const routeIndex = ref(null)
const customRoute = ref('')
const distanceKm = ref('')
const title = ref('')
const location = ref('')
const start = ref('')
const end = ref('')
const meetTime = ref('07.00')
const quota = ref(20)
const mode = ref('open')
const paid = ref(false)
const fee = ref('')
const bankAccount = ref('')
const bankHolder = ref('')
const feeUsage = ref('')
const refundPolicy = ref('')
const checks = ref([])

const today = computed(() => options.value?.today || isoDate(new Date()))

const statements = computed(() => activityStatements(kind.value, paid.value))

watch([kind, paid], () => {
  if (prefilling.value) return
  checks.value = Array(statements.value.length).fill(false)
})

const feeValue = computed(() => (paid.value ? Number(String(fee.value).replace(/\D/g, '')) || 0 : 0))

const isCustomTour = computed(() => kind.value === 'tour' && customRoute.value.trim() !== '')

const valid = computed(() => {
  if (!clubId.value) return false
  if (!start.value || !end.value) return false
  if (kind.value === 'tour') {
    if (!isCustomTour.value && routeIndex.value === null) return false
  } else if (!title.value.trim() || !location.value.trim()) {
    return false
  }
  if (quota.value < 5 || quota.value > 200 || quota.value % 5 !== 0) return false
  if (paid.value) {
    if (feeValue.value <= 0) return false
    if (!bankAccount.value.trim() || !bankHolder.value.trim() || !feeUsage.value.trim()) return false
    if (!refundPolicy.value) return false
  }
  if (!statements.value.every((_, index) => checks.value[index])) return false
  return true
})

const submitLabel = computed(() => {
  if (isEdit.value) return 'Simpan perubahan'
  return kind.value === 'tour' ? 'Terbitkan touring' : 'Terbitkan event'
})

const pageTitle = computed(() => (isEdit.value ? 'Ubah acara' : 'Buat touring / event'))

const pageSubtitle = computed(() => (
  isEdit.value ? 'Perubahan langsung berlaku untuk peserta' : 'Diterbitkan atas nama klub terverifikasi'
))

const durationText = computed(() => {
  if (!start.value || !end.value) return ''
  return `${daysBetween(start.value, end.value)} hari`
})

async function load() {
  loading.value = true
  error.value = ''

  try {
    const res = await api('/community/activity-options')
    const data = res.data || {}

    options.value = data
    routes.value = data.routes || []
    organizerClubs.value = data.organizer_clubs || []
    meetTimes.value = data.meet_times || []
    refundPolicies.value = data.refund_policies || []

    if (meetTimes.value.length && !meetTimes.value.includes(meetTime.value)) {
      meetTime.value = meetTimes.value[0]
    }

    const wanted = Number(route.query.club)
    clubId.value = organizerClubs.value.find((club) => club.id === wanted)?.id
      ?? organizerClubs.value[0]?.id
      ?? null

    if (routeIndex.value === null && routes.value.length && !customRoute.value) {
      routeIndex.value = routes.value[0].index
    }

    if (isEdit.value) {
      await loadEdit()
    }
  } catch (err) {
    error.value = err?.message || (isEdit.value ? 'Gagal memuat acara.' : 'Gagal memuat pilihan acara.')
  } finally {
    loading.value = false
  }
}

async function loadEdit() {
  const res = await api(`/community/activities/${editId.value}/manage`, { cache: false })
  const form = res.data?.form

  if (!form) throw new Error('Acara tidak ditemukan.')

  prefilling.value = true

  kind.value = form.kind === 'event' ? 'event' : 'tour'
  clubId.value = form.club_id
  title.value = form.title || ''
  location.value = form.location || ''
  start.value = form.start_date || ''
  end.value = form.end_date || ''
  meetTime.value = form.meet_time || meetTime.value
  quota.value = Number(form.quota) || 20
  mode.value = form.registration_mode === 'approval' ? 'approval' : 'open'

  const wasPaid = Number(form.fee) > 0
  paid.value = wasPaid
  fee.value = wasPaid ? String(form.fee) : ''
  bankAccount.value = form.bank_account || ''
  bankHolder.value = form.bank_holder || ''
  feeUsage.value = form.fee_usage || ''
  refundPolicy.value = form.refund_policy || ''

  if (form.kind === 'tour') {
    if (form.custom_route) {
      customRoute.value = form.custom_route
      routeIndex.value = null
      distanceKm.value = form.route_distance_km ? String(form.route_distance_km) : ''
    } else {
      customRoute.value = ''
      distanceKm.value = ''
      routeIndex.value = form.route_index !== null && form.route_index !== undefined
        ? Number(form.route_index)
        : (routes.value[0]?.index ?? null)
    }
  }

  await nextTick()
  checks.value = statements.value.map((_, index) => index < 4 || wasPaid)
  prefilling.value = false
}

function pickRoute(item) {
  routeIndex.value = item.index
  customRoute.value = ''
  distanceKm.value = ''
}

function onCustomInput(event) {
  customRoute.value = event.target.value
  if (customRoute.value.trim() !== '') routeIndex.value = null
}

function onDistanceInput(event) {
  distanceKm.value = event.target.value.replace(/\D/g, '').slice(0, 4)
}

function onFeeInput(event) {
  fee.value = event.target.value.replace(/\D/g, '').slice(0, 9)
}

function stepQuota(delta) {
  quota.value = Math.min(200, Math.max(5, quota.value + delta))
}

function pickRefund(item) {
  refundPolicy.value = item.id
}

function toggleCheck(index) {
  const next = [...checks.value]
  next[index] = !next[index]
  checks.value = next
}

async function submit() {
  if (!valid.value || submitting.value) return

  submitting.value = true
  error.value = ''

  const payload = {
    kind: kind.value,
    club_id: clubId.value,
    start_date: start.value,
    end_date: end.value,
    meet_time: meetTime.value,
    quota: quota.value,
    registration_mode: paid.value ? 'approval' : mode.value,
    fee: feeValue.value,
    agree_1: checks.value[0] ? 1 : 0,
    agree_2: checks.value[1] ? 1 : 0,
    agree_3: checks.value[2] ? 1 : 0,
    agree_4: checks.value[3] ? 1 : 0,
  }

  if (kind.value === 'tour') {
    if (isCustomTour.value) {
      payload.custom_route = customRoute.value.trim()
      if (distanceKm.value) payload.route_distance_km = Number(distanceKm.value)
    } else {
      payload.route_index = routeIndex.value
    }
  } else {
    payload.title = title.value.trim()
    payload.location = location.value.trim()
  }

  if (paid.value) {
    payload.bank_account = bankAccount.value.trim()
    payload.bank_holder = bankHolder.value.trim()
    payload.fee_usage = feeUsage.value.trim()
    payload.refund_policy = refundPolicy.value
    payload.agree_5 = checks.value[4] ? 1 : 0
  }

  try {
    if (isEdit.value) {
      await api(`/community/activities/${editId.value}`, { method: 'PUT', body: payload })
    } else {
      await api('/community/activities', { method: 'POST', body: payload })
    }

    router.replace({
      path: '/consumer/komunitas',
      query: {
        seg: kind.value === 'tour' ? 'touring' : 'event',
        [isEdit.value ? 'diubah' : 'baru']: '1',
      },
    })
  } catch (err) {
    error.value = err?.message || 'Gagal menerbitkan acara.'
  } finally {
    submitting.value = false
  }
}

onMounted(load)
</script>

<template>
  <AppShell
    role="consumer"
    :title="pageTitle"
    :subtitle="pageSubtitle"
    hide-nav
  >
    <div v-if="loading" class="theta-loading">Memuat pilihan acara...</div>

    <div v-else-if="!organizerClubs.length" class="theta-empty-card">
      <strong>Kamu belum mengelola klub terverifikasi</strong>
      <span>Touring dan event hanya bisa dibuat oleh admin klub yang ditunjuk Tjahaja Baru.</span>
      <button type="button" class="kom-link" @click="router.push('/consumer/komunitas')">
        Kembali ke Komunitas
      </button>
    </div>

    <template v-else>
      <p v-if="error" class="alert">{{ error }}</p>

      <div class="kom-form">
      <div class="kom-block">
        <span class="kom-section-label">JENIS ACARA</span>
        <div class="kom-pair">
          <button
            v-for="item in [{ id: 'tour', label: 'Touring' }, { id: 'event', label: 'Event' }]"
            :key="item.id"
            type="button"
            class="kom-opt"
            :class="{ 'is-active': kind === item.id }"
            @click="kind = item.id"
          >
            {{ item.label }}
          </button>
        </div>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">PENYELENGGARA (KLUB TERVERIFIKASI YANG KAMU KELOLA)</span>
        <div class="kom-chips">
          <button
            v-for="club in organizerClubs"
            :key="club.id"
            type="button"
            class="kom-chip"
            :class="{ 'is-active': clubId === club.id }"
            @click="clubId = club.id"
          >
            {{ club.name }}
          </button>
        </div>
      </div>

      <div v-if="kind === 'tour'" class="kom-block">
        <span class="kom-section-label">TUJUAN DAN RUTE</span>

        <button
          v-for="item in routes"
          :key="item.index"
          type="button"
          class="kom-opt kom-opt-stack"
          :class="{ 'is-active': routeIndex === item.index && !isCustomTour }"
          @click="pickRoute(item)"
        >
          <span>{{ item.title }}</span>
          <span class="kom-opt-sub">{{ item.sub }} · {{ item.stops.length }} titik</span>
        </button>

        <input
          class="kom-input"
          type="text"
          placeholder="Atau tulis rute sendiri, misal: Padang – Kerinci"
          aria-label="Rute sendiri"
          :value="customRoute"
          @input="onCustomInput"
        />

        <template v-if="isCustomTour">
          <label class="kom-field">
            <span class="kom-field-label">JARAK RUTE (KM) — OPSIONAL</span>
            <input
              class="kom-input"
              type="text"
              inputmode="numeric"
              placeholder="misal 96"
              aria-label="Jarak rute km"
              :value="distanceKm"
              @input="onDistanceInput"
            />
          </label>
          <p class="kom-note" style="margin: 0">
            Isi bila tahu. Kosongkan bila tidak yakin — kartu touring akan menampilkan
            "Rute dari penyelenggara" tanpa angka.
          </p>
        </template>
      </div>

      <div v-else class="kom-block">
        <span class="kom-section-label">NAMA DAN LOKASI EVENT</span>
        <label class="kom-field">
          <input
            v-model="title"
            class="kom-input"
            type="text"
            placeholder="Nama event, misal: Kopdar akhir tahun"
            aria-label="Nama event"
          />
        </label>
        <label class="kom-field">
          <input
            v-model="location"
            class="kom-input"
            type="text"
            placeholder="Lokasi, misal: Kinol Padang"
            aria-label="Lokasi event"
          />
        </label>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">TANGGAL MULAI DAN SELESAI</span>
        <MonthCalendar
          :start="start"
          :end="end"
          :min="today"
          @update:start="start = $event"
          @update:end="end = $event"
        />
        <p v-if="durationText" class="kom-note" style="margin: 6px 0 0">
          Rentang acara {{ durationText }}.
        </p>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">JAM KUMPUL / MULAI</span>
        <div class="kom-chips">
          <button
            v-for="time in meetTimes"
            :key="time"
            type="button"
            class="kom-chip"
            :class="{ 'is-active': meetTime === time }"
            @click="meetTime = time"
          >
            {{ time }}
          </button>
        </div>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">KUOTA PESERTA</span>
        <div class="kom-stepper">
          <button type="button" aria-label="Kurangi kuota" :disabled="quota <= 5" @click="stepQuota(-5)">
            <Minus :size="16" />
          </button>
          <strong>{{ quota }} peserta</strong>
          <button type="button" aria-label="Tambah kuota" :disabled="quota >= 200" @click="stepQuota(5)">
            <Plus :size="16" />
          </button>
        </div>
        <p class="kom-note" style="margin: 6px 0 0">Kelipatan 5, minimal 5 dan maksimal 200 peserta.</p>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">PENDAFTARAN PESERTA</span>
        <div class="kom-pair">
          <button
            type="button"
            class="kom-opt"
            :class="{ 'is-active': (paid ? 'approval' : mode) === 'open' }"
            :disabled="paid"
            @click="mode = 'open'"
          >
            Langsung gabung
          </button>
          <button
            type="button"
            class="kom-opt"
            :class="{ 'is-active': (paid ? 'approval' : mode) === 'approval' }"
            @click="mode = 'approval'"
          >
            Persetujuan admin
          </button>
        </div>
        <p v-if="paid" class="kom-note" style="margin: 6px 0 0">
          Acara berbayar selalu memakai persetujuan admin karena bukti transfer perlu diperiksa.
        </p>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">BIAYA PENDAFTARAN</span>
        <div class="kom-pair">
          <button
            type="button"
            class="kom-opt"
            :class="{ 'is-active': !paid }"
            @click="paid = false; refundPolicy = ''"
          >
            Gratis
          </button>
          <button
            type="button"
            class="kom-opt"
            :class="{ 'is-active': paid }"
            @click="paid = true; mode = 'approval'"
          >
            Berbayar
          </button>
        </div>

        <template v-if="paid">
          <label class="kom-field">
            <span class="kom-field-label">NOMINAL (RP)</span>
            <input
              class="kom-input"
              type="text"
              inputmode="numeric"
              placeholder="misal 75000"
              aria-label="Nominal"
              :value="fee"
              @input="onFeeInput"
            />
          </label>
          <label class="kom-field">
            <input
              v-model="bankAccount"
              class="kom-input"
              type="text"
              placeholder="Bank dan nomor rekening penerima"
              aria-label="Rekening"
            />
          </label>
          <label class="kom-field">
            <input
              v-model="bankHolder"
              class="kom-input"
              type="text"
              placeholder="Nama pemilik rekening (bendahara/klub)"
              aria-label="Pemilik rekening"
            />
          </label>
          <label class="kom-field">
            <input
              v-model="feeUsage"
              class="kom-input"
              type="text"
              placeholder="Rincian penggunaan: makan, kaos, dokumentasi…"
              aria-label="Rincian penggunaan"
            />
          </label>

          <span class="kom-section-label kom-label-warn">PENGEMBALIAN DANA BILA BATAL</span>
          <button
            v-for="item in refundPolicies"
            :key="item.id"
            type="button"
            class="kom-opt"
            :class="{ 'is-active': refundPolicy === item.id }"
            @click="pickRefund(item)"
          >
            {{ item.label }}
          </button>

          <p class="kom-note kom-note-warn">
            Peserta mentransfer langsung ke rekening ini. Theta tidak menerima, menyimpan atau menjamin
            dana pendaftaran. Disarankan rekening atas nama klub atau bendahara, bukan rekening pribadi ketua.
          </p>
        </template>
      </div>

      <div class="kom-block">
        <span class="kom-section-label">PERNYATAAN PENYELENGGARA</span>
        <button
          v-for="(statement, index) in statements"
          :key="index"
          type="button"
          class="kom-check"
          :class="{ 'is-checked': checks[index] }"
          :aria-pressed="Boolean(checks[index])"
          @click="toggleCheck(index)"
        >
          <span class="kom-box">{{ checks[index] ? '✓' : '' }}</span>
          <span>{{ statement }}</span>
        </button>
      </div>

      <button type="button" class="kom-submit" :disabled="!valid || submitting" @click="submit">
        {{ submitting ? (isEdit ? 'Menyimpan...' : 'Menerbitkan...') : submitLabel }}
      </button>
      </div>
    </template>
  </AppShell>
</template>
