<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ChevronLeft, Wallet } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const DP_STEP = 500000
const DP_MAX_PERCENT = 40
const DEBOUNCE_MS = 350

const route = useRoute()
const router = useRouter()
const loading = ref(true)
const calculating = ref(false)
const error = ref('')
const tenors = ref([])
const tenorIndex = ref(0)
const variant = ref(null)
const result = ref(null)
const dp = ref(0)

let debounceTimer = null
let requestId = 0
let skipNextWatch = false

const variantId = computed(() => String(route.query.variant_id || ''))
const modelName = computed(() => String(route.query.model || variant.value?.group?.name || 'Motor Yamaha'))
const colorName = computed(() => String(route.query.color || variant.value?.color_name || '-'))
const otr = computed(() => Number(variant.value?.otr_price || 0))
const minDp = computed(() => Number(variant.value?.min_dp || 0))
const selectedTenor = computed(() => tenors.value[tenorIndex.value] || null)
const lastTenorIndex = computed(() => Math.max(tenors.value.length - 1, 0))

// Slider DP selalu kelipatan DP_STEP, dimulai dari DP minimal (dibulatkan ke atas)
// dan dibatasi maksimal DP_MAX_PERCENT dari OTR.
const dpStart = computed(() => Math.ceil(minDp.value / DP_STEP) * DP_STEP)
const dpEnd = computed(() => {
  const maxDp = Math.floor((otr.value * DP_MAX_PERCENT) / 100 / DP_STEP) * DP_STEP
  return Math.max(maxDp, dpStart.value)
})
const dpPercent = computed(() => (otr.value ? Number(((dp.value / otr.value) * 100).toFixed(1)) : 0))
const principalLeft = computed(() => Math.max(otr.value - dp.value, 0))

function formatRupiah(value) {
  const number = Number(value || 0)
  return `Rp ${number.toLocaleString('id-ID')}`
}

function formatShort(value) {
  const number = Number(value || 0)
  if (number >= 1000000) {
    const juta = (number / 1000000).toLocaleString('id-ID', { maximumFractionDigits: 1 })
    return `Rp ${juta} jt`
  }
  return formatRupiah(number)
}

async function load() {
  if (!variantId.value) {
    error.value = 'Varian motor tidak ditemukan. Kembali ke detail motor dan pilih warna.'
    loading.value = false
    return
  }

  loading.value = true
  error.value = ''
  try {
    const [tenorResponse, variantResponse] = await Promise.all([
      api('/credit-simulation/tenors', { auth: false }),
      api(`/credit-simulation/variants/${variantId.value}`, { auth: false }),
    ])
    tenors.value = Array.isArray(tenorResponse.data) ? tenorResponse.data : []
    variant.value = variantResponse.data || null
    tenorIndex.value = 0
    dp.value = dpStart.value
  } catch (err) {
    error.value = err?.message || 'Simulasi kredit belum bisa dimuat.'
  } finally {
    loading.value = false
  }

  if (!error.value && variant.value && selectedTenor.value) {
    // Slider sudah terisi DP minimal + tenor pertama, jadi hitung sekali di awal
    // dan lewati satu kali watch yang terpicu oleh pengisian tersebut.
    skipNextWatch = true
    calculate()
  }
}

async function calculate() {
  if (!variant.value || !selectedTenor.value || !dp.value) return

  const id = ++requestId
  calculating.value = true
  error.value = ''

  try {
    const response = await api('/credit-simulation/calculate', {
      method: 'POST',
      auth: false,
      body: {
        variant_id: Number(variantId.value),
        tenor_id: selectedTenor.value.id,
        dp: dp.value,
      },
    })
    if (id !== requestId) return
    result.value = response.data || null
  } catch (err) {
    if (id !== requestId) return
    const serverDpError = err?.payload?.errors?.dp?.[0]
    error.value = serverDpError || err?.message || 'Perhitungan gagal. Coba lagi nanti.'
    result.value = null
  } finally {
    if (id === requestId) calculating.value = false
  }
}

watch([dp, tenorIndex], () => {
  if (skipNextWatch) {
    skipNextWatch = false
    return
  }
  if (loading.value || !variant.value || !selectedTenor.value) return
  clearTimeout(debounceTimer)
  debounceTimer = setTimeout(calculate, DEBOUNCE_MS)
})

onMounted(load)
onBeforeUnmount(() => clearTimeout(debounceTimer))
</script>

<template>
  <AppShell title="Simulasi Kredit" subtitle="Perkiraan cicilan motor Yamaha" hide-nav>
    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="loading" class="theta-loading">Memuat simulasi kredit...</div>

    <template v-else>
      <section class="credit-motor-card">
        <div>
          <small>MOTOR PILIHAN</small>
          <strong>{{ modelName }}</strong>
          <span>{{ colorName }}</span>
        </div>
        <div class="credit-motor-price">
          <strong>{{ formatRupiah(otr) }}</strong>
          <small>Harga OTR Sumatera Barat</small>
        </div>
      </section>

      <div class="credit-form">
        <div class="credit-slider-block">
          <div class="credit-slider-head">
            <span><Wallet :size="14" :stroke-width="1.9" /> Jumlah DP</span>
            <strong>
              {{ formatRupiah(dp) }}
              <em>{{ dpPercent.toLocaleString('id-ID') }}%</em>
            </strong>
          </div>
          <input
            v-model.number="dp"
            class="credit-range"
            type="range"
            :min="dpStart"
            :max="dpEnd"
            :step="DP_STEP"
            aria-label="Jumlah DP"
            :disabled="dpEnd <= dpStart"
          />
          <div class="credit-range-labels">
            <span>{{ formatShort(dpStart) }}</span>
            <span>{{ formatShort(dpEnd) }}</span>
          </div>
          <small class="credit-helper-text">
            DP minimal {{ formatRupiah(minDp) }} · Sisa pembiayaan {{ formatRupiah(principalLeft) }}
          </small>
        </div>

        <div class="credit-slider-block">
          <div class="credit-slider-head">
            <span>Tenor</span>
            <strong>{{ selectedTenor ? selectedTenor.label : '-' }}</strong>
          </div>
          <input
            v-model.number="tenorIndex"
            class="credit-range"
            type="range"
            min="0"
            :max="lastTenorIndex"
            step="1"
            aria-label="Tenor"
            :disabled="tenors.length < 2"
          />
          <div class="credit-range-labels">
            <span>{{ tenors[0]?.label || '-' }}</span>
            <span>{{ tenors[lastTenorIndex]?.label || '-' }}</span>
          </div>
          <small v-if="!tenors.length" class="credit-helper-text">Pilihan tenor belum tersedia.</small>
        </div>
      </div>

      <section class="credit-result-card">
        <span>Perkiraan cicilan per bulan</span>
        <strong>{{ result ? formatRupiah(result.installment) : 'Rp -' }}</strong>
        <small v-if="calculating" class="credit-calculating">Menghitung ulang...</small>

        <div v-if="result" class="credit-result-detail">
          <div><span>Harga OTR</span><b>{{ formatRupiah(result.otr) }}</b></div>
          <div>
            <span>DP</span>
            <b>{{ formatRupiah(result.dp) }} ({{ Number(result.dp_percent).toFixed(2).replace('.', ',') }}%)</b>
          </div>
          <div><span>Tenor</span><b>{{ result.months }} Bulan</b></div>
        </div>

        <p class="credit-disclaimer">
          {{ result?.disclaimer || 'Hasil simulasi hanya perkiraan. Angka final mengikuti perhitungan resmi dari leasing saat pengajuan.' }}
        </p>
      </section>

      <button class="theta-outline-button credit-back" type="button" @click="router.back()">
        <ChevronLeft :size="16" /> Kembali ke Detail Motor
      </button>
    </template>
  </AppShell>
</template>
