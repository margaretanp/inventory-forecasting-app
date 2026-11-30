<script setup>
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from 'vue'
import { useRouter } from 'vue-router'
import {
  Box,
  AlertCircle,
  AlertTriangle,
  ShieldCheck,
  SlidersHorizontal,
  Sparkles,
  Upload,
  Download,
  Printer,
  ChevronDown,
  ArrowRight,
  Mail,
  CheckCircle2,
  XCircle,
  Info,
  Search,
  X,
  Check
} from 'lucide-vue-next'
import api from '../api/axios'
import ImportModal from '../components/ImportModal.vue'
import SearchableSelect from '../components/SearchableSelect.vue'

const router = useRouter()

// --- State ---
const isLoading = ref(true)
const isChartLoading = ref(false)
const isOptimizingAlpha = ref(false)
const isExportDropdownOpen = ref(false)
const isImportModalOpen = ref(false)

// Toast
const toastMessage = ref('')
const toastType = ref('success') // 'success' | 'error' | 'info'
let toastTimeout = null

const showToast = (msg, type = 'success') => {
  if (toastTimeout) clearTimeout(toastTimeout)
  toastMessage.value = msg
  toastType.value = type
  toastTimeout = setTimeout(() => {
    toastMessage.value = ''
  }, 4000)
}

// KPI & Pipeline Summary
const summary = ref({
  total_products: 0,
  total_valuation: 0,
  critical_count: 0,
  warning_count: 0,
  safe_count: 0,
  to_order_count: 0,
  restock_sneak_peek: {
    to_order: { count: 0, items: [] },
    purchased: { count: 0, items: [] },
    received: { count: 0, items: [] },
  },
})

// Products list for dropdown
const products = ref([])
const selectedProductId = ref('')
const alpha = ref(0.35)

// Forecast Details
const forecastData = ref({
  product: null,
  alpha: 0.35,
  mape: 0,
  mape_category: 'Sangat Akurat',
  mape_badge_color: 'emerald',
  next_period_label: 'Des 26',
  next_forecast_qty: 0,
  chart: {
    labels: ['Jun 26', 'Jul 26', 'Agu 26', 'Sep 26', 'Okt 26', 'Nov 26'],
    actual: [0, 0, 0, 0, 0, 0],
    forecast: [0, 0, 0, 0, 0, 0],
  },
  has_active_order: false,
  active_order_status: null,
})

// Selected Product shortcut
const product = computed(() => {
  return forecastData.value?.product || {
    id: null,
    sku: '-',
    name: 'Memuat...',
    unit: 'unit',
    category: '-',
    lead_time_days: 0,
    current_stock: 0,
    safety_stock: 0,
    reorder_point: 0,
    purchase_price: 0,
    status: 'safe',
  }
})

// --- Formatters ---
const formatRupiah = (val) => {
  const num = Math.round(Number(val) || 0)
  return 'Rp ' + new Intl.NumberFormat('id-ID').format(num)
}

const formatNumber = (val) => {
  const num = Number(val) || 0
  return new Intl.NumberFormat('id-ID', {
    maximumFractionDigits: 1,
    minimumFractionDigits: Number.isInteger(num) ? 0 : 1,
  }).format(num)
}

// --- Stock Ruler Math ---
const rulerMaxVal = computed(() => {
  const rop = Number(product.value.reorder_point) || 10
  const stock = Number(product.value.current_stock) || 0
  const ss = Number(product.value.safety_stock) || 5
  return Math.max(rop * 1.5, stock * 1.25, ss * 2.5, 15)
})

const criticalWidthPercent = computed(() => {
  const ss = Number(product.value.safety_stock) || 0
  const pct = (ss / rulerMaxVal.value) * 100
  return Math.min(60, Math.max(10, pct))
})

const ropWidthPercent = computed(() => {
  const ss = Number(product.value.safety_stock) || 0
  const rop = Number(product.value.reorder_point) || 0
  const diff = Math.max(0, rop - ss)
  const pct = (diff / rulerMaxVal.value) * 100
  return Math.min(50, Math.max(15, pct))
})

const safeWidthPercent = computed(() => {
  return Math.max(15, 100 - criticalWidthPercent.value - ropWidthPercent.value)
})

const pinPositionPercent = computed(() => {
  const stock = Number(product.value.current_stock) || 0
  const pct = (stock / rulerMaxVal.value) * 100
  return Math.min(96, Math.max(3, pct))
})

// --- Slider Progress Gradient ---
const sliderBackground = computed(() => {
  const min = 0.05
  const max = 0.95
  const current = alpha.value
  const pct = ((current - min) / (max - min)) * 100
  return `linear-gradient(to right, #059669 0%, #059669 ${pct}%, #E2E8F0 ${pct}%, #E2E8F0 100%)`
})

// --- ApexCharts Configuration ---
const chartSeries = computed(() => [
  {
    name: 'Pemakaian Aktual',
    type: 'line',
    data: forecastData.value?.chart?.actual || [],
  },
  {
    name: 'Proyeksi SES',
    type: 'area',
    data: forecastData.value?.chart?.forecast || [],
  },
])

const chartOptions = computed(() => ({
  chart: {
    type: 'line',
    height: 290,
    toolbar: { show: false },
    zoom: { enabled: false },
    animations: {
      enabled: true,
      easing: 'easeinout',
      speed: 400,
    },
    fontFamily: 'inherit',
  },
  colors: ['#0F172A', '#059669'],
  stroke: {
    curve: 'smooth',
    width: [2.5, 2.5],
    dashArray: [0, 5],
  },
  fill: {
    type: ['solid', 'gradient'],
    gradient: {
      shade: 'light',
      type: 'vertical',
      shadeIntensity: 0.15,
      gradientToColors: ['#059669'],
      inverseColors: false,
      opacityFrom: [1, 0.22],
      opacityTo: [1, 0.01],
      stops: [0, 90, 100],
    },
  },
  markers: {
    size: [4.5, 4.5],
    colors: ['#0F172A', '#FFFFFF'],
    strokeColors: ['#0F172A', '#059669'],
    strokeWidth: 2,
    hover: { size: 6 },
  },
  xaxis: {
    categories: forecastData.value?.chart?.labels || [],
    labels: {
      style: {
        colors: '#94A3B8',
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
      formatter: (val) => (val !== null && val !== undefined ? Math.round(val) : ''),
    },
  },
  grid: {
    borderColor: '#F1F5F9',
    strokeDashArray: 3,
    xaxis: { lines: { show: false } },
    yaxis: { lines: { show: true } },
    padding: { top: 10, right: 15, bottom: 0, left: 10 },
  },
  legend: { show: false },
  tooltip: {
    shared: true,
    intersect: false,
    theme: 'light',
    y: {
      formatter: (val) => (val !== null && val !== undefined ? `${val} ${product.value.unit || 'unit'}` : '-'),
    },
  },
}))

// --- Data Fetching ---
const fetchSummary = async () => {
  try {
    const res = await api.get('/dashboard/summary')
    if (res.data?.status === 'success') {
      summary.value = res.data.data
    }
  } catch (err) {
    console.error('Error fetching dashboard summary:', err)
  }
}

const fetchProducts = async () => {
  try {
    const res = await api.get('/products?all=1')
    if (res.data?.status === 'success') {
      products.value = res.data.data || []
      if (products.value.length > 0 && !selectedProductId.value) {
        selectedProductId.value = products.value[0].id
      }
    }
  } catch (err) {
    console.error('Error fetching products:', err)
  }
}

const fetchForecast = async (productId, alphaVal) => {
  isChartLoading.value = true
  try {
    const params = {}
    if (productId) params.product_id = productId
    if (alphaVal !== undefined && alphaVal !== null) params.alpha = alphaVal

    const res = await api.get('/dashboard/forecast', { params })
    if (res.data?.status === 'success') {
      forecastData.value = res.data.data
      alpha.value = Number(res.data.data.alpha)
      if (res.data.data.product?.id) {
        selectedProductId.value = res.data.data.product.id
      }
    }
  } catch (err) {
    console.error('Error fetching forecast:', err)
    showToast('Gagal memuat proyeksi SES untuk produk ini.', 'error')
  } finally {
    isChartLoading.value = false
  }
}

const onProductChange = () => {
  if (selectedProductId.value) {
    fetchForecast(selectedProductId.value, alpha.value)
  }
}

// Alpha Slider Debounce
let alphaTimeout = null
const onAlphaSliderInput = () => {
  if (alphaTimeout) clearTimeout(alphaTimeout)
  alphaTimeout = setTimeout(() => {
    fetchForecast(selectedProductId.value, alpha.value)
  }, 250)
}

// Auto-Best Alpha
const runAutoBestAlpha = async () => {
  if (!selectedProductId.value || isOptimizingAlpha.value) return

  isOptimizingAlpha.value = true
  try {
    const res = await api.post('/dashboard/forecast/auto-alpha', {
      product_id: selectedProductId.value,
    })

    if (res.data?.status === 'success') {
      alpha.value = Number(res.data.best_alpha)
      if (res.data.data) {
        forecastData.value = res.data.data
      } else {
        await fetchForecast(selectedProductId.value, alpha.value)
      }
      showToast(res.data.message || `Optimal α = ${alpha.value} diterapkan!`, 'success')
    }
  } catch (err) {
    console.error('Error auto-optimizing alpha:', err)
    showToast('Gagal mencari nilai alpha optimal.', 'error')
  } finally {
    isOptimizingAlpha.value = false
  }
}

// Download CSV Report
const isExporting = ref(false)
const downloadCsvReport = async () => {
  isExportDropdownOpen.value = false
  isExporting.value = true
  try {
    const response = await api.get('/dashboard/export', {
      responseType: 'blob',
    })

    const url = window.URL.createObjectURL(new Blob([response.data], { type: 'text/csv;charset=utf-8;' }))
    const link = document.createElement('a')
    link.href = url
    link.setAttribute('download', `SweetBrew_Inventory_Report_${new Date().toISOString().slice(0, 10)}.csv`)
    document.body.appendChild(link)
    link.click()
    document.body.removeChild(link)
    window.URL.revokeObjectURL(url)

    showToast('Laporan CSV berhasil diunduh.', 'success')
  } catch (err) {
    console.error('Error downloading report:', err)
    showToast('Gagal mengunduh laporan CSV.', 'error')
  } finally {
    isExporting.value = false
  }
}

// Print / PDF Report
const printReport = () => {
  isExportDropdownOpen.value = false
  window.print()
}

// Handle Import Completed
const onImportSuccess = async () => {
  showToast('Data inventaris berhasil diimpor & diperbarui!', 'success')
  await Promise.all([fetchSummary(), fetchProducts(), fetchForecast(selectedProductId.value, alpha.value)])
}

// Options for SearchableSelect
const productOptions = computed(() => {
  return products.value.map((p) => ({
    value: p.id,
    label: p.name,
    badge: p.sku,
    statusDot: p.status,
    searchText: `${p.name} ${p.sku} ${p.category || ''}`,
  }))
})

// Close dropdown on outside click
const closeDropdown = (e) => {
  if (!e.target.closest('#export-dropdown-container')) {
    isExportDropdownOpen.value = false
  }
}

onMounted(async () => {
  document.addEventListener('click', closeDropdown)
  try {
    await Promise.all([fetchSummary(), fetchProducts()])
    await fetchForecast(selectedProductId.value, alpha.value)
  } finally {
    isLoading.value = false
  }
})

onUnmounted(() => {
  document.removeEventListener('click', closeDropdown)
  if (toastTimeout) clearTimeout(toastTimeout)
  if (alphaTimeout) clearTimeout(alphaTimeout)
})
</script>

<template>
  <div class="space-y-6 pb-12">
    <!-- Floating Toast Notification -->
    <transition
      enter-active-class="transform ease-out duration-300 transition"
      enter-from-class="translate-y-2 opacity-0 sm:translate-y-0 sm:translate-x-2"
      enter-to-class="translate-y-0 opacity-100 sm:translate-x-0"
      leave-active-class="transition ease-in duration-200"
      leave-from-class="opacity-100"
      leave-to-class="opacity-0"
    >
      <div
        v-if="toastMessage"
        class="fixed bottom-6 right-6 z-50 flex items-center gap-3 px-4 py-3 rounded-2xl shadow-xl text-xs font-semibold border backdrop-blur-md"
        :class="[
          toastType === 'success' ? 'bg-emerald-900 text-white border-emerald-700' : '',
          toastType === 'error' ? 'bg-rose-900 text-white border-rose-700' : '',
          toastType === 'info' ? 'bg-slate-900 text-white border-slate-700' : '',
        ]"
      >
        <CheckCircle2 v-if="toastType === 'success'" class="w-4 h-4 text-emerald-400 shrink-0" />
        <XCircle v-else-if="toastType === 'error'" class="w-4 h-4 text-rose-400 shrink-0" />
        <Info v-else class="w-4 h-4 text-amber-400 shrink-0" />
        <span>{{ toastMessage }}</span>
      </div>
    </transition>

    <!-- Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
          Dashboard & Forecasting
        </h1>
        <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
          Monitoring persediaan & proyeksi kebutuhan metode SES
        </p>
      </div>

      <!-- Action Buttons -->
      <div class="flex items-center gap-3 print:hidden">
        <!-- Export Dropdown -->
        <div id="export-dropdown-container" class="relative">
          <button
            type="button"
            @click="isExportDropdownOpen = !isExportDropdownOpen"
            class="bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 font-medium text-xs sm:text-sm px-4 py-2.5 rounded-xl flex items-center gap-2 shadow-2xs transition-all active:scale-95"
          >
            <Download class="w-4 h-4 text-slate-500" />
            <span>Export Laporan</span>
            <ChevronDown class="w-3.5 h-3.5 text-slate-400 transition-transform" :class="{ 'rotate-180': isExportDropdownOpen }" />
          </button>

          <!-- Dropdown Menu -->
          <div
            v-if="isExportDropdownOpen"
            class="absolute right-0 mt-2 w-56 bg-white rounded-2xl shadow-xl border border-slate-100 p-1.5 z-30 animate-in fade-in zoom-in-95 duration-150"
          >
            <button
              @click="downloadCsvReport"
              class="w-full flex items-center gap-2.5 px-3 py-2.5 text-left text-xs font-semibold text-slate-700 hover:text-emerald-700 hover:bg-emerald-50 rounded-xl transition-colors"
            >
              <Download class="w-4 h-4 text-slate-400" />
              <span>Download CSV (Bahan Baku)</span>
            </button>
            <button
              @click="printReport"
              class="w-full flex items-center gap-2.5 px-3 py-2.5 text-left text-xs font-semibold text-slate-700 hover:text-emerald-700 hover:bg-emerald-50 rounded-xl transition-colors"
            >
              <Printer class="w-4 h-4 text-slate-400" />
              <span>Cetak / Print PDF</span>
            </button>
          </div>
        </div>

        <!-- Import Button (Solid Emerald) -->
        <button
          type="button"
          @click="isImportModalOpen = true"
          class="bg-emerald-700 hover:bg-emerald-800 text-white font-medium text-xs sm:text-sm px-4 py-2.5 rounded-xl flex items-center gap-2 shadow-sm transition-all active:scale-95"
        >
          <Upload class="w-4 h-4" />
          <span>Import Data (CSV / Excel)</span>
        </button>
      </div>
    </div>

    <!-- 4 KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <!-- Total Bahan Baku -->
      <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-2xs relative overflow-hidden flex flex-col justify-between">
        <div class="absolute left-0 top-0 bottom-0 w-1.5 bg-emerald-600 rounded-l-2xl"></div>
        <div class="flex items-center justify-between text-slate-500 mb-2 pl-2">
          <span class="text-xs font-semibold text-slate-600">Total Bahan Baku</span>
          <Box class="w-4 h-4 text-emerald-600" />
        </div>
        <div class="flex items-baseline justify-between pl-2 mt-1">
          <span class="text-3xl font-extrabold text-slate-900 tracking-tight">
            {{ summary.total_products }}
          </span>
          <span class="text-xs font-bold text-slate-500">
            {{ formatRupiah(summary.total_valuation) }}
          </span>
        </div>
      </div>

      <!-- Status Critical -->
      <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-2xs relative overflow-hidden flex flex-col justify-between">
        <div class="absolute left-0 top-0 bottom-0 w-1.5 bg-red-500 rounded-l-2xl"></div>
        <div class="flex items-center justify-between text-slate-500 mb-2 pl-2">
          <span class="text-xs font-semibold text-slate-600">Status Critical</span>
          <AlertCircle class="w-4 h-4 text-red-500" />
        </div>
        <div class="flex items-baseline justify-between pl-2 mt-1">
          <span class="text-3xl font-extrabold text-red-600 tracking-tight">
            {{ summary.critical_count }}
          </span>
          <span class="text-xs font-medium text-slate-400">
            Stok ≤ Safety Stock
          </span>
        </div>
      </div>

      <!-- Status Warning (ROP) -->
      <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-2xs relative overflow-hidden flex flex-col justify-between">
        <div class="absolute left-0 top-0 bottom-0 w-1.5 bg-amber-500 rounded-l-2xl"></div>
        <div class="flex items-center justify-between text-slate-500 mb-2 pl-2">
          <span class="text-xs font-semibold text-slate-600">Status Warning (ROP)</span>
          <AlertTriangle class="w-4 h-4 text-amber-500" />
        </div>
        <div class="flex items-baseline justify-between pl-2 mt-1">
          <span class="text-3xl font-extrabold text-amber-600 tracking-tight">
            {{ summary.warning_count }}
          </span>
          <span class="text-xs font-medium text-slate-400">
            Menyentuh titik ROP
          </span>
        </div>
      </div>

      <!-- Status Safe -->
      <div class="bg-white rounded-2xl border border-slate-100 p-5 shadow-2xs relative overflow-hidden flex flex-col justify-between">
        <div class="absolute left-0 top-0 bottom-0 w-1.5 bg-emerald-600 rounded-l-2xl"></div>
        <div class="flex items-center justify-between text-slate-500 mb-2 pl-2">
          <span class="text-xs font-semibold text-slate-600">Status Safe</span>
          <ShieldCheck class="w-4 h-4 text-emerald-600" />
        </div>
        <div class="flex items-baseline justify-between pl-2 mt-1">
          <span class="text-3xl font-extrabold text-emerald-600 tracking-tight">
            {{ summary.safe_count }}
          </span>
          <span class="text-xs font-medium text-slate-400">
            Di atas batas ROP
          </span>
        </div>
      </div>
    </div>

    <!-- Main Forecasting Area (2 Columns) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
      
      <!-- Left Column (~65% / 7-8 cols): Chart + Alpha Tuner -->
      <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs flex flex-col justify-between">
        <!-- Chart Header & Filter -->
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4 pb-3">
          <div>
            <h2 class="text-base sm:text-lg font-bold text-slate-900 tracking-tight">
              Proyeksi Permintaan · Actual vs SES Forecast
            </h2>
            <!-- Custom Legend -->
            <div class="flex items-center gap-5 mt-1.5 text-xs text-slate-600">
              <div class="flex items-center gap-2">
                <span class="w-4 h-0.5 bg-slate-900 rounded-full inline-block"></span>
                <span class="font-medium text-slate-800">Pemakaian Aktual</span>
              </div>
              <div class="flex items-center gap-2">
                <span class="w-4 border-b-2 border-dashed border-emerald-600 inline-block"></span>
                <span class="font-medium text-emerald-700">Proyeksi SES</span>
              </div>
            </div>
          </div>

          <!-- Product Filter SearchableSelect -->
          <div class="w-full sm:w-80">
            <label class="block text-[11px] font-semibold text-slate-400 mb-1">
              Filter Produk
            </label>
            <SearchableSelect
              v-model="selectedProductId"
              :options="productOptions"
              placeholder="Pilih Bahan Baku..."
              search-placeholder="Cari nama bahan atau SKU..."
              empty-text="Bahan baku tidak ditemukan"
              @change="onProductChange"
            />
          </div>
        </div>

        <!-- Precision Alpha (α) Tuner Box -->
        <div class="bg-slate-50/80 border border-slate-200/70 rounded-2xl p-4 my-3">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <!-- Left: Title & Alpha Pill -->
            <div class="flex items-center gap-2.5">
              <SlidersHorizontal class="w-4 h-4 text-emerald-600" />
              <span class="text-xs sm:text-sm font-bold text-slate-800">
                Precision Alpha (α) Tuner
              </span>
              <span class="bg-white border border-slate-200 text-emerald-700 font-mono font-bold text-xs px-2.5 py-0.5 rounded-lg shadow-2xs">
                α = {{ Number(alpha).toFixed(2) }}
              </span>
            </div>

            <!-- Right: MAPE badge & Auto-Best Button -->
            <div class="flex items-center gap-2.5">
              <!-- MAPE Badge -->
              <span
                class="text-[11px] sm:text-xs font-bold px-3 py-1 rounded-full border flex items-center gap-1.5"
                :class="[
                  forecastData.mape < 10 ? 'bg-emerald-50 text-emerald-700 border-emerald-200/80' : '',
                  forecastData.mape >= 10 && forecastData.mape <= 20 ? 'bg-blue-50 text-blue-700 border-blue-200/80' : '',
                  forecastData.mape > 20 && forecastData.mape <= 50 ? 'bg-amber-50 text-amber-700 border-amber-200/80' : '',
                  forecastData.mape > 50 ? 'bg-rose-50 text-rose-700 border-rose-200/80' : '',
                ]"
              >
                MAPE {{ forecastData.mape }}% · {{ forecastData.mape_category }}
              </span>

              <!-- Auto-Best Alpha Button (Dark Slate) -->
              <button
                type="button"
                @click="runAutoBestAlpha"
                :disabled="isOptimizingAlpha"
                class="bg-slate-900 hover:bg-slate-800 disabled:opacity-50 text-white text-xs font-semibold px-3.5 py-1.5 rounded-full flex items-center gap-1.5 transition-all active:scale-95 shadow-2xs cursor-pointer"
              >
                <Sparkles class="w-3.5 h-3.5 text-amber-300" :class="{ 'animate-spin': isOptimizingAlpha }" />
                <span>{{ isOptimizingAlpha ? 'Mengoptimalkan...' : 'Auto-Best α' }}</span>
              </button>
            </div>
          </div>

          <!-- Slider Row -->
          <div class="mt-4 px-1">
            <input
              type="range"
              min="0.05"
              max="0.95"
              step="0.05"
              v-model.number="alpha"
              @input="onAlphaSliderInput"
              :style="{ background: sliderBackground }"
              class="alpha-slider w-full h-2 rounded-full cursor-pointer appearance-none outline-none"
            />
            <!-- Ticks -->
            <div class="flex justify-between text-[10px] font-mono text-slate-400 mt-2 px-0.5">
              <span>0.05</span>
              <span>0.20</span>
              <span>0.35</span>
              <span>0.50</span>
              <span>0.65</span>
              <span>0.80</span>
              <span>0.95</span>
            </div>
          </div>
        </div>

        <!-- ApexCharts -->
        <div class="mt-2 relative min-h-[290px]">
          <div v-if="isChartLoading" class="absolute inset-0 bg-white/60 backdrop-blur-2xs flex items-center justify-center z-10">
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-500">
              <div class="w-4 h-4 border-2 border-emerald-600 border-t-transparent rounded-full animate-spin"></div>
              <span>Menghitung proyeksi...</span>
            </div>
          </div>
          <apexchart
            type="line"
            height="290"
            :options="chartOptions"
            :series="chartSeries"
          />
        </div>
      </div>

      <!-- Right Column (~35% / 4-5 cols): Selected Product Details -->
      <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs flex flex-col justify-between">
        <div>
          <!-- Header: SKU & Status Badge -->
          <div class="flex items-center justify-between">
            <span class="text-xs font-mono font-bold text-slate-400 tracking-wider">
              {{ product.sku }}
            </span>
            <span
              class="text-xs font-bold px-2.5 py-0.5 rounded-full capitalize"
              :class="[
                product.status === 'critical' ? 'bg-rose-50 text-rose-600 border border-rose-200' : '',
                product.status === 'warning' ? 'bg-amber-50 text-amber-600 border border-amber-200' : '',
                product.status === 'safe' ? 'bg-emerald-50 text-emerald-600 border border-emerald-200' : '',
              ]"
            >
              {{ product.status }}
            </span>
          </div>

          <!-- Product Name & Lead Time -->
          <h3 class="text-base sm:text-lg font-bold text-slate-900 mt-2 line-clamp-1" :title="product.name">
            {{ product.name }}
          </h3>
          <p class="text-xs text-slate-500 font-medium mt-0.5">
            Lead time <span class="font-bold text-slate-800">{{ product.lead_time_days }} hari</span>
          </p>

          <!-- Penggaris Ambang Stok -->
          <div class="mt-5 pt-4 border-t border-slate-100">
            <div class="flex items-center justify-between text-xs mb-4">
              <span class="font-bold text-slate-800">Penggaris Ambang Stok</span>
              <span class="font-bold text-slate-800">
                Posisi: {{ product.current_stock }} {{ product.unit }}
              </span>
            </div>

            <!-- Horizontal 3-Segment Ruler Bar with Pin Marker -->
            <div class="relative pt-5 pb-1">
              <!-- Pin Marker -->
              <div
                class="absolute -top-1 flex flex-col items-center pointer-events-none transition-all duration-300 z-10"
                :style="{ left: `${pinPositionPercent}%`, transform: 'translateX(-50%)' }"
              >
                <span class="text-[10px] font-extrabold text-slate-900 leading-none mb-0.5">
                  {{ product.current_stock }}
                </span>
                <div class="w-1 h-5 bg-slate-900 rounded-full shadow-2xs"></div>
              </div>

              <!-- Bar Segments -->
              <div class="w-full h-3 rounded-full overflow-hidden flex bg-slate-100 shadow-inner">
                <!-- Critical Segment (Red/Pink) -->
                <div
                  class="bg-[#FCA5A5] h-full transition-all duration-300"
                  :style="{ width: `${criticalWidthPercent}%` }"
                  title="Zona Critical (Stok <= Safety Stock)"
                ></div>
                <!-- Warning / ROP Segment (Amber/Yellow) -->
                <div
                  class="bg-[#FDE68A] h-full transition-all duration-300"
                  :style="{ width: `${ropWidthPercent}%` }"
                  title="Zona Warning (Stok <= ROP)"
                ></div>
                <!-- Safe Segment (Green/Mint) -->
                <div
                  class="bg-[#A7F3D0] h-full transition-all duration-300 flex-1"
                  title="Zona Safe (Stok > ROP)"
                ></div>
              </div>
            </div>

            <!-- 3 Mini Range Boxes Below Ruler -->
            <div class="grid grid-cols-3 gap-2 mt-3">
              <div class="bg-rose-50/80 border border-rose-100 rounded-xl p-2 text-center">
                <span class="block text-[10px] font-semibold text-rose-600">Critical</span>
                <span class="block text-xs font-extrabold text-rose-600 mt-0.5">
                  0-{{ product.safety_stock }}
                </span>
              </div>
              <div class="bg-amber-50/80 border border-amber-100 rounded-xl p-2 text-center">
                <span class="block text-[10px] font-semibold text-amber-600">ROP</span>
                <span class="block text-xs font-extrabold text-amber-600 mt-0.5">
                  ≤ {{ product.reorder_point }}
                </span>
              </div>
              <div class="bg-emerald-50/80 border border-emerald-100 rounded-xl p-2 text-center">
                <span class="block text-[10px] font-semibold text-emerald-600">Safe</span>
                <span class="block text-xs font-extrabold text-emerald-600 mt-0.5">
                  > {{ product.reorder_point }}
                </span>
              </div>
            </div>
          </div>

          <!-- Metrics Table List -->
          <div class="mt-5 pt-4 border-t border-slate-100 space-y-3 text-xs sm:text-sm">
            <div class="flex items-center justify-between text-slate-600">
              <span class="font-medium">Stok Saat Ini</span>
              <span class="font-extrabold text-slate-900">
                {{ product.current_stock }} {{ product.unit }}
              </span>
            </div>

            <div class="flex items-center justify-between">
              <span class="font-medium text-slate-600">Prediksi Bulan Depan (F t+1)</span>
              <span class="text-emerald-600 font-semibold text-sm sm:text-base">
                {{ formatNumber(forecastData.next_forecast_qty) }} {{ product.unit }}
              </span>
            </div>

            <div class="flex items-center justify-between text-slate-600">
              <span class="font-medium">Safety Stock (SS)</span>
              <span class="font-bold text-slate-900">
                {{ product.safety_stock }} {{ product.unit }}
              </span>
            </div>

            <div class="flex items-center justify-between text-slate-600">
              <span class="font-medium">Reorder Point (ROP)</span>
              <span class="font-bold text-slate-900">
                {{ product.reorder_point }} {{ product.unit }}
              </span>
            </div>

            <div class="flex items-center justify-between text-slate-600">
              <span class="font-medium">Akurasi MAPE</span>
              <span class="font-extrabold text-slate-900">
                {{ forecastData.mape }}%
              </span>
            </div>
          </div>
        </div>

        <!-- Alert Box (Critical / Warning Notification) -->
        <div
          v-if="product.status === 'critical' || product.status === 'warning'"
          class="bg-rose-50/80 border border-rose-100 rounded-2xl p-4 mt-5 space-y-2.5"
        >
          <div class="flex items-center gap-2 flex-wrap">
            <span class="bg-slate-900 text-white text-[10px] font-bold px-2.5 py-1 rounded-md">
              Auto-Added to Pipeline
            </span>
            <span class="bg-white border border-rose-200 text-rose-600 text-[10px] font-bold px-2 py-1 rounded-md flex items-center gap-1">
              <Mail class="w-3 h-3 text-rose-500" />
              <span>Email Alert Terkirim</span>
            </span>
          </div>
          <p class="text-xs text-rose-800 leading-relaxed font-medium">
            <span v-if="product.status === 'critical'">
              Stok menyentuh zona Critical. Tiket pembelian telah masuk ke kolom To Order.
            </span>
            <span v-else>
              Stok menyentuh titik ROP. Disarankan segera melakukan pemesanan ulang ke supplier.
            </span>
          </p>
        </div>
      </div>

    </div>

    <!-- Bottom Section: Restock Pipeline Sneak Peek -->
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-2xs">
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4">
        <div>
          <h2 class="text-base sm:text-lg font-bold text-slate-900 tracking-tight">
            Restock Pipeline Sneak Peek
          </h2>
          <p class="text-xs text-slate-500 font-medium mt-0.5">
            Tiket batch pengadaan aktif lintas tahap To Order, Purchased, dan Received
          </p>
        </div>
        <router-link
          to="/restock-pipeline"
          class="bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 hover:text-emerald-700 font-medium text-xs px-4 py-2 rounded-xl flex items-center gap-1.5 transition-all self-start sm:self-auto shadow-2xs"
        >
          <span>Buka Papan Kanban</span>
          <ArrowRight class="w-3.5 h-3.5" />
        </router-link>
      </div>

      <!-- 3 Columns Kanban Sneak Peek -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-2">
        <!-- To Order Column -->
        <div class="bg-slate-50 rounded-2xl p-3.5 border border-slate-200/70 flex flex-col justify-between">
          <div>
            <div class="flex items-center justify-between pb-3 px-1">
              <span class="text-xs font-bold text-slate-800">To Order</span>
              <span class="bg-white px-2 py-0.5 rounded-full text-[11px] font-extrabold text-slate-700 shadow-2xs">
                {{ summary.restock_sneak_peek?.to_order?.count || 0 }}
              </span>
            </div>

            <!-- Cards -->
            <div class="space-y-2.5">
              <div
                v-for="item in summary.restock_sneak_peek?.to_order?.items || []"
                :key="item.id"
                class="bg-white rounded-xl p-3.5 shadow-2xs border border-slate-200/60 space-y-2"
              >
                <div class="flex items-center justify-between">
                  <span class="text-xs font-mono font-medium text-slate-400">
                    {{ item.sku }}
                  </span>
                  <span class="bg-rose-50 border border-rose-100 text-rose-600 text-[10px] font-bold px-2 py-0.5 rounded-full">
                    {{ item.badge_label || 'Critical • Alert Sent' }}
                  </span>
                </div>
                <h4 class="text-xs sm:text-sm font-bold text-slate-900 truncate" :title="item.name">
                  {{ item.name }}
                </h4>
                <div class="flex items-center justify-between pt-1 text-xs">
                  <span class="font-medium text-emerald-600">{{ item.qty }} {{ item.unit }}</span>
                  <span class="font-bold text-slate-900">{{ formatRupiah(item.price_est) }}</span>
                </div>
              </div>

              <div
                v-if="!summary.restock_sneak_peek?.to_order?.items?.length"
                class="bg-white/60 border border-dashed border-slate-200 rounded-xl p-4 text-center text-xs text-slate-400"
              >
                Tidak ada tiket To Order saat ini.
              </div>
            </div>
          </div>
        </div>

        <!-- Purchased Column -->
        <div class="bg-slate-50 rounded-2xl p-3.5 border border-slate-200/70 flex flex-col justify-between">
          <div>
            <div class="flex items-center justify-between pb-3 px-1">
              <span class="text-xs font-bold text-slate-800">Purchased</span>
              <span class="bg-white px-2 py-0.5 rounded-full text-[11px] font-extrabold text-slate-700 shadow-2xs">
                {{ summary.restock_sneak_peek?.purchased?.count || 0 }}
              </span>
            </div>

            <!-- Cards -->
            <div class="space-y-2.5">
              <div
                v-for="item in summary.restock_sneak_peek?.purchased?.items || []"
                :key="item.id"
                class="bg-white rounded-xl p-3.5 shadow-2xs border border-slate-200/60 space-y-2"
              >
                <div class="flex items-center justify-between">
                  <span class="text-xs font-mono font-medium text-slate-400">
                    {{ item.sku }}
                  </span>
                  <span class="bg-amber-50 border border-amber-100 text-amber-600 text-[10px] font-bold px-2 py-0.5 rounded-full">
                    {{ item.badge_label || 'Auto-ROP' }}
                  </span>
                </div>
                <h4 class="text-xs sm:text-sm font-bold text-slate-900 truncate" :title="item.name">
                  {{ item.name }}
                </h4>
                <div class="flex items-center justify-between pt-1 text-xs">
                  <span class="font-medium text-emerald-600">{{ item.qty }} {{ item.unit }}</span>
                  <span class="font-bold text-slate-900">{{ formatRupiah(item.price_est) }}</span>
                </div>
              </div>

              <div
                v-if="!summary.restock_sneak_peek?.purchased?.items?.length"
                class="bg-white/60 border border-dashed border-slate-200 rounded-xl p-4 text-center text-xs text-slate-400"
              >
                Tidak ada tiket Purchased saat ini.
              </div>
            </div>
          </div>
        </div>

        <!-- Received Column -->
        <div class="bg-slate-50 rounded-2xl p-3.5 border border-slate-200/70 flex flex-col justify-between">
          <div>
            <div class="flex items-center justify-between pb-3 px-1">
              <span class="text-xs font-bold text-slate-800">Received</span>
              <span class="bg-white px-2 py-0.5 rounded-full text-[11px] font-extrabold text-slate-700 shadow-2xs">
                {{ summary.restock_sneak_peek?.received?.count || 0 }}
              </span>
            </div>

            <!-- Cards -->
            <div
              v-for="item in summary.restock_sneak_peek?.received?.items || []"
              :key="item.id"
              class="bg-white rounded-xl p-3.5 shadow-2xs border border-slate-200/60 space-y-2 mb-2.5"
            >
              <div class="flex items-center justify-between">
                <span class="text-xs font-mono font-medium text-slate-400">
                  {{ item.sku }}
                </span>
                <span
                  class="text-[10px] font-bold px-2 py-0.5 rounded-full"
                  :class="item.badge_label === 'Order Manual' ? 'bg-slate-100 text-slate-600 border border-slate-200' : 'bg-amber-50 border border-amber-100 text-amber-600'"
                >
                  {{ item.badge_label || 'Auto-ROP' }}
                </span>
              </div>
              <h4 class="text-xs sm:text-sm font-bold text-slate-900 truncate" :title="item.name">
                {{ item.name }}
              </h4>
              <div class="flex items-center justify-between pt-1 text-xs">
                <span class="font-medium text-emerald-600">{{ item.qty }} {{ item.unit }}</span>
                <span class="font-bold text-slate-900">{{ formatRupiah(item.price_est) }}</span>
              </div>
            </div>

            <div
              v-if="!summary.restock_sneak_peek?.received?.items?.length"
              class="bg-white/60 border border-dashed border-slate-200 rounded-xl p-4 text-center text-xs text-slate-400"
            >
              Tidak ada tiket Received saat ini.
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Import Modal Component -->
    <ImportModal
      :is-open="isImportModalOpen"
      @close="isImportModalOpen = false"
      @imported="onImportSuccess"
    />
  </div>
</template>

<style scoped>
/* Custom Range Slider for Precision Alpha Tuner (Emerald) */
.alpha-slider::-webkit-slider-thumb {
  -webkit-appearance: none;
  appearance: none;
  width: 18px;
  height: 18px;
  border-radius: 50%;
  background: #059669;
  border: 3px solid #ffffff;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
  cursor: pointer;
  transition: transform 0.15s ease, background-color 0.15s ease;
}

.alpha-slider::-webkit-slider-thumb:hover {
  transform: scale(1.15);
  background: #047857;
}

.alpha-slider::-moz-range-thumb {
  width: 18px;
  height: 18px;
  border-radius: 50%;
  background: #059669;
  border: 3px solid #ffffff;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
  cursor: pointer;
  transition: transform 0.15s ease, background-color 0.15s ease;
}

.alpha-slider::-moz-range-thumb:hover {
  transform: scale(1.15);
  background: #047857;
}

@media print {
  /* Hide interactive controls and print clean paper view */
  button,
  .print\:hidden {
    display: none !important;
  }
}
</style>
