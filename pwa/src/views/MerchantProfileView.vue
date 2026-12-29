<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import {
  ChevronRight,
  Clock3,
  KeyRound,
  LogOut,
  Mail,
  MapPin,
  Phone,
  ShieldCheck,
  Store,
  UserRound,
} from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import { api } from '../lib/api'
import { logout } from '../lib/auth'
import { session } from '../lib/session'

const router = useRouter()
const profile = ref(null)
const loading = ref(true)
const error = ref('')

const merchantName = computed(
  () => profile.value?.name || session.user?.merchant?.name || 'Merchant THETA',
)
const canChangePassword = computed(() => profile.value?.can_change_password !== false)

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await api('/merchant/profile')
    profile.value = response.data || null
  } catch (err) {
    error.value = err?.message || 'Profil merchant belum bisa dimuat.'
  } finally {
    loading.value = false
  }
}

async function handleLogout() {
  await logout()
  router.replace('/merchant/login')
}

onMounted(load)
</script>

<template>
  <AppShell
    role="cashier"
    title="Profil Merchant"
    :subtitle="merchantName"
    :show-back="false"
  >
    <template #headerTrailing>
      <button class="mcp-logout" type="button" aria-label="Keluar" @click="handleLogout">
        <LogOut :size="18" />
      </button>
    </template>

    <p v-if="error" class="alert">{{ error }}</p>

    <section class="mcp-hero">
      <div class="mcp-hero-avatar">
        <img v-if="profile?.image_url" :src="profile.image_url" :alt="merchantName" />
        <Store v-else :size="24" />
      </div>
      <div class="mcp-hero-copy">
        <span>AKUN MERCHANT</span>
        <strong>{{ loading ? 'Memuat...' : merchantName }}</strong>
        <small v-if="profile?.aktif" class="mcp-status is-active">Aktif</small>
        <small v-else-if="profile" class="mcp-status">Tidak aktif</small>
      </div>
    </section>

    <section class="mcp-card">
      <h2>Informasi Merchant</h2>
      <div class="mcp-row">
        <Store :size="16" />
        <div>
          <span>Nama merchant</span>
          <strong>{{ profile?.name || '-' }}</strong>
        </div>
      </div>
      <div class="mcp-row">
        <Phone :size="16" />
        <div>
          <span>Telepon merchant</span>
          <strong>{{ profile?.phone || '-' }}</strong>
        </div>
      </div>
      <div class="mcp-row">
        <MapPin :size="16" />
        <div>
          <span>Lokasi</span>
          <strong>{{ profile?.address || '-' }}</strong>
        </div>
      </div>
    </section>

    <section class="mcp-card">
      <h2>Akun Kasir</h2>
      <div class="mcp-row">
        <UserRound :size="16" />
        <div>
          <span>Nama</span>
          <strong>{{ profile?.user?.name || '-' }}</strong>
        </div>
      </div>
      <div class="mcp-row">
        <Mail :size="16" />
        <div>
          <span>Email</span>
          <strong>{{ profile?.user?.email || '-' }}</strong>
        </div>
      </div>
      <div class="mcp-row">
        <Phone :size="16" />
        <div>
          <span>Nomor HP</span>
          <strong>{{ profile?.user?.phone_number || '-' }}</strong>
        </div>
      </div>
    </section>

    <section class="mcp-card">
      <h2>Keamanan</h2>
      <div class="mcp-row">
        <Clock3 :size="16" />
        <div>
          <span>Password terakhir diubah</span>
          <strong>{{ profile?.password_changed_at_label || 'Belum ada catatan' }}</strong>
        </div>
      </div>
      <p v-if="!canChangePassword" class="mcp-cooldown">
        Password bisa diganti lagi mulai <strong>{{ profile?.password_next_change_at_label }}</strong> (batas 2×24 jam).
      </p>
      <RouterLink class="mcp-link-card" to="/merchant/profil/password">
        <span class="mcp-link-icon"><KeyRound :size="18" /></span>
        <span class="mcp-link-copy">
          <strong>Ganti Password</strong>
          <small>Tanpa OTP. Hanya bisa 1× per 2×24 jam dan tercatat untuk admin.</small>
        </span>
        <ChevronRight :size="18" />
      </RouterLink>
    </section>

    <button class="mcp-logout-button" type="button" @click="handleLogout">
      <LogOut :size="17" /> Keluar dari akun merchant
    </button>
  </AppShell>
</template>

<style scoped>
.mcp-logout {
  display: grid;
  width: 36px;
  height: 36px;
  place-items: center;
  border: 0;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.16);
  color: #ffffff;
}

.mcp-hero {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 16px;
  padding: 16px;
  border-radius: 20px;
  background: radial-gradient(circle at 92% 12%, rgba(242, 140, 40, 0.45), transparent 36%),
    linear-gradient(135deg, var(--navy, #002e8a), var(--navy-deep, #001b52));
  color: #ffffff;
}

.mcp-hero-avatar {
  display: grid;
  width: 54px;
  height: 54px;
  flex: 0 0 auto;
  overflow: hidden;
  place-items: center;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.18);
}

.mcp-hero-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.mcp-hero-copy {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.mcp-hero-copy span {
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.08em;
  opacity: 0.78;
}

.mcp-hero-copy strong {
  font-size: 17px;
  line-height: 1.25;
}

.mcp-hero-copy small {
  font-size: 11px;
  opacity: 0.85;
}

.mcp-status {
  width: fit-content;
  padding: 2px 8px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.18);
}

.mcp-status.is-active {
  background: rgba(21, 128, 61, 0.85);
}

.mcp-card {
  margin-bottom: 14px;
  padding: 14px;
  border-radius: 18px;
  background: #ffffff;
  box-shadow: 0 2px 12px rgba(15, 23, 42, 0.06);
}

.mcp-card h2 {
  margin: 0 0 10px;
  color: #0f172a;
  font-size: 14px;
  font-weight: 700;
}

.mcp-row {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 8px 0;
  color: var(--navy, #002e8a);
}

.mcp-row + .mcp-row {
  border-top: 1px solid #f1f5f9;
}

.mcp-row div {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.mcp-row span {
  color: #64748b;
  font-size: 11px;
}

.mcp-row strong {
  color: #0f172a;
  font-size: 13px;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.mcp-cooldown {
  margin: 10px 0 0;
  padding: 10px 12px;
  border-radius: 12px;
  background: #fef3c7;
  color: #92400e;
  font-size: 12px;
  line-height: 1.5;
}

.mcp-link-card {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-top: 12px;
  padding: 12px;
  border-radius: 14px;
  background: #f8fafc;
  color: #0f172a;
  text-decoration: none;
}

.mcp-link-icon {
  display: grid;
  width: 36px;
  height: 36px;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 12px;
  background: rgba(0, 46, 138, 0.1);
  color: var(--navy, #002e8a);
}

.mcp-link-copy {
  display: grid;
  gap: 2px;
  flex: 1;
  min-width: 0;
}

.mcp-link-copy strong {
  font-size: 13px;
}

.mcp-link-copy small {
  color: #64748b;
  font-size: 11px;
  line-height: 1.4;
}

.mcp-logout-button {
  display: inline-flex;
  width: 100%;
  min-height: 44px;
  align-items: center;
  justify-content: center;
  gap: 7px;
  margin-top: 4px;
  border: 1px solid #fecaca;
  border-radius: 12px;
  background: #ffffff;
  color: #b91c1c;
  font-size: 13px;
  font-weight: 600;
}
</style>
