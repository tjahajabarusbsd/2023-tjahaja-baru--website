<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { Check, X } from 'lucide-vue-next'
import { api } from '../lib/api'

const props = defineProps({
  club: { type: Object, required: true },
  officers: { type: Array, default: () => [] },
  officerTotal: { type: Number, default: 0 },
  open: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'submitted'])

const ACTIONS = [
  { id: 'add', label: 'Tambah' },
  { id: 'replace', label: 'Ganti' },
  { id: 'remove', label: 'Cabut' },
]

const ROLES = [
  { id: 'ketua', label: 'Ketua' },
  { id: 'sekretaris', label: 'Sekretaris' },
  { id: 'bendahara', label: 'Bendahara' },
]

const form = reactive({
  action: 'replace',
  role: 'ketua',
  new_name: '',
  new_phone: '',
  reason: '',
  agree: false,
})
const file = ref(null)
const fileInput = ref(null)
const submitting = ref(false)
const error = ref('')
const done = ref(false)
const successMessage = ref('')

const currentOfficer = computed(() => props.officers.find((row) => row.role === form.role) || null)
const currentName = computed(() => currentOfficer.value?.name || '-')
const addBlocked = computed(() => form.action === 'add' && props.officerTotal >= 3)
const roleOccupiedForAdd = computed(() => form.action === 'add' && Boolean(currentOfficer.value))
const needsNewPerson = computed(() => form.action === 'add' || form.action === 'replace')
const canSubmit = computed(() => {
  if (submitting.value || done.value) return false
  if (addBlocked.value || roleOccupiedForAdd.value) return false
  if (!form.role || !form.reason.trim() || !form.agree) return false
  if (needsNewPerson.value && (!form.new_name.trim() || !form.new_phone.trim())) return false
  return true
})

function reset() {
  const firstMissing = ROLES.find((role) => !props.officers.some((row) => row.role === role.id))
  form.action = props.officerTotal >= 3 ? 'replace' : (firstMissing ? 'add' : 'replace')
  form.role = form.action === 'add'
    ? (firstMissing?.id || 'ketua')
    : (props.officers[0]?.role || 'ketua')
  form.new_name = ''
  form.new_phone = ''
  form.reason = ''
  form.agree = false
  file.value = null
  if (fileInput.value) fileInput.value.value = ''
  error.value = ''
  done.value = false
  successMessage.value = ''
}

watch(
  () => props.open,
  (value) => {
    if (value) reset()
  },
)

function chooseAction(action) {
  if (action === 'add' && props.officerTotal >= 3) {
    error.value = 'Admin sudah 3 orang, pilih Ganti.'
    return
  }
  error.value = ''
  form.action = action

  if (action === 'add') {
    const firstMissing = ROLES.find((role) => !props.officers.some((row) => row.role === role.id))
    form.role = firstMissing?.id || 'ketua'
  } else if (!props.officers.some((row) => row.role === form.role)) {
    form.role = props.officers[0]?.role || 'ketua'
  }
}

function onFile(event) {
  const chosen = event.target.files?.[0] || null
  if (chosen && chosen.size > 2 * 1024 * 1024) {
    error.value = 'Ukuran berita acara maksimal 2 MB.'
    file.value = null
    event.target.value = ''
    return
  }
  error.value = ''
  file.value = chosen
}

function close() {
  if (submitting.value) return
  emit('close')
}

async function submit() {
  error.value = ''
  if (addBlocked.value) {
    error.value = 'Admin sudah 3 orang, pilih Ganti.'
    return
  }
  if (roleOccupiedForAdd.value) {
    error.value = `Jabatan ${ROLES.find((role) => role.id === form.role)?.label || form.role} sudah terisi. Pilih Ganti.`
    return
  }
  if (!form.agree) {
    error.value = 'Centang persetujuan pengurus dulu.'
    return
  }
  if (!form.reason.trim()) {
    error.value = 'Alasan perubahan wajib diisi.'
    return
  }
  if (needsNewPerson.value && (!form.new_name.trim() || !form.new_phone.trim())) {
    error.value = 'Nama dan nomor HP akun Theta admin baru wajib diisi.'
    return
  }

  const data = new FormData()
  data.append('action', form.action)
  data.append('role', form.role)
  data.append('reason', form.reason.trim())
  data.append('agree', '1')
  if (needsNewPerson.value) {
    data.append('new_name', form.new_name.trim())
    data.append('new_phone', form.new_phone.trim())
  }
  if (file.value) data.append('berita_acara', file.value)

  submitting.value = true
  try {
    const res = await api(`/community/manage/clubs/${props.club.id}/admin-requests`, {
      method: 'POST',
      body: data,
    })
    successMessage.value = res?.message || 'Pengajuan terkirim.'
    done.value = true
    emit('submitted', res?.data || {})
  } catch (err) {
    error.value = err?.message || 'Pengajuan gagal dikirim.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div v-if="open" class="kom-sheet-backdrop" @click.self="close">
    <div class="kom-sheet kom-review-sheet" role="dialog" aria-modal="true" aria-label="Ajukan perubahan admin klub">
      <div class="kom-sheet-head">
        <div>
          <p class="kom-eyebrow">ADMIN KLUB</p>
          <h2>Ajukan perubahan admin ke Tjahaja Baru</h2>
        </div>
        <button type="button" aria-label="Tutup" :disabled="submitting" @click="close">
          <X :size="18" />
        </button>
      </div>

      <div v-if="done" class="kom-sheet-done">
        <span class="kom-done-icon"><Check :size="26" /></span>
        <strong>Pengajuan terkirim</strong>
        <p>{{ successMessage }} Pantau statusnya di riwayat pengajuan.</p>
        <button type="button" class="kom-submit" @click="close">Selesai</button>
      </div>

      <template v-else>
        <p v-if="error" class="alert">{{ error }}</p>

        <div>
          <span class="kom-section-label">JENIS PERUBAHAN</span>
          <div class="kom-chips">
            <button
              v-for="item in ACTIONS"
              :key="item.id"
              type="button"
              class="kom-chip"
              :class="{ 'is-active': form.action === item.id, 'is-disabled': item.id === 'add' && officerTotal >= 3 }"
              :disabled="item.id === 'add' && officerTotal >= 3"
              @click="chooseAction(item.id)"
            >
              {{ item.label }}
            </button>
          </div>
          <p v-if="officerTotal >= 3" class="kom-note">Admin sudah 3 orang, pilih Ganti.</p>
        </div>

        <label class="kom-review-field">
          <span>Jabatan</span>
          <select v-model="form.role">
            <option v-for="role in ROLES" :key="role.id" :value="role.id">{{ role.label }}</option>
          </select>
        </label>

        <p class="kom-hero-meta">
          Saat ini: <strong>{{ currentName }}</strong>
        </p>

        <template v-if="needsNewPerson">
          <label class="kom-review-field">
            <span>Nama admin baru</span>
            <input v-model="form.new_name" type="text" maxlength="120" placeholder="Nama lengkap" />
          </label>
          <label class="kom-review-field">
            <span>Nomor HP akun Theta</span>
            <input v-model="form.new_phone" type="tel" maxlength="20" placeholder="08xxxxxxxxxx" />
          </label>
        </template>

        <label class="kom-review-field">
          <span>Alasan perubahan</span>
          <textarea
            v-model="form.reason"
            rows="3"
            maxlength="1000"
            placeholder="Misal: hasil rapat anggota tanggal …"
          ></textarea>
          <small>{{ form.reason.length }}/1000</small>
        </label>

        <label class="kom-review-field">
          <span>Berita acara rapat (opsional)</span>
          <input ref="fileInput" type="file" accept=".pdf,.jpg,.jpeg,.png" @change="onFile" />
          <small>PDF/JPG/PNG, maks. 2 MB. Disimpan privat.</small>
        </label>

        <label class="kom-check-line">
          <input v-model="form.agree" type="checkbox" />
          <span>Saya mewakili pengurus menyetujui perubahan ini dan datanya benar.</span>
        </label>

        <button type="button" class="kom-submit" :disabled="!canSubmit" @click="submit">
          {{ submitting ? 'Mengirim...' : 'Kirim ke Tjahaja Baru' }}
        </button>
      </template>
    </div>
  </div>
</template>
