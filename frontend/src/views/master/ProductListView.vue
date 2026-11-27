<script setup>
import { ref, reactive, onMounted } from 'vue';
import api from '../../api/axios';
import {
  Search,
  Plus,
  Edit2,
  Trash2,
  Filter,
  Package,
  Layers,
  Truck,
  AlertCircle,
  CheckCircle2,
  X,
  Loader2,
  RotateCcw,
  Sparkles,
  Info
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

// Filters
const searchQuery = ref('');
const selectedCategory = ref('');
const selectedStatus = ref('');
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

// Preset Kategori
const categories = [
  'Biji Kopi',
  'Susu & Dairy',
  'Sirup & Rasa',
  'Bubuk & Powder',
  'Kemasan & Cup',
  'Topping & Pelengkap',
  'Lainnya',
];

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
      category: selectedCategory.value || undefined,
      status: selectedStatus.value || undefined,
    };
    const response = await api.get('/products', { params });
    products.value = response.data.data;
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
  }, 400);
};

const handleFilterChange = () => {
  fetchProducts(1);
};

const resetFilters = () => {
  searchQuery.value = '';
  selectedCategory.value = '';
  selectedStatus.value = '';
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
  form.unit = product.unit;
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
    supplier_id: form.supplier_id || null,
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
  } catch (error) {
    closeDeleteModal();
    showNotification('error', error.response?.data?.message || 'Gagal menghapus bahan baku.');
  } finally {
    isDeleting.value = false;
  }
};

// Formatting helpers
const formatCurrency = (amount) => {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(amount || 0);
};

const getStatusBadge = (status) => {
  switch (status) {
    case 'safe':
      return {
        label: 'Aman',
        class: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        dot: 'bg-emerald-500',
      };
    case 'warning':
      return {
        label: 'Peringatan',
        class: 'bg-amber-50 text-amber-700 border-amber-200',
        dot: 'bg-amber-500',
      };
    case 'critical':
      return {
        label: 'Kritis',
        class: 'bg-rose-50 text-rose-700 border-rose-200',
        dot: 'bg-rose-500',
      };
    default:
      return {
        label: status || 'Unknown',
        class: 'bg-slate-50 text-slate-700 border-slate-200',
        dot: 'bg-slate-400',
      };
  }
};

onMounted(() => {
  fetchSuppliersDropdown();
  fetchProducts();
});
</script>

<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h2 class="text-2xl font-bold text-slate-900 tracking-tight">Master Data Bahan Baku</h2>
        <p class="text-sm text-slate-500 mt-1">Kelola katalog persediaan, supplier pengampu, dan parameter safety stock</p>
      </div>
      <button
        @click="openAddModal"
        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-amber-600 hover:bg-amber-700 active:bg-amber-800 text-white font-medium text-sm rounded-lg shadow-sm transition"
      >
        <Plus class="w-4 h-4" />
        <span>Tambah Bahan Baku</span>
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

    <!-- Filter & Search Toolbar -->
    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col md:flex-row gap-3">
      <!-- Search Input -->
      <div class="relative flex-1">
        <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-3" />
        <input
          v-model="searchQuery"
          @input="handleSearchInput"
          type="text"
          placeholder="Cari nama bahan baku, SKU, atau kategori..."
          class="w-full pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
        />
      </div>

      <!-- Kategori Dropdown -->
      <div class="w-full md:w-48">
        <select
          v-model="selectedCategory"
          @change="handleFilterChange"
          class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
        >
          <option value="">Semua Kategori</option>
          <option v-for="cat in categories" :key="cat" :value="cat">{{ cat }}</option>
        </select>
      </div>

      <!-- Status Dropdown -->
      <div class="w-full md:w-44">
        <select
          v-model="selectedStatus"
          @change="handleFilterChange"
          class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
        >
          <option value="">Semua Status</option>
          <option value="safe">🟢 Aman</option>
          <option value="warning">🟡 Peringatan</option>
          <option value="critical">🔴 Kritis</option>
        </select>
      </div>

      <!-- Reset & Refresh -->
      <div class="flex items-center gap-2">
        <button
          v-if="searchQuery || selectedCategory || selectedStatus"
          @click="resetFilters"
          class="inline-flex items-center gap-1.5 px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 text-sm font-medium rounded-lg transition"
          title="Reset Semua Filter"
        >
          <RotateCcw class="w-4 h-4" />
          <span>Reset</span>
        </button>
        <button
          @click="fetchProducts(pagination.current_page)"
          class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-sm font-medium rounded-lg transition"
          title="Segarkan Data"
        >
          <Loader2 v-if="isLoading" class="w-4 h-4 animate-spin text-amber-600" />
          <span v-else>Muat Ulang</span>
        </button>
      </div>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
      <!-- Loading State -->
      <div v-if="isLoading" class="py-16 text-center">
        <Loader2 class="w-8 h-8 animate-spin text-amber-600 mx-auto mb-3" />
        <p class="text-sm font-medium text-slate-600">Memuat katalog bahan baku...</p>
      </div>

      <!-- Empty State -->
      <div v-else-if="products.length === 0" class="py-16 text-center px-4">
        <div class="w-14 h-14 bg-amber-50 text-amber-600 rounded-full flex items-center justify-center mx-auto mb-3">
          <Package class="w-7 h-7" />
        </div>
        <h3 class="text-base font-semibold text-slate-800">Tidak ada data bahan baku</h3>
        <p class="text-sm text-slate-500 max-w-sm mx-auto mt-1">
          {{ searchQuery || selectedCategory || selectedStatus ? 'Tidak ada hasil yang cocok dengan filter yang dipilih.' : 'Belum ada katalog bahan baku. Tambahkan bahan baku baru sekarang.' }}
        </p>
        <button
          v-if="!searchQuery && !selectedCategory && !selectedStatus"
          @click="openAddModal"
          class="mt-4 inline-flex items-center gap-2 px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium rounded-lg transition"
        >
          <Plus class="w-4 h-4" />
          <span>Tambah Bahan Baku</span>
        </button>
      </div>

      <!-- Data Table -->
      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-sm text-slate-700">
          <thead class="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase tracking-wider">
            <tr>
              <th class="px-5 py-3.5">SKU & Bahan Baku</th>
              <th class="px-5 py-3.5">Kategori</th>
              <th class="px-5 py-3.5">Supplier</th>
              <th class="px-5 py-3.5 text-right">Stok Saat Ini</th>
              <th class="px-5 py-3.5 text-right">Harga Beli</th>
              <th class="px-5 py-3.5 text-center">Lead Time</th>
              <th class="px-5 py-3.5 text-center">Safety / ROP</th>
              <th class="px-5 py-3.5 text-center">Status</th>
              <th class="px-5 py-3.5 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="product in products"
              :key="product.id"
              class="hover:bg-amber-50/30 transition-colors"
            >
              <!-- SKU & Nama -->
              <td class="px-5 py-4">
                <div class="font-semibold text-slate-900">{{ product.name }}</div>
                <div class="text-xs font-mono text-slate-400 mt-0.5">{{ product.sku }}</div>
              </td>

              <!-- Kategori -->
              <td class="px-5 py-4 whitespace-nowrap">
                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-slate-100 text-slate-700">
                  {{ product.category || 'Umum' }}
                </span>
              </td>

              <!-- Supplier -->
              <td class="px-5 py-4 whitespace-nowrap">
                <div v-if="product.supplier" class="flex items-center gap-1.5 text-slate-700 text-xs font-medium">
                  <Truck class="w-3.5 h-3.5 text-slate-400 flex-shrink-0" />
                  <span class="truncate max-w-[140px]" :title="product.supplier.name">{{ product.supplier.name }}</span>
                </div>
                <span v-else class="text-slate-400 text-xs italic">- Belum dipilih -</span>
              </td>

              <!-- Stok Saat Ini -->
              <td class="px-5 py-4 text-right whitespace-nowrap font-medium text-slate-900">
                <span>{{ Number(product.current_stock).toLocaleString('id-ID') }}</span>
                <span class="text-xs text-slate-500 font-normal ml-1">{{ product.unit }}</span>
              </td>

              <!-- Harga Beli -->
              <td class="px-5 py-4 text-right whitespace-nowrap text-slate-700 text-xs font-mono">
                {{ formatCurrency(product.purchase_price) }}
              </td>

              <!-- Lead Time -->
              <td class="px-5 py-4 text-center whitespace-nowrap text-xs text-slate-600">
                <span class="font-medium text-slate-900">{{ product.lead_time_days }}</span> hari
              </td>

              <!-- Safety Stock / ROP -->
              <td class="px-5 py-4 text-center whitespace-nowrap text-xs">
                <span class="text-slate-500 font-mono" title="Safety Stock">{{ Number(product.safety_stock) }}</span>
                <span class="text-slate-300 mx-1">/</span>
                <span class="text-amber-800 font-semibold font-mono" title="Reorder Point">{{ Number(product.reorder_point) }}</span>
              </td>

              <!-- Status Badge -->
              <td class="px-5 py-4 text-center whitespace-nowrap">
                <span
                  class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium border"
                  :class="getStatusBadge(product.status).class"
                >
                  <span class="w-1.5 h-1.5 rounded-full" :class="getStatusBadge(product.status).dot"></span>
                  {{ getStatusBadge(product.status).label }}
                </span>
              </td>

              <!-- Aksi -->
              <td class="px-5 py-4 text-right whitespace-nowrap">
                <div class="inline-flex items-center gap-1">
                  <button
                    @click="openEditModal(product)"
                    class="p-1.5 text-slate-600 hover:text-amber-700 hover:bg-amber-50 rounded-md transition"
                    title="Edit Bahan Baku"
                  >
                    <Edit2 class="w-4 h-4" />
                  </button>
                  <button
                    @click="confirmDelete(product)"
                    class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-md transition"
                    title="Hapus Bahan Baku"
                  >
                    <Trash2 class="w-4 h-4" />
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
        class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600"
      >
        <p>
          Menampilkan <span class="font-semibold text-slate-900">{{ pagination.from }}</span> -
          <span class="font-semibold text-slate-900">{{ pagination.to }}</span> dari
          <span class="font-semibold text-slate-900">{{ pagination.total }}</span> bahan baku
        </p>

        <div class="flex items-center gap-1">
          <button
            @click="fetchProducts(pagination.current_page - 1)"
            :disabled="pagination.current_page <= 1"
            class="px-3 py-1.5 rounded-md border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed font-medium transition"
          >
            Sebelumnya
          </button>
          <span class="px-3 py-1.5 text-slate-700 font-medium">
            Halaman {{ pagination.current_page }} dari {{ pagination.last_page }}
          </span>
          <button
            @click="fetchProducts(pagination.current_page + 1)"
            :disabled="pagination.current_page >= pagination.last_page"
            class="px-3 py-1.5 rounded-md border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed font-medium transition"
          >
            Berikutnya
          </button>
        </div>
      </div>
    </div>

    <!-- Modal Form Tambah / Edit Bahan Baku (Center Screen) -->
    <div
      v-if="isModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm overflow-y-auto"
      @click.self="closeModal"
    >
      <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-2xl overflow-hidden transform transition-all my-8">
        <!-- Modal Header -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/50">
          <div>
            <h3 class="text-lg font-bold text-slate-900">
              {{ isEditing ? 'Edit Bahan Baku' : 'Tambah Bahan Baku Baru' }}
            </h3>
            <p class="text-xs text-slate-500 mt-0.5">
              {{ isEditing ? 'Perbarui data spesifikasi, harga, dan parameter stok' : 'Lengkapi data bahan baku dan parameter inventory' }}
            </p>
          </div>
          <button @click="closeModal" class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition">
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Modal Form Body -->
        <form @submit.prevent="submitForm" class="p-6 space-y-4 max-h-[75vh] overflow-y-auto">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <!-- SKU -->
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                Kode SKU <span class="text-rose-500">*</span>
              </label>
              <input
                v-model="form.sku"
                type="text"
                required
                placeholder="Contoh: BEAN-ARB-01"
                class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 font-mono placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.sku ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              />
              <p v-if="formErrors.sku" class="text-xs text-rose-500 mt-1">{{ formErrors.sku[0] }}</p>
            </div>

            <!-- Nama Bahan Baku -->
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                Nama Bahan Baku <span class="text-rose-500">*</span>
              </label>
              <input
                v-model="form.name"
                type="text"
                required
                placeholder="Contoh: Biji Kopi Arabika Gayo"
                class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.name ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              />
              <p v-if="formErrors.name" class="text-xs text-rose-500 mt-1">{{ formErrors.name[0] }}</p>
            </div>

            <!-- Kategori -->
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                Kategori
              </label>
              <input
                v-model="form.category"
                type="text"
                list="category-options"
                placeholder="Pilih atau ketik kategori..."
                class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.category ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              />
              <datalist id="category-options">
                <option v-for="cat in categories" :key="cat" :value="cat" />
              </datalist>
              <p v-if="formErrors.category" class="text-xs text-rose-500 mt-1">{{ formErrors.category[0] }}</p>
            </div>

            <!-- Supplier Pengampu -->
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                Supplier Pengampu
              </label>
              <select
                v-model="form.supplier_id"
                class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.supplier_id ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              >
                <option value="">-- Pilih Supplier Rekanan --</option>
                <option v-for="sup in suppliersList" :key="sup.id" :value="sup.id">
                  {{ sup.name }} ({{ sup.whatsapp }})
                </option>
              </select>
              <p v-if="formErrors.supplier_id" class="text-xs text-rose-500 mt-1">{{ formErrors.supplier_id[0] }}</p>
            </div>

            <!-- Satuan -->
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                Satuan <span class="text-rose-500">*</span>
              </label>
              <input
                v-model="form.unit"
                type="text"
                required
                placeholder="Contoh: kg, liter, pcs, box"
                class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.unit ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              />
              <p v-if="formErrors.unit" class="text-xs text-rose-500 mt-1">{{ formErrors.unit[0] }}</p>
            </div>

            <!-- Stok Saat Ini -->
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                Stok Saat Ini
              </label>
              <input
                v-model="form.current_stock"
                type="number"
                step="any"
                min="0"
                class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.current_stock ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              />
              <p v-if="formErrors.current_stock" class="text-xs text-rose-500 mt-1">{{ formErrors.current_stock[0] }}</p>
            </div>

            <!-- Harga Beli -->
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                Harga Beli (Rp)
              </label>
              <input
                v-model="form.purchase_price"
                type="number"
                step="any"
                min="0"
                placeholder="Contoh: 85000"
                class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.purchase_price ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              />
              <p v-if="formErrors.purchase_price" class="text-xs text-rose-500 mt-1">{{ formErrors.purchase_price[0] }}</p>
            </div>

            <!-- Lead Time (Hari) -->
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                Lead Time (Hari)
              </label>
              <input
                v-model="form.lead_time_days"
                type="number"
                min="1"
                class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.lead_time_days ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              />
              <p v-if="formErrors.lead_time_days" class="text-xs text-rose-500 mt-1">{{ formErrors.lead_time_days[0] }}</p>
            </div>

            <!-- Safety Stock -->
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                Safety Stock
              </label>
              <input
                v-model="form.safety_stock"
                type="number"
                step="any"
                min="0"
                class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.safety_stock ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              />
              <p v-if="formErrors.safety_stock" class="text-xs text-rose-500 mt-1">{{ formErrors.safety_stock[0] }}</p>
            </div>

            <!-- Reorder Point (ROP) -->
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                Reorder Point (ROP)
              </label>
              <input
                v-model="form.reorder_point"
                type="number"
                step="any"
                min="0"
                class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.reorder_point ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              />
              <p v-if="formErrors.reorder_point" class="text-xs text-rose-500 mt-1">{{ formErrors.reorder_point[0] }}</p>
            </div>

            <!-- Optimal Alpha -->
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                Optimal Alpha (&alpha;) (0.01 - 0.99)
              </label>
              <input
                v-model="form.optimal_alpha"
                type="number"
                step="0.01"
                min="0.01"
                max="0.99"
                class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.optimal_alpha ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              />
              <p v-if="formErrors.optimal_alpha" class="text-xs text-rose-500 mt-1">{{ formErrors.optimal_alpha[0] }}</p>
            </div>

            <!-- Status -->
            <div>
              <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                Status Persediaan
              </label>
              <select
                v-model="form.status"
                class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.status ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              >
                <option value="safe">🟢 Aman (Safe)</option>
                <option value="warning">🟡 Peringatan (Warning)</option>
                <option value="critical">🔴 Kritis (Critical)</option>
              </select>
              <p v-if="formErrors.status" class="text-xs text-rose-500 mt-1">{{ formErrors.status[0] }}</p>
            </div>
          </div>

          <!-- Action Buttons -->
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
              <span>{{ isSubmitting ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Tambah Bahan Baku') }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Confirm Delete Modal (Center Screen) -->
    <div
      v-if="isDeleteModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm overflow-y-auto"
      @click.self="closeDeleteModal"
    >
      <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md overflow-hidden p-6 text-center">
        <div class="w-12 h-12 bg-rose-50 text-rose-600 rounded-full flex items-center justify-center mx-auto mb-4">
          <AlertCircle class="w-6 h-6" />
        </div>
        <h3 class="text-lg font-bold text-slate-900">Hapus Bahan Baku?</h3>
        <p class="text-sm text-slate-500 mt-2">
          Apakah Anda yakin ingin menghapus bahan baku
          <span class="font-semibold text-slate-800">"{{ productToDelete?.name }}"</span> ({{ productToDelete?.sku }})?
          Tindakan ini tidak dapat dibatalkan.
        </p>

        <div class="flex items-center justify-center gap-3 mt-6">
          <button
            type="button"
            @click="closeDeleteModal"
            class="px-4 py-2 border border-slate-200 text-slate-700 hover:bg-slate-50 text-sm font-medium rounded-lg transition"
          >
            Batal
          </button>
          <button
            type="button"
            @click="executeDelete"
            :disabled="isDeleting"
            class="inline-flex items-center gap-2 px-5 py-2 bg-rose-600 hover:bg-rose-700 active:bg-rose-800 text-white text-sm font-medium rounded-lg shadow-sm disabled:opacity-50 transition"
          >
            <Loader2 v-if="isDeleting" class="w-4 h-4 animate-spin" />
            <span>{{ isDeleting ? 'Menghapus...' : 'Ya, Hapus' }}</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
