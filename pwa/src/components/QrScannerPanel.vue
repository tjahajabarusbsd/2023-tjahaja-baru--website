<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import QrScanner from 'qr-scanner'

const emit = defineEmits(['scan'])
const video = ref(null)
const scanning = ref(false)
const error = ref('')
const manualCode = ref('')
const processing = ref(false)

let scanner = null

function cameraErrorMessage(err) {
  const name = err?.name || ''
  if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
    return 'Izin kamera ditolak. Aktifkan izin kamera untuk situs ini di pengaturan browser.'
  }
  if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
    return 'Kamera tidak ditemukan di perangkat ini.'
  }
  if (name === 'NotReadableError' || name === 'TrackStartError') {
    return 'Kamera sedang dipakai aplikasi lain. Tutup aplikasi tersebut lalu coba lagi.'
  }
  if (!window.isSecureContext) {
    return 'Kamera hanya bisa dipakai lewat HTTPS atau localhost.'
  }
  return 'Kamera tidak bisa dibuka. Coba izinkan kamera atau gunakan input manual.'
}

async function start() {
  error.value = ''
  if (!navigator.mediaDevices?.getUserMedia) {
    error.value = 'Browser ini tidak mendukung akses kamera.'
    return
  }

  try {
    if (!scanner) {
      scanner = new QrScanner(video.value, handleResult, {
        preferredCamera: 'environment',
        highlightScanRegion: true,
        highlightCodeOutline: true,
        maxScansPerSecond: 5,
        returnDetailedScanResult: true,
      })
    }
    await scanner.start()
    scanning.value = true
  } catch (err) {
    scanning.value = false
    error.value = cameraErrorMessage(err)
  }
}

async function stop() {
  try {
    await scanner?.stop()
  } finally {
    scanning.value = false
  }
}

function handleResult(result) {
  const code = typeof result === 'string' ? result : result?.data
  if (!code || processing.value) return

  processing.value = true
  stop().finally(() => {
    emit('scan', code)
    processing.value = false
  })
}

function submitManual() {
  const code = manualCode.value.trim()
  if (!code) return
  manualCode.value = ''
  emit('scan', code)
}

function reset() {
  error.value = ''
  start()
}

onMounted(() => {
  if (!window.isSecureContext) {
    error.value = 'Kamera hanya bisa dipakai lewat HTTPS atau localhost.'
  }
})

onBeforeUnmount(() => {
  scanner?.destroy()
  scanner = null
})

defineExpose({ start, stop, reset })
</script>

<template>
  <div class="scanner-card">
    <div class="scanner-stage">
      <video ref="video" playsinline muted></video>
      <div v-if="scanning" class="scan-frame" aria-hidden="true"></div>
      <div v-if="!scanning" class="scanner-idle">
        <div>
          <strong>Kamera belum aktif</strong>
          <p>Tekan tombol di bawah untuk mulai memindai QR.</p>
        </div>
      </div>
    </div>

    <div class="scanner-actions">
      <button v-if="!scanning" class="button" type="button" @click="start">Aktifkan Kamera</button>
      <button v-else class="button button-light" type="button" @click="stop">Hentikan Kamera</button>
    </div>
  </div>

  <p v-if="error" class="alert">{{ error }}</p>

  <form class="manual-box" @submit.prevent="submitManual">
    <label for="manual-code">Atau masukkan kode manual</label>
    <div class="manual-row">
      <input id="manual-code" v-model="manualCode" autocomplete="off" placeholder="Kode QR / voucher" />
      <button class="button button-ghost" type="submit">Kirim</button>
    </div>
  </form>
</template>
