<script setup>
import { ref } from 'vue'
import { ChevronDown, Mail, MessageCircle, CircleHelp } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'

const openIndex = ref(0)

const faqs = [
  {
    question: 'Bagaimana cara masuk atau membuat akun THETA?',
    answer: 'Buka halaman Masuk, gunakan nomor HP yang aktif, lalu ikuti verifikasi OTP melalui WhatsApp. Jika belum punya akun, pilih Daftar dan lengkapi data Anda.',
  },
  {
    question: 'Saya lupa password, bagaimana cara mengatasinya?',
    answer: 'Di halaman Masuk, pilih Lupa password. Masukkan nomor HP terdaftar, verifikasi kode OTP, lalu buat password baru.',
  },
  {
    question: 'Bagaimana cara mengganti password atau nomor HP?',
    answer: 'Buka Akun → Pengaturan. Pilih Ganti Password atau Ganti Nomor HP. Perubahan nomor HP memerlukan verifikasi OTP ke nomor baru.',
  },
  {
    question: 'Bagaimana cara menambahkan motor ke akun?',
    answer: 'Buka Motor Saya, lalu pilih Tambah Motor. Isi nomor rangka, unggah foto KTP dan KK, kemudian tunggu proses verifikasi maksimal 2 hari kerja.',
  },
  {
    question: 'Bagaimana cara melihat riwayat dan booking servis?',
    answer: 'Buka Motor Saya untuk melihat daftar motor dan riwayat servis. Untuk membuat booking, pilih Booking Servis, tentukan tanggal, jam, dealer, dan jenis layanan.',
  },
  {
    question: 'Bagaimana cara membatalkan booking servis?',
    answer: 'Buka Motor Saya → Status Booking. Booking yang masih memenuhi kebijakan pembatalan akan menampilkan tombol Batalkan Booking.',
  },
  {
    question: 'Apa itu layanan SKY?',
    answer: 'SKY adalah layanan servis di rumah untuk area Sentral Yamaha Padang dalam radius 10 km. Pilih SKY saat booking, lalu tentukan titik lokasi rumah Anda di peta.',
  },
  {
    question: 'Bagaimana cara menggunakan Scan QR?',
    answer: 'Buka menu Scan QR di beranda, arahkan kamera ke kode QR voucher atau event, lalu ikuti petunjuk yang muncul di layar.',
  },
]

const contacts = [
  {
    title: 'WhatsApp',
    detail: 'Chat layanan pelanggan',
    href: 'https://wa.me/628116602116',
    icon: MessageCircle,
  },
  {
    title: 'Email',
    detail: 'tjahajabarubsd@gmail.com',
    href: 'mailto:tjahajabarubsd@gmail.com',
    icon: Mail,
  },
]
</script>

<template>
  <AppShell title="Bantuan" subtitle="Temukan jawaban atau hubungi kami." hide-nav>
    <section class="help-card">
      <div class="help-heading">
        <span class="account-menu-icon blue"><CircleHelp :size="20" /></span>
        <div>
          <h2>Pertanyaan yang sering diajukan</h2>
          <p>Pilih pertanyaan untuk melihat jawabannya.</p>
        </div>
      </div>

      <div class="help-faq-list">
        <div v-for="(faq, index) in faqs" :key="faq.question" class="help-faq-item" :class="{ open: openIndex === index }">
          <button type="button" @click="openIndex = openIndex === index ? -1 : index">
            <span>{{ faq.question }}</span>
            <ChevronDown :size="18" />
          </button>
          <p v-if="openIndex === index">{{ faq.answer }}</p>
        </div>
      </div>
    </section>

    <section class="account-menu-section">
      <h2>HUBUNGI KAMI</h2>
      <div class="account-menu-card">
        <a v-for="contact in contacts" :key="contact.title" class="account-menu-item" :href="contact.href" target="_blank" rel="noopener">
          <span class="account-menu-icon neutral"><component :is="contact.icon" :size="20" /></span>
          <span>
            {{ contact.title }}
            <small>{{ contact.detail }}</small>
          </span>
        </a>
      </div>
    </section>

    <p class="help-hours">Layanan pelanggan tersedia pada jam operasional dealer.</p>
  </AppShell>
</template>
