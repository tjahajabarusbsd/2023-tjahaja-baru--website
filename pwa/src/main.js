import { createApp } from 'vue'
import App from './App.vue'
import router from './router'
import './style.css'
import './theta-theme.css'
import './store-orders.css'
import './community.css'
import './scan.css'
import './receipt.css'
import './push.css'
import './identity.css'
import './responsive.css'

createApp(App).use(router).mount('#app')

if (import.meta.env.PROD && 'serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/app/sw.js').catch((error) => {
      console.warn('Service worker gagal didaftarkan:', error)
    })
  })
}
