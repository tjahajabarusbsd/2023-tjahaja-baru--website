<script setup>
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, CalendarDays, CheckCircle2, Package, ReceiptText, Store, UserRound, Wrench } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const route = useRoute()
const router = useRouter()
const detail = ref(null)
const loading = ref(true)
const error = ref('')

function formatCurrency(value) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(Number(value) || 0)
}

function formatKm(value) {
  const number = Number(value)
  return Number.isFinite(number) && number > 0 ? `${number.toLocaleString('id-ID')} km` : '-'
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const nomorRangka = encodeURIComponent(String(route.params.nomorRangka || ''))
    const serviceId = encodeURIComponent(String(route.params.serviceId || ''))
    const response = await api(`/services/${nomorRangka}/${serviceId}`)
    detail.value = response.data || null
  } catch (err) {
    error.value = err?.message || 'Gagal memuat detail servis. Coba lagi nanti.'
  } finally {
    loading.value = false
  }
}

function goBack() {
  if (window.history.length > 1) router.back()
  else router.push('/consumer/motor-saya')
}

onMounted(load)
</script>

<template>
  <AppShell title="Detail Servis" subtitle="Rincian pekerjaan dan biaya servis" hide-nav>
    <div v-if="loading" class="theta-my-motor-loading">
      <Wrench :size="22" class="spin" />
      <span>Memuat detail servis...</span>
    </div>

    <div v-else-if="error" class="theta-my-motor-error">
      <p>{{ error }}</p>
      <button class="theta-outline-button" type="button" @click="load">Coba Lagi</button>
    </div>

    <div v-else-if="detail" class="theta-service-detail">
      <div class="theta-service-detail-hero">
        <span class="theta-service-detail-icon"><CheckCircle2 :size="24" /></span>
        <div>
          <small>Servis selesai</small>
          <strong>{{ detail.tanggal_servis || '-' }}</strong>
          <span>{{ detail.tempat_servis || 'Dealer Yamaha' }}</span>
        </div>
      </div>

      <div class="theta-service-detail-grid">
        <div class="theta-service-detail-item">
          <span><ReceiptText :size="14" /> Nomor Invoice</span>
          <strong>{{ detail.nomor_invoice || '-' }}</strong>
        </div>
        <div class="theta-service-detail-item">
          <span><CalendarDays :size="14" /> Tanggal Servis</span>
          <strong>{{ detail.tanggal_servis || '-' }}</strong>
        </div>
        <div class="theta-service-detail-item">
          <span><Store :size="14" /> Tempat Servis</span>
          <strong>{{ detail.tempat_servis || '-' }}</strong>
        </div>
        <div class="theta-service-detail-item">
          <span><UserRound :size="14" /> Mekanik</span>
          <strong>{{ detail.mekanik || '-' }}</strong>
        </div>
        <div class="theta-service-detail-item">
          <span><Wrench :size="14" /> Kategori Servis</span>
          <strong>{{ detail.kategori_servis || '-' }}</strong>
        </div>
        <div class="theta-service-detail-item">
          <span><Package :size="14" /> Odometer</span>
          <strong>{{ formatKm(detail.milage) }}</strong>
        </div>
      </div>

      <section class="theta-service-detail-section">
        <h3>Paket Servis</h3>
        <div v-if="detail.paket_servis?.length" class="theta-service-detail-list">
          <div v-for="(item, index) in detail.paket_servis" :key="`paket-${index}`" class="theta-service-detail-line">
            <span>{{ item.nama_paket }}</span>
            <strong>{{ formatCurrency(item.harga) }}</strong>
          </div>
        </div>
        <p v-else class="theta-service-detail-empty">Tidak ada paket servis tercatat.</p>
      </section>

      <section class="theta-service-detail-section">
        <h3>Part Terpakai</h3>
        <div v-if="detail.part_terpakai?.length" class="theta-service-detail-list">
          <div v-for="(item, index) in detail.part_terpakai" :key="`part-${index}`" class="theta-service-detail-line">
            <span>{{ item.nama_part }} <small>×{{ item.jumlah }}</small></span>
            <strong>{{ formatCurrency(item.harga_total) }}</strong>
          </div>
        </div>
        <p v-else class="theta-service-detail-empty">Tidak ada part yang diganti.</p>
      </section>

      <div class="theta-service-detail-total">
        <span>Total biaya</span>
        <strong>{{ formatCurrency(detail.total_biaya) }}</strong>
      </div>

      <button class="theta-outline-button theta-service-detail-back" type="button" @click="goBack">
        <ArrowLeft :size="16" /> Kembali ke Motor Saya
      </button>
    </div>
  </AppShell>
</template>
