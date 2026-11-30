<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import api from '../api/axios';
import {
  Search,
  Plus,
  ArrowRight,
  ArrowLeft,
  CheckCircle2,
  AlertCircle,
  Trash2,
  Phone,
  RotateCcw,
  Loader2,
  X,
  Package,
  Clock,
  Truck,
  Boxes,
  Check,
  Calendar,
  MessageCircle
} from 'lucide-vue-next';

// State
const orders = ref([]);
const productsList = ref([]);
const suppliersList = ref([]);
const isLoading = ref(false);

// Filters
const searchQuery = ref('');
const selectedSupplierId = ref('');

// Notifications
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
    }, 4500);
  }
};

// Modal Add Order State
const isAddModalOpen = ref(false);
const isSubmittingAdd = ref(false);
const formErrors = ref({});
const modalErrorMessage = ref('');

const addForm = reactive({
  product_id: '',
  supplier_id: '',
  qty_order: '',
  status: 'to_order',
});

// Modal Confirm Receive State
const isReceiveModalOpen = ref(false);
const orderToReceive = ref(null);
const isReceiving = ref(false);

// Modal Delete Confirm State
const isDeleteModalOpen = ref(false);
const orderToDelete = ref(null);
const isDeleting = ref(false);

// Selected product info inside Add Modal
const selectedProductInfo = computed(() => {
  if (!addForm.product_id) return null;
  return productsList.value.find((p) => p.id === Number(addForm.product_id)) || null;
});

// Auto-fill supplier when product is selected in Add Modal
const handleProductSelect = () => {
  if (selectedProductInfo.value) {
    if (selectedProductInfo.value.supplier_id) {
      addForm.supplier_id = selectedProductInfo.value.supplier_id;
    }
    // If recommendation exists and reorder qty is positive, prefill as hint
    if (selectedProductInfo.value.latest_recommendation?.reorder_qty > 0 && !addForm.qty_order) {
      addForm.qty_order = selectedProductInfo.value.latest_recommendation.reorder_qty;
    }
  }
};

// Fetch data
const fetchOrders = async () => {
  isLoading.value = true;
  try {
    const params = {
      search: searchQuery.value || undefined,
      supplier_id: selectedSupplierId.value || undefined,
    };
    const response = await api.get('/restock-orders', { params });
    orders.value = response.data.data || [];
  } catch (error) {
    showNotification('error', 'Gagal memuat data restock pipeline.');
  } finally {
    isLoading.value = false;
  }
};

const fetchDropdowns = async () => {
  try {
    const [prodRes, supRes] = await Promise.all([
      api.get('/products', { params: { all: 1 } }),
      api.get('/suppliers', { params: { all: 1 } }),
    ]);
    productsList.value = prodRes.data.data || [];
    suppliersList.value = supRes.data.data || [];
  } catch (error) {
    console.error('Gagal memuat data produk / supplier untuk modal', error);
  }
};

// Filtered / Grouped Orders by Kanban Columns
const toOrderItems = computed(() => orders.value.filter((o) => o.status === 'to_order'));
const purchasedItems = computed(() => orders.value.filter((o) => o.status === 'purchased'));
const receivedItems = computed(() => orders.value.filter((o) => o.status === 'received'));

// Reset filters
const resetFilters = () => {
  searchQuery.value = '';
  selectedSupplierId.value = '';
  fetchOrders();
};

// Open Add Modal
const openAddModal = () => {
  addForm.product_id = '';
  addForm.supplier_id = '';
  addForm.qty_order = '';
  addForm.status = 'to_order';
  formErrors.value = {};
  modalErrorMessage.value = '';
  isAddModalOpen.value = true;
};

const closeAddModal = () => {
  isAddModalOpen.value = false;
  formErrors.value = {};
  modalErrorMessage.value = '';
};

// Submit Add Order
const submitAddOrder = async () => {
  isSubmittingAdd.value = true;
  formErrors.value = {};
  modalErrorMessage.value = '';

  const payload = {
    product_id: Number(addForm.product_id),
    supplier_id: addForm.supplier_id ? Number(addForm.supplier_id) : null,
    qty_order: Number(addForm.qty_order),
    status: addForm.status,
  };

  try {
    const res = await api.post('/restock-orders', payload);
    showNotification('success', res.data.message || 'Pesanan restock berhasil dibuat.');
    closeAddModal();
    fetchOrders();
  } catch (error) {
    if (error.response?.status === 422) {
      if (error.response.data?.errors) {
        formErrors.value = error.response.data.errors;
      }
      modalErrorMessage.value = error.response.data?.message || 'Validasi formulir gagal.';
    } else {
      modalErrorMessage.value = error.response?.data?.message || 'Terjadi kesalahan sistem saat menyimpan pesanan.';
    }
  } finally {
    isSubmittingAdd.value = false;
  }
};

// Quick status move (to_order <-> purchased)
const moveOrderStatus = async (order, targetStatus) => {
  try {
    await api.patch(`/restock-orders/${order.id}/status`, { status: targetStatus });
    const targetLabel = targetStatus === 'purchased' ? 'Dalam Pengiriman' : 'Perlu Dipesan';
    showNotification('success', `Pesanan "${order.product?.name}" dipindahkan ke "${targetLabel}".`);
    fetchOrders();
  } catch (error) {
    showNotification('error', error.response?.data?.message || 'Gagal memperbarui status pesanan.');
  }
};

// Receive Confirmation Modal
const promptReceive = (order) => {
  orderToReceive.value = order;
  isReceiveModalOpen.value = true;
};

const closeReceiveModal = () => {
  isReceiveModalOpen.value = false;
  orderToReceive.value = null;
};

const executeReceive = async () => {
  if (!orderToReceive.value) return;

  isReceiving.value = true;
  try {
    const res = await api.patch(`/restock-orders/${orderToReceive.value.id}/status`, { status: 'received' });
    showNotification('success', res.data.message || 'Barang berhasil diterima dan stok otomatis masuk ke inventaris!');
    closeReceiveModal();
    fetchOrders();
    fetchDropdowns(); // update products current_stock
  } catch (error) {
    closeReceiveModal();
    showNotification('error', error.response?.data?.message || 'Gagal memproses penerimaan barang.');
  } finally {
    isReceiving.value = false;
  }
};

// Delete Modal Operations
const promptDelete = (order) => {
  orderToDelete.value = order;
  isDeleteModalOpen.value = true;
};

const closeDeleteModal = () => {
  isDeleteModalOpen.value = false;
  orderToDelete.value = null;
};

const executeDelete = async () => {
  if (!orderToDelete.value) return;

  isDeleting.value = true;
  try {
    await api.delete(`/restock-orders/${orderToDelete.value.id}`);
    showNotification('success', 'Pesanan restock berhasil dihapus.');
    closeDeleteModal();
    fetchOrders();
  } catch (error) {
    closeDeleteModal();
    showNotification('error', error.response?.data?.message || 'Gagal menghapus pesanan restock.');
  } finally {
    isDeleting.value = false;
  }
};

// Formatting helpers
const formatWaNumber = (phone) => {
  if (!phone) return '';
  const clean = phone.replace(/[^0-9]/g, '');
  if (clean.startsWith('0')) {
    return '62' + clean.slice(1);
  }
  return clean;
};

const generateWaLink = (order) => {
  const phone = order.supplier?.whatsapp;
  if (!phone) return '#';
  const cleanPhone = formatWaNumber(phone);
  const text = `Halo ${order.supplier?.name || 'Supplier'}, saya ingin konfirmasi pesanan restock untuk produk *${order.product?.name || ''}* (SKU: ${order.product?.sku || ''}) sejumlah *${order.qty_order} ${order.product?.unit || ''}*. Terima kasih!`;
  return `https://wa.me/${cleanPhone}?text=${encodeURIComponent(text)}`;
};

const formatDate = (dateString) => {
  if (!dateString) return '-';
  try {
    const date = new Date(dateString);
    return new Intl.DateTimeFormat('id-ID', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    }).format(date);
  } catch {
    return dateString;
  }
};

onMounted(() => {
  fetchDropdowns();
  fetchOrders();
});
</script>

<template>
  <div class="space-y-6">
    <!-- Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h2 class="text-2xl font-bold text-slate-900 tracking-tight flex items-center gap-2">
          <span>Restock Pipeline</span>
        </h2>
        <p class="text-sm text-slate-500 mt-1">
          Kelola alur pengadaan persediaan dari rencana pesanan hingga barang tiba dan disinkronkan ke gudang
        </p>
      </div>
      <div class="flex items-center gap-3">
        <button
          @click="fetchOrders"
          class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-sm font-medium rounded-lg transition"
          title="Segarkan Data"
        >
          <Loader2 v-if="isLoading" class="w-4 h-4 animate-spin text-amber-600" />
          <RotateCcw v-else class="w-4 h-4" />
          <span>Muat Ulang</span>
        </button>
        <button
          @click="openAddModal"
          class="inline-flex items-center justify-center gap-2 px-4 py-2 bg-amber-600 hover:bg-amber-700 active:bg-amber-800 text-white font-medium text-sm rounded-lg shadow-sm transition"
        >
          <Plus class="w-4 h-4" />
          <span>Buat Pesanan Restock</span>
        </button>
      </div>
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

    <!-- Search & Filter Card -->
    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col sm:flex-row gap-3">
      <div class="relative flex-1">
        <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-3" />
        <input
          v-model="searchQuery"
          @input="fetchOrders"
          type="text"
          placeholder="Cari nama bahan baku, SKU, atau supplier..."
          class="w-full pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
        />
      </div>
      <div class="w-full sm:w-64">
        <select
          v-model="selectedSupplierId"
          @change="fetchOrders"
          class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
        >
          <option value="">Semua Rekanan Supplier</option>
          <option v-for="sup in suppliersList" :key="sup.id" :value="sup.id">
            {{ sup.name }}
          </option>
        </select>
      </div>
      <button
        v-if="searchQuery || selectedSupplierId"
        @click="resetFilters"
        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 text-sm font-medium rounded-lg transition"
      >
        <RotateCcw class="w-4 h-4" />
        <span>Reset</span>
      </button>
    </div>

    <!-- Loading State -->
    <div v-if="isLoading && orders.length === 0" class="py-20 text-center bg-white rounded-2xl border border-slate-200">
      <Loader2 class="w-8 h-8 animate-spin text-amber-600 mx-auto mb-3" />
      <p class="text-sm font-medium text-slate-600">Memuat papan Restock Pipeline...</p>
    </div>

    <!-- 3-COLUMNS KANBAN BOARD -->
    <div v-else class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
      <!-- COLUMN 1: TO ORDER (PERLU DIPESAN) -->
      <div class="bg-amber-50/40 border border-amber-200/80 rounded-2xl p-4 flex flex-col space-y-4 shadow-sm">
        <!-- Column Header -->
        <div class="flex items-center justify-between pb-3 border-b border-amber-200/60">
          <div class="flex items-center gap-2.5">
            <span class="w-3 h-3 rounded-full bg-amber-500"></span>
            <div>
              <h3 class="font-bold text-sm text-slate-900">Perlu Dipesan</h3>
              <p class="text-[11px] text-slate-500">Menunggu order ke supplier</p>
            </div>
          </div>
          <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200">
            {{ toOrderItems.length }}
          </span>
        </div>

        <!-- Cards -->
        <div class="space-y-3 min-h-[140px]">
          <div
            v-if="toOrderItems.length === 0"
            class="py-8 text-center text-xs text-slate-400 bg-white/60 border border-dashed border-amber-200 rounded-xl"
          >
            <Clock class="w-5 h-5 mx-auto mb-1 text-amber-400" />
            Tidak ada pesanan antrean
          </div>

          <div
            v-for="order in toOrderItems"
            :key="order.id"
            class="bg-white rounded-xl p-4 border border-slate-200/90 shadow-sm space-y-3 hover:shadow-md transition-shadow"
          >
            <!-- Card Header -->
            <div class="flex items-start justify-between gap-2">
              <div>
                <h4 class="font-bold text-sm text-slate-900 leading-snug">{{ order.product?.name }}</h4>
                <span class="inline-block font-mono text-[11px] text-slate-400 mt-0.5">{{ order.product?.sku }}</span>
              </div>
              <button
                @click="promptDelete(order)"
                class="text-slate-300 hover:text-rose-600 p-1 rounded-md transition"
                title="Hapus Pesanan"
              >
                <Trash2 class="w-4 h-4" />
              </button>
            </div>

            <!-- Supplier Row -->
            <div class="flex items-center justify-between text-xs py-1.5 px-2 bg-slate-50 rounded-lg">
              <div class="flex items-center gap-1.5 text-slate-700 truncate">
                <Truck class="w-3.5 h-3.5 text-slate-400 flex-shrink-0" />
                <span class="font-medium truncate">{{ order.supplier?.name || order.product?.supplier?.name || 'Tanpa Supplier' }}</span>
              </div>
              <a
                v-if="order.supplier?.whatsapp"
                :href="generateWaLink(order)"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 hover:text-emerald-800 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 transition"
                title="Hubungi Supplier via WhatsApp"
              >
                <Phone class="w-3 h-3" />
                <span>WA</span>
              </a>
            </div>

            <!-- Quantity & Stock Details -->
            <div class="flex items-baseline justify-between text-xs pt-0.5">
              <div>
                <span class="text-slate-400 text-[10px] block">Jumlah Restock:</span>
                <span class="text-base font-extrabold text-amber-800 font-mono">
                  {{ Number(order.qty_order).toLocaleString('id-ID') }}
                </span>
                <span class="text-xs text-slate-600 ml-1">{{ order.product?.unit }}</span>
              </div>
              <div class="text-right text-[11px] text-slate-500">
                <span>Stok: {{ Number(order.product?.current_stock || 0).toLocaleString('id-ID') }}</span>
                <span class="text-slate-300 mx-1">/</span>
                <span>ROP: {{ Number(order.product?.reorder_point || 0).toLocaleString('id-ID') }}</span>
              </div>
            </div>

            <!-- Card Actions -->
            <div class="pt-2 border-t border-slate-100 flex items-center justify-end">
              <button
                @click="moveOrderStatus(order, 'purchased')"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-purple-50 hover:bg-purple-100 text-purple-700 font-bold text-xs rounded-lg transition active:scale-95"
              >
                <span>Tandai Dipesan</span>
                <ArrowRight class="w-3.5 h-3.5" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- COLUMN 2: PURCHASED (DALAM PENGIRIMAN) -->
      <div class="bg-purple-50/40 border border-purple-200/80 rounded-2xl p-4 flex flex-col space-y-4 shadow-sm">
        <!-- Column Header -->
        <div class="flex items-center justify-between pb-3 border-b border-purple-200/60">
          <div class="flex items-center gap-2.5">
            <span class="w-3 h-3 rounded-full bg-purple-500"></span>
            <div>
              <h3 class="font-bold text-sm text-slate-900">Dalam Pengiriman</h3>
              <p class="text-[11px] text-slate-500">Dikonfirmasi & menuju gudang</p>
            </div>
          </div>
          <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-purple-100 text-purple-800 border border-purple-200">
            {{ purchasedItems.length }}
          </span>
        </div>

        <!-- Cards -->
        <div class="space-y-3 min-h-[140px]">
          <div
            v-if="purchasedItems.length === 0"
            class="py-8 text-center text-xs text-slate-400 bg-white/60 border border-dashed border-purple-200 rounded-xl"
          >
            <Truck class="w-5 h-5 mx-auto mb-1 text-purple-400" />
            Tidak ada pesanan dalam pengiriman
          </div>

          <div
            v-for="order in purchasedItems"
            :key="order.id"
            class="bg-white rounded-xl p-4 border border-slate-200/90 shadow-sm space-y-3 hover:shadow-md transition-shadow"
          >
            <!-- Card Header -->
            <div class="flex items-start justify-between gap-2">
              <div>
                <h4 class="font-bold text-sm text-slate-900 leading-snug">{{ order.product?.name }}</h4>
                <span class="inline-block font-mono text-[11px] text-slate-400 mt-0.5">{{ order.product?.sku }}</span>
              </div>
              <button
                @click="promptDelete(order)"
                class="text-slate-300 hover:text-rose-600 p-1 rounded-md transition"
                title="Hapus Pesanan"
              >
                <Trash2 class="w-4 h-4" />
              </button>
            </div>

            <!-- Supplier Row -->
            <div class="flex items-center justify-between text-xs py-1.5 px-2 bg-slate-50 rounded-lg">
              <div class="flex items-center gap-1.5 text-slate-700 truncate">
                <Truck class="w-3.5 h-3.5 text-slate-400 flex-shrink-0" />
                <span class="font-medium truncate">{{ order.supplier?.name || order.product?.supplier?.name || 'Tanpa Supplier' }}</span>
              </div>
              <a
                v-if="order.supplier?.whatsapp"
                :href="generateWaLink(order)"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 hover:text-emerald-800 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200 transition"
                title="Hubungi Supplier via WhatsApp"
              >
                <Phone class="w-3 h-3" />
                <span>WA</span>
              </a>
            </div>

            <!-- Quantity & Stock Details -->
            <div class="flex items-baseline justify-between text-xs pt-0.5">
              <div>
                <span class="text-slate-400 text-[10px] block">Jumlah Restock:</span>
                <span class="text-base font-extrabold text-purple-800 font-mono">
                  {{ Number(order.qty_order).toLocaleString('id-ID') }}
                </span>
                <span class="text-xs text-slate-600 ml-1">{{ order.product?.unit }}</span>
              </div>
              <div class="text-right text-[11px] text-slate-500">
                <span>Stok: {{ Number(order.product?.current_stock || 0).toLocaleString('id-ID') }}</span>
              </div>
            </div>

            <!-- Card Actions -->
            <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-2">
              <button
                @click="moveOrderStatus(order, 'to_order')"
                class="inline-flex items-center gap-1 px-2.5 py-1.5 text-slate-600 hover:bg-slate-100 font-medium text-xs rounded-lg transition"
              >
                <ArrowLeft class="w-3.5 h-3.5" />
                <span>Kembali</span>
              </button>
              <button
                @click="promptReceive(order)"
                class="inline-flex items-center gap-1 px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-lg shadow-sm transition active:scale-95"
              >
                <Check class="w-3.5 h-3.5" />
                <span>Terima Barang</span>
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- COLUMN 3: RECEIVED (DITERIMA & SINCHRON) -->
      <div class="bg-emerald-50/40 border border-emerald-200/80 rounded-2xl p-4 flex flex-col space-y-4 shadow-sm">
        <!-- Column Header -->
        <div class="flex items-center justify-between pb-3 border-b border-emerald-200/60">
          <div class="flex items-center gap-2.5">
            <span class="w-3 h-3 rounded-full bg-emerald-500"></span>
            <div>
              <h3 class="font-bold text-sm text-slate-900">Diterima di Gudang</h3>
              <p class="text-[11px] text-slate-500">Stok telah masuk inventaris</p>
            </div>
          </div>
          <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
            {{ receivedItems.length }}
          </span>
        </div>

        <!-- Cards -->
        <div class="space-y-3 min-h-[140px]">
          <div
            v-if="receivedItems.length === 0"
            class="py-8 text-center text-xs text-slate-400 bg-white/60 border border-dashed border-emerald-200 rounded-xl"
          >
            <Boxes class="w-5 h-5 mx-auto mb-1 text-emerald-400" />
            Belum ada pesanan yang diterima
          </div>

          <div
            v-for="order in receivedItems"
            :key="order.id"
            class="bg-white rounded-xl p-4 border border-slate-200/90 shadow-sm space-y-3"
          >
            <!-- Card Header -->
            <div class="flex items-start justify-between gap-2">
              <div>
                <h4 class="font-bold text-sm text-slate-900 leading-snug">{{ order.product?.name }}</h4>
                <span class="inline-block font-mono text-[11px] text-slate-400 mt-0.5">{{ order.product?.sku }}</span>
              </div>
              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                Selesai
              </span>
            </div>

            <!-- Supplier Row -->
            <div class="flex items-center justify-between text-xs py-1.5 px-2 bg-slate-50 rounded-lg">
              <div class="flex items-center gap-1.5 text-slate-700 truncate">
                <Truck class="w-3.5 h-3.5 text-slate-400 flex-shrink-0" />
                <span class="font-medium truncate">{{ order.supplier?.name || order.product?.supplier?.name || 'Tanpa Supplier' }}</span>
              </div>
              <span class="text-[10px] text-slate-400 font-mono">#{{ order.id }}</span>
            </div>

            <!-- Quantity Received -->
            <div class="flex items-baseline justify-between text-xs pt-0.5">
              <div>
                <span class="text-slate-400 text-[10px] block">Jumlah Diterima:</span>
                <span class="text-base font-extrabold text-emerald-700 font-mono">
                  +{{ Number(order.qty_order).toLocaleString('id-ID') }}
                </span>
                <span class="text-xs text-slate-600 ml-1">{{ order.product?.unit }}</span>
              </div>
              <div class="text-right text-[11px] text-slate-500">
                <span class="font-medium text-slate-800">Stok Saat Ini: {{ Number(order.product?.current_stock || 0).toLocaleString('id-ID') }}</span>
              </div>
            </div>

            <!-- Sync Status Footer -->
            <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-500">
              <span class="inline-flex items-center gap-1 text-emerald-700 font-semibold">
                <CheckCircle2 class="w-3.5 h-3.5 text-emerald-600" />
                Stok Tersinkron
              </span>
              <span class="text-[10px] text-slate-400">
                {{ formatDate(order.synced_at || order.updated_at) }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- MODAL: BUAT PESANAN RESTOCK (CENTER SCREEN) -->
    <div
      v-if="isAddModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm overflow-y-auto"
      @click.self="closeAddModal"
    >
      <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-lg overflow-hidden transform transition-all my-8">
        <!-- Modal Header -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/50">
          <div>
            <h3 class="text-lg font-bold text-slate-900">Buat Pesanan Restock</h3>
            <p class="text-xs text-slate-500 mt-0.5">Tambahkan rencana restock bahan baku ke dalam antrean pesanan</p>
          </div>
          <button @click="closeAddModal" class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition">
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Error Message Alert -->
        <div v-if="modalErrorMessage" class="mx-6 mt-4 p-3 bg-rose-50 border border-rose-200 rounded-xl flex items-start gap-2.5 text-xs text-rose-800">
          <AlertCircle class="w-4 h-4 text-rose-600 flex-shrink-0 mt-0.5" />
          <div>
            <p class="font-bold">Gagal Menyimpan:</p>
            <p>{{ modalErrorMessage }}</p>
          </div>
        </div>

        <!-- Form Body -->
        <form @submit.prevent="submitAddOrder" class="p-6 space-y-4">
          <!-- Pilih Bahan Baku -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Bahan Baku <span class="text-rose-500">*</span>
            </label>
            <select
              v-model="addForm.product_id"
              @change="handleProductSelect"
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

            <!-- Product Status Card -->
            <div
              v-if="selectedProductInfo"
              class="mt-2.5 p-3 rounded-xl border border-slate-200 bg-slate-50/90 text-xs space-y-2"
            >
              <div class="flex items-center justify-between">
                <span class="font-bold text-slate-800">{{ selectedProductInfo.name }}</span>
                <span
                  class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                  :class="selectedProductInfo.status === 'critical' ? 'bg-rose-50 text-rose-700 border-rose-200' : selectedProductInfo.status === 'warning' ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200'"
                >
                  Status: {{ selectedProductInfo.status }}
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

          <!-- Rekanan Supplier -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Rekanan Supplier
            </label>
            <select
              v-model="addForm.supplier_id"
              class="w-full px-3.5 py-2.5 bg-slate-50 border rounded-lg text-sm text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
              :class="formErrors.supplier_id ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
            >
              <option value="">-- Gunakan Supplier Default Produk --</option>
              <option v-for="sup in suppliersList" :key="sup.id" :value="sup.id">
                {{ sup.name }} {{ sup.whatsapp ? `(${sup.whatsapp})` : '' }}
              </option>
            </select>
            <p v-if="formErrors.supplier_id" class="text-xs text-rose-500 mt-1">
              {{ formErrors.supplier_id[0] }}
            </p>
          </div>

          <!-- Jumlah Pesanan Restock -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Jumlah Pesanan Restock <span class="text-rose-500">*</span>
              <span v-if="selectedProductInfo" class="text-slate-400 font-normal">({{ selectedProductInfo.unit }})</span>
            </label>
            <input
              v-model="addForm.qty_order"
              type="number"
              step="any"
              min="0.01"
              required
              placeholder="Contoh: 25"
              class="w-full px-3.5 py-2.5 bg-slate-50 border rounded-lg text-sm text-slate-900 font-mono placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
              :class="formErrors.qty_order ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
            />
            <p v-if="formErrors.qty_order" class="text-xs text-rose-500 mt-1">
              {{ formErrors.qty_order[0] }}
            </p>
          </div>

          <!-- Status Awal Pesanan -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Kolom Antrean Awal
            </label>
            <div class="grid grid-cols-2 gap-3">
              <label
                class="flex items-center gap-2 p-2.5 rounded-xl border text-xs cursor-pointer transition"
                :class="addForm.status === 'to_order' ? 'bg-amber-50 border-amber-300 text-amber-900 font-bold' : 'bg-slate-50 border-slate-200 text-slate-600'"
              >
                <input v-model="addForm.status" type="radio" value="to_order" class="text-amber-600" />
                <span>Perlu Dipesan (To Order)</span>
              </label>
              <label
                class="flex items-center gap-2 p-2.5 rounded-xl border text-xs cursor-pointer transition"
                :class="addForm.status === 'purchased' ? 'bg-purple-50 border-purple-300 text-purple-900 font-bold' : 'bg-slate-50 border-slate-200 text-slate-600'"
              >
                <input v-model="addForm.status" type="radio" value="purchased" class="text-purple-600" />
                <span>Dalam Pengiriman (Purchased)</span>
              </label>
            </div>
          </div>

          <!-- Action Buttons -->
          <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
            <button
              type="button"
              @click="closeAddModal"
              class="px-4 py-2 border border-slate-200 text-slate-700 hover:bg-slate-50 text-sm font-medium rounded-lg transition"
            >
              Batal
            </button>
            <button
              type="submit"
              :disabled="isSubmittingAdd"
              class="inline-flex items-center gap-2 px-5 py-2 bg-amber-600 hover:bg-amber-700 active:bg-amber-800 text-white text-sm font-medium rounded-lg shadow-sm disabled:opacity-50 transition"
            >
              <Loader2 v-if="isSubmittingAdd" class="w-4 h-4 animate-spin" />
              <span>{{ isSubmittingAdd ? 'Menyimpan...' : 'Simpan Pesanan' }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODAL: KONFIRMASI TERIMA BARANG (CENTER SCREEN) -->
    <div
      v-if="isReceiveModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm overflow-y-auto"
      @click.self="closeReceiveModal"
    >
      <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md overflow-hidden p-6 text-center">
        <div class="w-14 h-14 bg-emerald-50 text-emerald-600 rounded-full flex items-center justify-center mx-auto mb-4 border border-emerald-100">
          <Boxes class="w-7 h-7" />
        </div>
        <h3 class="text-lg font-bold text-slate-900">Konfirmasi Penerimaan Barang</h3>
        <p class="text-sm text-slate-600 mt-1">
          Barang dari pesanan restock ini telah sampai dan siap dicatat ke inventaris gudang.
        </p>

        <!-- Product Summary Box -->
        <div class="mt-4 p-4 bg-slate-50 rounded-xl border border-slate-200 text-left space-y-2 text-xs">
          <div class="flex items-center justify-between">
            <span class="text-slate-500">Bahan Baku:</span>
            <span class="font-bold text-slate-900">{{ orderToReceive?.product?.name }}</span>
          </div>
          <div class="flex items-center justify-between">
            <span class="text-slate-500">Jumlah Masuk:</span>
            <span class="font-mono font-bold text-emerald-700 text-sm">
              +{{ Number(orderToReceive?.qty_order).toLocaleString('id-ID') }} {{ orderToReceive?.product?.unit }}
            </span>
          </div>
          <div class="flex items-center justify-between">
            <span class="text-slate-500">Supplier:</span>
            <span class="font-medium text-slate-800">{{ orderToReceive?.supplier?.name || orderToReceive?.product?.supplier?.name || '-' }}</span>
          </div>
          <div class="pt-2 border-t border-slate-200 flex items-center justify-between font-medium">
            <span class="text-slate-500">Estimasi Stok Baru:</span>
            <span class="text-slate-900 font-mono">
              {{ Number((orderToReceive?.product?.current_stock || 0) + (orderToReceive?.qty_order || 0)).toLocaleString('id-ID') }} {{ orderToReceive?.product?.unit }}
            </span>
          </div>
        </div>

        <!-- Info Alert -->
        <div class="mt-3 p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-800 text-left flex items-start gap-2">
          <AlertCircle class="w-4 h-4 text-amber-600 flex-shrink-0 mt-0.5" />
          <p>
            Setelah dikonfirmasi, sistem akan otomatis mencatat transaksi stok masuk (type: IN) pada modul Mutasi Stok dan memperbarui status persediaan bahan baku.
          </p>
        </div>

        <!-- Actions -->
        <div class="flex items-center justify-center gap-3 mt-6">
          <button
            type="button"
            @click="closeReceiveModal"
            class="px-4 py-2 border border-slate-200 text-slate-700 hover:bg-slate-50 text-sm font-medium rounded-lg transition"
          >
            Batal
          </button>
          <button
            type="button"
            @click="executeReceive"
            :disabled="isReceiving"
            class="inline-flex items-center gap-2 px-5 py-2 bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white text-sm font-bold rounded-lg shadow-sm disabled:opacity-50 transition"
          >
            <Loader2 v-if="isReceiving" class="w-4 h-4 animate-spin" />
            <span>{{ isReceiving ? 'Memproses...' : 'Ya, Terima & Masukkan ke Stok' }}</span>
          </button>
        </div>
      </div>
    </div>

    <!-- MODAL: KONFIRMASI HAPUS PESANAN -->
    <div
      v-if="isDeleteModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm overflow-y-auto"
      @click.self="closeDeleteModal"
    >
      <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md overflow-hidden p-6 text-center">
        <div class="w-12 h-12 bg-rose-50 text-rose-600 rounded-full flex items-center justify-center mx-auto mb-4">
          <AlertCircle class="w-6 h-6" />
        </div>
        <h3 class="text-lg font-bold text-slate-900">Hapus Pesanan Restock?</h3>
        <p class="text-sm text-slate-500 mt-2">
          Apakah Anda yakin ingin menghapus pesanan restock untuk
          <span class="font-semibold text-slate-800">"{{ orderToDelete?.product?.name }}"</span>?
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
