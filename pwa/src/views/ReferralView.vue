<script setup>
import { computed, onMounted, ref } from 'vue'
import { Check, Copy, Gift, Share2, Users } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'

const loading = ref(true)
const error = ref('')
const data = ref(null)
const copied = ref('')

const waShareUrl = computed(() => {
  if (!data.value?.share_text) return ''
  return `https://wa.me/?text=${encodeURIComponent(data.value.share_text)}`
})

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api('/referral/me', { cache: false })
    data.value = response.data || null
  } catch (err) {
    error.value = err?.message || 'Data referral belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

async function copyText(text, label = 'Teks') {
  if (!text) return
  try {
    await navigator.clipboard.writeText(text)
    copied.value = label
    setTimeout(() => { if (copied.value === label) copied.value = '' }, 1800)
  } catch (err) {
    copied.value = ''
  }
}

onMounted(load)
</script>

<template>
  <AppShell title="Kode referral" subtitle="Ajak teman, dapat Point" hide-nav>
    <p v-if="error" class="alert">{{ error }}</p>
    <div v-if="loading" class="theta-loading">Memuat data referral...</div>

    <template v-else-if="data">
      <section class="referral-code-card">
        <span class="referral-eyebrow">KODE REFERRAL KAMU</span>
        <strong class="referral-code">{{ data.code }}</strong>
        <p>Bagikan kode ini ke teman. Kode tidak dapat diubah.</p>
        <div class="referral-code-actions">
          <button class="theta-primary-button" type="button" @click="copyText(data.code, 'code')">
            <Check v-if="copied === 'code'" :size="16" />
            <Copy v-else :size="16" />
            {{ copied === 'code' ? 'Tersalin' : 'Salin kode' }}
          </button>
          <a
            class="theta-outline-button"
            :href="waShareUrl"
            target="_blank"
            rel="noopener noreferrer"
          >
            <Share2 :size="16" /> Bagikan via WhatsApp
          </a>
        </div>
      </section>

      <section class="referral-stats">
        <div class="referral-stat">
          <span>Akun baru bulan ini</span>
          <strong>{{ data.monthly_used }} / {{ data.monthly_limit }}</strong>
        </div>
        <div class="referral-stat">
          <span>Sisa kuota bulan ini</span>
          <strong>{{ data.monthly_remaining }}</strong>
        </div>
        <div class="referral-stat">
          <span>Total Point referral</span>
          <strong>{{ Number(data.total_points_earned || 0).toLocaleString('id-ID') }}</strong>
        </div>
      </section>

      <section class="referral-section">
        <h2>Hadiah referral</h2>
        <div class="referral-reward-row">
          <span class="referral-reward-icon"><Users :size="18" /></span>
          <div>
            <strong>+{{ Number(data.account.points_each || 0).toLocaleString('id-ID') }} Point · teman daftar akun baru</strong>
            <p>Diberikan setelah teman bertransaksi pertama dalam 30 hari. Maksimal {{ data.monthly_limit }} akun baru per bulan.</p>
          </div>
        </div>
        <div class="referral-reward-row">
          <span class="referral-reward-icon"><Gift :size="18" /></span>
          <div>
            <strong>+{{ Number(data.stu.points_each || 0).toLocaleString('id-ID') }} Point · teman beli motor (STU)</strong>
            <p>Diberikan setelah motor terkirim dan tidak dibatalkan. Pengundang harus berstatus Terverifikasi.</p>
          </div>
        </div>
      </section>

      <section class="referral-section">
        <h2>Ringkasan</h2>
        <ul class="referral-summary">
          <li><span>Akun baru menunggu transaksi</span><b>{{ data.account.pending }}</b></li>
          <li><span>Akun baru sudah dibayar</span><b>{{ data.account.rewarded }}</b></li>
          <li><span>Referral STU menunggu</span><b>{{ data.stu.pending + data.stu.qualified }}</b></li>
          <li><span>Referral STU sudah dibayar</span><b>{{ data.stu.rewarded }}</b></li>
        </ul>
        <p class="referral-note">
          Akun karyawan grup tidak mendapat Point referral. Kode referral hanya berlaku untuk pendaftaran akun baru.
        </p>
      </section>
    </template>
  </AppShell>
</template>

<style scoped>
.referral-code-card {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin-bottom: 14px;
  padding: 18px 16px;
  border-radius: 16px;
  background: linear-gradient(135deg, #002e8a, #0b4bc4);
  color: #fff;
  text-align: center;
}
.referral-eyebrow {
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.08em;
  color: #ffd49b;
}
.referral-code {
  font-size: 30px;
  font-weight: 800;
  letter-spacing: 0.08em;
}
.referral-code-card p {
  margin: 0;
  color: #dbe7ff;
  font-size: 11.5px;
  line-height: 1.45;
}
.referral-code-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 8px;
  margin-top: 8px;
}
.referral-code-actions a {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  text-decoration: none;
}
.referral-stats {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin-bottom: 14px;
}
.referral-stat {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 10px;
  border: 1px solid #e3e8ef;
  border-radius: 12px;
  background: #fff;
  text-align: center;
}
.referral-stat span {
  font-size: 10.5px;
  line-height: 1.35;
  color: #6b7280;
}
.referral-stat strong {
  font-size: 16px;
  color: #1c2333;
}
.referral-section {
  margin-bottom: 14px;
  padding: 14px;
  border: 1px solid #e3e8ef;
  border-radius: 14px;
  background: #fff;
}
.referral-section h2 {
  margin: 0 0 10px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: #6b7280;
}
.referral-reward-row {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 8px 0;
}
.referral-reward-row + .referral-reward-row {
  border-top: 1px solid #eef1f5;
}
.referral-reward-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: 0 0 34px;
  width: 34px;
  height: 34px;
  border-radius: 50%;
  background: rgba(0, 46, 138, 0.08);
  color: #002e8a;
}
.referral-reward-row strong {
  display: block;
  font-size: 12.5px;
  color: #1c2333;
}
.referral-reward-row p {
  margin: 3px 0 0;
  color: #5b6475;
  font-size: 11.5px;
  line-height: 1.45;
}
.referral-summary {
  list-style: none;
  margin: 0;
  padding: 0;
}
.referral-summary li {
  display: flex;
  justify-content: space-between;
  gap: 10px;
  padding: 7px 0;
  border-bottom: 1px solid #eef1f5;
  font-size: 12px;
  color: #5b6475;
}
.referral-summary li:last-child {
  border-bottom: 0;
}
.referral-summary b {
  color: #1c2333;
}
.referral-note {
  margin: 8px 0 0;
  color: #6b7280;
  font-size: 11px;
  line-height: 1.5;
}
@media (max-width: 360px) {
  .referral-stats {
    grid-template-columns: 1fr;
  }
}
</style>
