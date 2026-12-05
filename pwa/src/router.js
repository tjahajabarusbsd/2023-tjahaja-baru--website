import { createRouter, createWebHashHistory } from 'vue-router'
import { session } from './lib/session'
import LoginView from './views/LoginView.vue'
import ConsumerHome from './views/ConsumerHome.vue'
import ConsumerScan from './views/ConsumerScan.vue'
import VouchersView from './views/VouchersView.vue'
import CashierHome from './views/CashierHome.vue'
import CashierScan from './views/CashierScan.vue'
import CashierHistory from './views/CashierHistory.vue'
import AccountView from './views/AccountView.vue'
import ComingSoonView from './views/ComingSoonView.vue'

const router = createRouter({
  history: createWebHashHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/', name: 'home', component: ConsumerHome },
    { path: '/consumer', redirect: '/' },
    { path: '/login', name: 'login', component: LoginView },
    { path: '/consumer/scan', name: 'consumer-scan', component: ConsumerScan, meta: { role: 'consumer' } },
    { path: '/consumer/vouchers', name: 'consumer-vouchers', component: VouchersView, meta: { role: 'consumer' } },
    { path: '/consumer/motor', name: 'consumer-motor', component: ComingSoonView, meta: { title: 'Motor Saya', headline: 'Halaman motor segera hadir' } },
    { path: '/consumer/soon', name: 'consumer-soon', component: ComingSoonView },
    { path: '/account', name: 'account', component: AccountView },
    { path: '/cashier', name: 'cashier-home', component: CashierHome, meta: { role: 'cashier' } },
    { path: '/cashier/scan', name: 'cashier-scan', component: CashierScan, meta: { role: 'cashier' } },
    { path: '/cashier/history', name: 'cashier-history', component: CashierHistory, meta: { role: 'cashier' } },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

router.beforeEach((to) => {
  const role = session.role
  const loggedIn = Boolean(session.token && role)

  if (to.meta.role) {
    if (!loggedIn) return { name: 'login', query: { redirect: to.fullPath } }
    if (to.meta.role !== role) return { path: role === 'cashier' ? '/cashier' : '/' }
  }

  if (to.name === 'home' && role === 'cashier') return { path: '/cashier' }

  if (to.name === 'login' && loggedIn) {
    return { path: role === 'cashier' ? '/cashier' : '/' }
  }

  return true
})

export default router
