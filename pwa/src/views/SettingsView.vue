<script setup>
import { RouterLink } from 'vue-router'
import { ChevronRight, KeyRound, Phone, Settings } from 'lucide-vue-next'
import AppShell from '../components/AppShell.vue'
</script>

<template>
  <AppShell title="Pengaturan" subtitle="Keamanan dan data akun Anda." hide-nav>
    <section class="account-menu-section settings-first-section">
      <h2>KEAMANAN AKUN</h2>
      <div class="account-menu-card">
        <RouterLink class="account-menu-item" to="/account/settings/password">
          <span class="account-menu-icon neutral"><KeyRound :size="20" /></span>
          <span>Ganti Password</span>
          <ChevronRight :size="18" />
        </RouterLink>
        <RouterLink class="account-menu-item" to="/account/settings/phone">
          <span class="account-menu-icon neutral"><Phone :size="20" /></span>
          <span>Ganti Nomor HP</span>
          <ChevronRight :size="18" />
        </RouterLink>
      </div>
    </section>

    <div class="settings-tip">
      <Settings :size="16" />
      <span>Nomor HP dipakai untuk masuk dan menerima kode OTP WhatsApp.</span>
    </div>
  </AppShell>
</template>
