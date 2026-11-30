<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue';
import api from '../api/axios';
import SearchableSelect from '../components/SearchableSelect.vue';
import {
  Plus,
  ArrowRight,
  ArrowLeft,
  CheckCircle2,
  AlertCircle,
  Trash2,
  Phone,
  Loader2,
  X,
  Package,
  Truck,
  Check,
  GripVertical
} from 'lucide-vue-next';

// State
const orders = ref([]);
const productsList = ref([]);
const suppliersList = ref([]);
const isLoading = ref(false);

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

// Drag & Drop State
const draggedOrder = ref(null);
const dragOverColumn = ref(null); // 'to_order' | 'purchased' | 'received' | null

const handleDragStart = (event, order) => {
  if (order.status === 'received' && order.is_synced) {
    event.preventDefault();
    return;
  }
  draggedOrder.value = order;
  event.dataTransfer.effectAllowed = 'move';
  event.dataTransfer.setData('text/plain', String(order.id));
};

const handleDragEnd = () => {
  draggedOrder.value = null;
  dragOverColumn.value = null;
};

const handleDragOver = (event, columnStatus) => {
  event.preventDefault();
  if (!draggedOrder.value) return;

  if (draggedOrder.value.status !== columnStatus) {
    event.dataTransfer.dropEffect = 'move';
    dragOverColumn.value = columnStatus;
  } else {
    event.dataTransfer.dropEffect = 'none';
    dragOverColumn.value = null;
  }
};

const handleDragLeave = (event, columnStatus) => {
  if (event.currentTarget && !event.currentTarget.contains(event.relatedTarget)) {
    if (dragOverColumn.value === columnStatus) {
      dragOverColumn.value = null;
    }
  }
};

const handleDrop = (event, targetStatus) => {
  event.preventDefault();
  const order = draggedOrder.value;
  dragOverColumn.value = null;
  draggedOrder.value = null;

  if (!order || order.status === targetStatus) {
    return;
  }

  // If dropped into received: open receive confirmation modal
  if (targetStatus === 'received') {
    promptReceive(order);
    return;
  }

  // If dropped between to_order and purchased: directly update status
  if (
    (order.status === 'to_order' && targetStatus === 'purchased') ||
    (order.status === 'purchased' && targetStatus === 'to_order')
  ) {
    moveOrderStatus(order, targetStatus);
  }
};

// Selected product info inside Add Modal
const selectedProductInfo = computed(() => {
  if (!addForm.product_id) return null;
  return productsList.value.find((p) => p.id === Number(addForm.product_id)) || null;
});

// SearchableSelect options for product
const productOptions = computed(() => {
  return productsList.value.map((p) => ({
    value: p.id,
    label: p.name,
    badge: p.sku,
    sublabel: `Stok: ${p.current_stock} ${p.unit}`,
    statusDot: p.status,
    searchText: `${p.name} ${p.sku} ${p.category || ''}`,
  }));
});

// SearchableSelect options for supplier
const supplierOptions = computed(() => {
  return suppliersList.value.map((s) => ({
    value: s.id,
    label: s.name,
    sublabel: s.whatsapp ? `WA: ${s.whatsapp}` : '',
    searchText: `${s.name} ${s.whatsapp || ''} ${s.address || ''}`,
  }));
});

// Auto-fill supplier when product is selected in Add Modal
const handleProductSelect = () => {
  if (selectedProductInfo.value) {
    if (selectedProductInfo.value.supplier_id) {
      addForm.supplier_id = selectedProductInfo.value.supplier_id;
    }
  }
};

watch(() => addForm.product_id, () => {
  handleProductSelect();
});

// Fetch data
const fetchOrders = async () => {
  isLoading.value = true;
  try {
    const response = await api.get('/restock-orders');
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
    status: 'to_order',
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
    fetchDropdowns();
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
  const phone = order.supplier?.whatsapp || order.product?.supplier?.whatsapp;
  if (!phone) return '#';
  const cleanPhone = formatWaNumber(phone);
  const text = `Halo ${order.supplier?.name || order.product?.supplier?.name || 'Supplier'}, saya ingin konfirmasi pesanan restock untuk produk *${order.product?.name || ''}* (SKU: ${order.product?.sku || ''}) sejumlah *${order.qty_order} ${order.product?.unit || ''}*. Terima kasih!`;
  return `https://wa.me/${cleanPhone}?text=${encodeURIComponent(text)}`;
};

const formatShortDate = (dateString) => {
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

const formatCurrency = (val) => {
  return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(val || 0));
};

// Trigger Badge Helper
const getTriggerBadge = (order) => {
  if (order.trigger_type === 'critical' || order.product?.status === 'critical') {
    return {
      label: 'Critical • Alert Sent',
      class: 'bg-rose-50 text-rose-600 border border-rose-200/50',
    };
  }
  if (order.trigger_type === 'auto_rop' || order.trigger_type === 'rop' || order.product?.status === 'warning') {
    return {
      label: 'Auto-ROP',
      class: 'bg-amber-50 text-amber-700 border border-amber-200/50',
    };
  }
  return {
    label: 'Order Manual',
    class: 'bg-slate-100 text-slate-600 border border-slate-200/50',
  };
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
        <h2 class="text-2xl font-bold text-slate-900 tracking-tight">
          Restock Pipeline
        </h2>
        <p class="text-xs sm:text-sm text-slate-500 mt-1">
          Papan Kanban tiket batch pengadaan — geser kartu atau gunakan tombol aksi cepat untuk sinkronisasi gudang
        </p>
      </div>

      <!-- Action Button -->
      <button
        @click="openAddModal"
        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-medium text-xs sm:text-sm rounded-xl shadow-xs transition cursor-pointer"
      >
        <Plus class="w-4 h-4" />
        <span>Buat Order Manual</span>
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

    <!-- Loading State -->
    <div v-if="isLoading && orders.length === 0" class="py-20 text-center bg-white rounded-2xl border border-slate-200">
      <Loader2 class="w-8 h-8 animate-spin text-emerald-600 mx-auto mb-3" />
      <p class="text-sm font-medium text-slate-600">Memuat papan Restock Pipeline...</p>
    </div>

    <!-- 3-COLUMNS KANBAN BOARD -->
    <div v-else class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
      <!-- COLUMN 1: TO ORDER -->
      <div
        @dragover.prevent="handleDragOver($event, 'to_order')"
        @dragenter.prevent="handleDragOver($event, 'to_order')"
        @dragleave="handleDragLeave($event, 'to_order')"
        @drop="handleDrop($event, 'to_order')"
        :class="[
          'border rounded-2xl p-4 flex flex-col space-y-4 transition-all duration-200',
          dragOverColumn === 'to_order'
            ? 'bg-emerald-50/80 border-emerald-400 border-dashed'
            : 'bg-slate-100/90 border-slate-200'
        ]"
      >
        <!-- Column Header -->
        <div class="flex items-center justify-between pb-3 border-b border-slate-200/60 pointer-events-none">
          <div>
            <div class="flex items-center gap-2">
              <span class="w-1 h-3.5 rounded-full bg-[#C85A32]"></span>
              <h3 class="font-bold text-sm text-slate-900">To Order</h3>
            </div>
            <p class="text-[11px] text-slate-400 mt-1">Tiket Auto-ROP, Critical, atau order manual siap dipesan</p>
          </div>
          <span class="w-6 h-6 rounded-full bg-white border border-slate-200/80 text-xs font-bold text-slate-700 flex items-center justify-center shadow-2xs shrink-0">
            {{ toOrderItems.length }}
          </span>
        </div>

        <!-- Cards Container -->
        <div class="space-y-3 min-h-[140px]">
          <div
            v-if="toOrderItems.length === 0"
            class="py-10 text-center text-xs text-slate-400 bg-white/60 border border-dashed border-slate-300/80 rounded-xl"
          >
            <Package class="w-5 h-5 mx-auto mb-1 text-slate-300" />
            Tidak ada pesanan antrean
          </div>

          <!-- Card Item -->
          <div
            v-for="order in toOrderItems"
            :key="order.id"
            :draggable="order.status !== 'received' || !order.is_synced"
            @dragstart="handleDragStart($event, order)"
            @dragend="handleDragEnd"
            class="group bg-white rounded-2xl p-4 border border-slate-200/90 shadow-sm space-y-3 transition-all select-none"
            :class="[
              order.status !== 'received' || !order.is_synced ? 'cursor-grab active:cursor-grabbing hover:shadow-md hover:border-slate-300' : '',
              draggedOrder?.id === order.id ? 'opacity-40 scale-95 shadow-none' : ''
            ]"
          >
            <!-- Card Header: SKU & Trigger Badge -->
            <div class="flex items-center justify-between gap-2">
              <div class="flex items-center gap-1.5 min-w-0">
                <GripVertical class="w-3.5 h-3.5 text-slate-300 shrink-0" />
                <span class="bg-slate-100 text-slate-600 text-[11px] font-mono px-2 py-0.5 rounded-md font-medium">
                  {{ order.product?.sku }}
                </span>
              </div>
              <div class="flex items-center gap-1.5 shrink-0">
                <span
                  class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                  :class="getTriggerBadge(order).class"
                >
                  {{ getTriggerBadge(order).label }}
                </span>
                <button
                  type="button"
                  @click.stop="promptDelete(order)"
                  @dragstart.stop
                  class="text-slate-300 hover:text-rose-500 p-0.5 rounded transition cursor-pointer opacity-0 group-hover:opacity-100"
                  title="Hapus Pesanan"
                >
                  <Trash2 class="w-3 h-3" />
                </button>
              </div>
            </div>

            <!-- Product & Supplier -->
            <div>
              <h4 class="font-bold text-sm text-slate-900 leading-snug truncate" :title="order.product?.name">
                {{ order.product?.name }}
              </h4>
              <div class="flex items-center justify-between text-xs text-slate-500 mt-1">
                <div class="flex items-center gap-1.5 truncate">
                  <Truck class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                  <span class="truncate">{{ order.supplier?.name || order.product?.supplier?.name || 'Tanpa Supplier' }}</span>
                </div>
                <a
                  v-if="order.supplier?.whatsapp || order.product?.supplier?.whatsapp"
                  :href="generateWaLink(order)"
                  target="_blank"
                  rel="noopener noreferrer"
                  @click.stop
                  @dragstart.stop
                  class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-700 hover:text-emerald-800 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200/60 transition cursor-pointer shrink-0 ml-2"
                  title="Hubungi Supplier via WhatsApp"
                >
                  <Phone class="w-2.5 h-2.5 text-emerald-600" />
                  <span>WA</span>
                </a>
              </div>
            </div>

            <!-- Separator -->
            <div class="border-t border-slate-100"></div>

            <!-- Qty & Estimated Cost -->
            <div class="flex items-center justify-between">
              <span class="bg-emerald-50 text-emerald-700 font-mono font-bold text-xs px-2.5 py-1 rounded-lg border border-emerald-100/60 inline-flex items-center">
                {{ Number(order.qty_order).toLocaleString('id-ID') }} {{ order.product?.unit }}
              </span>
              <div class="text-right">
                <div class="font-bold text-xs text-slate-900 font-mono">
                  {{ formatCurrency(Number(order.qty_order) * Number(order.product?.purchase_price || 0)) }}
                </div>
                <div class="text-[10px] text-slate-400 mt-0.5">
                  {{ formatShortDate(order.created_at || order.transaction_date) }}
                </div>
              </div>
            </div>

            <!-- Card Actions -->
            <div class="flex items-center justify-end pt-1">
              <button
                type="button"
                @click.stop="moveOrderStatus(order, 'purchased')"
                @dragstart.stop
                class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-slate-200/90 hover:bg-slate-50 text-slate-700 text-xs font-medium rounded-xl transition cursor-pointer shadow-2xs"
              >
                <span>Purchased</span>
                <ArrowRight class="w-3 h-3 text-slate-400" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- COLUMN 2: PURCHASED -->
      <div
        @dragover.prevent="handleDragOver($event, 'purchased')"
        @dragenter.prevent="handleDragOver($event, 'purchased')"
        @dragleave="handleDragLeave($event, 'purchased')"
        @drop="handleDrop($event, 'purchased')"
        :class="[
          'border rounded-2xl p-4 flex flex-col space-y-4 transition-all duration-200',
          dragOverColumn === 'purchased'
            ? 'bg-emerald-50/80 border-emerald-400 border-dashed'
            : 'bg-slate-100/90 border-slate-200'
        ]"
      >
        <!-- Column Header -->
        <div class="flex items-center justify-between pb-3 border-b border-slate-200/60 pointer-events-none">
          <div>
            <div class="flex items-center gap-2">
              <span class="w-1 h-3.5 rounded-full bg-amber-500"></span>
              <h3 class="font-bold text-sm text-slate-900">Purchased</h3>
            </div>
            <p class="text-[11px] text-slate-400 mt-1">Stok gudang belum berubah — menunggu pengiriman pemasok</p>
          </div>
          <span class="w-6 h-6 rounded-full bg-white border border-slate-200/80 text-xs font-bold text-slate-700 flex items-center justify-center shadow-2xs shrink-0">
            {{ purchasedItems.length }}
          </span>
        </div>

        <!-- Cards Container -->
        <div class="space-y-3 min-h-[140px]">
          <div
            v-if="purchasedItems.length === 0"
            class="py-10 text-center text-xs text-slate-400 bg-white/60 border border-dashed border-slate-300/80 rounded-xl"
          >
            <Truck class="w-5 h-5 mx-auto mb-1 text-slate-300" />
            Tidak ada pesanan dalam pengiriman
          </div>

          <!-- Card Item -->
          <div
            v-for="order in purchasedItems"
            :key="order.id"
            :draggable="order.status !== 'received' || !order.is_synced"
            @dragstart="handleDragStart($event, order)"
            @dragend="handleDragEnd"
            class="group bg-white rounded-2xl p-4 border border-slate-200/90 shadow-sm space-y-3 transition-all select-none"
            :class="[
              order.status !== 'received' || !order.is_synced ? 'cursor-grab active:cursor-grabbing hover:shadow-md hover:border-slate-300' : '',
              draggedOrder?.id === order.id ? 'opacity-40 scale-95 shadow-none' : ''
            ]"
          >
            <!-- Card Header: SKU & Trigger Badge -->
            <div class="flex items-center justify-between gap-2">
              <div class="flex items-center gap-1.5 min-w-0">
                <GripVertical class="w-3.5 h-3.5 text-slate-300 shrink-0" />
                <span class="bg-slate-100 text-slate-600 text-[11px] font-mono px-2 py-0.5 rounded-md font-medium">
                  {{ order.product?.sku }}
                </span>
              </div>
              <div class="flex items-center gap-1.5 shrink-0">
                <span
                  class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                  :class="getTriggerBadge(order).class"
                >
                  {{ getTriggerBadge(order).label }}
                </span>
                <button
                  type="button"
                  @click.stop="promptDelete(order)"
                  @dragstart.stop
                  class="text-slate-300 hover:text-rose-500 p-0.5 rounded transition cursor-pointer opacity-0 group-hover:opacity-100"
                  title="Hapus Pesanan"
                >
                  <Trash2 class="w-3 h-3" />
                </button>
              </div>
            </div>

            <!-- Product & Supplier -->
            <div>
              <h4 class="font-bold text-sm text-slate-900 leading-snug truncate" :title="order.product?.name">
                {{ order.product?.name }}
              </h4>
              <div class="flex items-center justify-between text-xs text-slate-500 mt-1">
                <div class="flex items-center gap-1.5 truncate">
                  <Truck class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                  <span class="truncate">{{ order.supplier?.name || order.product?.supplier?.name || 'Tanpa Supplier' }}</span>
                </div>
                <a
                  v-if="order.supplier?.whatsapp || order.product?.supplier?.whatsapp"
                  :href="generateWaLink(order)"
                  target="_blank"
                  rel="noopener noreferrer"
                  @click.stop
                  @dragstart.stop
                  class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-700 hover:text-emerald-800 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200/60 transition cursor-pointer shrink-0 ml-2"
                  title="Hubungi Supplier via WhatsApp"
                >
                  <Phone class="w-2.5 h-2.5 text-emerald-600" />
                  <span>WA</span>
                </a>
              </div>
            </div>

            <!-- Separator -->
            <div class="border-t border-slate-100"></div>

            <!-- Qty & Estimated Cost -->
            <div class="flex items-center justify-between">
              <span class="bg-emerald-50 text-emerald-700 font-mono font-bold text-xs px-2.5 py-1 rounded-lg border border-emerald-100/60 inline-flex items-center">
                {{ Number(order.qty_order).toLocaleString('id-ID') }} {{ order.product?.unit }}
              </span>
              <div class="text-right">
                <div class="font-bold text-xs text-slate-900 font-mono">
                  {{ formatCurrency(Number(order.qty_order) * Number(order.product?.purchase_price || 0)) }}
                </div>
                <div class="text-[10px] text-slate-400 mt-0.5">
                  {{ formatShortDate(order.created_at || order.transaction_date) }}
                </div>
              </div>
            </div>

            <!-- Internal Status Banner -->
            <div class="bg-amber-50/70 border border-amber-200/50 rounded-xl px-3 py-1.5 text-center text-[11px] font-medium text-amber-800">
              Stok gudang belum berubah
            </div>

            <!-- Card Actions -->
            <div class="flex items-center justify-between pt-1">
              <button
                type="button"
                @click.stop="moveOrderStatus(order, 'to_order')"
                @dragstart.stop
                class="inline-flex items-center gap-1 text-slate-500 hover:text-slate-800 text-xs font-medium px-2 py-1 rounded-lg transition cursor-pointer"
              >
                <ArrowLeft class="w-3 h-3" />
                <span>Back</span>
              </button>
              <button
                type="button"
                @click.stop="promptReceive(order)"
                @dragstart.stop
                class="inline-flex items-center gap-1 px-3 py-1.5 bg-white border border-slate-200/90 hover:bg-slate-50 text-slate-700 text-xs font-medium rounded-xl transition cursor-pointer shadow-2xs"
              >
                <span>Received</span>
                <ArrowRight class="w-3 h-3 text-slate-400" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- COLUMN 3: RECEIVED -->
      <div
        @dragover.prevent="handleDragOver($event, 'received')"
        @dragenter.prevent="handleDragOver($event, 'received')"
        @dragleave="handleDragLeave($event, 'received')"
        @drop="handleDrop($event, 'received')"
        :class="[
          'border rounded-2xl p-4 flex flex-col space-y-4 transition-all duration-200',
          dragOverColumn === 'received'
            ? 'bg-emerald-50/80 border-emerald-400 border-dashed'
            : 'bg-slate-100/90 border-slate-200'
        ]"
      >
        <!-- Column Header -->
        <div class="flex items-center justify-between pb-3 border-b border-slate-200/60 pointer-events-none">
          <div>
            <div class="flex items-center gap-2">
              <span class="w-1 h-3.5 rounded-full bg-emerald-600"></span>
              <h3 class="font-bold text-sm text-slate-900">Received</h3>
            </div>
            <p class="text-[11px] text-slate-400 mt-1">Barang tiba di kedai — klik Add to Stock usai cek fisik</p>
          </div>
          <span class="w-6 h-6 rounded-full bg-white border border-slate-200/80 text-xs font-bold text-slate-700 flex items-center justify-center shadow-2xs shrink-0">
            {{ receivedItems.length }}
          </span>
        </div>

        <!-- Cards Container -->
        <div class="space-y-3 min-h-[140px]">
          <div
            v-if="receivedItems.length === 0"
            class="py-10 text-center text-xs text-slate-400 bg-white/60 border border-dashed border-slate-300/80 rounded-xl"
          >
            <Package class="w-5 h-5 mx-auto mb-1 text-slate-300" />
            Belum ada barang diterima
          </div>

          <!-- Card Item -->
          <div
            v-for="order in receivedItems"
            :key="order.id"
            :draggable="!order.is_synced"
            @dragstart="handleDragStart($event, order)"
            @dragend="handleDragEnd"
            class="group bg-white rounded-2xl p-4 border border-slate-200/90 shadow-sm space-y-3 transition-all select-none"
            :class="[
              !order.is_synced ? 'cursor-grab active:cursor-grabbing hover:shadow-md hover:border-slate-300' : 'cursor-default',
              draggedOrder?.id === order.id ? 'opacity-40 scale-95 shadow-none' : ''
            ]"
          >
            <!-- Card Header: SKU & Trigger Badge -->
            <div class="flex items-center justify-between gap-2">
              <div class="flex items-center gap-1.5 min-w-0">
                <GripVertical v-if="!order.is_synced" class="w-3.5 h-3.5 text-slate-300 shrink-0" />
                <span class="bg-slate-100 text-slate-600 text-[11px] font-mono px-2 py-0.5 rounded-md font-medium">
                  {{ order.product?.sku }}
                </span>
              </div>
              <div class="flex items-center gap-1.5 shrink-0">
                <span
                  class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                  :class="getTriggerBadge(order).class"
                >
                  {{ getTriggerBadge(order).label }}
                </span>
                <button
                  v-if="!order.is_synced"
                  type="button"
                  @click.stop="promptDelete(order)"
                  @dragstart.stop
                  class="text-slate-300 hover:text-rose-500 p-0.5 rounded transition cursor-pointer opacity-0 group-hover:opacity-100"
                  title="Hapus Pesanan"
                >
                  <Trash2 class="w-3 h-3" />
                </button>
              </div>
            </div>

            <!-- Product & Supplier -->
            <div>
              <h4 class="font-bold text-sm text-slate-900 leading-snug truncate" :title="order.product?.name">
                {{ order.product?.name }}
              </h4>
              <div class="flex items-center justify-between text-xs text-slate-500 mt-1">
                <div class="flex items-center gap-1.5 truncate">
                  <Truck class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                  <span class="truncate">{{ order.supplier?.name || order.product?.supplier?.name || 'Tanpa Supplier' }}</span>
                </div>
                <a
                  v-if="order.supplier?.whatsapp || order.product?.supplier?.whatsapp"
                  :href="generateWaLink(order)"
                  target="_blank"
                  rel="noopener noreferrer"
                  @click.stop
                  @dragstart.stop
                  class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-700 hover:text-emerald-800 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200/60 transition cursor-pointer shrink-0 ml-2"
                  title="Hubungi Supplier via WhatsApp"
                >
                  <Phone class="w-2.5 h-2.5 text-emerald-600" />
                  <span>WA</span>
                </a>
              </div>
            </div>

            <!-- Separator -->
            <div class="border-t border-slate-100"></div>

            <!-- Qty & Estimated Cost -->
            <div class="flex items-center justify-between">
              <span class="bg-emerald-50 text-emerald-700 font-mono font-bold text-xs px-2.5 py-1 rounded-lg border border-emerald-100/60 inline-flex items-center">
                {{ Number(order.qty_order).toLocaleString('id-ID') }} {{ order.product?.unit }}
              </span>
              <div class="text-right">
                <div class="font-bold text-xs text-slate-900 font-mono">
                  {{ formatCurrency(Number(order.qty_order) * Number(order.product?.purchase_price || 0)) }}
                </div>
                <div class="text-[10px] text-slate-400 mt-0.5">
                  {{ formatShortDate(order.created_at || order.transaction_date) }}
                </div>
              </div>
            </div>

            <!-- Internal Status Banner -->
            <div
              v-if="!order.is_synced"
              class="bg-slate-50 border border-slate-200/60 rounded-xl px-3 py-1.5 text-center text-[11px] font-medium text-slate-600"
            >
              Menunggu Cek Fisik Gudang
            </div>
            <div
              v-else
              class="bg-emerald-50 border border-emerald-200/60 rounded-xl px-3 py-1.5 text-center text-[11px] font-semibold text-emerald-700 flex items-center justify-center gap-1.5"
            >
              <Check class="w-3.5 h-3.5 text-emerald-600" />
              <span>Stok Telah Masuk Gudang</span>
            </div>

            <!-- Card Actions -->
            <div v-if="!order.is_synced" class="flex items-center justify-between pt-1">
              <button
                type="button"
                @click.stop="moveOrderStatus(order, 'purchased')"
                @dragstart.stop
                class="inline-flex items-center gap-1 text-slate-500 hover:text-slate-800 text-xs font-medium px-2 py-1 rounded-lg transition cursor-pointer"
              >
                <ArrowLeft class="w-3 h-3" />
                <span>Back</span>
              </button>
              <button
                type="button"
                @click.stop="promptReceive(order)"
                @dragstart.stop
                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white text-xs font-medium rounded-xl shadow-xs transition cursor-pointer"
              >
                <Package class="w-3.5 h-3.5" />
                <span>Add to Stock</span>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- MODAL: BUAT ORDER MANUAL (CENTER SCREEN) -->
    <div
      v-if="isAddModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs overflow-y-auto"
      @click.self="closeAddModal"
    >
      <div class="bg-white rounded-2xl shadow-xl border border-slate-100 w-full max-w-lg p-6 relative">
        <!-- Close Button -->
        <button
          @click="closeAddModal"
          class="absolute top-5 right-5 text-slate-400 hover:text-slate-600 p-1 rounded-lg hover:bg-slate-100 transition cursor-pointer"
        >
          <X class="w-4 h-4" />
        </button>

        <!-- Header -->
        <div class="mb-5">
          <h3 class="text-base font-bold text-slate-900">
            Buat Order Manual
          </h3>
          <p class="text-xs text-slate-400 mt-1">
            Tiket baru akan masuk ke kolom To Order dengan label Order Manual.
          </p>
        </div>

        <!-- Error Message Alert -->
        <div
          v-if="modalErrorMessage"
          class="mb-4 p-3.5 bg-rose-50 border border-rose-200/80 rounded-xl flex items-start gap-3 text-xs text-rose-800"
        >
          <AlertCircle class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
          <div>
            <p class="font-bold">Gagal Menyimpan:</p>
            <p class="mt-0.5">{{ modalErrorMessage }}</p>
          </div>
        </div>

        <!-- Form Body -->
        <form @submit.prevent="submitAddOrder" class="space-y-4">
          <!-- Dropdown Bahan Baku -->
          <div>
            <label class="block text-xs font-semibold text-slate-800 mb-1.5">
              Bahan Baku
            </label>
            <SearchableSelect
              v-model="addForm.product_id"
              :options="productOptions"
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
              v-model="addForm.supplier_id"
              :options="supplierOptions"
              placeholder="-- Gunakan Supplier Default Produk --"
              search-placeholder="Cari supplier atau WhatsApp..."
              :has-error="!!formErrors.supplier_id"
            />
            <p v-if="formErrors.supplier_id" class="text-xs text-rose-500 mt-1 font-medium">
              {{ formErrors.supplier_id[0] }}
            </p>
          </div>

          <!-- Qty Order -->
          <div>
            <label class="block text-xs font-semibold text-slate-800 mb-1.5">
              Qty Order ({{ selectedProductInfo?.unit || 'satuan' }})
            </label>
            <input
              v-model="addForm.qty_order"
              type="number"
              step="any"
              min="0.01"
              required
              placeholder="Contoh: 30"
              class="w-full px-3.5 py-2.5 bg-slate-50/70 border rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition font-mono"
              :class="formErrors.qty_order ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200/80'"
            />
            <p v-if="formErrors.qty_order" class="text-xs text-rose-500 mt-1 font-medium">
              {{ formErrors.qty_order[0] }}
            </p>
          </div>

          <!-- Footer Buttons -->
          <div class="flex items-center justify-end gap-2.5 pt-4 mt-2">
            <button
              type="button"
              @click="closeAddModal"
              class="px-4 py-2 bg-white border border-slate-200/80 hover:bg-slate-50 text-slate-700 text-xs font-medium rounded-xl transition cursor-pointer"
            >
              Batal
            </button>
            <button
              type="submit"
              :disabled="isSubmittingAdd"
              class="inline-flex items-center gap-1.5 px-4 py-2 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white text-xs font-medium rounded-xl shadow-xs transition disabled:opacity-50 cursor-pointer"
            >
              <Loader2 v-if="isSubmittingAdd" class="w-3.5 h-3.5 animate-spin" />
              <span>{{ isSubmittingAdd ? 'Menyimpan...' : 'Tambahkan ke To Order' }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODAL: KONFIRMASI TERIMA BARANG (CENTER SCREEN) -->
    <div
      v-if="isReceiveModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs overflow-y-auto"
      @click.self="closeReceiveModal"
    >
      <div class="bg-white rounded-3xl shadow-2xl border border-slate-100 w-full max-w-md p-6 text-center relative">
        <div class="w-12 h-12 bg-emerald-50 text-emerald-600 rounded-2xl border border-emerald-100 flex items-center justify-center mx-auto mb-4">
          <Package class="w-6 h-6 text-emerald-600" />
        </div>

        <h3 class="text-base font-bold text-slate-900">Konfirmasi Penerimaan Barang</h3>
        <p class="text-xs text-slate-500 mt-1">
          Barang dari pesanan restock ini telah sampai dan siap dicatat ke inventaris gudang.
        </p>

        <!-- Product Summary Box -->
        <div class="mt-4 p-4 bg-slate-50 rounded-2xl border border-slate-200/80 text-left space-y-2 text-xs">
          <div class="flex items-center justify-between">
            <span class="text-slate-400">Bahan Baku:</span>
            <span class="font-bold text-slate-900">{{ orderToReceive?.product?.name }}</span>
          </div>
          <div class="flex items-center justify-between">
            <span class="text-slate-400">Jumlah Masuk:</span>
            <span class="font-mono font-bold text-emerald-700">
              +{{ Number(orderToReceive?.qty_order).toLocaleString('id-ID') }} {{ orderToReceive?.product?.unit }}
            </span>
          </div>
          <div class="flex items-center justify-between">
            <span class="text-slate-400">Supplier:</span>
            <span class="font-medium text-slate-800">{{ orderToReceive?.supplier?.name || orderToReceive?.product?.supplier?.name || '-' }}</span>
          </div>
          <div class="pt-2 border-t border-slate-200/60 flex items-center justify-between font-medium">
            <span class="text-slate-400">Estimasi Stok Baru:</span>
            <span class="text-slate-900 font-mono font-bold">
              {{ Number((orderToReceive?.product?.current_stock || 0) + (orderToReceive?.qty_order || 0)).toLocaleString('id-ID') }} {{ orderToReceive?.product?.unit }}
            </span>
          </div>
        </div>

        <!-- Info Note -->
        <p class="text-[11px] text-slate-400 mt-3 text-left leading-relaxed">
          Setelah dikonfirmasi, sistem akan otomatis mencatat transaksi stok masuk (tipe IN) pada modul Mutasi Stok dan memperbarui status persediaan.
        </p>

        <!-- Actions -->
        <div class="flex items-center justify-center gap-3 mt-6">
          <button
            type="button"
            @click="closeReceiveModal"
            class="px-5 py-2.5 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-medium rounded-xl transition cursor-pointer"
          >
            Batal
          </button>
          <button
            type="button"
            @click="executeReceive"
            :disabled="isReceiving"
            class="inline-flex items-center gap-1.5 px-5 py-2.5 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white text-xs font-medium rounded-xl shadow-xs transition disabled:opacity-50 cursor-pointer"
          >
            <Loader2 v-if="isReceiving" class="w-3.5 h-3.5 animate-spin" />
            <span>{{ isReceiving ? 'Memproses...' : 'Ya, Terima & Masukkan ke Stok' }}</span>
          </button>
        </div>
      </div>
    </div>

    <!-- MODAL: KONFIRMASI HAPUS PESANAN -->
    <div
      v-if="isDeleteModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs overflow-y-auto"
      @click.self="closeDeleteModal"
    >
      <div class="bg-white rounded-3xl shadow-2xl border border-slate-100 w-full max-w-md p-6 text-center relative">
        <div class="w-10 h-10 rounded-2xl bg-rose-50 text-rose-500 border border-rose-100 flex items-center justify-center mx-auto mb-3.5">
          <AlertCircle class="w-5 h-5 text-rose-500" />
        </div>

        <h3 class="text-base font-bold text-slate-900">Hapus Pesanan Restock?</h3>
        <p class="text-xs text-slate-500 mt-2 leading-relaxed">
          Apakah Anda yakin ingin menghapus tiket restock untuk
          <span class="font-bold text-slate-800">"{{ orderToDelete?.product?.name }}"</span>?
          Tindakan ini tidak dapat dibatalkan.
        </p>

        <div class="flex items-center justify-center gap-3 mt-6">
          <button
            type="button"
            @click="closeDeleteModal"
            class="px-5 py-2.5 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-medium rounded-xl transition cursor-pointer"
          >
            Batal
          </button>
          <button
            type="button"
            @click="executeDelete"
            :disabled="isDeleting"
            class="inline-flex items-center gap-1.5 px-5 py-2.5 bg-rose-600 hover:bg-rose-700 active:bg-rose-800 text-white text-xs font-medium rounded-xl shadow-xs transition disabled:opacity-50 cursor-pointer"
          >
            <Loader2 v-if="isDeleting" class="w-3.5 h-3.5 animate-spin" />
            <span>{{ isDeleting ? 'Menghapus...' : 'Ya, Hapus' }}</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
