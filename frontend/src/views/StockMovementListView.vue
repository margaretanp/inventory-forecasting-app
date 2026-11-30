<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import api from '../api/axios';
import SearchableSelect from '../components/SearchableSelect.vue';
import {
  Search,
  Plus,
  ArrowDownLeft,
  ArrowUpRight,
  Activity,
  Check,
  CheckCircle2,
  AlertCircle,
  X,
  Loader2
} from 'lucide-vue-next';

// Routing
const route = useRoute();

// Current Mode: 'in' (Pembelian / Stok Masuk) or 'out' (Pemakaian / Stok Keluar)
const currentMode = computed(() => {
  return route.query.type === 'in' ? 'in' : 'out';
});

// State
const movements = ref([]);
const productsList = ref([]);
const suppliersList = ref([]);
const pagination = ref({
  current_page: 1,
  last_page: 1,
  total: 0,
  from: 0,
  to: 0,
});
const isLoading = ref(false);

// Filter by Source (For Mode 'in': 'all' / '' | 'manual' | 'kanban_sync')
const selectedSourceFilter = ref('');

// Notification state
const notification = ref({
  show: false,
  type: 'success', // 'success' | 'error'
  message: '',
});

const showNotification = (type, message) => {
  notification.value = { show: true, type, message };
  if (type === 'success') {
    setTimeout(() => {
      notification.value.show = false;
    }, 4000);
  }
};

// Modal State
const isModalOpen = ref(false);
const isSubmitting = ref(false);
const formErrors = ref({});
const modalErrorMessage = ref('');

const getTodayDate = () => {
  const today = new Date();
  const year = today.getFullYear();
  const month = String(today.getMonth() + 1).padStart(2, '0');
  const day = String(today.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
};

const initialForm = {
  product_id: '',
  supplier_id: '',
  type: 'out',
  quantity: '',
  transaction_date: getTodayDate(),
  notes: '',
  source: 'manual',
};

const form = reactive({ ...initialForm });

// Selected product info for the modal
const selectedProductInfo = computed(() => {
  if (!form.product_id) return null;
  return productsList.value.find((p) => p.id === Number(form.product_id)) || null;
});

// Auto-fill supplier when product is selected in 'in' mode
watch(
  () => form.product_id,
  (newVal) => {
    if (newVal && form.type === 'in') {
      const p = productsList.value.find((item) => item.id === Number(newVal));
      if (p && p.supplier_id) {
        form.supplier_id = p.supplier_id;
      }
    }
  }
);

// SearchableSelect options for product (mode 'out')
const productOptionsOut = computed(() => {
  return productsList.value.map((p) => ({
    value: p.id,
    label: p.name,
    badge: p.sku,
    sublabel: `Tersedia ${p.current_stock} ${p.unit}`,
    statusDot: p.status,
    searchText: `${p.name} ${p.sku} ${p.category || ''}`,
  }));
});

// SearchableSelect options for product (mode 'in')
const productOptionsIn = computed(() => {
  return productsList.value.map((p) => ({
    value: p.id,
    label: p.name,
    badge: p.sku,
    sublabel: `Stok: ${p.current_stock} ${p.unit}`,
    statusDot: p.status,
    searchText: `${p.name} ${p.sku} ${p.category || ''}`,
  }));
});

// SearchableSelect options for supplier (mode 'in')
const supplierOptions = computed(() => {
  return suppliersList.value.map((s) => ({
    value: s.id,
    label: s.name,
    sublabel: s.whatsapp ? `WA: ${s.whatsapp}` : '',
    searchText: `${s.name} ${s.whatsapp || ''} ${s.address || ''}`,
  }));
});

// Client-side check for insufficient stock on out movement
const isStockInsufficient = computed(() => {
  if (form.type !== 'out' || !selectedProductInfo.value || !form.quantity) return false;
  return Number(form.quantity) > Number(selectedProductInfo.value.current_stock);
});

// Metrics for Mode 'out'
const criticalSkuCount = computed(() => {
  return productsList.value.filter((p) => p.status === 'critical').length;
});

// Filtered Movements for Mode 'in' by Source pill
const displayedMovements = computed(() => {
  if (currentMode.value === 'in' && selectedSourceFilter.value) {
    return movements.value.filter((m) => m.source === selectedSourceFilter.value);
  }
  return movements.value;
});

// Dynamic Counters for Source Pills in Mode 'in'
const sourceCounts = computed(() => {
  const total = movements.value.length;
  const manual = movements.value.filter((m) => m.source === 'manual').length;
  const kanban = movements.value.filter((m) => m.source === 'kanban_sync').length;
  return { total, manual, kanban };
});

// Total Nilai Pembelian in Mode 'in'
const totalNilaiPembelian = computed(() => {
  return movements.value.reduce((sum, item) => {
    const price = Number(item.product?.purchase_price || 0);
    const qty = Number(item.quantity || 0);
    return sum + price * qty;
  }, 0);
});

// Fetch products for dropdown and metrics
const fetchProductsDropdown = async () => {
  try {
    const response = await api.get('/products', { params: { all: 1 } });
    productsList.value = response.data.data || response.data || [];
  } catch (error) {
    console.error('Gagal memuat list produk', error);
  }
};

// Fetch suppliers for dropdown
const fetchSuppliersDropdown = async () => {
  try {
    const response = await api.get('/suppliers', { params: { all: 1 } });
    suppliersList.value = response.data.data || response.data || [];
  } catch (error) {
    console.error('Gagal memuat list supplier', error);
  }
};

// Fetch movements
const fetchMovements = async (page = 1) => {
  isLoading.value = true;
  try {
    const params = {
      page,
      type: currentMode.value,
    };
    const response = await api.get('/stock-movements', { params });
    movements.value = response.data.data;
    pagination.value = {
      current_page: response.data.current_page,
      last_page: response.data.last_page,
      total: response.data.total,
      from: response.data.from || 0,
      to: response.data.to || 0,
    };
  } catch (error) {
    showNotification('error', 'Gagal memuat riwayat mutasi stok.');
  } finally {
    isLoading.value = false;
  }
};

// Open Modal
const openModal = (type) => {
  form.type = type;
  form.product_id = '';
  form.supplier_id = '';
  form.quantity = '';
  form.transaction_date = getTodayDate();
  form.notes = '';
  formErrors.value = {};
  modalErrorMessage.value = '';
  isModalOpen.value = true;
};

const closeModal = () => {
  isModalOpen.value = false;
  formErrors.value = {};
  modalErrorMessage.value = '';
};

// Submit Movement Form
const submitForm = async () => {
  isSubmitting.value = true;
  formErrors.value = {};
  modalErrorMessage.value = '';

  const payload = {
    product_id: Number(form.product_id),
    supplier_id: form.supplier_id ? Number(form.supplier_id) : null,
    type: form.type,
    quantity: Number(form.quantity),
    transaction_date: form.transaction_date,
    notes: form.notes || null,
    source: 'manual',
  };

  try {
    await api.post('/stock-movements', payload);
    showNotification(
      'success',
      form.type === 'in'
        ? `Pembelian stok masuk berhasil dicatat (${payload.quantity} ${selectedProductInfo.value?.unit || ''}).`
        : `Pemakaian stok keluar berhasil dicatat (${payload.quantity} ${selectedProductInfo.value?.unit || ''}).`
    );
    closeModal();
    fetchMovements(1);
    fetchProductsDropdown();
  } catch (error) {
    if (error.response?.status === 422) {
      if (error.response.data?.errors) {
        formErrors.value = error.response.data.errors;
      }
      modalErrorMessage.value =
        error.response.data?.message || 'Validasi gagal. Periksa kembali input Anda.';
    } else {
      modalErrorMessage.value =
        error.response?.data?.message || 'Terjadi kesalahan sistem saat menyimpan mutasi.';
    }
  } finally {
    isSubmitting.value = false;
  }
};

// Helpers
const formatDateIso = (dateString) => {
  if (!dateString) return '-';
  return dateString.slice(0, 10);
};

const formatCurrency = (amount) => {
  return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(amount || 0));
};

// Watch route changes to reload data according to type query
watch(
  () => route.query.type,
  () => {
    selectedSourceFilter.value = '';
    fetchMovements(1);
  }
);

onMounted(() => {
  fetchProductsDropdown();
  fetchSuppliersDropdown();
  fetchMovements(1);
});
</script>

<template>
  <div class="space-y-6">
    <!-- Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h2 class="text-2xl font-bold text-slate-900 tracking-tight">
          {{ currentMode === 'out' ? 'Mutasi Stok · Pemakaian (Stok Keluar)' : 'Mutasi Stok · Pembelian (Stok Masuk)' }}
        </h2>
        <p class="text-xs sm:text-sm text-slate-500 mt-1">
          {{
            currentMode === 'out'
              ? 'Pencatatan konsumsi operasional harian — otomatis memicu kalkulasi ulang SES, SS, ROP & Auto-ROP Pipeline'
              : 'Riwayat penerimaan stok dari Pembelian Langsung maupun Sync Kanban Restock Pipeline'
          }}
        </p>
      </div>

      <!-- Action Button -->
      <button
        v-if="currentMode === 'out'"
        @click="openModal('out')"
        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-medium text-xs sm:text-sm rounded-xl shadow-xs transition cursor-pointer"
      >
        <Plus class="w-4 h-4" />
        <span>Catat Pemakaian</span>
      </button>

      <button
        v-else
        @click="openModal('in')"
        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-medium text-xs sm:text-sm rounded-xl shadow-xs transition cursor-pointer"
      >
        <Plus class="w-4 h-4" />
        <span>Input Pembelian Langsung</span>
      </button>
    </div>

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
      <button @click="notification.show = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
        <X class="w-4 h-4" />
      </button>
    </div>

    <!-- SECTION 1: MODE PEMAKAIAN (STOK KELUAR) -->
    <template v-if="currentMode === 'out'">
      <!-- Baris Kartu Info (2 Kolom: Kiri ~70%, Kanan ~30%) -->
      <div class="flex flex-col lg:flex-row gap-4 items-stretch">
        <!-- Left Info Card -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs flex items-start gap-4 flex-1">
          <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
            <Activity class="w-5 h-5 text-emerald-600" />
          </div>
          <div>
            <h3 class="text-xs font-bold text-slate-900">
              Validasi Anti-Stok Negatif & Pemicu Otomatis SES / ROP
            </h3>
            <p class="text-[11px] text-slate-500 mt-1 leading-relaxed">
              Setiap pencatatan stok keluar memvalidasi saldo gudang, memperbarui proyeksi SES, dan menerbitkan tiket ke Restock Pipeline (To Order) apabila sisa stok menyentuh batas ROP atau Critical.
            </p>
          </div>
        </div>

        <!-- Right Metric Card -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs flex items-center justify-between lg:w-72 shrink-0">
          <div>
            <span class="text-xs text-slate-500 block">Total Log Keluar</span>
            <span class="text-2xl font-bold text-slate-900 mt-1 block">{{ pagination.total }}</span>
          </div>
          <div class="text-right">
            <span class="text-xs text-slate-500 block">SKU Critical</span>
            <span class="text-2xl font-bold text-rose-600 mt-1 block">{{ criticalSkuCount }}</span>
          </div>
        </div>
      </div>

      <!-- Table Card: Pemakaian -->
      <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <!-- Loading State -->
        <div v-if="isLoading" class="py-20 text-center">
          <Loader2 class="w-8 h-8 animate-spin text-emerald-600 mx-auto mb-3" />
          <p class="text-sm font-medium text-slate-600">Memuat log pemakaian stok...</p>
        </div>

        <!-- Empty State -->
        <div v-else-if="movements.length === 0" class="py-20 text-center px-4">
          <p class="text-sm font-semibold text-slate-800">Tidak ada log pemakaian ditemukan</p>
          <p class="text-xs text-slate-400 mt-1">Belum ada transaksi stok keluar yang tercatat.</p>
        </div>

        <!-- Data Table -->
        <div v-else class="overflow-x-auto">
          <table class="w-full text-left text-xs sm:text-sm text-slate-700">
            <thead class="bg-slate-50/70 border-b border-slate-100 text-[11px] font-semibold text-slate-500 tracking-normal">
              <tr>
                <th class="px-6 py-3.5">Tanggal</th>
                <th class="px-6 py-3.5">SKU</th>
                <th class="px-6 py-3.5">Bahan Baku</th>
                <th class="px-6 py-3.5 text-center">Qty Keluar</th>
                <th class="px-6 py-3.5 text-center">Sisa Stok</th>
                <th class="px-6 py-3.5">Catatan Operasional</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr
                v-for="item in movements"
                :key="item.id"
                class="hover:bg-slate-50/60 transition-colors"
              >
                <!-- Tanggal -->
                <td class="px-6 py-4 whitespace-nowrap font-mono text-xs text-slate-500">
                  {{ formatDateIso(item.transaction_date) }}
                </td>

                <!-- SKU -->
                <td class="px-6 py-4 whitespace-nowrap font-mono text-xs text-slate-500">
                  {{ item.product?.sku || '-' }}
                </td>

                <!-- Bahan Baku -->
                <td class="px-6 py-4 whitespace-nowrap font-bold text-xs sm:text-sm text-slate-900">
                  {{ item.product?.name || 'Bahan Baku' }}
                </td>

                <!-- Qty Keluar -->
                <td class="px-6 py-4 text-center whitespace-nowrap">
                  <span class="inline-flex items-center gap-1 font-mono text-xs font-semibold text-rose-600">
                    <ArrowUpRight class="w-3.5 h-3.5 text-rose-500 shrink-0" />
                    <span>-{{ Number(item.quantity).toLocaleString('id-ID') }} {{ item.product?.unit || '' }}</span>
                  </span>
                </td>

                <!-- Sisa Stok -->
                <td class="px-6 py-4 text-center whitespace-nowrap font-bold text-xs text-slate-900">
                  {{ Number(item.product?.current_stock ?? 0).toLocaleString('id-ID') }} {{ item.product?.unit || '' }}
                </td>

                <!-- Catatan Operasional -->
                <td class="px-6 py-4 text-xs text-slate-600 max-w-sm truncate" :title="item.notes">
                  {{ item.notes || '-' }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination Footer -->
        <div
          v-if="!isLoading && pagination.last_page > 1"
          class="px-6 py-3.5 bg-slate-50/50 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500"
        >
          <span>Halaman {{ pagination.current_page }} dari {{ pagination.last_page }}</span>
          <div class="flex items-center gap-2">
            <button
              @click="fetchMovements(pagination.current_page - 1)"
              :disabled="pagination.current_page <= 1"
              class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed font-medium transition cursor-pointer shadow-2xs"
            >
              Sebelumnya
            </button>
            <button
              @click="fetchMovements(pagination.current_page + 1)"
              :disabled="pagination.current_page >= pagination.last_page"
              class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed font-medium transition cursor-pointer shadow-2xs"
            >
              Berikutnya
            </button>
          </div>
        </div>
      </div>
    </template>

    <!-- SECTION 2: MODE PEMBELIAN (STOK MASUK) -->
    <template v-else>
      <!-- Sub-bar Filter & Info -->
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <!-- Filter Pills (Left) -->
        <div class="flex items-center gap-2 flex-wrap">
          <button
            type="button"
            @click="selectedSourceFilter = ''"
            class="px-3.5 py-1.5 rounded-full text-xs font-semibold transition cursor-pointer"
            :class="selectedSourceFilter === ''
              ? 'bg-emerald-700 text-white shadow-2xs'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'"
          >
            Semua Sumber ({{ sourceCounts.total }})
          </button>

          <button
            type="button"
            @click="selectedSourceFilter = 'manual'"
            class="px-3.5 py-1.5 rounded-full text-xs font-semibold transition cursor-pointer"
            :class="selectedSourceFilter === 'manual'
              ? 'bg-emerald-700 text-white shadow-2xs'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'"
          >
            Pembelian Langsung ({{ sourceCounts.manual }})
          </button>

          <button
            type="button"
            @click="selectedSourceFilter = 'kanban_sync'"
            class="px-3.5 py-1.5 rounded-full text-xs font-semibold transition cursor-pointer"
            :class="selectedSourceFilter === 'kanban_sync'
              ? 'bg-emerald-700 text-white shadow-2xs'
              : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'"
          >
            Sync Kanban ({{ sourceCounts.kanban }})
          </button>
        </div>

        <!-- Info Card (Right) -->
        <div class="bg-white border border-slate-200/80 rounded-2xl px-4 py-2.5 shadow-2xs flex items-center gap-2.5">
          <div class="w-4 h-4 rounded-full border border-emerald-500/30 flex items-center justify-center shrink-0">
            <Check class="w-2.5 h-2.5 text-emerald-600" />
          </div>
          <p class="text-xs text-slate-500">
            Stok masuk hanya mengevaluasi status persediaan (tidak mengubah proyeksi SES) · Total:
            <span class="font-bold text-slate-900 font-mono">{{ formatCurrency(totalNilaiPembelian) }}</span>
          </p>
        </div>
      </div>

      <!-- Table Card: Pembelian -->
      <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <!-- Loading State -->
        <div v-if="isLoading" class="py-20 text-center">
          <Loader2 class="w-8 h-8 animate-spin text-emerald-600 mx-auto mb-3" />
          <p class="text-sm font-medium text-slate-600">Memuat log pembelian stok masuk...</p>
        </div>

        <!-- Empty State -->
        <div v-else-if="displayedMovements.length === 0" class="py-20 text-center px-4">
          <p class="text-sm font-semibold text-slate-800">Tidak ada log pembelian ditemukan</p>
          <p class="text-xs text-slate-400 mt-1">Belum ada transaksi stok masuk untuk filter yang dipilih.</p>
        </div>

        <!-- Data Table -->
        <div v-else class="overflow-x-auto">
          <table class="w-full text-left text-xs sm:text-sm text-slate-700">
            <thead class="bg-slate-50/70 border-b border-slate-100 text-[11px] font-semibold text-slate-500 tracking-normal">
              <tr>
                <th class="px-6 py-3.5">Tanggal</th>
                <th class="px-6 py-3.5">SKU & Bahan Baku</th>
                <th class="px-6 py-3.5">Supplier</th>
                <th class="px-6 py-3.5 text-center">Qty Masuk</th>
                <th class="px-6 py-3.5 text-right">Nilai Pembelian</th>
                <th class="px-6 py-3.5 text-center">Sumber Transaksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr
                v-for="item in displayedMovements"
                :key="item.id"
                class="hover:bg-slate-50/60 transition-colors"
              >
                <!-- Tanggal -->
                <td class="px-6 py-4 whitespace-nowrap font-mono text-xs text-slate-500">
                  {{ formatDateIso(item.transaction_date) }}
                </td>

                <!-- SKU & Bahan Baku -->
                <td class="px-6 py-4">
                  <div class="font-bold text-xs sm:text-sm text-slate-900 leading-snug">
                    {{ item.product?.name || 'Bahan Baku' }}
                  </div>
                  <div class="text-xs text-slate-400 font-mono mt-0.5">
                    {{ item.product?.sku || '-' }}
                    <span v-if="item.notes" class="font-sans"> · {{ item.notes }}</span>
                  </div>
                </td>

                <!-- Supplier -->
                <td class="px-6 py-4 text-xs font-medium text-slate-700 whitespace-nowrap">
                  {{ item.supplier?.name || item.product?.supplier?.name || '-' }}
                </td>

                <!-- Qty Masuk -->
                <td class="px-6 py-4 text-center whitespace-nowrap">
                  <span class="inline-flex items-center gap-1 font-mono text-xs font-semibold text-emerald-700">
                    <ArrowDownLeft class="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                    <span>+{{ Number(item.quantity).toLocaleString('id-ID') }} {{ item.product?.unit || '' }}</span>
                  </span>
                </td>

                <!-- Nilai Pembelian -->
                <td class="px-6 py-4 text-right whitespace-nowrap font-bold text-xs text-slate-900 font-mono">
                  {{ formatCurrency(item.quantity * (item.product?.purchase_price || 0)) }}
                </td>

                <!-- Sumber Transaksi -->
                <td class="px-6 py-4 text-center whitespace-nowrap">
                  <span
                    v-if="item.source === 'kanban_sync'"
                    class="px-2.5 py-1 rounded-lg text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200/60"
                  >
                    Sync Kanban
                  </span>
                  <span
                    v-else
                    class="px-2.5 py-1 rounded-lg text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200/60"
                  >
                    Pembelian Langsung
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination Footer -->
        <div
          v-if="!isLoading && pagination.last_page > 1"
          class="px-6 py-3.5 bg-slate-50/50 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500"
        >
          <span>Halaman {{ pagination.current_page }} dari {{ pagination.last_page }}</span>
          <div class="flex items-center gap-2">
            <button
              @click="fetchMovements(pagination.current_page - 1)"
              :disabled="pagination.current_page <= 1"
              class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed font-medium transition cursor-pointer shadow-2xs"
            >
              Sebelumnya
            </button>
            <button
              @click="fetchMovements(pagination.current_page + 1)"
              :disabled="pagination.current_page >= pagination.last_page"
              class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed font-medium transition cursor-pointer shadow-2xs"
            >
              Berikutnya
            </button>
          </div>
        </div>
      </div>
    </template>

    <!-- MODAL: CATAT PEMAKAIAN (STOK KELUAR) -->
    <div
      v-if="isModalOpen && form.type === 'out'"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs overflow-y-auto"
      @click.self="closeModal"
    >
      <div class="bg-white rounded-2xl shadow-xl border border-slate-100 w-full max-w-lg p-6 relative">
        <!-- Close Button -->
        <button
          @click="closeModal"
          class="absolute top-5 right-5 text-slate-400 hover:text-slate-600 p-1 rounded-lg hover:bg-slate-100 transition cursor-pointer"
        >
          <X class="w-4 h-4" />
        </button>

        <!-- Header -->
        <div class="mb-5">
          <h3 class="text-base font-bold text-slate-900">
            Catat Pemakaian (Stok Keluar)
          </h3>
          <p class="text-xs text-slate-400 mt-1">
            Sistem menolak input jika jumlah melebihi stok gudang saat ini.
          </p>
        </div>

        <!-- 422 Error Banner -->
        <div
          v-if="modalErrorMessage"
          class="mb-4 p-3.5 bg-rose-50 border border-rose-200/80 rounded-xl flex items-start gap-3 text-xs text-rose-800"
        >
          <AlertCircle class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
          <div>
            <p class="font-bold">Gagal Menyimpan Mutasi:</p>
            <p class="mt-0.5">{{ modalErrorMessage }}</p>
          </div>
        </div>

        <!-- Form Body -->
        <form @submit.prevent="submitForm" class="space-y-4">
          <!-- Dropdown Bahan Baku -->
          <div>
            <label class="block text-xs font-semibold text-slate-800 mb-1.5">
              Bahan Baku
            </label>
            <SearchableSelect
              v-model="form.product_id"
              :options="productOptionsOut"
              placeholder="-- Pilih Bahan Baku --"
              search-placeholder="Cari nama bahan atau SKU..."
              :has-error="!!formErrors.product_id"
            />
            <!-- Subtext Monospace -->
            <div v-if="selectedProductInfo" class="text-[11px] font-mono text-slate-400 mt-1">
              Saldo saat ini: {{ selectedProductInfo.current_stock }} {{ selectedProductInfo.unit }} · SS: {{ selectedProductInfo.safety_stock }} · ROP: {{ selectedProductInfo.reorder_point }}
            </div>
            <p v-if="formErrors.product_id" class="text-xs text-rose-500 mt-1 font-medium">
              {{ formErrors.product_id[0] }}
            </p>
          </div>

          <!-- 2 Kolom: Tanggal & Qty Keluar -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-semibold text-slate-800 mb-1.5">
                Tanggal
              </label>
              <input
                v-model="form.transaction_date"
                type="date"
                required
                class="w-full px-3.5 py-2.5 bg-slate-50/70 border rounded-xl text-xs sm:text-sm text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition"
                :class="formErrors.transaction_date ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200/80'"
              />
              <p v-if="formErrors.transaction_date" class="text-xs text-rose-500 mt-1 font-medium">
                {{ formErrors.transaction_date[0] }}
              </p>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-800 mb-1.5">
                Qty Keluar ({{ selectedProductInfo?.unit || 'satuan' }})
              </label>
              <input
                v-model="form.quantity"
                type="number"
                step="any"
                min="0.01"
                required
                placeholder="Contoh: 12"
                class="w-full px-3.5 py-2.5 bg-slate-50/70 border rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition font-mono"
                :class="[
                  formErrors.quantity || isStockInsufficient
                    ? 'border-rose-400 bg-rose-50/30'
                    : 'border-slate-200/80'
                ]"
              />
              <p v-if="formErrors.quantity" class="text-xs text-rose-500 mt-1 font-medium">
                {{ formErrors.quantity[0] }}
              </p>
              <p v-else-if="isStockInsufficient" class="text-xs text-rose-600 font-medium mt-1">
                Peringatan: Jumlah keluar melebihi stok tersedia!
              </p>
            </div>
          </div>

          <!-- Catatan Pemakaian -->
          <div>
            <label class="block text-xs font-semibold text-slate-800 mb-1.5">
              Catatan Pemakaian
            </label>
            <input
              v-model="form.notes"
              type="text"
              placeholder="Contoh: Produksi espresso bar & minuman dingin shift sore"
              class="w-full px-3.5 py-2.5 bg-slate-50/70 border rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition"
              :class="formErrors.notes ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200/80'"
            />
            <p v-if="formErrors.notes" class="text-xs text-rose-500 mt-1 font-medium">
              {{ formErrors.notes[0] }}
            </p>
          </div>

          <!-- Footer Buttons -->
          <div class="flex items-center justify-end gap-2.5 pt-4 mt-2">
            <button
              type="button"
              @click="closeModal"
              class="px-4 py-2 bg-white border border-slate-200/80 hover:bg-slate-50 text-slate-700 text-xs font-medium rounded-xl transition cursor-pointer"
            >
              Batal
            </button>
            <button
              type="submit"
              :disabled="isSubmitting"
              class="inline-flex items-center gap-1.5 px-4 py-2 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white text-xs font-medium rounded-xl shadow-xs transition disabled:opacity-50 cursor-pointer"
            >
              <Loader2 v-if="isSubmitting" class="w-3.5 h-3.5 animate-spin" />
              <span>{{ isSubmitting ? 'Menyimpan...' : 'Simpan Pemakaian' }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODAL: INPUT PEMBELIAN LANGSUNG (STOK MASUK) -->
    <div
      v-if="isModalOpen && form.type === 'in'"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs overflow-y-auto"
      @click.self="closeModal"
    >
      <div class="bg-white rounded-2xl shadow-xl border border-slate-100 w-full max-w-lg p-6 relative">
        <!-- Close Button -->
        <button
          @click="closeModal"
          class="absolute top-5 right-5 text-slate-400 hover:text-slate-600 p-1 rounded-lg hover:bg-slate-100 transition cursor-pointer"
        >
          <X class="w-4 h-4" />
        </button>

        <!-- Header -->
        <div class="mb-5">
          <h3 class="text-base font-bold text-slate-900">
            Input Pembelian Langsung (Stok Masuk)
          </h3>
          <p class="text-xs text-slate-400 mt-1">
            Untuk pembelian mendadak di luar papan Restock Pipeline.
          </p>
        </div>

        <!-- 422 Error Banner -->
        <div
          v-if="modalErrorMessage"
          class="mb-4 p-3.5 bg-rose-50 border border-rose-200/80 rounded-xl flex items-start gap-3 text-xs text-rose-800"
        >
          <AlertCircle class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
          <div>
            <p class="font-bold">Gagal Menyimpan Mutasi:</p>
            <p class="mt-0.5">{{ modalErrorMessage }}</p>
          </div>
        </div>

        <!-- Form Body -->
        <form @submit.prevent="submitForm" class="space-y-4">
          <!-- Dropdown Bahan Baku -->
          <div>
            <label class="block text-xs font-semibold text-slate-800 mb-1.5">
              Bahan Baku
            </label>
            <SearchableSelect
              v-model="form.product_id"
              :options="productOptionsIn"
              placeholder="-- Pilih Bahan Baku --"
              search-placeholder="Cari nama bahan atau SKU..."
              :has-error="!!formErrors.product_id"
            />
            <p v-if="formErrors.product_id" class="text-xs text-rose-500 mt-1 font-medium">
              {{ formErrors.product_id[0] }}
            </p>
          </div>

          <!-- Dropdown Supplier -->
          <div>
            <label class="block text-xs font-semibold text-slate-800 mb-1.5">
              Supplier
            </label>
            <SearchableSelect
              v-model="form.supplier_id"
              :options="supplierOptions"
              placeholder="-- Pilih Supplier --"
              search-placeholder="Cari supplier atau WhatsApp..."
              :has-error="!!formErrors.supplier_id"
            />
            <p v-if="formErrors.supplier_id" class="text-xs text-rose-500 mt-1 font-medium">
              {{ formErrors.supplier_id[0] }}
            </p>
          </div>

          <!-- 2 Kolom: Tanggal & Qty Masuk -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-semibold text-slate-800 mb-1.5">
                Tanggal
              </label>
              <input
                v-model="form.transaction_date"
                type="date"
                required
                class="w-full px-3.5 py-2.5 bg-slate-50/70 border rounded-xl text-xs sm:text-sm text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition"
                :class="formErrors.transaction_date ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200/80'"
              />
              <p v-if="formErrors.transaction_date" class="text-xs text-rose-500 mt-1 font-medium">
                {{ formErrors.transaction_date[0] }}
              </p>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-800 mb-1.5">
                Qty Masuk ({{ selectedProductInfo?.unit || 'satuan' }})
              </label>
              <input
                v-model="form.quantity"
                type="number"
                step="any"
                min="0.01"
                required
                placeholder="Contoh: 25"
                class="w-full px-3.5 py-2.5 bg-slate-50/70 border rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition font-mono"
                :class="formErrors.quantity ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200/80'"
              />
              <p v-if="formErrors.quantity" class="text-xs text-rose-500 mt-1 font-medium">
                {{ formErrors.quantity[0] }}
              </p>
            </div>
          </div>

          <!-- Catatan (Opsional) -->
          <div>
            <label class="block text-xs font-semibold text-slate-800 mb-1.5">
              Catatan (Opsional)
            </label>
            <input
              v-model="form.notes"
              type="text"
              placeholder="Contoh: Nota tunai pembelian darurat"
              class="w-full px-3.5 py-2.5 bg-slate-50/70 border rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition"
              :class="formErrors.notes ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200/80'"
            />
            <p v-if="formErrors.notes" class="text-xs text-rose-500 mt-1 font-medium">
              {{ formErrors.notes[0] }}
            </p>
          </div>

          <!-- Footer Buttons -->
          <div class="flex items-center justify-end gap-2.5 pt-4 mt-2">
            <button
              type="button"
              @click="closeModal"
              class="px-4 py-2 bg-white border border-slate-200/80 hover:bg-slate-50 text-slate-700 text-xs font-medium rounded-xl transition cursor-pointer"
            >
              Batal
            </button>
            <button
              type="submit"
              :disabled="isSubmitting"
              class="inline-flex items-center gap-1.5 px-4 py-2 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white text-xs font-medium rounded-xl shadow-xs transition disabled:opacity-50 cursor-pointer"
            >
              <Loader2 v-if="isSubmitting" class="w-3.5 h-3.5 animate-spin" />
              <span>{{ isSubmitting ? 'Menyimpan...' : 'Simpan Stok Masuk' }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
