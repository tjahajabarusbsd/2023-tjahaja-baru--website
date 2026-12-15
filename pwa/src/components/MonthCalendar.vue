<script setup>
import { computed, ref, watch } from 'vue'
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'
import { MONTHS_ID, WEEKDAYS_ID, daysBetween, isoDate, parseIso } from '../lib/community'

const props = defineProps({
  start: { type: String, default: '' },
  end: { type: String, default: '' },
  min: { type: String, default: '' },
})

const emit = defineEmits(['update:start', 'update:end'])

const viewYear = ref(0)
const viewMonth = ref(0)

function seedView() {
  const base = props.start || props.min || isoDate(new Date())
  const date = parseIso(base)
  viewYear.value = date.getFullYear()
  viewMonth.value = date.getMonth()
}

watch(() => props.min, seedView, { immediate: true })

const monthLabel = computed(() => `${MONTHS_ID[viewMonth.value]} ${viewYear.value}`)

const canPrev = computed(() => {
  const minDate = parseIso(props.min || isoDate(new Date()))
  return viewYear.value > minDate.getFullYear()
    || (viewYear.value === minDate.getFullYear() && viewMonth.value > minDate.getMonth())
})

function shift(delta) {
  let m = viewMonth.value + delta
  let y = viewYear.value

  if (m < 0) { m = 11; y -= 1 }
  if (m > 11) { m = 0; y += 1 }

  viewMonth.value = m
  viewYear.value = y
}

const cells = computed(() => {
  const first = new Date(viewYear.value, viewMonth.value, 1)
  const offset = (first.getDay() + 6) % 7
  const total = new Date(viewYear.value, viewMonth.value + 1, 0).getDate()
  const list = []

  for (let i = 0; i < offset; i += 1) list.push(null)

  for (let day = 1; day <= total; day += 1) {
    const iso = isoDate(new Date(viewYear.value, viewMonth.value, day))
    list.push({
      day,
      iso,
      disabled: Boolean(props.min) && iso < props.min,
      isStart: iso === props.start,
      isEnd: iso === props.end && props.end !== props.start,
      inRange: Boolean(props.start && props.end) && iso > props.start && iso < props.end,
      single: iso === props.start && props.end === props.start,
    })
  }

  return list
})

function pick(cell) {
  if (!cell || cell.disabled) return

  if (!props.start || (props.start && props.end && props.end !== props.start) || cell.iso < props.start) {
    emit('update:start', cell.iso)
    emit('update:end', cell.iso)
    return
  }

  if (cell.iso === props.start) {
    emit('update:end', cell.iso)
    return
  }

  emit('update:end', cell.iso)
}

const rangeText = computed(() => {
  if (!props.start) return 'Pilih tanggal mulai'

  const days = props.end ? daysBetween(props.start, props.end) : 1
  const from = new Date(parseIso(props.start)).toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' })
  const to = new Date(parseIso(props.end || props.start)).toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' })

  const label = props.end && props.end !== props.start ? `${from} – ${to}` : from
  return `${label.toUpperCase()} · ${days} hari`
})
</script>

<template>
  <div class="kom-cal">
    <div class="kom-cal-head">
      <button type="button" :disabled="!canPrev" aria-label="Bulan sebelumnya" @click="shift(-1)">
        <ChevronLeft :size="18" />
      </button>
      <strong>{{ monthLabel }}</strong>
      <button type="button" aria-label="Bulan berikutnya" @click="shift(1)">
        <ChevronRight :size="18" />
      </button>
    </div>

    <div class="kom-cal-grid kom-cal-week">
      <span v-for="day in WEEKDAYS_ID" :key="day">{{ day }}</span>
    </div>

    <div class="kom-cal-grid">
      <template v-for="(cell, index) in cells" :key="index">
        <span v-if="!cell" class="kom-cal-empty"></span>
        <button
          v-else
          type="button"
          class="kom-cal-day"
          :class="{
            'is-start': cell.isStart,
            'is-end': cell.isEnd,
            'is-single': cell.single,
            'in-range': cell.inRange,
          }"
          :disabled="cell.disabled"
          @click="pick(cell)"
        >
          {{ cell.day }}
        </button>
      </template>
    </div>

    <p class="kom-cal-label">{{ rangeText }}</p>
  </div>
</template>
