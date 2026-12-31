import { createRouter, createWebHashHistory } from 'vue-router'
import { session } from './lib/session'
import {
  AUTH_FLOW_ROUTES,
  clearAuthFlowDone,
  isAuthFlowDone,
  isAuthSuccessPending,
} from './lib/authFlow'
import LoginView from './views/LoginView.vue'
import MerchantLoginView from './views/MerchantLoginView.vue'
import ConsumerHome from './views/ConsumerHome.vue'
import ConsumerScan from './views/ConsumerScan.vue'
import VouchersView from './views/VouchersView.vue'
import MerchantVouchersView from './views/MerchantVouchersView.vue'
import MerchantScanView from './views/MerchantScanView.vue'
import MerchantLogsView from './views/MerchantLogsView.vue'
import MerchantReceiptView from './views/MerchantReceiptView.vue'
import MerchantReportView from './views/MerchantReportView.vue'
import MerchantProfileView from './views/MerchantProfileView.vue'
import MerchantChangePasswordView from './views/MerchantChangePasswordView.vue'
import AccountView from './views/AccountView.vue'
import IdentityVerificationView from './views/IdentityVerificationView.vue'
import ReferralView from './views/ReferralView.vue'
import ComingSoonView from './views/ComingSoonView.vue'
import CommunityView from './views/CommunityView.vue'
import ClubDetailView from './views/ClubDetailView.vue'
import CreateClubView from './views/CreateClubView.vue'
import CreateActivityView from './views/CreateActivityView.vue'
import MyClubView from './views/MyClubView.vue'
import CulinaryView from './views/CulinaryView.vue'
import CulinaryPlaceView from './views/CulinaryPlaceView.vue'
import CulinaryReviewView from './views/CulinaryReviewView.vue'
import MyCulinaryReviewsView from './views/MyCulinaryReviewsView.vue'
import MotorView from './views/MotorView.vue'
import MyMotorView from './views/MyMotorView.vue'
import AddMotorView from './views/AddMotorView.vue'
import ServiceDetailView from './views/ServiceDetailView.vue'
import BookingServiceView from './views/BookingServiceView.vue'
import BookingStatusView from './views/BookingStatusView.vue'
import PointView from './views/PointView.vue'
import NotificationsView from './views/NotificationsView.vue'
import ProductDetailView from './views/ProductDetailView.vue'
import OrderMotorView from './views/OrderMotorView.vue'
import CreditSimulationView from './views/CreditSimulationView.vue'
import DanaTunaiView from './views/DanaTunaiView.vue'
import AccessoriesView from './views/AccessoriesView.vue'
import AccessoryDetailView from './views/AccessoryDetailView.vue'
import ApparelsView from './views/ApparelsView.vue'
import ApparelDetailView from './views/ApparelDetailView.vue'
import StoreOrdersView from './views/StoreOrdersView.vue'
import StoreOrderDetailView from './views/StoreOrderDetailView.vue'
import MotorOrderDetailView from './views/MotorOrderDetailView.vue'
import MokasDetailView from './views/MokasDetailView.vue'
import PasangIklanMokasView from './views/PasangIklanMokasView.vue'
import ProfileView from './views/ProfileView.vue'
import SettingsView from './views/SettingsView.vue'
import ChangePasswordView from './views/ChangePasswordView.vue'
import ChangePhoneView from './views/ChangePhoneView.vue'
import PhoneOtpView from './views/PhoneOtpView.vue'
import HelpView from './views/HelpView.vue'
import RegisterView from './views/RegisterView.vue'
import OtpView from './views/OtpView.vue'
import ForgotPasswordView from './views/ForgotPasswordView.vue'
import ResetPasswordView from './views/ResetPasswordView.vue'
import AuthSuccessView from './views/AuthSuccessView.vue'

const router = createRouter({
  history: createWebHashHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/', name: 'home', component: ConsumerHome },
    { path: '/consumer', redirect: '/' },
    { path: '/login', name: 'login', component: LoginView },
    { path: '/merchant/login', name: 'merchant-login', component: MerchantLoginView },
    { path: '/login/register', name: 'register', component: RegisterView },
    { path: '/login/forgot', name: 'forgot-password', component: ForgotPasswordView },
    { path: '/login/otp', name: 'otp', component: OtpView },
    { path: '/login/reset-password', name: 'reset-password', component: ResetPasswordView },
    { path: '/login/success', name: 'auth-success', component: AuthSuccessView },
    { path: '/consumer/scan', name: 'consumer-scan', component: ConsumerScan, meta: { role: 'consumer' } },
    { path: '/consumer/vouchers', name: 'consumer-vouchers', component: VouchersView, meta: { role: 'consumer' } },
    { path: '/consumer/motor', name: 'consumer-motor', component: MotorView, meta: { title: 'Motor', subtitle: 'Katalog resmi dealer & motor bekas terinspeksi' } },
    { path: '/consumer/motor-saya', name: 'consumer-my-motor', component: MyMotorView, meta: { role: 'consumer' } },
    { path: '/consumer/motor-saya/tambah', name: 'consumer-add-motor', component: AddMotorView, meta: { role: 'consumer' } },
    { path: '/consumer/motor-saya/service/:nomorRangka/:serviceId', name: 'consumer-service-detail', component: ServiceDetailView, meta: { role: 'consumer' } },
    { path: '/consumer/booking-service', name: 'consumer-booking-service', component: BookingServiceView, meta: { role: 'consumer' } },
    { path: '/consumer/booking-status', name: 'consumer-booking-status', component: BookingStatusView, meta: { role: 'consumer' } },
    { path: '/consumer/motor/:id', name: 'consumer-motor-detail', component: ProductDetailView },
    { path: '/consumer/motor/:id/pesan', name: 'consumer-motor-order', component: OrderMotorView, meta: { role: 'consumer' } },
    { path: '/consumer/motor/:id/simulasi-kredit', name: 'consumer-motor-credit', component: CreditSimulationView },
    { path: '/consumer/dana-tunai', name: 'consumer-dana-tunai', component: DanaTunaiView },
    { path: '/consumer/aksesoris', name: 'consumer-accessories', component: AccessoriesView },
    { path: '/consumer/aksesoris/:id', name: 'consumer-accessory-detail', component: AccessoryDetailView },
    { path: '/consumer/apparel', name: 'consumer-apparel', component: ApparelsView },
    { path: '/consumer/apparel/:id', name: 'consumer-apparel-detail', component: ApparelDetailView },
    { path: '/consumer/pesanan', name: 'consumer-orders', component: StoreOrdersView, meta: { role: 'consumer' } },
    { path: '/consumer/pesanan/:jenis/:id', name: 'consumer-order-detail', component: StoreOrderDetailView, meta: { role: 'consumer' } },
    { path: '/consumer/pesanan-motor/:orderId', name: 'consumer-motor-order-detail', component: MotorOrderDetailView, meta: { role: 'consumer' } },
    { path: '/consumer/motor-bekas/pasang-iklan', name: 'consumer-mokas-ad', component: PasangIklanMokasView, meta: { role: 'consumer' } },
    { path: '/consumer/motor-bekas/:id', name: 'consumer-mokas-detail', component: MokasDetailView },
    { path: '/consumer/komunitas', name: 'consumer-komunitas', component: CommunityView, meta: { title: 'Komunitas' } },
    { path: '/consumer/komunitas/klub-baru', name: 'consumer-club-create', component: CreateClubView, meta: { role: 'consumer' } },
    { path: '/consumer/komunitas/acara-baru', name: 'consumer-activity-create', component: CreateActivityView, meta: { role: 'consumer' } },
    { path: '/consumer/komunitas/kelola', name: 'consumer-club-manage', component: MyClubView, meta: { role: 'consumer' } },
    { path: '/consumer/komunitas/klub/:id', name: 'consumer-club-detail', component: ClubDetailView },
    { path: '/consumer/kuliner', name: 'consumer-kuliner', component: CulinaryView, meta: { title: 'Kuliner' } },
    { path: '/consumer/kuliner/tempat/:id', name: 'consumer-culinary-place', component: CulinaryPlaceView },
    { path: '/consumer/kuliner/ulas', name: 'consumer-culinary-review', component: CulinaryReviewView, meta: { role: 'consumer' } },
    { path: '/consumer/soon', name: 'consumer-soon', component: ComingSoonView },
    { path: '/account', name: 'account', component: AccountView },
    { path: '/account/verifikasi', name: 'account-identity', component: IdentityVerificationView, meta: { role: 'consumer' } },
    { path: '/account/referral', name: 'account-referral', component: ReferralView, meta: { role: 'consumer' } },
    { path: '/account/point', name: 'account-point', component: PointView, meta: { role: 'consumer' } },
    { path: '/account/ulasan-kuliner', name: 'account-culinary-reviews', component: MyCulinaryReviewsView, meta: { role: 'consumer' } },
    { path: '/account/notifications', name: 'account-notifications', component: NotificationsView, meta: { role: 'consumer' } },
    { path: '/account/profile', name: 'account-profile', component: ProfileView, meta: { role: 'consumer' } },
    { path: '/account/settings', name: 'account-settings', component: SettingsView, meta: { role: 'consumer' } },
    { path: '/account/settings/password', name: 'account-change-password', component: ChangePasswordView, meta: { role: 'consumer' } },
    { path: '/account/settings/phone', name: 'account-change-phone', component: ChangePhoneView, meta: { role: 'consumer' } },
    { path: '/account/settings/phone/otp', name: 'account-change-phone-otp', component: PhoneOtpView, meta: { role: 'consumer' } },
    { path: '/account/help', name: 'account-help', component: HelpView, meta: { role: 'consumer' } },
    { path: '/merchant', name: 'merchant-vouchers', component: MerchantVouchersView, alias: ['/merchant/vouchers'], meta: { role: 'cashier' } },
    { path: '/merchant/scan', name: 'merchant-scan', component: MerchantScanView, meta: { role: 'cashier' } },
    { path: '/merchant/logs', name: 'merchant-logs', component: MerchantLogsView, meta: { role: 'cashier' } },
    { path: '/merchant/struk', name: 'merchant-receipts', component: MerchantReceiptView, meta: { role: 'cashier' } },
    { path: '/merchant/laporan', name: 'merchant-reports', component: MerchantReportView, meta: { role: 'cashier' } },
    { path: '/merchant/profil', name: 'merchant-profile', component: MerchantProfileView, meta: { role: 'cashier' } },
    { path: '/merchant/profil/password', name: 'merchant-change-password', component: MerchantChangePasswordView, meta: { role: 'cashier' } },
    { path: '/cashier', redirect: '/merchant' },
    { path: '/cashier/scan', redirect: '/merchant/scan' },
    { path: '/cashier/history', redirect: '/merchant/logs' },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

router.beforeEach((to) => {
  const role = session.role
  const loggedIn = Boolean(session.token && role)

  // Tautan lama /login?role=merchant diarahkan ke halaman login merchant tersendiri.
  if (to.name === 'login' && ['merchant', 'cashier'].includes(String(to.query.role || ''))) {
    return {
      path: '/merchant/login',
      query: to.query.redirect ? { redirect: to.query.redirect } : {},
      replace: true,
    }
  }

  // Halaman sukses hanya boleh dibuka sekali, tepat setelah OTP berhasil.
  if (to.name === 'auth-success' && !isAuthSuccessPending()) {
    return { path: '/login', replace: true }
  }

  // Setelah sukses, halaman OTP/register/reset lama tidak boleh dibuka
  // lewat tombol back browser. Mulai alur baru lewat link dengan start=1.
  if (isAuthFlowDone() && AUTH_FLOW_ROUTES.has(to.name)) {
    if (String(to.query.start || '') === '1') {
      clearAuthFlowDone()
    } else {
      return { path: '/login', replace: true }
    }
  }

  if (to.meta.role) {
    if (!loggedIn) {
      return {
        name: to.meta.role === 'cashier' ? 'merchant-login' : 'login',
        query: { redirect: to.fullPath },
      }
    }
    if (to.meta.role !== role) return { path: role === 'cashier' ? '/merchant' : '/' }
  }

  if (to.name === 'home' && role === 'cashier') return { path: '/merchant' }

  if ((to.name === 'login' || to.name === 'merchant-login') && loggedIn) {
    return { path: role === 'cashier' ? '/merchant' : '/' }
  }

  return true
})

export default router
