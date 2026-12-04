<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import api from '../api/axios';
import SearchableSelect from '../components/SearchableSelect.vue';
import {
  Calendar,
  Download,
  TrendingUp,
  TrendingDown,
  Minus,
  ShoppingBag,
  Flame,
  BarChart3,
  ListOrdered,
  Package,
  Eye,
  X,
  Loader2,
  AlertCircle,
  CheckCircle2,
  ArrowUpRight,
  ArrowDownLeft,
  RotateCcw
} from 'lucide-vue-next';

// Get current local YYYY-MM
const getCurrentYearMonth = () => {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  return `${y}-${m}`;
};

// State
const selectedMonth = ref(getCurrentYearMonth());
const selectedProductId = ref('');
const selectedWeekKey = ref('');
const activeTab = ref('weekly'); // 'weekly' | 'products'

const productsList = ref([]);
const isLoading = ref(false);
const isExporting = ref(false);

const recapData = ref({
  filters: {
    mode: 'month',
    month: getCurrentYearMonth(),
    weeks: 4,
    product_id: null,
    selected_week: null,
    period_label: '',
  },
  summary: {
    focus_week_key: null,
    focus_week_label: '-',
    focus_date_range: '-',
    total_usage_value: 0,
    total_usage_qty: 0,
    previous_usage_value: 0,
    usage_change_percent: 0,
    has_previous_baseline: false,
    total_purchase_value: 0,
    total_purchase_qty: 0,
    in_transaction_count: 0,
    out_transaction_count: 0,
    top_used_product: null,
    period_total_usage_value: 0,
    period_total_purchase_value: 0,
  },
  weekly_list: [],
  product_breakdown: [],
});

// Detail Modal State (Tab 1 row click)
const isDetailModalOpen = ref(false);
const modalWeek = ref(null);

// Notification toast
const notification = ref({
  show: false,
  type: 'success',
  message: '',
});
let toastTimer = null;

const showNotification = (type, message) => {
  if (toastTimer) clearTimeout(toastTimer);
  notification.value = { show: true, type, message };
  toastTimer = setTimeout(() => {
    notification.value.show = false;
  }, 4000);
};

// Formatters
const formatRupiah = (val) => {
  const num = Math.round(Number(val) || 0);
  return 'Rp ' + new Intl.NumberFormat('id-ID').format(num);
};

const formatNumber = (val) => {
  const num = Number(val) || 0;
  return new Intl.NumberFormat('id-ID', {
    maximumFractionDigits: 2,
    minimumFractionDigits: Number.isInteger(num) ? 0 : 1,
  }).format(num);
};

// SearchableSelect Options
const productOptions = computed(() => {
  return [
    {
      value: '',
      label: 'Semua Bahan Baku',
      sublabel: 'Tampilkan seluruh pemakaian & belanja',
      searchText: 'semua bahan baku all',
    },
    ...productsList.value.map((p) => ({
      value: p.id,
      label: p.name,
      badge: p.sku,
      sublabel: `Stok: ${formatNumber(p.current_stock)} ${p.unit}`,
      statusDot: p.status,
      searchText: `${p.name} ${p.sku} ${p.category || ''}`,
    })),
  ];
});

// Computed helpers
const summary = computed(() => recapData.value.summary || {});
const weeklyList = computed(() => recapData.value.weekly_list || []);
const productBreakdown = computed(() => recapData.value.product_breakdown || []);

const activeWeekObj = computed(() => {
  return weeklyList.value.find((w) => w.week_key === selectedWeekKey.value) || null;
});

const breakdownTotals = computed(() => {
  return productBreakdown.value.reduce(
    (acc, item) => {
      acc.inValue += Number(item.in_value || 0);
      acc.outValue += Number(item.out_value || 0);
      acc.txCount += Number(item.transaction_count || 0);
      return acc;
    },
    { inValue: 0, outValue: 0, txCount: 0 }
  );
});

const trendMeta = computed(() => {
  const pct = Number(summary.value.usage_change_percent || 0);
  if (pct > 0) {
    return {
      text: `+${pct.toLocaleString('id-ID')}%`,
      class: 'bg-rose-50 text-rose-700 border-rose-200/70',
      icon: TrendingUp,
      desc: 'naik dari minggu lalu',
    };
  }
  if (pct < 0) {
    return {
      text: `${pct.toLocaleString('id-ID')}%`,
      class: 'bg-emerald-50 text-emerald-700 border-emerald-200/70',
      icon: TrendingDown,
      desc: 'hemat vs minggu lalu',
    };
  }
  return {
    text: '0%',
    class: 'bg-slate-100 text-slate-600 border-slate-200',
    icon: Minus,
    desc: 'stabil vs minggu lalu',
  };
});

// ApexCharts Bar Chart Configuration
const chartSeries = computed(() => [
  {
    name: 'Nilai Pemakaian',
    data: weeklyList.value.map((w) => Math.round(Number(w.total_out_value || 0))),
  },
  {
    name: 'Belanja Restock',
    data: weeklyList.value.map((w) => Math.round(Number(w.total_in_value || 0))),
  },
]);

const chartOptions = computed(() => ({
  chart: {
    type: 'bar',
    height: 280,
    toolbar: { show: false },
    fontFamily: 'inherit',
    animations: {
      enabled: true,
      speed: 400,
    },
  },
  colors: ['#0F172A', '#059669'],
  plotOptions: {
    bar: {
      horizontal: false,
      columnWidth: '46%',
      borderRadius: 6,
      borderRadiusApplication: 'end',
    },
  },
  dataLabels: { enabled: false },
  stroke: {
    show: true,
    width: 3,
    colors: ['transparent'],
  },
  xaxis: {
    categories: weeklyList.value.map((w) => `${w.label} (${w.date_range_label})`),
    labels: {
      style: {
        colors: '#64748B',
        fontSize: '11px',
        fontWeight: 500,
      },
    },
    axisBorder: { show: false },
    axisTicks: { show: false },
  },
  yaxis: {
    labels: {
      style: {
        colors: '#94A3B8',
        fontSize: '11px',
        fontWeight: 500,
      },
      formatter: (val) => {
        if (val === null || val === undefined) return '';
        if (val >= 1000000) return `Rp ${(val / 1000000).toFixed(1)} jt`;
        if (val >= 1000) return `Rp ${Math.round(val / 1000)} rb`;
        return `Rp ${Math.round(val)}`;
      },
    },
  },
  grid: {
    borderColor: '#F1F5F9',
    strokeDashArray: 3,
    yaxis: { lines: { show: true } },
    xaxis: { lines: { show: false } },
  },
  legend: { show: false },
  tooltip: {
    shared: true,
    intersect: false,
    theme: 'light',
    y: {
      formatter: (val) => formatRupiah(val),
    },
  },
}));

// Data Fetching
const fetchProductsDropdown = async () => {
  try {
    const res = await api.get('/products', { params: { all: 1 } });
    productsList.value = res.data.data || [];
  } catch (err) {
    console.error('Gagal memuat daftar produk:', err);
  }
};

const fetchWeeklyRecap = async (overrideWeek = null) => {
  isLoading.value = true;
  try {
    const params = {
      month: selectedMonth.value || '',
      weeks: 4,
    };

    if (selectedProductId.value) {
      params.product_id = selectedProductId.value;
    }
    if (overrideWeek) {
      params.week = overrideWeek;
    }

    const res = await api.get('/recaps/weekly', { params });
    if (res.data?.status === 'success') {
      recapData.value = res.data.data;
      selectedWeekKey.value = res.data.data?.filters?.selected_week || '';
    }
  } catch (err) {
    console.error('Gagal memuat rekap mingguan:', err);
    showNotification('error', err.response?.data?.message || 'Gagal memuat data rekap mingguan.');
  } finally {
    isLoading.value = false;
  }
};

// Filter Actions
const switchToLast4Weeks = () => {
  selectedMonth.value = '';
};

const resetToCurrentMonth = () => {
  selectedMonth.value = getCurrentYearMonth();
};

const selectWeek = (weekKey) => {
  if (!weekKey || weekKey === selectedWeekKey.value) return;
  fetchWeeklyRecap(weekKey);
};

// Modal Actions
const openWeekDetailModal = (week) => {
  modalWeek.value = week;
  isDetailModalOpen.value = true;
};

const closeDetailModal = () => {
  isDetailModalOpen.value = false;
  modalWeek.value = null;
};

const jumpToProductBreakdown = (weekKey) => {
  closeDetailModal();
  activeTab.value = 'products';
  if (weekKey && weekKey !== selectedWeekKey.value) {
    fetchWeeklyRecap(weekKey);
  }
};

// Export CSV
const exportWeeklyCsv = async () => {
  isExporting.value = true;
  try {
    const params = {
      month: selectedMonth.value || '',
      weeks: 4,
    };
    if (selectedProductId.value) {
      params.product_id = selectedProductId.value;
    }

    const response = await api.get('/recaps/weekly/export', {
      params,
      responseType: 'blob',
    });

    const url = window.URL.createObjectURL(new Blob([response.data], { type: 'text/csv;charset=utf-8;' }));
    const link = document.createElement('a');
    link.href = url;
    const suffix = selectedMonth.value ? selectedMonth.value.replace('-', '') : '4Minggu';
    link.setAttribute('download', `SweetBrew_Rekap_Mingguan_${suffix}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    window.URL.revokeObjectURL(url);

    showNotification('success', 'Rekap mingguan CSV berhasil diunduh.');
  } catch (err) {
    console.error('Gagal mengekspor CSV:', err);
    showNotification('error', 'Gagal mengekspor file CSV rekap mingguan.');
  } finally {
    isExporting.value = false;
  }
};

// Watchers
watch([selectedMonth, selectedProductId], () => {
  fetchWeeklyRecap();
});

onMounted(async () => {
  await Promise.all([fetchProductsDropdown(), fetchWeeklyRecap()]);
});
</script>

<template>
  <div class="space-y-6 pb-12">
    <!-- Notification Banner -->
    <div
      v-if="notification.show"
      :class="[
        'flex items-start justify-between p-4 rounded-2xl border text-xs sm:text-sm transition-all',
        notification.type === 'success'
          ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
          : 'bg-rose-50 border-rose-200 text-rose-800'
      ]"
    >
      <div class="flex items-center gap-3">
        <CheckCircle2 v-if="notification.type === 'success'" class="w-5 h-5 text-emerald-600 shrink-0" />
        <AlertCircle v-else class="w-5 h-5 text-rose-600 shrink-0" />
        <p class="font-medium">{{ notification.message }}</p>
      </div>
      <button type="button" @click="notification.show = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
        <X class="w-4 h-4" />
      </button>
    </div>

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
          Rekap Mingguan
        </h1>
        <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
          Rekapitulasi riwayat pemakaian bahan baku, belanja stok masuk, dan estimasi biaya mingguan
        </p>
      </div>

      <button
        type="button"
        @click="exportWeeklyCsv"
        :disabled="isExporting || isLoading"
        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 disabled:opacity-60 text-white font-medium text-xs sm:text-sm rounded-xl shadow-xs transition cursor-pointer shrink-0"
      >
        <Loader2 v-if="isExporting" class="w-4 h-4 animate-spin" />
        <Download v-else class="w-4 h-4" />
        <span>{{ isExporting ? 'Mengunduh...' : 'Export CSV' }}</span>
      </button>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
      <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
        <!-- Filter Bulan -->
        <div class="md:col-span-4">
          <div class="flex items-center justify-between mb-1.5">
            <label class="block text-xs font-semibold text-slate-700">
              Periode Bulan
            </label>
            <button
              v-if="selectedMonth"
              type="button"
              @click="switchToLast4Weeks"
              class="text-[11px] font-semibold text-emerald-700 hover:text-emerald-800 hover:underline cursor-pointer"
            >
              Lihat 4 Minggu Terakhir
            </button>
            <button
              v-else
              type="button"
              @click="resetToCurrentMonth"
              class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 hover:text-emerald-800 hover:underline cursor-pointer"
            >
              <RotateCcw class="w-3 h-3" />
              <span>Bulan Ini</span>
            </button>
          </div>
          <div class="relative">
            <Calendar class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              v-model="selectedMonth"
              type="month"
              class="w-full pl-10 pr-3.5 py-2.5 bg-slate-50/80 border border-slate-200 rounded-xl text-xs sm:text-sm text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition"
            />
          </div>
        </div>

        <!-- Filter Bahan Baku -->
        <div class="md:col-span-5">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">
            Filter Bahan Baku
          </label>
          <SearchableSelect
            v-model="selectedProductId"
            :options="productOptions"
            placeholder="Semua Bahan Baku"
            search-placeholder="Cari nama bahan baku atau SKU..."
          />
        </div>

        <!-- Active Period Indicator -->
        <div class="md:col-span-3 flex flex-col items-start md:items-end justify-center">
          <span class="text-[11px] font-medium text-slate-400">Periode Aktif</span>
          <div class="mt-1 inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200/70 text-emerald-800 text-xs font-semibold">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span>{{ recapData.filters?.period_label || 'Memuat...' }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Loading Overlay Placeholder -->
    <div v-if="isLoading && weeklyList.length === 0" class="py-20 text-center bg-white rounded-2xl border border-slate-200/80">
      <Loader2 class="w-8 h-8 animate-spin text-emerald-600 mx-auto mb-3" />
      <p class="text-sm font-medium text-slate-600">Menyusun rekap mutasi mingguan...</p>
    </div>

    <template v-else>
      <!-- 3 KPI Cards -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <!-- KPI 1: Total Pemakaian Minggu Ini -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs relative overflow-hidden">
          <div class="absolute left-0 top-4 bottom-4 w-1 rounded-r-full bg-slate-900"></div>
          <div class="flex items-start justify-between gap-3 pl-2">
            <div class="min-w-0">
              <p class="text-xs font-semibold text-slate-500">
                Total Pemakaian ({{ summary.focus_week_label }})
              </p>
              <h3 class="text-xl sm:text-2xl font-extrabold text-slate-900 mt-1.5 tracking-tight">
                {{ formatRupiah(summary.total_usage_value) }}
              </h3>
            </div>
            <span
              class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold border shrink-0"
              :class="trendMeta.class"
            >
              <component :is="trendMeta.icon" class="w-3 h-3" />
              <span>{{ trendMeta.text }}</span>
            </span>
          </div>
          <div class="mt-3 pt-3 border-t border-slate-100 pl-2 flex items-center justify-between text-[11px] text-slate-500">
            <span>{{ summary.focus_date_range }} · {{ summary.out_transaction_count }} log keluar</span>
            <span class="font-medium text-slate-400">{{ trendMeta.desc }}</span>
          </div>
        </div>

        <!-- KPI 2: Total Belanja Restock -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs relative overflow-hidden">
          <div class="absolute left-0 top-4 bottom-4 w-1 rounded-r-full bg-emerald-600"></div>
          <div class="flex items-start justify-between gap-3 pl-2">
            <div class="min-w-0">
              <p class="text-xs font-semibold text-slate-500">
                Total Belanja Restock ({{ summary.focus_week_label }})
              </p>
              <h3 class="text-xl sm:text-2xl font-extrabold text-slate-900 mt-1.5 tracking-tight">
                {{ formatRupiah(summary.total_purchase_value) }}
              </h3>
            </div>
            <div class="w-9 h-9 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
              <ShoppingBag class="w-4 h-4" />
            </div>
          </div>
          <div class="mt-3 pt-3 border-t border-slate-100 pl-2 flex items-center justify-between text-[11px] text-slate-500">
            <span>{{ summary.in_transaction_count }} log stok masuk</span>
            <span class="font-semibold text-emerald-700">
              Periode: {{ formatRupiah(summary.period_total_purchase_value) }}
            </span>
          </div>
        </div>

        <!-- KPI 3: Bahan Paling Banyak Terpakai -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs relative overflow-hidden">
          <div class="absolute left-0 top-4 bottom-4 w-1 rounded-r-full bg-amber-500"></div>
          <div class="flex items-start justify-between gap-3 pl-2">
            <div class="min-w-0 flex-1">
              <p class="text-xs font-semibold text-slate-500">
                Bahan Paling Banyak Terpakai
              </p>
              <h3
                class="text-base sm:text-lg font-extrabold text-slate-900 mt-1.5 tracking-tight truncate"
                :title="summary.top_used_product?.name || 'Belum ada pemakaian'"
              >
                {{ summary.top_used_product?.name || 'Belum ada pemakaian' }}
              </h3>
            </div>
            <div class="w-9 h-9 rounded-xl bg-amber-50 border border-amber-100 text-amber-600 flex items-center justify-center shrink-0">
              <Flame class="w-4 h-4" />
            </div>
          </div>
          <div class="mt-3 pt-3 border-t border-slate-100 pl-2 flex items-center justify-between text-[11px] text-slate-500">
            <template v-if="summary.top_used_product">
              <span class="font-mono bg-slate-100 text-slate-700 px-1.5 py-0.5 rounded font-semibold">
                {{ summary.top_used_product.sku }}
              </span>
              <span class="font-semibold text-slate-700">
                {{ formatNumber(summary.top_used_product.total_out) }} {{ summary.top_used_product.unit }}
                · {{ formatRupiah(summary.top_used_product.out_value) }}
              </span>
            </template>
            <span v-else class="text-slate-400">
              Tidak ada transaksi keluar pada {{ summary.focus_week_label }}
            </span>
          </div>
        </div>
      </div>

      <!-- Bar Chart Card -->
      <div class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-2xs">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
          <div>
            <h2 class="text-base font-bold text-slate-900">
              Perbandingan Nilai Pemakaian vs Belanja per Minggu
            </h2>
            <p class="text-xs text-slate-500 mt-0.5">
              Akumulasi nilai bahan baku keluar (konsumsi) dibandingkan belanja restock masuk (Senin–Minggu)
            </p>
          </div>

          <div class="flex items-center gap-4 text-xs font-semibold shrink-0">
            <div class="flex items-center gap-1.5 text-slate-700">
              <span class="w-3 h-3 rounded-xs bg-slate-900"></span>
              <span>Nilai Pemakaian</span>
            </div>
            <div class="flex items-center gap-1.5 text-emerald-700">
              <span class="w-3 h-3 rounded-xs bg-emerald-600"></span>
              <span>Belanja Restock</span>
            </div>
          </div>
        </div>

        <div class="relative">
          <div
            v-if="isLoading"
            class="absolute inset-0 bg-white/70 backdrop-blur-[1px] z-10 flex items-center justify-center rounded-xl"
          >
            <Loader2 class="w-6 h-6 animate-spin text-emerald-600" />
          </div>
          <apexchart
            type="bar"
            height="280"
            :options="chartOptions"
            :series="chartSeries"
          />
        </div>
      </div>

      <!-- 2 Interactive Tabs -->
      <div class="space-y-4">
        <!-- Tab Switcher + Active Week Indicator -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div class="inline-flex items-center gap-2 bg-white p-1.5 rounded-2xl border border-slate-200/80 shadow-2xs self-start">
            <button
              type="button"
              @click="activeTab = 'weekly'"
              class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold transition cursor-pointer"
              :class="
                activeTab === 'weekly'
                  ? 'bg-emerald-700 text-white shadow-2xs'
                  : 'text-slate-600 hover:text-slate-900 hover:bg-slate-50'
              "
            >
              <BarChart3 class="w-3.5 h-3.5" />
              <span>Rekap Per Minggu</span>
            </button>

            <button
              type="button"
              @click="activeTab = 'products'"
              class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold transition cursor-pointer"
              :class="
                activeTab === 'products'
                  ? 'bg-emerald-700 text-white shadow-2xs'
                  : 'text-slate-600 hover:text-slate-900 hover:bg-slate-50'
              "
            >
              <ListOrdered class="w-3.5 h-3.5" />
              <span>Rincian Per Bahan Baku</span>
            </button>
          </div>

          <!-- Week Pills when on Product Breakdown Tab -->
          <div v-if="activeTab === 'products' && weeklyList.length > 0" class="flex items-center gap-1.5 flex-wrap">
            <span class="text-xs font-medium text-slate-500 mr-1">Pilih Minggu:</span>
            <button
              v-for="w in weeklyList"
              :key="w.week_key"
              type="button"
              @click="selectWeek(w.week_key)"
              class="px-3 py-1.5 rounded-xl text-xs font-semibold border transition cursor-pointer"
              :class="
                w.week_key === selectedWeekKey
                  ? 'bg-emerald-50 border-emerald-400 text-emerald-800'
                  : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
              "
            >
              {{ w.label }} ({{ w.date_range_label }})
            </button>
          </div>
        </div>

        <!-- TAB 1: REKAP PER MINGGU -->
        <div
          v-if="activeTab === 'weekly'"
          class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden"
        >
          <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
              <h3 class="text-sm font-bold text-slate-900">Daftar Rekap Mingguan</h3>
              <p class="text-xs text-slate-500 mt-0.5">
                Klik baris minggu untuk melihat rincian bahan baku apa saja yang habis dan masuk pada minggu tersebut
              </p>
            </div>
            <span class="text-xs font-semibold text-slate-500">
              {{ weeklyList.length }} Minggu
            </span>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-slate-50/90 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                  <th class="py-3.5 px-6">Minggu &amp; Rentang Tanggal</th>
                  <th class="py-3.5 px-4 text-center">Transaksi</th>
                  <th class="py-3.5 px-4 text-right">Total Qty Keluar</th>
                  <th class="py-3.5 px-4 text-right">Nilai Pemakaian (Rp)</th>
                  <th class="py-3.5 px-4 text-right">Belanja Restock (Rp)</th>
                  <th class="py-3.5 px-4">Top Bahan Terpakai</th>
                  <th class="py-3.5 px-6 text-right">Rincian</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 text-xs sm:text-sm">
                <tr
                  v-for="week in weeklyList"
                  :key="week.week_key"
                  @click="openWeekDetailModal(week)"
                  class="hover:bg-emerald-50/40 transition cursor-pointer group"
                  :class="{ 'bg-emerald-50/20': week.week_key === selectedWeekKey }"
                >
                  <td class="py-4 px-6">
                    <div class="flex items-center gap-2">
                      <span class="font-bold text-slate-900">{{ week.label }}</span>
                      <span
                        v-if="week.week_key === selectedWeekKey"
                        class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700"
                      >
                        Fokus KPI
                      </span>
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5">{{ week.date_range_label }}</p>
                  </td>

                  <td class="py-4 px-4 text-center">
                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 font-semibold text-xs">
                      {{ week.transaction_count }} log
                    </span>
                    <div class="text-[11px] text-slate-400 mt-1">
                      {{ week.out_transaction_count }} keluar · {{ week.in_transaction_count }} masuk
                    </div>
                  </td>

                  <td class="py-4 px-4 text-right font-mono font-semibold text-slate-800">
                    {{ formatNumber(week.total_out_qty) }}
                    <div class="text-[11px] font-sans font-normal text-slate-400">
                      {{ week.used_products_count }} jenis bahan
                    </div>
                  </td>

                  <td class="py-4 px-4 text-right font-bold text-slate-900">
                    {{ formatRupiah(week.total_out_value) }}
                  </td>

                  <td class="py-4 px-4 text-right font-bold text-emerald-700">
                    {{ formatRupiah(week.total_in_value) }}
                  </td>

                  <td class="py-4 px-4">
                    <template v-if="week.top_product">
                      <p class="font-semibold text-slate-800 text-xs truncate max-w-[180px]" :title="week.top_product.name">
                        {{ week.top_product.name }}
                      </p>
                      <p class="text-[11px] text-slate-500">
                        {{ formatNumber(week.top_product.total_out) }} {{ week.top_product.unit }}
                      </p>
                    </template>
                    <span v-else class="text-xs text-slate-400">-</span>
                  </td>

                  <td class="py-4 px-6 text-right">
                    <button
                      type="button"
                      @click.stop="openWeekDetailModal(week)"
                      class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 group-hover:border-emerald-300 group-hover:bg-emerald-50 text-slate-700 group-hover:text-emerald-700 text-xs font-semibold transition cursor-pointer"
                    >
                      <Eye class="w-3.5 h-3.5" />
                      <span>Detail</span>
                    </button>
                  </td>
                </tr>

                <tr v-if="weeklyList.length === 0">
                  <td colspan="7" class="py-14 text-center text-slate-400 text-xs sm:text-sm">
                    <Package class="w-8 h-8 mx-auto mb-2 text-slate-300" />
                    Belum ada data mingguan untuk periode yang dipilih.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- TAB 2: RINCIAN PER BAHAN BAKU -->
        <div
          v-else
          class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden"
        >
          <div class="px-6 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
              <h3 class="text-sm font-bold text-slate-900">
                Rincian Bahan Baku — {{ activeWeekObj?.label || '-' }} ({{ activeWeekObj?.date_range_label || '-' }})
              </h3>
              <p class="text-xs text-slate-500 mt-0.5">
                Detail kuantitas masuk, pemakaian habis, stok aktual, dan estimasi biaya terpakai per item
              </p>
            </div>
            <span class="text-xs font-semibold text-emerald-700 bg-emerald-50 px-3 py-1 rounded-full border border-emerald-200/70 self-start sm:self-auto">
              {{ productBreakdown.length }} Bahan Aktif
            </span>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-slate-50/90 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                  <th class="py-3.5 px-6">SKU</th>
                  <th class="py-3.5 px-4">Nama Bahan Baku</th>
                  <th class="py-3.5 px-4">Satuan</th>
                  <th class="py-3.5 px-4 text-right">Total Masuk</th>
                  <th class="py-3.5 px-4 text-right">Total Habis (Keluar)</th>
                  <th class="py-3.5 px-4 text-right">Stok Saat Ini</th>
                  <th class="py-3.5 px-4 text-right">Harga Satuan</th>
                  <th class="py-3.5 px-6 text-right">Total Biaya Terpakai</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 text-xs sm:text-sm">
                <tr
                  v-for="item in productBreakdown"
                  :key="item.product_id"
                  class="hover:bg-slate-50/80 transition"
                >
                  <td class="py-3.5 px-6 font-mono text-xs text-slate-600 font-medium">
                    {{ item.sku }}
                  </td>

                  <td class="py-3.5 px-4">
                    <p class="font-semibold text-slate-900">{{ item.name }}</p>
                    <p class="text-[11px] text-slate-400">{{ item.category || 'Umum' }}</p>
                  </td>

                  <td class="py-3.5 px-4 text-slate-600">
                    {{ item.unit }}
                  </td>

                  <td class="py-3.5 px-4 text-right font-mono">
                    <span
                      v-if="item.total_in > 0"
                      class="inline-flex items-center gap-0.5 text-emerald-700 font-semibold"
                    >
                      <ArrowDownLeft class="w-3.5 h-3.5" />
                      +{{ formatNumber(item.total_in) }}
                    </span>
                    <span v-else class="text-slate-400">0</span>
                  </td>

                  <td class="py-3.5 px-4 text-right font-mono">
                    <span
                      v-if="item.total_out > 0"
                      class="inline-flex items-center gap-0.5 text-rose-600 font-semibold"
                    >
                      <ArrowUpRight class="w-3.5 h-3.5" />
                      -{{ formatNumber(item.total_out) }}
                    </span>
                    <span v-else class="text-slate-400">0</span>
                  </td>

                  <td class="py-3.5 px-4 text-right font-mono font-semibold text-slate-800">
                    {{ formatNumber(item.current_stock) }} {{ item.unit }}
                  </td>

                  <td class="py-3.5 px-4 text-right text-slate-600">
                    {{ formatRupiah(item.purchase_price) }}
                  </td>

                  <td class="py-3.5 px-6 text-right font-bold text-slate-900">
                    {{ formatRupiah(item.out_value) }}
                  </td>
                </tr>

                <tr v-if="productBreakdown.length === 0">
                  <td colspan="8" class="py-14 text-center text-slate-400 text-xs sm:text-sm">
                    <Package class="w-8 h-8 mx-auto mb-2 text-slate-300" />
                    Belum ada transaksi mutasi stok pada {{ activeWeekObj?.label || 'minggu ini' }}.
                  </td>
                </tr>
              </tbody>

              <tfoot v-if="productBreakdown.length > 0" class="bg-slate-50/90 border-t border-slate-200/80">
                <tr class="text-xs sm:text-sm font-bold text-slate-900">
                  <td colspan="3" class="py-3.5 px-6">
                    Total Akumulasi {{ activeWeekObj?.label }} ({{ breakdownTotals.txCount }} transaksi)
                  </td>
                  <td class="py-3.5 px-4 text-right text-emerald-700">
                    {{ formatRupiah(breakdownTotals.inValue) }}
                  </td>
                  <td colspan="3" class="py-3.5 px-4 text-right text-slate-500 font-medium text-xs">
                    Estimasi Total Biaya Pemakaian:
                  </td>
                  <td class="py-3.5 px-6 text-right text-slate-900">
                    {{ formatRupiah(breakdownTotals.outValue) }}
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>
      </div>
    </template>

    <!-- MODAL: RINCIAN MINGGU TERPILIH (SAAT BARIS MINGGU DIKLIK) -->
    <div
      v-if="isDetailModalOpen && modalWeek"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs overflow-y-auto"
      @click.self="closeDetailModal"
    >
      <div class="bg-white rounded-3xl shadow-2xl border border-slate-100 w-full max-w-3xl max-h-[88vh] flex flex-col overflow-hidden">
        <!-- Modal Header -->
        <div class="px-6 py-5 border-b border-slate-100 flex items-start justify-between gap-4">
          <div>
            <div class="flex items-center gap-2">
              <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">
                {{ modalWeek.label }}
              </span>
              <span class="text-xs font-medium text-slate-500">
                {{ modalWeek.date_range_label }}
              </span>
            </div>
            <h3 class="text-lg font-bold text-slate-900 mt-1.5">
              Rincian Pemakaian &amp; Pembelian Mingguan
            </h3>
          </div>

          <button
            type="button"
            @click="closeDetailModal"
            class="text-slate-400 hover:text-slate-600 p-1.5 rounded-xl hover:bg-slate-100 transition cursor-pointer"
          >
            <X class="w-4 h-4" />
          </button>
        </div>

        <!-- Mini Summary Row -->
        <div class="px-6 py-3.5 bg-slate-50/80 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
          <div class="bg-white rounded-xl p-3 border border-slate-200/70">
            <span class="text-slate-400 font-medium">Total Nilai Pemakaian</span>
            <p class="font-bold text-slate-900 text-sm mt-0.5">{{ formatRupiah(modalWeek.total_out_value) }}</p>
          </div>
          <div class="bg-white rounded-xl p-3 border border-slate-200/70">
            <span class="text-slate-400 font-medium">Total Belanja Restock</span>
            <p class="font-bold text-emerald-700 text-sm mt-0.5">{{ formatRupiah(modalWeek.total_in_value) }}</p>
          </div>
          <div class="bg-white rounded-xl p-3 border border-slate-200/70">
            <span class="text-slate-400 font-medium">Total Aktivitas Mutasi</span>
            <p class="font-bold text-slate-900 text-sm mt-0.5">
              {{ modalWeek.transaction_count }} transaksi ({{ modalWeek.items?.length || 0 }} bahan)
            </p>
          </div>
        </div>

        <!-- Modal Body Table -->
        <div class="flex-1 overflow-y-auto p-6">
          <div v-if="!modalWeek.items || modalWeek.items.length === 0" class="py-12 text-center text-slate-400 text-sm">
            <Package class="w-8 h-8 mx-auto mb-2 text-slate-300" />
            Tidak ada mutasi stok masuk maupun keluar pada minggu ini.
          </div>

          <div v-else class="border border-slate-200/80 rounded-2xl overflow-hidden">
            <table class="w-full text-left border-collapse text-xs">
              <thead>
                <tr class="bg-slate-50 border-b border-slate-200/80 text-[11px] font-bold uppercase text-slate-500">
                  <th class="py-3 px-4">Bahan Baku</th>
                  <th class="py-3 px-3 text-right">Masuk</th>
                  <th class="py-3 px-3 text-right">Habis (Keluar)</th>
                  <th class="py-3 px-3 text-right">Stok Kini</th>
                  <th class="py-3 px-4 text-right">Biaya Terpakai</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="item in modalWeek.items" :key="item.product_id" class="hover:bg-slate-50/70">
                  <td class="py-3 px-4">
                    <p class="font-bold text-slate-900">{{ item.name }}</p>
                    <p class="text-[11px] font-mono text-slate-400">{{ item.sku }}</p>
                  </td>
                  <td class="py-3 px-3 text-right font-mono font-semibold text-emerald-700">
                    {{ item.total_in > 0 ? `+${formatNumber(item.total_in)} ${item.unit}` : '-' }}
                  </td>
                  <td class="py-3 px-3 text-right font-mono font-semibold text-rose-600">
                    {{ item.total_out > 0 ? `-${formatNumber(item.total_out)} ${item.unit}` : '-' }}
                  </td>
                  <td class="py-3 px-3 text-right font-mono text-slate-700">
                    {{ formatNumber(item.current_stock) }} {{ item.unit }}
                  </td>
                  <td class="py-3 px-4 text-right font-bold text-slate-900">
                    {{ formatRupiah(item.out_value) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Modal Footer -->
        <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/60 flex items-center justify-end gap-2.5">
          <button
            type="button"
            @click="closeDetailModal"
            class="px-4 py-2 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold rounded-xl transition cursor-pointer"
          >
            Tutup
          </button>
          <button
            type="button"
            @click="jumpToProductBreakdown(modalWeek.week_key)"
            class="px-4 py-2 bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold rounded-xl shadow-xs transition cursor-pointer"
          >
            Buka di Tab Rincian Bahan
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
