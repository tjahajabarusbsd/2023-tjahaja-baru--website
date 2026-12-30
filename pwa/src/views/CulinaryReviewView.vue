<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { Camera, CheckCircle2, Image as ImageIcon, MapPin, Plus, Trash2, X } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
import PlaceLocationPicker from '../components/PlaceLocationPicker.vue'
import StarRating from '../components/StarRating.vue'
import { api } from '../lib/api'
import { getPosition } from '../lib/geo'

const route = useRoute()
const router = useRouter()

const TYPES = [
  { value: 'kafe', label: 'Kafe' },
  { value: 'resto_padang', label: 'Resto Padang' },
  { value: 'resto_sunda', label: 'Resto Sunda' },
  { value: 'bakery', label: 'Bakery' },
  { value: 'warkop', label: 'Warkop Tradisional' },
  { value: 'oriental', label: 'Oriental' },
  { value: 'bakso_mie', label: 'Bakso & Mie' },
]

const TERMS = [
  'Foto struk wajib: struk asli dari tempat ini, tanggal maksimal 7 hari, nama tempat dan menu terbaca.',
  'Satu struk hanya bisa dipakai satu kali, oleh satu akun.',
  'Satu struk boleh untuk beberapa menu (maks. 5), dipilih dari daftar atau diketik manual, asalkan tercantum di struk. Tiap menu diberi bintang sendiri.',
  'Bila harga di struk berbeda, isi harga sesuai struk. Harga dicocokkan admin sebelum diperbarui.',
  'Ulasan tempat (desain dan suasana, pelayanan, harga) tidak wajib, +10 Point bila lengkap.',
  'Foto makanan tidak wajib, +10 Point per foto.',
  'Point: 50 untuk menu pertama, +10 per menu tambahan. Ikut batas Point harian.',
  'Pemilik atau karyawan tempat makan tidak boleh mengulas tempatnya sendiri. Ulasan palsu dihapus dan Point dibatalkan.',
]

const location = ref(null)
const step = ref(1)
const loadingPlaces = ref(true)
const places = ref([])
const placeMode = ref('pilih')
const placeId = ref(null)
const placeDetail = ref(null)
const menuOptions = ref([])

const manual = reactive({
  name: '',
  address: '',
  type: 'kafe',
  lat: null,
  lng: null,
})
const showMap = ref(false)

const receiptFile = ref(null)
const receiptPreview = ref('')
const receipt = reactive({ date: isoDate(new Date()), total: '', merchant: '', number: '' })

const ratings = reactive({ design: 0, service: 0, price: 0 })
const comment = ref('')

const menus = ref([blankMenu()])
const agree = ref(false)

const submitting = ref(false)
const error = ref('')
const success = ref(null)

const today = isoDate(new Date())
const minDate = isoDate(new Date(Date.now() - 7 * 24 * 60 * 60 * 1000))

const selectedPlace = computed(() => (
  places.value.find((row) => row.id === placeId.value) || placeDetail.value?.place || null
))

const placeRatingsComplete = computed(
  () => ratings.design > 0 && ratings.service > 0 && ratings.price > 0,
)
const placeRatingsPartial = computed(() => {
  const values = [ratings.design, ratings.service, ratings.price]
  return values.some((v) => v > 0) && !values.every((v) => v > 0)
})

const filledMenus = computed(() => menus.value.filter((row) => (
  row.rating > 0 && (row.menu_item_id || row.name.trim())
)))

const photoCount = computed(() => filledMenus.value.filter((row) => row.photo).length)

const estimatedPoints = computed(() => {
  const count = filledMenus.value.length
  if (!count) return 0
  return 50 + 10 * (count - 1) + 10 * photoCount.value + (placeRatingsComplete.value ? 10 : 0)
})

const step1Valid = computed(() => (
  placeMode.value === 'pilih' ? Boolean(placeId.value) : Boolean(manual.name.trim())
))
const step2Valid = computed(() => Boolean(
  receiptFile.value && receipt.date && Number(receipt.total) > 0,
))
const step4Valid = computed(() => filledMenus.value.length >= 1 && !hasIncompleteMenu.value)

const hasIncompleteMenu = computed(() => menus.value.some((row) => {
  const touched = row.menu_item_id || row.name.trim() || row.price !== '' || row.photo
  return touched && row.rating < 1
}))

const canSubmit = computed(() => Boolean(
  step1Valid.value && step2Valid.value && step4Valid.value && agree.value && !placeRatingsPartial.value,
))

function isoDate(value) {
  const date = new Date(value)
  const pad = (n) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

function blankMenu() {
  return {
    menu_item_id: '',
    name: '',
    rating: 0,
    price: '',
    photo: null,
    photoPreview: '',
  }
}

function formatRupiah(value) {
  return `Rp ${Number(value || 0).toLocaleString('id-ID')}`
}

function fmtRating(value) {
  return Number(value || 0).toFixed(1).replace('.', ',')
}

async function loadPlaces() {
  loadingPlaces.value = true
  try {
    const response = await api('/culinary/places', {
      auth: false,
      query: {
        lat: location.value?.lat,
        lng: location.value?.lng,
        sort: 'dekat',
        per_page: 50,
      },
    })
    places.value = Array.isArray(response.data?.items) ? response.data.items : []

    const preset = Number(route.query.place || 0)
    if (preset) {
      const found = places.value.find((row) => row.id === preset)
      if (found) {
        await pilihTempat(found.id)
      } else {
        await pilihTempat(preset)
      }
    }
  } catch {
    places.value = []
  } finally {
    loadingPlaces.value = false
  }
}

async function pilihTempat(id) {
  placeId.value = id
  placeMode.value = 'pilih'
  error.value = ''

  try {
    const response = await api(`/culinary/places/${id}`, {
      auth: false,
      query: { lat: location.value?.lat, lng: location.value?.lng },
    })
    placeDetail.value = response.data
    menuOptions.value = Array.isArray(response.data?.menus) ? response.data.menus : []
  } catch {
    placeDetail.value = null
    menuOptions.value = []
  }

  clearMenus()
}

function clearMenus() {
  menus.value.forEach((row) => {
    if (row.photoPreview) URL.revokeObjectURL(row.photoPreview)
  })
  menus.value = [blankMenu()]
}

function useManualPlace() {
  placeMode.value = 'manual'
  placeId.value = null
  placeDetail.value = null
  menuOptions.value = []
  clearMenus()
}

function usePickedPlace() {
  placeMode.value = 'pilih'
}

function onPlacePicked(payload) {
  manual.lat = payload.lat
  manual.lng = payload.lng
  if (payload.name && !manual.name.trim()) manual.name = payload.name
  showMap.value = false
}

function pilihStruk(event) {
  const file = event.target.files?.[0] || null
  if (!file) return

  if (!file.type.startsWith('image/')) {
    error.value = 'Foto struk harus berupa gambar.'
    return
  }
  if (file.size > 5 * 1024 * 1024) {
    error.value = 'Ukuran foto struk maksimal 5 MB.'
    return
  }

  if (receiptPreview.value) URL.revokeObjectURL(receiptPreview.value)
  receiptFile.value = file
  receiptPreview.value = URL.createObjectURL(file)
  error.value = ''
  event.target.value = ''
}

function hapusStruk() {
  if (receiptPreview.value) URL.revokeObjectURL(receiptPreview.value)
  receiptFile.value = null
  receiptPreview.value = ''
}

function tambahMenu() {
  if (menus.value.length >= 5) return
  menus.value.push(blankMenu())
}

function hapusMenu(index) {
  const row = menus.value[index]
  if (row?.photoPreview) URL.revokeObjectURL(row.photoPreview)
  menus.value.splice(index, 1)
  if (!menus.value.length) menus.value.push(blankMenu())
}

function pilihMenuKatalog(row, value) {
  row.menu_item_id = value
  if (value) {
    const option = menuOptions.value.find((menu) => String(menu.id) === String(value))
    row.name = option?.menu_name || ''
    if (!row.price && option?.price) row.price = String(option.price)
  }
}

function pilihFotoMenu(row, event) {
  const file = event.target.files?.[0] || null
  if (!file) return

  if (!file.type.startsWith('image/')) {
    error.value = 'Foto makanan harus berupa gambar.'
    return
  }
  if (file.size > 3 * 1024 * 1024) {
    error.value = 'Ukuran foto makanan maksimal 3 MB.'
    return
  }

  if (row.photoPreview) URL.revokeObjectURL(row.photoPreview)
  row.photo = file
  row.photoPreview = URL.createObjectURL(file)
  error.value = ''
  event.target.value = ''
}

function hapusFotoMenu(row) {
  if (row.photoPreview) URL.revokeObjectURL(row.photoPreview)
  row.photo = null
  row.photoPreview = ''
}

function lanjut() {
  error.value = ''

  if (step.value === 1) {
    if (!step1Valid.value) {
      error.value = placeMode.value === 'pilih'
        ? 'Pilih tempat makan terlebih dahulu.'
        : 'Isi nama tempat makan baru.'
      return
    }
  }

  if (step.value === 2) {
    if (!receiptFile.value) {
      error.value = 'Foto struk wajib diunggah.'
      return
    }
    if (!receipt.date) {
      error.value = 'Tanggal struk wajib diisi.'
      return
    }
    if (Number(receipt.total) <= 0) {
      error.value = 'Total belanja di struk wajib diisi.'
      return
    }
  }

  if (step.value === 3 && placeRatingsPartial.value) {
    error.value = 'Lengkapi ketiga aspek tempat, atau kosongkan semuanya.'
    return
  }

  step.value = Math.min(4, step.value + 1)
}

function kembali() {
  error.value = ''
  step.value = Math.max(1, step.value - 1)
}

async function kirim() {
  error.value = ''

  if (!canSubmit.value || submitting.value) {
    if (!filledMenus.value.length) error.value = 'Minimal satu menu wajib diulas.'
    else if (hasIncompleteMenu.value) error.value = 'Setiap menu yang diisi wajib diberi bintang.'
    else if (!agree.value) error.value = 'Centang pernyataan kejujuran ulasan.'
    return
  }

  submitting.value = true

  try {
    const body = new FormData()

    if (placeMode.value === 'manual') {
      body.append('place_name', manual.name.trim())
      body.append('place_type', manual.type)
      if (manual.address.trim()) body.append('place_address', manual.address.trim())
      if (manual.lat !== null && manual.lng !== null) {
        body.append('place_lat', String(manual.lat))
        body.append('place_lng', String(manual.lng))
      }
    } else {
      body.append('place_id', String(placeId.value))
    }

    body.append('receipt', receiptFile.value)
    body.append('receipt_date', receipt.date)
    body.append('receipt_total', String(Number(receipt.total)))

    const merchant = receipt.merchant.trim()
      || selectedPlace.value?.name
      || manual.name.trim()
    if (merchant) body.append('receipt_merchant', merchant)
    if (receipt.number.trim()) body.append('receipt_number', receipt.number.trim())

    if (placeRatingsComplete.value) {
      body.append('place_ratings[design]', String(ratings.design))
      body.append('place_ratings[service]', String(ratings.service))
      body.append('place_ratings[price]', String(ratings.price))
    }

    if (comment.value.trim()) body.append('comment', comment.value.trim())

    filledMenus.value.forEach((row, index) => {
      if (row.menu_item_id) body.append(`menus[${index}][menu_item_id]`, String(row.menu_item_id))
      else body.append(`menus[${index}][name]`, row.name.trim())
      body.append(`menus[${index}][rating]`, String(row.rating))
      if (row.price !== '') body.append(`menus[${index}][price]`, String(Number(row.price)))
      if (row.photo) body.append(`menus[${index}][photo]`, row.photo)
    })

    body.append('agree', '1')

    const response = await api('/culinary/reviews', { method: 'POST', body })
    success.value = response.data
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } catch (err) {
    const firstError = err?.payload?.errors ? Object.values(err.payload.errors)[0]?.[0] : ''
    error.value = firstError || err?.message || 'Ulasan gagal dikirim. Coba lagi.'
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } finally {
    submitting.value = false
  }
}

function ulang() {
  success.value = null
  step.value = 1
  placeId.value = null
  placeDetail.value = null
  menuOptions.value = []
  manual.name = ''
  manual.address = ''
  manual.lat = null
  manual.lng = null
  hapusStruk()
  receipt.date = today
  receipt.total = ''
  receipt.merchant = ''
  receipt.number = ''
  ratings.design = 0
  ratings.service = 0
  ratings.price = 0
  comment.value = ''
  clearMenus()
  agree.value = false
  error.value = ''
}

onMounted(async () => {
  location.value = await getPosition()
  await loadPlaces()
})

onBeforeUnmount(() => {
  if (receiptPreview.value) URL.revokeObjectURL(receiptPreview.value)
  menus.value.forEach((row) => {
    if (row.photoPreview) URL.revokeObjectURL(row.photoPreview)
  })
})
</script>

<template>
  <AppShell role="consumer" title="Ulas Menu" subtitle="Ulasan berstruk, Point setelah dicek admin" hide-nav>
    <p v-if="error" class="alert">{{ error }}</p>

    <div v-if="success" class="review-success">
      <span class="review-success-icon"><CheckCircle2 :size="30" /></span>
      <h2>Ulasan terkirim</h2>
      <p>
        Ulasan untuk <strong>{{ success.place?.name }}</strong> sedang dicek admin.
        Estimasi <strong>{{ success.estimated_points }} Point</strong> masuk setelah disetujui.
      </p>
      <p v-if="success.place && success.place.is_verified === false" class="review-muted">
        Tempat ini masih menunggu verifikasi admin, jadi belum tampil di daftar umum.
      </p>
      <div class="review-success-actions">
        <RouterLink class="theta-primary-button" to="/account/ulasan-kuliner">Lihat ulasan saya</RouterLink>
        <RouterLink class="theta-outline-button" to="/consumer/kuliner">Kembali ke Kuliner</RouterLink>
      </div>
      <button type="button" class="review-link" @click="ulang">Ulas menu lain</button>
    </div>

    <template v-else>
      <ol class="review-steps">
        <li v-for="n in 4" :key="n" :class="{ active: step === n, done: step > n }">
          <span>{{ n }}</span>
        </li>
      </ol>

      <!-- Langkah 1: tempat -->
      <section v-show="step === 1" class="review-card">
        <h2>1. Tempat makan</h2>
        <p class="review-muted">Pilih tempat dari daftar terdekat, atau tambahkan tempat baru.</p>

        <div class="theta-segmented review-mode">
          <button type="button" :class="{ active: placeMode === 'pilih' }" @click="usePickedPlace">Dari daftar</button>
          <button type="button" :class="{ active: placeMode === 'manual' }" @click="useManualPlace">Tambah tempat</button>
        </div>

        <template v-if="placeMode === 'pilih'">
          <div v-if="loadingPlaces" class="theta-loading">Memuat tempat terdekat...</div>
          <div v-else-if="!places.length" class="review-empty">
            Belum ada tempat di sekitar. Gunakan tab "Tambah tempat".
          </div>
          <div v-else class="review-place-list">
            <button
              v-for="place in places"
              :key="place.id"
              type="button"
              class="review-place"
              :class="{ selected: placeId === place.id }"
              @click="pilihTempat(place.id)"
            >
              <span class="review-place-avatar" :style="{ background: place.color }">{{ place.initial }}</span>
              <span class="review-place-body">
                <strong>{{ place.name }}</strong>
                <span>{{ [place.type_label, place.distance_km !== null ? `${fmtRating(place.distance_km)} km` : ''].filter(Boolean).join(' · ') }}</span>
              </span>
              <span class="review-place-rating">★ {{ fmtRating(place.rating) }}</span>
            </button>
          </div>
        </template>

        <template v-else>
          <label class="review-field">
            <span>Nama tempat*</span>
            <input v-model="manual.name" type="text" maxlength="150" placeholder="Contoh: Warung Kopi Pak Ali">
          </label>
          <label class="review-field">
            <span>Alamat / patokan</span>
            <input v-model="manual.address" type="text" maxlength="255" placeholder="Contoh: Jl. Veteran No. 12">
          </label>
          <div class="review-field">
            <span>Jenis tempat*</span>
            <div class="review-type-row">
              <button
                v-for="type in TYPES"
                :key="type.value"
                type="button"
                class="store-chip"
                :class="{ active: manual.type === type.value }"
                @click="manual.type = type.value"
              >{{ type.label }}</button>
            </div>
          </div>
          <button type="button" class="theta-outline-button review-map-button" @click="showMap = true">
            <MapPin :size="15" />
            {{ manual.lat !== null ? 'Ubah titik lokasi' : 'Atur titik lokasi (opsional)' }}
          </button>
          <p v-if="manual.lat !== null" class="review-muted">
            Titik tersimpan: {{ manual.lat }}, {{ manual.lng }}. Jarak akan dihitung otomatis.
          </p>
          <p v-else class="review-muted">
            Tanpa titik lokasi, jarak dikosongkan dan tempat menunggu verifikasi admin.
          </p>
        </template>
      </section>

      <!-- Langkah 2: struk -->
      <section v-show="step === 2" class="review-card">
        <h2>2. Foto struk</h2>
        <p class="review-muted">Struk asli, maksimal 7 hari. Tanggal, nama tempat, dan nominal harus terbaca.</p>

        <div class="review-receipt">
          <img v-if="receiptPreview" :src="receiptPreview" alt="Pratinjau struk">
          <div v-else class="review-receipt-empty">
            <Camera :size="26" />
            <span>Belum ada foto struk</span>
          </div>
        </div>

        <div class="review-receipt-actions">
          <label class="theta-outline-button review-file-button" title="Buka kamera">
            <Camera :size="15" /> Ambil foto
            <input type="file" accept="image/*" capture="environment" @change="pilihStruk">
          </label>
          <label class="theta-outline-button review-file-button" title="Pilih dari galeri">
            <ImageIcon :size="15" /> Galeri
            <input type="file" accept="image/*" @change="pilihStruk">
          </label>
          <button v-if="receiptFile" type="button" class="review-icon-button" aria-label="Hapus foto struk" @click="hapusStruk">
            <X :size="16" />
          </button>
        </div>

        <div class="review-grid-2">
          <label class="review-field">
            <span>Tanggal struk*</span>
            <input v-model="receipt.date" type="date" :min="minDate" :max="today">
          </label>
          <label class="review-field">
            <span>Total belanja (Rp)*</span>
            <input v-model="receipt.total" type="number" min="1" inputmode="numeric" placeholder="52000">
          </label>
        </div>

        <label class="review-field">
          <span>Nama tempat di struk (opsional)</span>
          <input v-model="receipt.merchant" type="text" maxlength="150" placeholder="Otomatis memakai nama tempat">
        </label>

        <label class="review-field">
          <span>Nomor struk (opsional)</span>
          <input v-model="receipt.number" type="text" maxlength="60" placeholder="Contoh: INV-00123 / 2431001">
        </label>
      </section>

      <!-- Langkah 3: ulasan tempat -->
      <section v-show="step === 3" class="review-card">
        <h2>3. Ulasan tempat <span class="review-optional">opsional</span></h2>
        <p class="review-muted">Isi ketiganya untuk mendapat +10 Point. Kosongkan semua bila tidak ingin menilai tempat.</p>

        <div class="review-aspect">
          <span>Desain &amp; suasana</span>
          <StarRating v-model="ratings.design" label="Desain dan suasana" />
        </div>
        <div class="review-aspect">
          <span>Pelayanan</span>
          <StarRating v-model="ratings.service" label="Pelayanan" />
        </div>
        <div class="review-aspect">
          <span>Harga</span>
          <StarRating v-model="ratings.price" label="Harga" />
        </div>

        <label class="review-field">
          <span>Komentar (opsional)</span>
          <textarea v-model="comment" rows="3" maxlength="500" placeholder="Rasa, porsi, pelayanan, atau suasana tempat."></textarea>
        </label>
      </section>

      <!-- Langkah 4: menu -->
      <section v-show="step === 4" class="review-card">
        <h2>4. Menu yang diulas</h2>
        <p class="review-muted">Maksimal 5 menu dari struk yang sama. Setiap menu wajib diberi bintang.</p>

        <div v-for="(row, index) in menus" :key="index" class="review-menu">
          <div class="review-menu-head">
            <strong>Menu {{ index + 1 }}</strong>
            <button v-if="menus.length > 1" type="button" class="review-icon-button" aria-label="Hapus menu" @click="hapusMenu(index)">
              <Trash2 :size="15" />
            </button>
          </div>

          <label v-if="menuOptions.length" class="review-field">
            <span>Pilih menu</span>
            <select :value="row.menu_item_id" @change="pilihMenuKatalog(row, $event.target.value)">
              <option value="">Ketik menu manual</option>
              <option v-for="menu in menuOptions" :key="menu.id" :value="menu.id">
                {{ menu.menu_name }}{{ menu.price ? ` · ${menu.price_text}` : '' }}
              </option>
            </select>
          </label>

          <label v-if="!row.menu_item_id" class="review-field">
            <span>Nama menu*</span>
            <input v-model="row.name" type="text" maxlength="150" placeholder="Sesuai yang tertulis di struk">
          </label>

          <div class="review-aspect">
            <span>Bintang menu*</span>
            <StarRating v-model="row.rating" :size="24" :label="`Bintang menu ${index + 1}`" />
          </div>

          <label class="review-field">
            <span>Harga di struk (opsional)</span>
            <input v-model="row.price" type="number" min="0" inputmode="numeric" placeholder="Contoh: 25000">
          </label>

          <div class="review-menu-photo">
            <img v-if="row.photoPreview" :src="row.photoPreview" :alt="row.name || 'Foto makanan'">
            <div v-else class="review-menu-photo-empty"><Camera :size="18" /></div>
            <div class="review-menu-photo-actions">
              <label class="theta-outline-button review-file-button" title="Buka kamera">
                <Camera :size="14" /> Ambil
                <input type="file" accept="image/*" capture="environment" @change="pilihFotoMenu(row, $event)">
              </label>
              <label class="theta-outline-button review-file-button" title="Pilih dari galeri">
                <ImageIcon :size="14" /> Galeri
                <input type="file" accept="image/*" @change="pilihFotoMenu(row, $event)">
              </label>
              <button v-if="row.photo" type="button" class="review-icon-button" aria-label="Hapus foto makanan" @click="hapusFotoMenu(row)">
                <X :size="15" />
              </button>
            </div>
          </div>
        </div>

        <button type="button" class="theta-outline-button review-add-menu" :disabled="menus.length >= 5" @click="tambahMenu">
          <Plus :size="15" /> Tambah menu ({{ menus.length }}/5)
        </button>

        <div class="review-points">
          <div>
            <span>Estimasi Point</span>
            <strong>{{ estimatedPoints }}</strong>
          </div>
          <p>50 menu pertama + 10 menu tambahan + 10 per foto + 10 ulasan tempat.</p>
        </div>

        <div class="review-terms">
          <strong>Ketentuan ulasan</strong>
          <ol>
            <li v-for="(term, index) in TERMS" :key="index">{{ term }}</li>
          </ol>
        </div>

        <label class="review-agree">
          <input v-model="agree" type="checkbox">
          <span>Saya mengulas jujur sesuai struk dan memahami ulasan palsu dihapus serta Point dibatalkan.</span>
        </label>
      </section>

      <div class="review-nav">
        <button v-if="step > 1" type="button" class="theta-outline-button" @click="kembali">Kembali</button>
        <button v-if="step < 4" type="button" class="theta-primary-button" @click="lanjut">Lanjut</button>
        <button
          v-else
          type="button"
          class="theta-primary-button"
          :disabled="!canSubmit || submitting"
          @click="kirim"
        >{{ submitting ? 'Mengirim...' : 'Kirim ulasan' }}</button>
      </div>
    </template>

    <PlaceLocationPicker
      v-if="showMap"
      :initial-lat="manual.lat"
      :initial-lng="manual.lng"
      :initial-name="manual.name"
      @close="showMap = false"
      @select="onPlacePicked"
    />
  </AppShell>
</template>

<style scoped>
.review-steps {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 26px;
  margin: 4px 0 14px;
  padding: 0;
  list-style: none;
}

.review-steps li {
  position: relative;
  display: grid;
  width: 26px;
  height: 26px;
  place-items: center;
  border-radius: 50%;
  background: #e3e6eb;
  color: var(--muted);
  font-size: 11.5px;
  font-weight: 700;
}

.review-steps li:not(:last-child)::after {
  content: '';
  position: absolute;
  top: 50%;
  left: 26px;
  width: 26px;
  height: 2px;
  background: #e3e6eb;
}

.review-steps li.done {
  background: var(--success);
  color: #fff;
}

.review-steps li.done::after {
  background: var(--success);
}

.review-steps li.active {
  background: var(--navy);
  color: #fff;
}

.review-card {
  padding: 14px;
  border: 1px solid var(--line);
  border-radius: 18px;
  background: #fff;
}

.review-card h2 {
  margin: 0 0 2px;
  font-size: 15px;
  font-weight: 800;
}

.review-optional {
  color: var(--muted);
  font-size: 10.5px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.4px;
}

.review-muted {
  margin: 2px 0 10px;
  color: var(--muted);
  font-size: 11.5px;
  line-height: 1.5;
}

.review-mode {
  margin-bottom: 12px;
}

.review-place-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.review-place {
  display: flex;
  width: 100%;
  align-items: center;
  gap: 10px;
  padding: 9px 10px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: #fff;
  text-align: left;
}

.review-place.selected {
  border-color: var(--navy);
  background: var(--navy-soft);
}

.review-place-avatar {
  display: grid;
  width: 38px;
  height: 38px;
  flex: 0 0 auto;
  place-items: center;
  border-radius: 12px;
  color: #fff;
  font-size: 13px;
  font-weight: 800;
}

.review-place-body {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 1px;
}

.review-place-body strong {
  font-size: 13px;
  font-weight: 700;
}

.review-place-body span {
  color: var(--muted);
  font-size: 11px;
}

.review-place-rating {
  color: #c25e0a;
  font-size: 12.5px;
  font-weight: 800;
}

.review-empty {
  padding: 12px;
  border: 1px dashed var(--line);
  border-radius: 12px;
  color: var(--muted);
  font-size: 12px;
}

.review-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin-bottom: 10px;
}

.review-field > span {
  color: var(--muted);
  font-size: 11px;
  font-weight: 600;
}

.review-field input,
.review-field select,
.review-field textarea {
  width: 100%;
  padding: 10px 12px;
  border: 1px solid var(--line);
  border-radius: 11px;
  background: #fff;
  color: var(--text);
  font-family: inherit;
  font-size: 13px;
}

.review-field textarea {
  resize: vertical;
}

.review-type-row {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.review-map-button {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  width: 100%;
  justify-content: center;
}

.review-grid-2 {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
}

.review-receipt {
  display: grid;
  height: 150px;
  place-items: center;
  overflow: hidden;
  border: 1px dashed var(--line);
  border-radius: 14px;
  background: #f8fafc;
}

.review-receipt img {
  width: 100%;
  height: 100%;
  object-fit: contain;
}

.review-receipt-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  color: var(--muted);
  font-size: 11.5px;
}

.review-receipt-actions {
  display: flex;
  gap: 8px;
  margin: 10px 0;
}

.review-file-button {
  position: relative;
  overflow: hidden;
  flex: 1;
  text-align: center;
  cursor: pointer;
}

.review-file-button input {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
}

.review-icon-button {
  display: grid;
  width: 34px;
  height: 34px;
  flex: 0 0 auto;
  place-items: center;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: #fff;
  color: var(--danger);
}

.review-aspect {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 8px 0;
  border-bottom: 1px solid #eef1f5;
  font-size: 12.5px;
}

.review-aspect:last-of-type {
  border-bottom: 0;
}

.review-menu {
  margin-bottom: 12px;
  padding: 10px;
  border: 1px solid var(--line);
  border-radius: 14px;
  background: #fbfcfe;
}

.review-menu-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 6px;
}

.review-menu-head strong {
  font-size: 12px;
  font-weight: 800;
}

.review-menu-photo {
  display: flex;
  align-items: center;
  gap: 10px;
}

.review-menu-photo img,
.review-menu-photo-empty {
  width: 54px;
  height: 54px;
  flex: 0 0 auto;
  border-radius: 12px;
  object-fit: cover;
}

.review-menu-photo-empty {
  display: grid;
  place-items: center;
  border: 1px dashed var(--line);
  background: #fff;
  color: var(--muted);
}

.review-menu-photo-actions {
  display: flex;
  flex: 1;
  gap: 8px;
}

.review-menu-photo-actions .review-file-button {
  padding: 0 8px;
  gap: 4px;
  font-size: 12px;
}

.review-menu-photo-actions .review-file-button svg {
  flex-shrink: 0;
}

.review-add-menu {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  width: 100%;
}

.review-points {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-top: 12px;
  padding: 10px 12px;
  border-radius: 12px;
  background: var(--accent-soft);
}

.review-points > div {
  display: flex;
  flex-direction: column;
}

.review-points span {
  color: #8a4b0b;
  font-size: 10.5px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.4px;
}

.review-points strong {
  color: #8a4b0b;
  font-size: 20px;
  font-weight: 800;
}

.review-points p {
  margin: 0;
  color: #8a4b0b;
  font-size: 10.5px;
  line-height: 1.4;
  text-align: right;
}

.review-terms {
  margin-top: 12px;
  padding: 10px 12px;
  border: 1px solid var(--line);
  border-radius: 12px;
}

.review-terms strong {
  font-size: 12px;
  font-weight: 800;
}

.review-terms ol {
  margin: 6px 0 0;
  padding-left: 16px;
  color: var(--muted);
  font-size: 10.5px;
  line-height: 1.55;
}

.review-agree {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin-top: 12px;
  color: var(--text);
  font-size: 11.5px;
  line-height: 1.5;
}

.review-agree input {
  margin-top: 2px;
  flex: 0 0 auto;
}

.review-nav {
  display: flex;
  gap: 8px;
  margin-top: 12px;
}

.review-nav button {
  flex: 1;
}

.review-success {
  padding: 22px 16px;
  border: 1px solid var(--line);
  border-radius: 20px;
  background: #fff;
  text-align: center;
}

.review-success-icon {
  display: grid;
  width: 58px;
  height: 58px;
  margin: 0 auto 10px;
  place-items: center;
  border-radius: 50%;
  background: #e4f3eb;
  color: var(--success);
}

.review-success h2 {
  margin: 0 0 6px;
  font-size: 17px;
  font-weight: 800;
}

.review-success p {
  margin: 0 0 12px;
  color: var(--muted);
  font-size: 12.5px;
  line-height: 1.55;
}

.review-success-actions {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.review-link {
  margin-top: 12px;
  border: 0;
  background: transparent;
  color: var(--navy);
  font-size: 12px;
  font-weight: 700;
  text-decoration: underline;
}
</style>
