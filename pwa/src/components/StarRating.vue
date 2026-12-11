<script setup>
const props = defineProps({
  modelValue: { type: Number, default: 0 },
  label: { type: String, default: 'Beri bintang' },
  size: { type: Number, default: 22 },
})

const emit = defineEmits(['update:modelValue'])

function pilih(nilai) {
  emit('update:modelValue', nilai === props.modelValue ? 0 : nilai)
}
</script>

<template>
  <div class="star-rating" role="radiogroup" :aria-label="label">
    <button
      v-for="n in 5"
      :key="n"
      type="button"
      class="star"
      :class="{ on: n <= modelValue }"
      :style="{ fontSize: `${size}px` }"
      role="radio"
      :aria-checked="n === modelValue"
      :aria-label="`${n} bintang`"
      @click="pilih(n)"
    >★</button>
  </div>
</template>

<style scoped>
.star-rating {
  display: inline-flex;
  gap: 2px;
}

.star {
  padding: 0 1px;
  border: 0;
  background: transparent;
  color: #d6dbe3;
  line-height: 1;
  cursor: pointer;
}

.star.on {
  color: var(--accent);
}
</style>
