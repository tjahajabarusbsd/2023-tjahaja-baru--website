<script setup>
import { computed, onMounted, ref } from 'vue'
import { BellRing, CheckCircle2, Smartphone } from 'lucide-vue-next'
import { enablePushNotifications, getPushState } from '../lib/push'

const pushState = ref('loading')
const enabling = ref(false)
const message = ref('')

const title = computed(() => {
  switch (pushState.value) {
    case 'enabled':
      return 'Notifikasi aktif'
    case 'denied':
      return 'Notifikasi diblokir'
    case 'needs-install':
      return 'Pasang THETA untuk notifikasi'
    case 'unsupported':
      return 'Notifikasi belum didukung'
    default:
      return 'Aktifkan notifikasi'
  }
})

const description = computed(() => {
  switch (pushState.value) {
    case 'enabled':
      return 'Pengingat servis dan status booking/order akan dikirim ke perangkat ini.'
    case 'denied':
      return 'Izinkan notifikasi lewat pengaturan browser/situs, lalu muat ulang halaman ini.'
    case 'needs-install':
      return 'Di iPhone/iPad, notifikasi hanya bisa setelah THETA dipasang ke layar utama.'
    case 'unsupported':
      return 'Browser ini belum mendukung Web Push. Gunakan Chrome/Edge/Safari terbaru.'
    default:
      return 'Terima pengingat servis dan info status booking/order tanpa membuka aplikasi.'
  }
})

const canEnable = computed(() => pushState.value === 'default')

async function refresh() {
  const result = await getPushState()
  pushState.value = result.state || 'default'
}

async function enable() {
  if (enabling.value) return
  enabling.value = true
  message.value = ''

  try {
    const result = await enablePushNotifications()

    if (result.ok) {
      pushState.value = 'enabled'
    } else {
      message.value = result.message || 'Gagal mengaktifkan notifikasi.'
      if (result.state) pushState.value = result.state
    }
  } finally {
    enabling.value = false
  }
}

onMounted(refresh)
</script>

<template>
  <section
    v-if="pushState !== 'loading'"
    class="push-banner"
    :class="`is-${pushState}`"
    aria-live="polite"
  >
    <span class="push-banner-icon">
      <CheckCircle2 v-if="pushState === 'enabled'" :size="18" />
      <Smartphone v-else-if="pushState === 'needs-install'" :size="18" />
      <BellRing v-else :size="18" />
    </span>
    <div class="push-banner-copy">
      <strong>{{ title }}</strong>
      <span>{{ message || description }}</span>
    </div>
    <button
      v-if="canEnable"
      class="push-banner-action"
      type="button"
      :disabled="enabling"
      @click="enable"
    >
      {{ enabling ? 'Memproses...' : 'Aktifkan' }}
    </button>
  </section>
</template>
