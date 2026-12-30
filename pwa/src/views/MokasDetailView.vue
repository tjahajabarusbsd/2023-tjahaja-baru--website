<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Bike, ChevronLeft, MessageCircle } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const route = useRoute()
const router = useRouter()
const loading = ref(true)
const error = ref('')
const unit = ref(null)

const unitId = computed(() => String(route.params.id || ''))
const waLink = computed(() => {
  const nomor = String(unit.value?.whatsapp_number || '').trim()
  if (!nomor) return ''

  const teks = `Halo, saya tertarik dengan motor bekas ${[unit.value.merek, unit.value.nama].filter(Boolean).join(' ')} ${unit.value.tahun || ''} (${unit.value.warna || '-'}) yang ada di THETA. Apakah unit ini masih tersedia?`

  return `https://wa.me/${nomor}?text=${encodeURIComponent(teks.trim())}`
})

function formatRupiah(value) {
  return `Rp ${Number(value || 0).toLocaleString('id-ID')}`
}

function formatKm(value) {
  const number = Number(value)
  if (!Number.isFinite(number) || number <= 0) return '—'
  return `${number.toLocaleString('id-ID')} km`
}

async function load() {
  loading.value = true
  error.value = ''

  try {
    const response = await api(`/mokas/${unitId.value}`)
    unit.value = response.data || null
  } catch (err) {
    error.value = err?.message || 'Detail motor bekas belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

function backToCatalog() {
  // Kembali ke tab Motor Bekas; kalau halaman ini dibuka langsung lewat URL,
  // ganti entri sekarang supaya tidak menyisakan halaman detail di history.
  const backEntry = String(window.history.state?.back || '')

  if (backEntry.includes('/consumer/motor')) {
    router.back()
    return
  }

  router.replace({ path: '/consumer/motor', query: { tab: 'bekas' } })
}

onMounted(load)

// Kalau pindah unit tanpa keluar halaman (mis. dari tautan lain), muat ulang.
watch(unitId, (value) => {
  if (value) load()
})
</script>

<template>
  <AppShell title="Motor Bekas" subtitle="Unit terinspeksi dari dealer" hide-nav>
    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="loading" class="theta-loading">Memuat unit...</div>

    <template v-else-if="unit">
      <div class="store-hero">
        <img v-if="unit.gambar" :src="unit.gambar" :alt="unit.nama" />
        <Bike v-else :size="52" :stroke-width="1.3" />
        <span class="store-hero-badge">{{ unit.status || 'Motor bekas' }}</span>
      </div>

      <section class="store-detail">
        <span v-if="unit.is_mine" class="mokas-mine-badge">Motor Anda</span>
        <h1 class="store-detail-title">{{ [unit.merek, unit.nama].filter(Boolean).join(' ') }}</h1>

        <strong v-if="unit.harga_tersedia" class="store-detail-price">{{ formatRupiah(unit.harga) }}</strong>
        <strong v-else class="store-detail-price muted">Harga menyusul — hubungi dealer</strong>

        <p v-if="unit.harga_tersedia && unit.harga_dp" class="store-dp">
          DP mulai {{ formatRupiah(unit.harga_dp) }}
        </p>

        <div class="store-detail-facts">
          <div>
            <span>Tahun</span>
            <b>{{ unit.tahun || '—' }}</b>
          </div>
          <div>
            <span>Warna</span>
            <b>{{ unit.warna || '—' }}</b>
          </div>
          <div>
            <span>Status</span>
            <b>{{ unit.status || '—' }}</b>
          </div>
          <div>
            <span>KM</span>
            <b>{{ formatKm(unit.km) }}</b>
          </div>
          <div>
            <span>Masuk dealer</span>
            <b>{{ unit.tanggal_masuk || '—' }}</b>
          </div>
        </div>

        <div v-if="unit.kondisi" class="store-detail-desc">
          <h2>Kondisi</h2>
          <p>{{ unit.kondisi }}</p>
        </div>

        <div class="store-detail-desc">
          <h2>Catatan unit</h2>
          <p>{{ unit.deskripsi || 'Belum ada catatan tambahan untuk unit ini.' }}</p>
        </div>

        <p v-if="unit.is_mine" class="mokas-mine-note">
          Ini motor yang Anda ajukan untuk dijual. Unit sudah masuk daftar motor bekas.
        </p>

        <a v-if="waLink" class="theta-primary-button store-cta" :href="waLink" target="_blank" rel="noopener noreferrer">
          <MessageCircle :size="17" />
          Tanya unit via WhatsApp
        </a>
        <p v-else class="store-note">Nomor WhatsApp sales motor bekas belum diatur. Hubungi dealer untuk informasi unit ini.</p>
        <p class="store-note">
          Harga dan ketersediaan unit dapat berubah. Konfirmasi kondisi, kelengkapan dokumen,
          dan harga final langsung ke dealer sebelum pembayaran.
        </p>
      </section>

      <button class="theta-outline-button store-back" type="button" @click="backToCatalog">
        <ChevronLeft :size="16" /> Kembali ke daftar motor bekas
      </button>
    </template>
  </AppShell>
</template>

<style scoped>
.mokas-mine-badge {
  display: inline-flex;
  margin-bottom: 6px;
  padding: 3px 9px;
  border-radius: 999px;
  background: #e8f7ee;
  color: #15803d;
  font-size: 11px;
  font-weight: 700;
}

.mokas-mine-note {
  margin: 10px 0 12px;
  padding: 10px 12px;
  border-radius: 10px;
  background: #e8f7ee;
  color: #166534;
  font-size: 11.5px;
  line-height: 1.5;
}
</style>
