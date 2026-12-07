<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { CheckCircle2, ChevronLeft, CreditCard, Wallet } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const route = useRoute()
const router = useRouter()
const paymentType = ref('cash')
const agreed = ref(false)
const saving = ref(false)
const error = ref('')
const success = ref(false)
const orderCode = ref('')

const variantId = computed(() => String(route.query.variant_id || ''))
const model = computed(() => String(route.query.model || 'Motor Yamaha'))
const color = computed(() => String(route.query.color || '-'))
const price = computed(() => String(route.query.price || ''))
const image = computed(() => String(route.query.image || ''))

function formatPrice(value) {
  const number = Number(String(value ?? '').replace(/[^\d]/g, ''))
  if (!number) return value || '-'
  return `Rp ${number.toLocaleString('id-ID')}`
}

async function submit() {
  if (saving.value) return
  error.value = ''
  if (!variantId.value) {
    error.value = 'Varian motor tidak ditemukan. Kembali ke detail motor dan pilih warna.'
    return
  }
  if (!agreed.value) {
    error.value = 'Centang persetujuan untuk dihubungi sebelum memesan.'
    return
  }

  saving.value = true
  try {
    const response = await api('/products/order', {
      method: 'POST',
      body: {
        variant_id: variantId.value,
        model: model.value,
        warna: color.value,
        tipe_pembayaran: paymentType.value,
        setuju_dihubungi: agreed.value,
      },
    })
    orderCode.value = response.data?.order_id || response.data?.id || ''
    success.value = true
  } catch (err) {
    error.value = err?.message || 'Pesanan gagal dikirim. Coba lagi nanti.'
  } finally {
    saving.value = false
  }
}

function goHome() {
  router.replace('/')
}
</script>

<template>
  <AppShell title="Form Pemesanan" subtitle="Lengkapi data pemesanan motor Anda." hide-nav>
    <div v-if="success" class="account-success-state">
      <span class="profile-success-icon"><CheckCircle2 :size="44" /></span>
      <h2>Pesanan Berhasil!</h2>
      <p>
        Terima kasih telah memesan. Pesanan Anda sedang diproses dan kami akan segera
        menghubungi Anda untuk langkah selanjutnya.
        <template v-if="orderCode"><br /><strong>Kode pesanan: {{ orderCode }}</strong></template>
      </p>
      <button class="theta-primary-button" type="button" @click="goHome">Kembali ke Beranda</button>
      <button class="theta-outline-button order-secondary" type="button" @click="router.push('/consumer/motor')">Lihat Motor Lain</button>
    </div>

    <template v-else>
      <section class="order-summary-card">
        <div class="order-summary-image">
          <img v-if="image" :src="image" :alt="`${model} ${color}`" />
        </div>
        <div>
          <small>MOTOR YAMAHA</small>
          <strong>{{ model }}</strong>
          <span>{{ color }}</span>
          <b>{{ formatPrice(price) }}</b>
        </div>
      </section>

      <div class="order-payment-section">
        <h3>Tipe Pembayaran</h3>
        <p>Pilih metode pembayaran yang Anda inginkan.</p>
        <div class="order-payment-options">
          <button
            class="order-payment-option"
            :class="{ selected: paymentType === 'cash' }"
            type="button"
            @click="paymentType = 'cash'"
          >
            <Wallet :size="19" />
            <span>Cash</span>
          </button>
          <button
            class="order-payment-option"
            :class="{ selected: paymentType === 'kredit' }"
            type="button"
            @click="paymentType = 'kredit'"
          >
            <CreditCard :size="19" />
            <span>Kredit</span>
          </button>
        </div>
      </div>

      <label class="order-consent">
        <input v-model="agreed" type="checkbox" />
        <span>Saya setuju untuk dihubungi terkait pengajuan pemesanan ini, baik melalui telepon, email, atau pesan singkat.</span>
      </label>

      <p v-if="error" class="alert">{{ error }}</p>

      <button class="theta-primary-button order-submit" type="button" :disabled="saving" @click="submit">
        {{ saving ? 'Mengirim Pesanan...' : 'Pesan Sekarang' }}
      </button>
      <button class="theta-outline-button order-secondary" type="button" @click="router.back()">
        <ChevronLeft :size="16" /> Kembali
      </button>
    </template>
  </AppShell>
</template>
