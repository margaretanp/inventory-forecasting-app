<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import api from '../api/axios';

const router = useRouter();
const isMasterOpen = ref(false);
const isLoggingOut = ref(false);

const handleLogout = async () => {
  isLoggingOut.value = true;
  try {
    await api.post('/logout');
  } finally {
    localStorage.removeItem('token');
    localStorage.removeItem('user');
    isLoggingOut.value = false;
    router.push({ name: 'login' });
  }
};
</script>

<template>
  <div class="flex h-screen bg-slate-50 overflow-hidden">
    <!-- Sidebar Terang -->
    <aside class="w-64 bg-white border-r border-slate-200 flex flex-col justify-between p-4">
      <div>
        <div class="px-3 py-2 mb-6">
          <h1 class="text-xl font-bold text-amber-800">SweetBrew</h1>
          <p class="text-xs text-slate-500">Inventory & Forecasting</p>
        </div>

        <nav class="space-y-1 text-sm font-medium">
          <router-link
            to="/dashboard"
            class="block px-3 py-2.5 rounded-lg text-slate-700 hover:bg-amber-50 hover:text-amber-800"
            active-class="bg-amber-100 text-amber-900 font-semibold"
          >
            Dashboard & Forecasting
          </router-link>

          <!-- Accordion Master Data -->
          <div>
            <button
              @click="isMasterOpen = !isMasterOpen"
              class="w-full flex items-center justify-between px-3 py-2.5 rounded-lg text-slate-700 hover:bg-amber-50"
            >
              <span>Master Data</span>
              <span class="text-xs">{{ isMasterOpen ? '▲' : '▼' }}</span>
            </button>
            <div v-show="isMasterOpen" class="pl-6 mt-1 space-y-1">
              <a href="#" class="block px-3 py-2 rounded-lg text-slate-600 hover:bg-slate-100">Bahan Baku</a>
              <a href="#" class="block px-3 py-2 rounded-lg text-slate-600 hover:bg-slate-100">Supplier</a>
            </div>
          </div>

          <a href="#" class="block px-3 py-2.5 rounded-lg text-slate-700 hover:bg-amber-50">Mutasi Stok</a>
          <a href="#" class="block px-3 py-2.5 rounded-lg text-slate-700 hover:bg-amber-50">Restock Pipeline</a>
        </nav>
      </div>

      <button
        @click="handleLogout"
        :disabled="isLoggingOut"
        class="w-full px-3 py-2.5 text-sm font-medium text-red-600 bg-red-50 hover:bg-red-100 rounded-lg transition"
      >
        {{ isLoggingOut ? 'Keluar...' : 'Logout' }}
      </button>
    </aside>

    <!-- Konten Utama -->
    <main class="flex-1 overflow-y-auto p-6">
      <router-view />
    </main>
  </div>
</template>