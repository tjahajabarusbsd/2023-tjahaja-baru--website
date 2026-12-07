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
import MotorView from './views/MotorView.vue'
import PointView from './views/PointView.vue'
import NotificationsView from './views/NotificationsView.vue'
import ProductDetailView from './views/ProductDetailView.vue'
import ProfileView from './views/ProfileView.vue'

const router = createRouter({
  history: createWebHashHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/', name: 'home', component: ConsumerHome },
    { path: '/consumer', redirect: '/' },
    { path: '/login', name: 'login', component: LoginView },
    { path: '/consumer/scan', name: 'consumer-scan', component: ConsumerScan, meta: { role: 'consumer' } },
    { path: '/consumer/vouchers', name: 'consumer-vouchers', component: VouchersView, meta: { role: 'consumer' } },
    { path: '/consumer/motor', name: 'consumer-motor', component: MotorView, meta: { title: 'Motor', subtitle: 'Katalog resmi dealer & motor bekas terinspeksi' } },
    { path: '/consumer/motor/:id', name: 'consumer-motor-detail', component: ProductDetailView },
    { path: '/consumer/komunitas', name: 'consumer-komunitas', component: ComingSoonView, meta: { title: 'Komunitas', headline: 'Komunitas THETA segera hadir' } },
    { path: '/consumer/kuliner', name: 'consumer-kuliner', component: ComingSoonView, meta: { title: 'Kuliner', headline: 'Kuliner THETA segera hadir' } },
    { path: '/consumer/soon', name: 'consumer-soon', component: ComingSoonView },
    { path: '/account', name: 'account', component: AccountView },
    { path: '/account/point', name: 'account-point', component: PointView, meta: { role: 'consumer' } },
    { path: '/account/notifications', name: 'account-notifications', component: NotificationsView, meta: { role: 'consumer' } },
    { path: '/account/profile', name: 'account-profile', component: ProfileView, meta: { role: 'consumer' } },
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
