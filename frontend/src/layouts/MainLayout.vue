<script setup>
import { ref, watch, onMounted } from 'vue';
import { useRouter, useRoute, RouterLink, RouterView } from 'vue-router';
import api from '../api/axios';
import {
  Coffee,
  LayoutDashboard,
  Layers,
  Box,
  Truck,
  ArrowRightLeft,
  ArrowUpRight,
  ArrowDownLeft,
  Sliders,
  CalendarRange,
  LogOut,
  ChevronDown
} from 'lucide-vue-next';

const router = useRouter();
const route = useRoute();
const isMasterOpen = ref(false);
const isMovementsOpen = ref(false);
const isLoggingOut = ref(false);
const userEmail = ref('admin@sweetbrew.com');
const toOrderCount = ref(2);

const checkRoute = () => {
  if (route.path.startsWith('/master')) {
    isMasterOpen.value = true;
  }
  if (route.path.startsWith('/stock-movements')) {
    isMovementsOpen.value = true;
  }
};

const fetchBadgeAndUser = async () => {
  // Load user from localStorage or API
  try {
    const savedUser = localStorage.getItem('user');
    if (savedUser) {
      const parsed = JSON.parse(savedUser);
      if (parsed.email) userEmail.value = parsed.email;
    }
  } catch (e) {
    console.warn(e);
  }

  // Load restock badge count
  try {
    const res = await api.get('/dashboard/summary');
    if (res.data?.data?.to_order_count !== undefined) {
      toOrderCount.value = res.data.data.to_order_count;
    }
  } catch (e) {
    console.warn('Gagal memuat badge restock', e);
  }
};

onMounted(() => {
  checkRoute();
  fetchBadgeAndUser();
});

watch(() => route.path, checkRoute);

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
  <div class="flex h-screen bg-[#F8FAFC] overflow-hidden font-sans text-slate-800">
    <!-- Sidebar Putih Bersih -->
    <aside class="w-64 bg-white border-r border-slate-200/80 flex flex-col justify-between shrink-0 select-none">
      <div class="p-4 overflow-y-auto">
        <!-- Logo SweetBrew -->
        <div class="flex items-center gap-3 px-2 py-3 mb-5">
          <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center shadow-sm shrink-0">
            <Coffee class="w-5 h-5 text-white" :stroke-width="2.2" />
          </div>
          <div>
            <h1 class="font-bold text-lg text-slate-900 tracking-tight leading-none">SweetBrew</h1>
            <p class="text-[11px] text-slate-400 mt-1 font-medium">Inventory & Forecasting</p>
          </div>
        </div>

        <!-- Menu Navigation -->
        <nav class="space-y-1.5 text-sm font-medium">
          <!-- 1. Dashboard & Forecasting -->
          <RouterLink
            to="/dashboard"
            class="flex items-center gap-3 px-3 py-2.5 rounded-xl transition text-slate-600 hover:bg-emerald-50/70 hover:text-emerald-700"
            active-class="bg-emerald-50 text-emerald-700 font-medium shadow-2xs"
          >
            <LayoutDashboard class="w-4 h-4 shrink-0" :stroke-width="2" />
            <span>Dashboard & Forecasting</span>
          </RouterLink>

          <!-- 2. Master Data (Accordion) -->
          <div>
            <button
              type="button"
              @click="isMasterOpen = !isMasterOpen"
              class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl transition text-left text-slate-600 hover:bg-emerald-50/70 hover:text-emerald-700"
              :class="{ 'text-emerald-700 font-medium bg-emerald-50/60': route.path.startsWith('/master') }"
            >
              <div class="flex items-center gap-3">
                <Layers class="w-4 h-4 shrink-0" :stroke-width="2" />
                <span>Master Data</span>
              </div>
              <ChevronDown
                class="w-3.5 h-3.5 text-slate-400 transition-transform duration-200"
                :class="{ 'rotate-180': isMasterOpen }"
              />
            </button>
            <div v-show="isMasterOpen" class="ml-5 pl-3 border-l border-slate-200 mt-1 space-y-1">
              <RouterLink
                to="/master/products"
                class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs text-slate-600 hover:bg-emerald-50 hover:text-emerald-700 transition"
                active-class="bg-emerald-50 text-emerald-700 font-medium"
              >
                <Box class="w-3.5 h-3.5 shrink-0" />
                <span>Bahan Baku</span>
              </RouterLink>
              <RouterLink
                to="/master/suppliers"
                class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs text-slate-600 hover:bg-emerald-50 hover:text-emerald-700 transition"
                active-class="bg-emerald-50 text-emerald-700 font-medium"
              >
                <Truck class="w-3.5 h-3.5 shrink-0" />
                <span>Supplier</span>
              </RouterLink>
            </div>
          </div>

          <!-- 3. Mutasi Stok (Accordion) -->
          <div>
            <button
              type="button"
              @click="isMovementsOpen = !isMovementsOpen"
              class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl transition text-left text-slate-600 hover:bg-emerald-50/70 hover:text-emerald-700"
              :class="{ 'text-emerald-700 font-medium bg-emerald-50/60': route.path.startsWith('/stock-movements') }"
            >
              <div class="flex items-center gap-3">
                <ArrowRightLeft class="w-4 h-4 shrink-0" :stroke-width="2" />
                <span>Mutasi Stok</span>
              </div>
              <ChevronDown
                class="w-3.5 h-3.5 text-slate-400 transition-transform duration-200"
                :class="{ 'rotate-180': isMovementsOpen }"
              />
            </button>
            <div v-show="isMovementsOpen" class="ml-5 pl-3 border-l border-slate-200 mt-1 space-y-1">
              <RouterLink
                to="/stock-movements?type=out"
                class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs text-slate-600 hover:bg-emerald-50 hover:text-emerald-700 transition"
                :class="{ 'bg-emerald-50 text-emerald-700 font-medium': route.path === '/stock-movements' && route.query.type === 'out' }"
              >
                <ArrowUpRight class="w-3.5 h-3.5 text-rose-500 shrink-0" />
                <span>Pemakaian (Stok Keluar)</span>
              </RouterLink>
              <RouterLink
                to="/stock-movements?type=in"
                class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs text-slate-600 hover:bg-emerald-50 hover:text-emerald-700 transition"
                :class="{ 'bg-emerald-50 text-emerald-700 font-medium': route.path === '/stock-movements' && route.query.type === 'in' }"
              >
                <ArrowDownLeft class="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                <span>Pembelian (Stok Masuk)</span>
              </RouterLink>
            </div>
          </div>

          <!-- 4. Restock Pipeline with Dynamic Badge -->
          <RouterLink
            to="/restock-pipeline"
            class="flex items-center justify-between px-3 py-2.5 rounded-xl transition text-slate-600 hover:bg-emerald-50/70 hover:text-emerald-700"
            active-class="bg-emerald-50 text-emerald-700 font-medium shadow-2xs"
          >
            <div class="flex items-center gap-3">
              <Sliders class="w-4 h-4 shrink-0" :stroke-width="2" />
              <span>Restock Pipeline</span>
            </div>
            <span
              v-if="toOrderCount > 0"
              class="w-5 h-5 rounded-md bg-red-500 text-white font-bold text-[11px] flex items-center justify-center shrink-0 shadow-xs"
            >
              {{ toOrderCount }}
            </span>
          </RouterLink>

          <!-- 5. Rekap Mingguan -->
          <RouterLink
            to="/weekly-recap"
            class="flex items-center gap-3 px-3 py-2.5 rounded-xl transition text-slate-600 hover:bg-emerald-50/70 hover:text-emerald-700"
            active-class="bg-emerald-50 text-emerald-700 font-medium shadow-2xs"
          >
            <CalendarRange class="w-4 h-4 shrink-0" :stroke-width="2" />
            <span>Rekap Mingguan</span>
          </RouterLink>
        </nav>
      </div>

      <!-- Footer User & Logout -->
      <div class="p-3 border-t border-slate-200/80 bg-white flex items-center justify-between gap-2">
        <div class="overflow-hidden pr-1">
          <p class="text-xs font-bold text-slate-800 truncate max-w-[130px]" :title="userEmail">
            {{ userEmail }}
          </p>
          <div class="flex items-center gap-1.5 mt-0.5">
            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
            <span class="text-[10px] text-slate-400 font-medium">Akun Aktif</span>
          </div>
        </div>

        <button
          type="button"
          @click="handleLogout"
          :disabled="isLoggingOut"
          class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-600 hover:text-slate-900 border border-slate-200 hover:border-slate-300 hover:bg-slate-50 rounded-lg transition shrink-0"
          title="Keluar dari Akun"
        >
          <LogOut class="w-3.5 h-3.5" />
          <span>{{ isLoggingOut ? '...' : 'Keluar' }}</span>
        </button>
      </div>
    </aside>

    <!-- Konten Utama Halaman -->
    <main class="flex-1 overflow-y-auto p-6 md:p-8">
      <RouterView />
    </main>
  </div>
</template>
