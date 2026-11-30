<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import api from '../api/axios';
import {
  Search,
  Plus,
  ArrowDownLeft,
  ArrowUpRight,
  RotateCcw,
  Calendar,
  Layers,
  AlertCircle,
  CheckCircle2,
  X,
  Loader2,
  Package,
  FileText,
  Clock
} from 'lucide-vue-next';

// State
const movements = ref([]);
const productsList = ref([]);
const pagination = ref({
  current_page: 1,
  last_page: 1,
  total: 0,
  from: 0,
  to: 0,
});
const isLoading = ref(false);

// Filters
const route = useRoute();
const searchQuery = ref('');
const selectedProductId = ref('');
const selectedType = ref('');
const startDate = ref('');
const endDate = ref('');
let searchTimeout = null;

const syncTypeFromRoute = () => {
  if (route.query.type === 'in' || route.query.type === 'out') {
    selectedType.value = route.query.type;
  }
};

watch(() => route.query.type, (newType) => {
  if (newType === 'in' || newType === 'out') {
    selectedType.value = newType;
  } else if (!newType) {
    selectedType.value = '';
  }
  fetchMovements(1);
});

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
  return today.toISOString().split('T')[0];
};

const initialForm = {
  product_id: '',
  type: 'in', // 'in' | 'out'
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

// Client-side check for insufficient stock on out movement
const isStockInsufficient = computed(() => {
  if (form.type !== 'out' || !selectedProductInfo.value || !form.quantity) return false;
  return Number(form.quantity) > Number(selectedProductInfo.value.current_stock);
});

// Fetch products for dropdown
const fetchProductsDropdown = async () => {
  try {
    const response = await api.get('/products', { params: { all: 1 } });
    productsList.value = response.data.data || [];
  } catch (error) {
    console.error('Gagal memuat list produk', error);
  }
};

// Fetch movements
const fetchMovements = async (page = 1) => {
  isLoading.value = true;
  try {
    const params = {
      page,
      search: searchQuery.value || undefined,
      product_id: selectedProductId.value || undefined,
      type: selectedType.value || undefined,
      start_date: startDate.value || undefined,
      end_date: endDate.value || undefined,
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

const handleSearchInput = () => {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    fetchMovements(1);
  }, 400);
};

const handleFilterChange = () => {
  fetchMovements(1);
};

const resetFilters = () => {
  searchQuery.value = '';
  selectedProductId.value = '';
  selectedType.value = '';
  startDate.value = '';
  endDate.value = '';
  fetchMovements(1);
};

// Modal Operations
const openAddModal = () => {
  Object.assign(form, {
    ...initialForm,
    transaction_date: getTodayDate(),
  });
  formErrors.value = {};
  modalErrorMessage.value = '';
  isModalOpen.value = true;
};

const closeModal = () => {
  isModalOpen.value = false;
  formErrors.value = {};
  modalErrorMessage.value = '';
};

// Submit Record Movement
const submitForm = async () => {
  isSubmitting.value = true;
  formErrors.value = {};
  modalErrorMessage.value = '';

  const payload = {
    product_id: Number(form.product_id),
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
      `Mutasi stok ${form.type === 'in' ? 'masuk' : 'keluar'} sebanyak ${payload.quantity} ${selectedProductInfo.value?.unit || ''} berhasil dicatat.`
    );
    closeModal();
    // Refresh movements list and update products dropdown so current_stock is updated
    fetchMovements(1);
    fetchProductsDropdown();
  } catch (error) {
    if (error.response?.status === 422) {
      if (error.response.data?.errors) {
        formErrors.value = error.response.data.errors;
      }
      modalErrorMessage.value = error.response.data?.message || 'Validasi gagal. Periksa kembali input Anda.';
    } else {
      modalErrorMessage.value = error.response?.data?.message || 'Terjadi kesalahan sistem saat menyimpan mutasi.';
    }
  } finally {
    isSubmitting.value = false;
  }
};

// Format Helpers
const formatDate = (dateString) => {
  if (!dateString) return '-';
  try {
    const date = new Date(dateString);
    return new Intl.DateTimeFormat('id-ID', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    }).format(date);
  } catch {
    return dateString;
  }
};

const getSourceBadge = (source) => {
  switch (source) {
    case 'manual':
      return { label: 'Manual', class: 'bg-slate-100 text-slate-700 border-slate-200' };
    case 'csv_import':
      return { label: 'Import CSV', class: 'bg-amber-50 text-amber-800 border-amber-200' };
    case 'kanban_sync':
      return { label: 'Restock Sync', class: 'bg-purple-50 text-purple-700 border-purple-200' };
    default:
      return { label: source || 'Manual', class: 'bg-slate-100 text-slate-600 border-slate-200' };
  }
};

const getStatusBadge = (status) => {
  switch (status) {
    case 'safe':
      return { label: 'Aman', class: 'text-emerald-700 bg-emerald-50 border-emerald-200' };
    case 'warning':
      return { label: 'Peringatan', class: 'text-amber-700 bg-amber-50 border-amber-200' };
    case 'critical':
      return { label: 'Kritis', class: 'text-rose-700 bg-rose-50 border-rose-200' };
    default:
      return { label: status, class: 'text-slate-600 bg-slate-50 border-slate-200' };
  }
};

onMounted(() => {
  syncTypeFromRoute();
  fetchProductsDropdown();
  fetchMovements();
});
</script>

<template>
  <div class="space-y-6">
    <!-- Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h2 class="text-2xl font-bold text-slate-900 tracking-tight">Riwayat Mutasi Stok</h2>
        <p class="text-sm text-slate-500 mt-1">Pantau arus masuk dan keluar barang serta penyesuaian persediaan SweetBrew</p>
      </div>
      <button
        @click="openAddModal"
        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-amber-600 hover:bg-amber-700 active:bg-amber-800 text-white font-medium text-sm rounded-lg shadow-sm transition"
      >
        <Plus class="w-4 h-4" />
        <span>Catat Mutasi</span>
      </button>
    </div>

    <!-- Notification Banner -->
    <div
      v-if="notification.show"
      :class="[
        'flex items-start justify-between p-4 rounded-xl border text-sm transition-all',
        notification.type === 'success'
          ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
          : 'bg-rose-50 border-rose-200 text-rose-800'
      ]"
    >
      <div class="flex items-center gap-3">
        <CheckCircle2 v-if="notification.type === 'success'" class="w-5 h-5 text-emerald-600 flex-shrink-0" />
        <AlertCircle v-else class="w-5 h-5 text-rose-600 flex-shrink-0" />
        <p class="font-medium">{{ notification.message }}</p>
      </div>
      <button @click="notification.show = false" class="text-slate-400 hover:text-slate-600">
        <X class="w-4 h-4" />
      </button>
    </div>

    <!-- Filter Toolbar -->
    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col gap-3">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
        <!-- Search Input -->
        <div class="relative lg:col-span-2">
          <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-3" />
          <input
            v-model="searchQuery"
            @input="handleSearchInput"
            type="text"
            placeholder="Cari nama produk, SKU, atau catatan..."
            class="w-full pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
          />
        </div>

        <!-- Filter Produk -->
        <div>
          <select
            v-model="selectedProductId"
            @change="handleFilterChange"
            class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
          >
            <option value="">Semua Bahan Baku</option>
            <option v-for="p in productsList" :key="p.id" :value="p.id">
              {{ p.sku }} - {{ p.name }}
            </option>
          </select>
        </div>

        <!-- Filter Tipe -->
        <div>
          <select
            v-model="selectedType"
            @change="handleFilterChange"
            class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
          >
            <option value="">Semua Tipe</option>
            <option value="in">🟢 Masuk (In)</option>
            <option value="out">🔴 Keluar (Out)</option>
          </select>
        </div>

        <!-- Filter Rentang Tanggal & Aksi -->
        <div class="flex items-center gap-2">
          <button
            v-if="searchQuery || selectedProductId || selectedType || startDate || endDate"
            @click="resetFilters"
            class="inline-flex items-center gap-1 px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold rounded-lg transition"
            title="Reset Filter"
          >
            <RotateCcw class="w-3.5 h-3.5" />
            <span>Reset</span>
          </button>
          <button
            @click="fetchMovements(pagination.current_page)"
            class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-medium rounded-lg transition flex-1 justify-center"
            title="Segarkan Data"
          >
            <Loader2 v-if="isLoading" class="w-3.5 h-3.5 animate-spin text-amber-600" />
            <span v-else>Muat Ulang</span>
          </button>
        </div>
      </div>

      <!-- Baris Tambahan untuk Tanggal -->
      <div class="flex flex-wrap items-center gap-3 pt-2 border-t border-slate-100 text-xs text-slate-600">
        <span class="font-medium flex items-center gap-1 text-slate-500">
          <Calendar class="w-3.5 h-3.5" /> Rentang Tanggal:
        </span>
        <div class="flex items-center gap-2">
          <input
            v-model="startDate"
            @change="handleFilterChange"
            type="date"
            class="px-2.5 py-1.5 bg-slate-50 border border-slate-200 rounded-md text-xs text-slate-700 focus:outline-none focus:border-amber-500"
          />
          <span class="text-slate-400">s/d</span>
          <input
            v-model="endDate"
            @change="handleFilterChange"
            type="date"
            class="px-2.5 py-1.5 bg-slate-50 border border-slate-200 rounded-md text-xs text-slate-700 focus:outline-none focus:border-amber-500"
          />
        </div>
      </div>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
      <!-- Loading State -->
      <div v-if="isLoading" class="py-16 text-center">
        <Loader2 class="w-8 h-8 animate-spin text-amber-600 mx-auto mb-3" />
        <p class="text-sm font-medium text-slate-600">Memuat riwayat mutasi stok...</p>
      </div>

      <!-- Empty State -->
      <div v-else-if="movements.length === 0" class="py-16 text-center px-4">
        <div class="w-14 h-14 bg-amber-50 text-amber-600 rounded-full flex items-center justify-center mx-auto mb-3">
          <Clock class="w-7 h-7" />
        </div>
        <h3 class="text-base font-semibold text-slate-800">Tidak ada riwayat mutasi ditemukan</h3>
        <p class="text-sm text-slate-500 max-w-sm mx-auto mt-1">
          {{ searchQuery || selectedProductId || selectedType || startDate || endDate ? 'Tidak ada transaksi yang cocok dengan filter pencarian Anda.' : 'Belum ada transaksi mutasi stok yang tercatat.' }}
        </p>
        <button
          v-if="!searchQuery && !selectedProductId && !selectedType && !startDate && !endDate"
          @click="openAddModal"
          class="mt-4 inline-flex items-center gap-2 px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium rounded-lg transition"
        >
          <Plus class="w-4 h-4" />
          <span>Catat Mutasi Pertama</span>
        </button>
      </div>

      <!-- Data Table -->
      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-sm text-slate-700">
          <thead class="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase tracking-wider">
            <tr>
              <th class="px-5 py-3.5">Tanggal</th>
              <th class="px-5 py-3.5">Bahan Baku & SKU</th>
              <th class="px-5 py-3.5 text-center">Tipe</th>
              <th class="px-5 py-3.5 text-right">Jumlah</th>
              <th class="px-5 py-3.5 text-center">Sumber</th>
              <th class="px-5 py-3.5">Catatan</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="item in movements"
              :key="item.id"
              class="hover:bg-amber-50/30 transition-colors"
            >
              <!-- Tanggal -->
              <td class="px-5 py-4 whitespace-nowrap text-slate-800 font-medium text-xs">
                {{ formatDate(item.transaction_date) }}
              </td>

              <!-- Produk & SKU -->
              <td class="px-5 py-4">
                <div class="font-semibold text-slate-900">
                  {{ item.product?.name || 'Bahan Baku Tidak Ditemukan' }}
                </div>
                <div class="flex items-center gap-2 text-xs mt-0.5">
                  <span class="font-mono text-slate-400">{{ item.product?.sku || '-' }}</span>
                  <span v-if="item.product?.category" class="text-slate-300">·</span>
                  <span v-if="item.product?.category" class="text-slate-500">{{ item.product.category }}</span>
                </div>
              </td>

              <!-- Tipe Mutasi -->
              <td class="px-5 py-4 text-center whitespace-nowrap">
                <span
                  class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold border"
                  :class="item.type === 'in' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'"
                >
                  <ArrowDownLeft v-if="item.type === 'in'" class="w-3.5 h-3.5 text-emerald-600" />
                  <ArrowUpRight v-else class="w-3.5 h-3.5 text-rose-600" />
                  <span>{{ item.type === 'in' ? 'Masuk' : 'Keluar' }}</span>
                </span>
              </td>

              <!-- Jumlah -->
              <td class="px-5 py-4 text-right whitespace-nowrap font-mono font-bold">
                <span :class="item.type === 'in' ? 'text-emerald-700' : 'text-rose-700'">
                  {{ item.type === 'in' ? '+' : '-' }}{{ Number(item.quantity).toLocaleString('id-ID') }}
                </span>
                <span class="text-xs text-slate-500 font-normal ml-1 font-sans">
                  {{ item.product?.unit || '' }}
                </span>
              </td>

              <!-- Sumber Transaksi -->
              <td class="px-5 py-4 text-center whitespace-nowrap">
                <span
                  class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium border"
                  :class="getSourceBadge(item.source).class"
                >
                  {{ getSourceBadge(item.source).label }}
                </span>
              </td>

              <!-- Catatan -->
              <td class="px-5 py-4 max-w-xs truncate text-xs text-slate-600" :title="item.notes">
                <div class="flex items-center gap-1.5">
                  <FileText v-if="item.notes" class="w-3.5 h-3.5 text-slate-400 flex-shrink-0" />
                  <span>{{ item.notes || '-' }}</span>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination Footer -->
      <div
        v-if="!isLoading && movements.length > 0"
        class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600"
      >
        <p>
          Menampilkan <span class="font-semibold text-slate-900">{{ pagination.from }}</span> -
          <span class="font-semibold text-slate-900">{{ pagination.to }}</span> dari
          <span class="font-semibold text-slate-900">{{ pagination.total }}</span> mutasi stok
        </p>

        <div class="flex items-center gap-1">
          <button
            @click="fetchMovements(pagination.current_page - 1)"
            :disabled="pagination.current_page <= 1"
            class="px-3 py-1.5 rounded-md border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed font-medium transition"
          >
            Sebelumnya
          </button>
          <span class="px-3 py-1.5 text-slate-700 font-medium">
            Halaman {{ pagination.current_page }} dari {{ pagination.last_page }}
          </span>
          <button
            @click="fetchMovements(pagination.current_page + 1)"
            :disabled="pagination.current_page >= pagination.last_page"
            class="px-3 py-1.5 rounded-md border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed font-medium transition"
          >
            Berikutnya
          </button>
        </div>
      </div>
    </div>

    <!-- Modal Form Catat Mutasi (Center Screen) -->
    <div
      v-if="isModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm overflow-y-auto"
      @click.self="closeModal"
    >
      <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-lg overflow-hidden transform transition-all my-8">
        <!-- Modal Header -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/50">
          <div>
            <h3 class="text-lg font-bold text-slate-900">Catat Mutasi Stok</h3>
            <p class="text-xs text-slate-500 mt-0.5">Tambah pencatatan stok masuk atau stok keluar bahan baku</p>
          </div>
          <button @click="closeModal" class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition">
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Error Message Alert inside Modal -->
        <div v-if="modalErrorMessage" class="mx-6 mt-4 p-3.5 bg-rose-50 border border-rose-200 rounded-xl flex items-start gap-3 text-xs text-rose-800">
          <AlertCircle class="w-4 h-4 text-rose-600 flex-shrink-0 mt-0.5" />
          <div>
            <p class="font-bold">Gagal Menyimpan Mutasi:</p>
            <p>{{ modalErrorMessage }}</p>
          </div>
        </div>

        <!-- Modal Form Body -->
        <form @submit.prevent="submitForm" class="p-6 space-y-4">
          <!-- Pilih Bahan Baku -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Pilih Bahan Baku <span class="text-rose-500">*</span>
            </label>
            <select
              v-model="form.product_id"
              required
              class="w-full px-3.5 py-2.5 bg-slate-50 border rounded-lg text-sm text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
              :class="formErrors.product_id ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
            >
              <option value="">-- Pilih Bahan Baku --</option>
              <option v-for="prod in productsList" :key="prod.id" :value="prod.id">
                [{{ prod.sku }}] {{ prod.name }} (Stok: {{ prod.current_stock }} {{ prod.unit }})
              </option>
            </select>
            <p v-if="formErrors.product_id" class="text-xs text-rose-500 mt-1">
              {{ formErrors.product_id[0] }}
            </p>

            <!-- Product Status Info Box -->
            <div
              v-if="selectedProductInfo"
              class="mt-2.5 p-3 rounded-lg border border-slate-200 bg-slate-50/80 text-xs text-slate-600 space-y-1.5"
            >
              <div class="flex items-center justify-between">
                <span class="font-semibold text-slate-800">{{ selectedProductInfo.name }}</span>
                <span
                  class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                  :class="getStatusBadge(selectedProductInfo.status).class"
                >
                  {{ getStatusBadge(selectedProductInfo.status).label }}
                </span>
              </div>
              <div class="grid grid-cols-3 gap-2 pt-1 border-t border-slate-200/60 text-[11px]">
                <div>
                  <span class="text-slate-400 block">Stok Saat Ini:</span>
                  <span class="font-bold text-slate-900">{{ Number(selectedProductInfo.current_stock).toLocaleString('id-ID') }} {{ selectedProductInfo.unit }}</span>
                </div>
                <div>
                  <span class="text-slate-400 block">Safety Stock:</span>
                  <span class="font-semibold text-slate-700">{{ Number(selectedProductInfo.safety_stock) }} {{ selectedProductInfo.unit }}</span>
                </div>
                <div>
                  <span class="text-slate-400 block">Reorder Point:</span>
                  <span class="font-semibold text-amber-800">{{ Number(selectedProductInfo.reorder_point) }} {{ selectedProductInfo.unit }}</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Tipe Mutasi -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Tipe Mutasi <span class="text-rose-500">*</span>
            </label>
            <div class="grid grid-cols-2 gap-3">
              <label
                class="flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition"
                :class="form.type === 'in' ? 'bg-emerald-50/70 border-emerald-300 text-emerald-900 font-semibold' : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'"
              >
                <input
                  v-model="form.type"
                  type="radio"
                  value="in"
                  class="text-emerald-600 focus:ring-emerald-500"
                />
                <ArrowDownLeft class="w-4 h-4 text-emerald-600" />
                <span>Stok Masuk (In)</span>
              </label>

              <label
                class="flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition"
                :class="form.type === 'out' ? 'bg-rose-50/70 border-rose-300 text-rose-900 font-semibold' : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'"
              >
                <input
                  v-model="form.type"
                  type="radio"
                  value="out"
                  class="text-rose-600 focus:ring-rose-500"
                />
                <ArrowUpRight class="w-4 h-4 text-rose-600" />
                <span>Stok Keluar (Out)</span>
              </label>
            </div>
          </div>

          <!-- Jumlah Mutasi -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Jumlah <span class="text-rose-500">*</span>
              <span v-if="selectedProductInfo" class="text-slate-400 font-normal">({{ selectedProductInfo.unit }})</span>
            </label>
            <input
              v-model="form.quantity"
              type="number"
              step="any"
              min="0.01"
              required
              placeholder="Masukkan kuantitas mutasi..."
              class="w-full px-3.5 py-2.5 bg-slate-50 border rounded-lg text-sm text-slate-900 font-mono placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
              :class="[
                formErrors.quantity || isStockInsufficient
                  ? 'border-rose-400 bg-rose-50/30'
                  : 'border-slate-200'
              ]"
            />
            <p v-if="formErrors.quantity" class="text-xs text-rose-500 mt-1">
              {{ formErrors.quantity[0] }}
            </p>
            <p v-else-if="isStockInsufficient" class="text-xs text-rose-600 font-medium mt-1 flex items-center gap-1">
              <AlertCircle class="w-3.5 h-3.5" />
              Peringatan: Jumlah keluar melebihi stok tersedia ({{ selectedProductInfo?.current_stock }} {{ selectedProductInfo?.unit }})!
            </p>
          </div>

          <!-- Tanggal Transaksi -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Tanggal Transaksi <span class="text-rose-500">*</span>
            </label>
            <input
              v-model="form.transaction_date"
              type="date"
              required
              class="w-full px-3.5 py-2.5 bg-slate-50 border rounded-lg text-sm text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
              :class="formErrors.transaction_date ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
            />
            <p v-if="formErrors.transaction_date" class="text-xs text-rose-500 mt-1">
              {{ formErrors.transaction_date[0] }}
            </p>
          </div>

          <!-- Catatan -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Catatan / Keterangan
            </label>
            <textarea
              v-model="form.notes"
              rows="2"
              placeholder="Contoh: Penerimaan bahan dari supplier / Pemakaian produksi harian bar..."
              class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition resize-none"
              :class="formErrors.notes ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
            ></textarea>
            <p v-if="formErrors.notes" class="text-xs text-rose-500 mt-1">
              {{ formErrors.notes[0] }}
            </p>
          </div>

          <!-- Modal Action Buttons -->
          <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
            <button
              type="button"
              @click="closeModal"
              class="px-4 py-2 border border-slate-200 text-slate-700 hover:bg-slate-50 text-sm font-medium rounded-lg transition"
            >
              Batal
            </button>
            <button
              type="submit"
              :disabled="isSubmitting"
              class="inline-flex items-center gap-2 px-5 py-2 bg-amber-600 hover:bg-amber-700 active:bg-amber-800 text-white text-sm font-medium rounded-lg shadow-sm disabled:opacity-50 transition"
            >
              <Loader2 v-if="isSubmitting" class="w-4 h-4 animate-spin" />
              <span>{{ isSubmitting ? 'Menyimpan...' : 'Simpan Mutasi' }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
