<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import api from '../../api/axios';
import SearchableSelect from '../../components/SearchableSelect.vue';
import {
  Search,
  Plus,
  Pen,
  Trash2,
  AlertTriangle,
  AlertCircle,
  CheckCircle2,
  X,
  Loader2,
  RotateCcw,
  ChevronDown
} from 'lucide-vue-next';

// State
const products = ref([]);
const suppliersList = ref([]);
const pagination = ref({
  current_page: 1,
  last_page: 1,
  total: 0,
  from: 0,
  to: 0,
});
const isLoading = ref(false);

// Status counts for filter pills
const statusCounts = ref({
  total: 0,
  critical: 0,
  warning: 0,
  safe: 0,
});

// Filters
const searchQuery = ref('');
const selectedStatus = ref(''); // '' (semua), 'critical', 'warning', 'safe'
let searchTimeout = null;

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

// Modal state
const isModalOpen = ref(false);
const isEditing = ref(false);
const editingId = ref(null);
const isSubmitting = ref(false);
const formErrors = ref({});

const initialForm = {
  supplier_id: '',
  sku: '',
  name: '',
  category: '',
  unit: 'kg',
  current_stock: 0,
  lead_time_days: 3,
  purchase_price: 0,
  optimal_alpha: 0.30,
  safety_stock: 0,
  reorder_point: 0,
  status: 'safe',
};

const form = reactive({ ...initialForm });

// Delete Modal state
const isDeleteModalOpen = ref(false);
const productToDelete = ref(null);
const isDeleting = ref(false);

// Preset Categories & Units
const categories = [
  'Biji Kopi',
  'Susu & Dairy',
  'Sirup & Rasa',
  'Bubuk & Powder',
  'Kemasan & Cup',
  'Topping & Pelengkap',
  'Lainnya',
];

const unitOptions = ['kg', 'pack', 'botol', 'liter', 'cup', 'dus', 'pcs', 'gram'];

// SearchableSelect options for Category
const categoryOptions = computed(() => {
  return [
    { value: '', label: '-- Pilih Kategori --' },
    ...categories.map((c) => ({
      value: c,
      label: c,
    })),
  ];
});

// SearchableSelect options for Supplier
const supplierOptions = computed(() => {
  return [
    { value: '', label: '-- Pilih Supplier --' },
    ...suppliersList.value.map((s) => ({
      value: s.id,
      label: s.name,
      sublabel: s.whatsapp ? `WA: ${s.whatsapp}` : '',
      searchText: `${s.name} ${s.whatsapp || ''} ${s.address || ''}`,
    })),
  ];
});

// Fetch Summary for Filter Pill Badges
const fetchSummaryCounts = async () => {
  try {
    const res = await api.get('/dashboard/summary');
    if (res.data?.status === 'success') {
      const d = res.data.data;
      statusCounts.value = {
        total: d.total_products || 0,
        critical: d.critical_count || 0,
        warning: d.warning_count || 0,
        safe: d.safe_count || 0,
      };
    }
  } catch (e) {
    console.warn('Gagal memuat status counts', e);
  }
};

// Fetch Suppliers for dropdown
const fetchSuppliersDropdown = async () => {
  try {
    const response = await api.get('/suppliers', { params: { all: 1 } });
    suppliersList.value = response.data.data || [];
  } catch (error) {
    console.error('Gagal memuat list supplier', error);
  }
};

// Fetch Products
const fetchProducts = async (page = 1) => {
  isLoading.value = true;
  try {
    const params = {
      page,
      search: searchQuery.value || undefined,
      status: selectedStatus.value || undefined,
    };
    const response = await api.get('/products', { params });
    products.value = response.data.data || [];
    pagination.value = {
      current_page: response.data.current_page,
      last_page: response.data.last_page,
      total: response.data.total,
      from: response.data.from || 0,
      to: response.data.to || 0,
    };
  } catch (error) {
    showNotification('error', 'Gagal memuat data bahan baku.');
  } finally {
    isLoading.value = false;
  }
};

const handleSearchInput = () => {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    fetchProducts(1);
  }, 350);
};

const setStatusFilter = (status) => {
  selectedStatus.value = status;
  fetchProducts(1);
};

// Modal Operations
const openAddModal = () => {
  isEditing.value = false;
  editingId.value = null;
  Object.assign(form, initialForm);
  formErrors.value = {};
  isModalOpen.value = true;
};

const openEditModal = (product) => {
  isEditing.value = true;
  editingId.value = product.id;
  form.supplier_id = product.supplier_id || '';
  form.sku = product.sku;
  form.name = product.name;
  form.category = product.category || '';
  form.unit = product.unit || 'kg';
  form.current_stock = product.current_stock;
  form.lead_time_days = product.lead_time_days;
  form.purchase_price = product.purchase_price;
  form.optimal_alpha = product.optimal_alpha;
  form.safety_stock = product.safety_stock;
  form.reorder_point = product.reorder_point;
  form.status = product.status || 'safe';
  formErrors.value = {};
  isModalOpen.value = true;
};

const closeModal = () => {
  isModalOpen.value = false;
  formErrors.value = {};
};

// Submit Add / Edit
const submitForm = async () => {
  isSubmitting.value = true;
  formErrors.value = {};

  const payload = {
    ...form,
    supplier_id: form.supplier_id ? Number(form.supplier_id) : null,
    current_stock: Number(form.current_stock) || 0,
    lead_time_days: Number(form.lead_time_days) || 1,
    purchase_price: Number(form.purchase_price) || 0,
    optimal_alpha: Number(form.optimal_alpha) || 0.30,
    safety_stock: Number(form.safety_stock) || 0,
    reorder_point: Number(form.reorder_point) || 0,
  };

  try {
    if (isEditing.value) {
      await api.put(`/products/${editingId.value}`, payload);
      showNotification('success', 'Data bahan baku berhasil diperbarui.');
    } else {
      await api.post('/products', payload);
      showNotification('success', 'Bahan baku baru berhasil ditambahkan.');
    }
    closeModal();
    fetchProducts(pagination.value.current_page);
    fetchSummaryCounts();
  } catch (error) {
    if (error.response?.status === 422 && error.response?.data?.errors) {
      formErrors.value = error.response.data.errors;
    } else {
      showNotification('error', error.response?.data?.message || 'Terjadi kesalahan saat menyimpan data.');
    }
  } finally {
    isSubmitting.value = false;
  }
};

// Delete Operations
const confirmDelete = (product) => {
  productToDelete.value = product;
  isDeleteModalOpen.value = true;
};

const closeDeleteModal = () => {
  isDeleteModalOpen.value = false;
  productToDelete.value = null;
};

const executeDelete = async () => {
  if (!productToDelete.value) return;

  isDeleting.value = true;
  try {
    await api.delete(`/products/${productToDelete.value.id}`);
    showNotification('success', `Bahan baku "${productToDelete.value.name}" berhasil dihapus.`);
    closeDeleteModal();
    if (products.value.length === 1 && pagination.value.current_page > 1) {
      fetchProducts(pagination.value.current_page - 1);
    } else {
      fetchProducts(pagination.value.current_page);
    }
    fetchSummaryCounts();
  } catch (error) {
    closeDeleteModal();
    showNotification('error', error.response?.data?.message || 'Gagal menghapus bahan baku.');
  } finally {
    isDeleting.value = false;
  }
};

// Formatting helpers
const formatCurrency = (amount) => {
  const num = Math.round(Number(amount) || 0);
  return 'Rp ' + new Intl.NumberFormat('id-ID').format(num);
};

onMounted(() => {
  fetchSummaryCounts();
  fetchSuppliersDropdown();
  fetchProducts();
});
</script>

<template>
  <div class="space-y-6 pb-12 font-sans text-slate-800">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
          Master Data · Bahan Baku
        </h1>
        <p class="text-xs sm:text-sm text-slate-500 font-medium mt-1">
          Katalog bahan baku kedai kopi beserta parameter Lead Time, Safety Stock, dan ROP
        </p>
      </div>
      <button
        type="button"
        @click="openAddModal"
        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-medium text-xs sm:text-sm rounded-xl shadow-xs transition-all active:scale-95"
      >
        <Plus class="w-4 h-4" />
        <span>Tambah Bahan Baku</span>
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
      <button @click="notification.show = false" class="text-slate-400 hover:text-slate-600">
        <X class="w-4 h-4" />
      </button>
    </div>

    <!-- Filter Pills & Search Bar Row -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <!-- Filter Pills (Left) -->
      <div class="flex items-center gap-2 flex-wrap">
        <button
          type="button"
          @click="setStatusFilter('')"
          class="px-4 py-1.5 rounded-full text-xs font-semibold transition cursor-pointer"
          :class="selectedStatus === ''
            ? 'bg-emerald-700 text-white shadow-2xs'
            : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'"
        >
          Semua ({{ statusCounts.total }})
        </button>

        <button
          type="button"
          @click="setStatusFilter('critical')"
          class="px-3.5 py-1.5 rounded-full text-xs font-semibold transition cursor-pointer"
          :class="selectedStatus === 'critical'
            ? 'bg-emerald-700 text-white shadow-2xs'
            : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'"
        >
          Critical ({{ statusCounts.critical }})
        </button>

        <button
          type="button"
          @click="setStatusFilter('warning')"
          class="px-3.5 py-1.5 rounded-full text-xs font-semibold transition cursor-pointer"
          :class="selectedStatus === 'warning'
            ? 'bg-emerald-700 text-white shadow-2xs'
            : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'"
        >
          Warning ({{ statusCounts.warning }})
        </button>

        <button
          type="button"
          @click="setStatusFilter('safe')"
          class="px-3.5 py-1.5 rounded-full text-xs font-semibold transition cursor-pointer"
          :class="selectedStatus === 'safe'
            ? 'bg-emerald-700 text-white shadow-2xs'
            : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'"
        >
          Safe ({{ statusCounts.safe }})
        </button>
      </div>

      <!-- Search Bar (Right) -->
      <div class="relative w-full sm:w-72">
        <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
        <input
          v-model="searchQuery"
          @input="handleSearchInput"
          type="text"
          placeholder="Cari SKU, nama bahan, kategori..."
          class="w-full pl-9 pr-4 py-2 bg-white border border-slate-200 rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition shadow-2xs"
        />
      </div>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
      <!-- Loading State -->
      <div v-if="isLoading" class="py-20 text-center">
        <Loader2 class="w-8 h-8 animate-spin text-emerald-600 mx-auto mb-3" />
        <p class="text-sm font-medium text-slate-600">Memuat katalog bahan baku...</p>
      </div>

      <!-- Empty State -->
      <div v-else-if="products.length === 0" class="py-20 text-center px-4">
        <p class="text-sm font-semibold text-slate-800">Tidak ada data bahan baku ditemukan</p>
        <p class="text-xs text-slate-400 mt-1">Coba sesuaikan kata kunci pencarian atau filter status Anda.</p>
      </div>

      <!-- Data Table -->
      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-xs sm:text-sm text-slate-700">
          <thead class="bg-slate-50/70 border-b border-slate-100 text-[11px] font-semibold text-slate-400 uppercase tracking-wider">
            <tr>
              <th class="px-5 py-3.5">SKU</th>
              <th class="px-5 py-3.5">Nama Bahan Baku</th>
              <th class="px-5 py-3.5">Satuan</th>
              <th class="px-5 py-3.5 text-center">Stok Saat Ini</th>
              <th class="px-5 py-3.5 text-center">Lead Time (Hari)</th>
              <th class="px-5 py-3.5 text-center">Safety Stock</th>
              <th class="px-5 py-3.5 text-center">ROP</th>
              <th class="px-5 py-3.5 text-center">Status</th>
              <th class="px-5 py-3.5 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="p in products"
              :key="p.id"
              class="hover:bg-slate-50/60 transition-colors"
            >
              <!-- SKU -->
              <td class="px-5 py-4 whitespace-nowrap font-mono text-xs text-slate-500">
                {{ p.sku }}
              </td>

              <!-- Nama Bahan Baku -->
              <td class="px-5 py-4">
                <div class="font-bold text-sm text-slate-900 leading-snug">
                  {{ p.name }}
                </div>
                <div class="text-xs text-slate-400 font-normal mt-0.5">
                  {{ p.category || 'Umum' }} · {{ formatCurrency(p.purchase_price) }}/{{ p.unit }}
                </div>
              </td>

              <!-- Satuan -->
              <td class="px-5 py-4 whitespace-nowrap text-xs text-slate-600">
                {{ p.unit }}
              </td>

              <!-- Stok Saat Ini -->
              <td class="px-5 py-4 text-center whitespace-nowrap font-bold text-slate-900">
                {{ Number(p.current_stock).toLocaleString('id-ID') }}
              </td>

              <!-- Lead Time (Hari) -->
              <td class="px-5 py-4 text-center whitespace-nowrap text-xs text-slate-600">
                {{ p.lead_time_days }} hr
              </td>

              <!-- Safety Stock -->
              <td class="px-5 py-4 text-center whitespace-nowrap text-xs text-slate-700 font-medium">
                {{ Number(p.safety_stock) }}
              </td>

              <!-- ROP -->
              <td class="px-5 py-4 text-center whitespace-nowrap text-xs text-slate-700 font-medium">
                {{ Number(p.reorder_point) }}
              </td>

              <!-- Status -->
              <td class="px-5 py-4 text-center whitespace-nowrap">
                <span
                  class="inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold capitalize"
                  :class="[
                    p.status === 'critical' ? 'bg-rose-50 text-rose-600 border border-rose-100' : '',
                    p.status === 'warning' ? 'bg-amber-50 text-amber-600 border border-amber-100' : '',
                    p.status === 'safe' ? 'bg-emerald-50 text-emerald-600 border border-emerald-100' : '',
                  ]"
                >
                  {{ p.status === 'critical' ? 'Critical' : (p.status === 'warning' ? 'Warning' : 'Safe') }}
                </span>
              </td>

              <!-- Aksi -->
              <td class="px-5 py-4 text-right whitespace-nowrap">
                <div class="inline-flex items-center gap-1.5">
                  <button
                    type="button"
                    @click="openEditModal(p)"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-medium text-xs rounded-lg transition shadow-2xs"
                    title="Edit Bahan Baku"
                  >
                    <Pen class="w-3.5 h-3.5" />
                    <span>Edit</span>
                  </button>
                  <button
                    type="button"
                    @click="confirmDelete(p)"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 bg-rose-50 border border-rose-200/60 hover:bg-rose-100 text-rose-600 font-medium text-xs rounded-lg transition"
                    title="Hapus Bahan Baku"
                  >
                    <Trash2 class="w-3.5 h-3.5" />
                    <span>Hapus</span>
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination Footer -->
      <div
        v-if="!isLoading && products.length > 0"
        class="px-5 py-3.5 bg-slate-50/50 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500"
      >
        <p>
          Menampilkan <span class="font-semibold text-slate-800">{{ pagination.from }}</span> -
          <span class="font-semibold text-slate-800">{{ pagination.to }}</span> dari
          <span class="font-semibold text-slate-800">{{ pagination.total }}</span> bahan baku
        </p>

        <div class="flex items-center gap-1.5">
          <button
            @click="fetchProducts(pagination.current_page - 1)"
            :disabled="pagination.current_page <= 1"
            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed font-medium transition shadow-2xs"
          >
            Sebelumnya
          </button>
          <span class="px-2 text-slate-600 font-medium">
            {{ pagination.current_page }} / {{ pagination.last_page }}
          </span>
          <button
            @click="fetchProducts(pagination.current_page + 1)"
            :disabled="pagination.current_page >= pagination.last_page"
            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed font-medium transition shadow-2xs"
          >
            Berikutnya
          </button>
        </div>
      </div>
    </div>

    <!-- Modal Form Tambah / Edit Bahan Baku (Center Screen) -->
    <div
      v-if="isModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/30 backdrop-blur-sm overflow-y-auto"
      @click.self="closeModal"
    >
      <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-lg overflow-hidden transform transition-all my-6 max-h-[92vh] flex flex-col">
        <!-- Modal Header -->
        <div class="flex items-start justify-between px-6 py-4 border-b border-slate-100 bg-white shrink-0">
          <div>
            <h3 class="text-lg font-bold text-slate-900">
              {{ isEditing ? 'Edit Bahan Baku' : 'Tambah Bahan Baku Baru' }}
            </h3>
            <p class="text-xs text-slate-400 mt-0.5">
              Safety Stock dan ROP dihitung otomatis berdasarkan Lead Time.
            </p>
          </div>
          <button
            type="button"
            @click="closeModal"
            class="w-7 h-7 rounded-full flex items-center justify-center text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition"
          >
            <X class="w-4 h-4" />
          </button>
        </div>

        <!-- Form Body -->
        <form @submit.prevent="submitForm" class="overflow-y-auto p-6 space-y-4">
          <!-- Row 1: SKU & Satuan -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1.5">
                SKU <span class="text-rose-500">*</span>
              </label>
              <input
                v-model="form.sku"
                type="text"
                required
                placeholder="Contoh: SB-KOP-002"
                class="w-full px-3.5 py-2.5 bg-slate-50/80 border rounded-xl text-sm font-mono text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition"
                :class="formErrors.sku ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              />
              <p v-if="formErrors.sku" class="text-xs text-rose-500 mt-1">{{ formErrors.sku[0] }}</p>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1.5">
                Satuan <span class="text-rose-500">*</span>
              </label>
              <div class="relative">
                <select
                  v-model="form.unit"
                  required
                  class="w-full appearance-none px-3.5 py-2.5 bg-slate-50/80 border border-slate-200 rounded-xl text-sm text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition cursor-pointer pr-9"
                >
                  <option v-for="u in unitOptions" :key="u" :value="u">{{ u }}</option>
                </select>
                <ChevronDown class="w-4 h-4 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
              </div>
              <p v-if="formErrors.unit" class="text-xs text-rose-500 mt-1">{{ formErrors.unit[0] }}</p>
            </div>
          </div>

          <!-- Row 2: Nama Bahan Baku -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">
              Nama Bahan Baku <span class="text-rose-500">*</span>
            </label>
            <input
              v-model="form.name"
              type="text"
              required
              placeholder="Contoh: Biji Kopi Single Origin Gayo"
              class="w-full px-3.5 py-2.5 bg-slate-50/80 border rounded-xl text-sm text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition"
              :class="formErrors.name ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
            />
            <p v-if="formErrors.name" class="text-xs text-rose-500 mt-1">{{ formErrors.name[0] }}</p>
          </div>

          <!-- Row 3: Kategori & Supplier Utama -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1.5">
                Kategori
              </label>
              <SearchableSelect
                v-model="form.category"
                :options="categoryOptions"
                placeholder="Pilih Kategori"
                search-placeholder="Cari kategori..."
                :has-error="!!formErrors.category"
              />
              <p v-if="formErrors.category" class="text-xs text-rose-500 mt-1">{{ formErrors.category[0] }}</p>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1.5">
                Supplier Utama
              </label>
              <SearchableSelect
                v-model="form.supplier_id"
                :options="supplierOptions"
                placeholder="Pilih Supplier"
                search-placeholder="Cari supplier atau WhatsApp..."
                :has-error="!!formErrors.supplier_id"
              />
              <p v-if="formErrors.supplier_id" class="text-xs text-rose-500 mt-1">{{ formErrors.supplier_id[0] }}</p>
            </div>
          </div>

          <!-- Row 4: Stok Saat Ini & Lead Time (Hari) -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1.5">
                Stok Saat Ini
              </label>
              <input
                v-model="form.current_stock"
                type="number"
                step="any"
                min="0"
                placeholder="0"
                class="w-full px-3.5 py-2.5 bg-slate-50/80 border border-slate-200 rounded-xl text-sm text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition"
              />
              <p v-if="formErrors.current_stock" class="text-xs text-rose-500 mt-1">{{ formErrors.current_stock[0] }}</p>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1.5">
                Lead Time (Hari)
              </label>
              <input
                v-model="form.lead_time_days"
                type="number"
                min="1"
                placeholder="3"
                class="w-full px-3.5 py-2.5 bg-slate-50/80 border border-slate-200 rounded-xl text-sm text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition"
              />
              <p v-if="formErrors.lead_time_days" class="text-xs text-rose-500 mt-1">{{ formErrors.lead_time_days[0] }}</p>
            </div>
          </div>

          <!-- Row 5: Harga Beli Satuan (Rp) -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">
              Harga Beli Satuan (Rp)
            </label>
            <input
              v-model="form.purchase_price"
              type="number"
              step="any"
              min="0"
              placeholder="Contoh: 125000"
              class="w-full px-3.5 py-2.5 bg-slate-50/80 border border-slate-200 rounded-xl text-sm text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition"
            />
            <p v-if="formErrors.purchase_price" class="text-xs text-rose-500 mt-1">{{ formErrors.purchase_price[0] }}</p>
          </div>

          <!-- Footer Actions -->
          <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
            <button
              type="button"
              @click="closeModal"
              class="px-4 py-2 border border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-semibold rounded-xl transition"
            >
              Batal
            </button>
            <button
              type="submit"
              :disabled="isSubmitting"
              class="inline-flex items-center gap-2 px-5 py-2 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white text-xs font-semibold rounded-xl shadow-xs disabled:opacity-50 transition cursor-pointer"
            >
              <Loader2 v-if="isSubmitting" class="w-4 h-4 animate-spin" />
              <span>{{ isSubmitting ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Simpan Bahan Baku') }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Confirm Delete Modal (Center Screen) -->
    <div
      v-if="isDeleteModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/30 backdrop-blur-sm overflow-y-auto"
      @click.self="closeDeleteModal"
    >
      <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md overflow-hidden p-6 text-left animate-in fade-in zoom-in-95 duration-150">
        <div class="flex items-start gap-3.5">
          <div class="w-10 h-10 bg-rose-50 border border-rose-100 text-rose-500 rounded-xl flex items-center justify-center shrink-0">
            <AlertTriangle class="w-5 h-5" />
          </div>
          <div>
            <h3 class="text-base font-bold text-slate-900">Hapus Bahan Baku?</h3>
            <p class="text-xs text-slate-500 mt-1 leading-relaxed">
              Anda akan menghapus <span class="font-bold text-slate-800">{{ productToDelete?.name }}</span> ({{ productToDelete?.sku }}) dari katalog master. Tindakan ini tidak dapat dibatalkan.
            </p>
          </div>
        </div>

        <div class="flex items-center justify-end gap-3 mt-6 pt-2">
          <button
            type="button"
            @click="closeDeleteModal"
            class="px-4 py-2 border border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-semibold rounded-xl transition"
          >
            Batal
          </button>
          <button
            type="button"
            @click="executeDelete"
            :disabled="isDeleting"
            class="inline-flex items-center gap-2 px-4 py-2 bg-rose-600 hover:bg-rose-700 active:bg-rose-800 text-white text-xs font-semibold rounded-xl shadow-xs disabled:opacity-50 transition cursor-pointer"
          >
            <Loader2 v-if="isDeleting" class="w-4 h-4 animate-spin" />
            <span>{{ isDeleting ? 'Menghapus...' : 'Ya, Hapus Bahan Baku' }}</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
