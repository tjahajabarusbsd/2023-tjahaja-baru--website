<script setup>
import { ArrowLeft } from 'lucide-vue-next'
import { useRouter } from 'vue-router'

const props = defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
})
const router = useRouter()

function goBack() {
  if (window.history.length > 1) router.back()
  else router.push('/login')
}
</script>

<template>
  <div class="theta-auth-page">
    <header class="theta-auth-top">
      <button type="button" aria-label="Kembali" @click="goBack">
        <ArrowLeft :size="20" :stroke-width="2.2" />
      </button>
      <h1>{{ title }}</h1>
      <span></span>
    </header>
    <p v-if="subtitle" class="theta-auth-subtitle">{{ subtitle }}</p>
    <section class="theta-auth-panel">
      <slot />
    </section>
  </div>
</template>
