<script setup>
import { ArrowLeft } from 'lucide-vue-next'
import { useRouter } from 'vue-router'

const props = defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
  showBack: { type: Boolean, default: true },
})

const router = useRouter()

function goBack() {
  if (window.history.length > 1) router.back()
  else router.push('/')
}
</script>

<template>
  <header class="theta-page-header" :class="{ 'has-back': showBack }">
    <span class="theta-header-ring" aria-hidden="true"></span>
    <div class="theta-header-inner">
      <button v-if="showBack" class="theta-header-back" type="button" aria-label="Kembali" @click="goBack">
        <ArrowLeft :size="18" :stroke-width="2.2" />
      </button>
      <div class="theta-header-copy">
        <h1>{{ title }}</h1>
        <p v-if="subtitle">{{ subtitle }}</p>
      </div>
      <div v-if="$slots.trailing" class="theta-header-trailing">
        <slot name="trailing" />
      </div>
    </div>
  </header>
</template>
