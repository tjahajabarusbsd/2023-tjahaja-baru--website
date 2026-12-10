<script setup>
// Ikon motorbike dari Tabler Icons (MIT) — lucide tidak punya ikon motor.
defineProps({
  size: { type: [Number, String], default: 22 },
  strokeWidth: { type: [Number, String], default: 1.9 },
})
</script>

<template>
  <svg
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    :stroke-width="strokeWidth"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
  >
    <path d="M2 16a3 3 0 1 0 6 0a3 3 0 1 0 -6 0" />
    <path d="M16 16a3 3 0 1 0 6 0a3 3 0 1 0 -6 0" />
    <path d="M7.5 14h5l4 -4h-10.5m1.5 4l4 -4" />
    <path d="M13 6h2l1.5 3l2 4" />
  </svg>
</template>
