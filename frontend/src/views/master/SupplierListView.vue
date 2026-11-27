<script setup>
import { ref, reactive, onMounted } from 'vue';
import api from '../../api/axios';
import {
  Search,
  Plus,
  Edit2,
  Trash2,
  Phone,
  MapPin,
  FileText,
  AlertCircle,
  CheckCircle2,
  X,
  Package,
  Loader2,
  RotateCcw
} from 'lucide-vue-next';

// State
const suppliers = ref([]);
const pagination = ref({
  current_page: 1,
  last_page: 1,
  total: 0,
  from: 0,
  to: 0,
});
const isLoading = ref(false);
const searchQuery = ref('');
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

const form = reactive({
  name: '',
  whatsapp: '',
  address: '',
  notes: '',
});

// Delete Modal state
const isDeleteModalOpen = ref(false);
const supplierToDelete = ref(null);
const isDeleting = ref(false);

// Fetch data
const fetchSuppliers = async (page = 1) => {
  isLoading.value = true;
  try {
    const params = {
      page,
      search: searchQuery.value || undefined,
    };
    const response = await api.get('/suppliers', { params });
    suppliers.value = response.data.data;
    pagination.value = {
      current_page: response.data.current_page,
      last_page: response.data.last_page,
      total: response.data.total,
      from: response.data.from || 0,
      to: response.data.to || 0,
    };
  } catch (error) {
    showNotification('error', 'Gagal memuat data supplier.');
  } finally {
    isLoading.value = false;
  }
};

const handleSearchInput = () => {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    fetchSuppliers(1);
  }, 400);
};

const resetSearch = () => {
  searchQuery.value = '';
  fetchSuppliers(1);
};

// Open Add Modal
const openAddModal = () => {
  isEditing.value = false;
  editingId.value = null;
  form.name = '';
  form.whatsapp = '';
  form.address = '';
  form.notes = '';
  formErrors.value = {};
  isModalOpen.value = true;
};

// Open Edit Modal
const openEditModal = (supplier) => {
  isEditing.value = true;
  editingId.value = supplier.id;
  form.name = supplier.name;
  form.whatsapp = supplier.whatsapp;
  form.address = supplier.address || '';
  form.notes = supplier.notes || '';
  formErrors.value = {};
  isModalOpen.value = true;
};

const closeModal = () => {
  isModalOpen.value = false;
  formErrors.value = {};
};

// Submit Add / Edit Form
const submitForm = async () => {
  isSubmitting.value = true;
  formErrors.value = {};

  try {
    if (isEditing.value) {
      await api.put(`/suppliers/${editingId.value}`, form);
      showNotification('success', 'Data supplier berhasil diperbarui.');
    } else {
      await api.post('/suppliers', form);
      showNotification('success', 'Supplier baru berhasil ditambahkan.');
    }
    closeModal();
    fetchSuppliers(pagination.value.current_page);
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

// Confirm Delete Modal
const confirmDelete = (supplier) => {
  supplierToDelete.value = supplier;
  isDeleteModalOpen.value = true;
};

const closeDeleteModal = () => {
  isDeleteModalOpen.value = false;
  supplierToDelete.value = null;
};

const executeDelete = async () => {
  if (!supplierToDelete.value) return;

  isDeleting.value = true;
  try {
    await api.delete(`/suppliers/${supplierToDelete.value.id}`);
    showNotification('success', `Supplier "${supplierToDelete.value.name}" berhasil dihapus.`);
    closeDeleteModal();
    // If last item on page and page > 1, go back one page
    if (suppliers.value.length === 1 && pagination.value.current_page > 1) {
      fetchSuppliers(pagination.value.current_page - 1);
    } else {
      fetchSuppliers(pagination.value.current_page);
    }
  } catch (error) {
    closeDeleteModal();
    const errMsg = error.response?.data?.message || 'Gagal menghapus supplier.';
    showNotification('error', errMsg);
  } finally {
    isDeleting.value = false;
  }
};

const formatWaNumber = (phone) => {
  if (!phone) return '';
  const clean = phone.replace(/[^0-9]/g, '');
  if (clean.startsWith('0')) {
    return '62' + clean.slice(1);
  }
  return clean;
};

onMounted(() => {
  fetchSuppliers();
});
</script>

<template>
  <div class="space-y-6">
    <!-- Top Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h2 class="text-2xl font-bold text-slate-900 tracking-tight">Master Data Supplier</h2>
        <p class="text-sm text-slate-500 mt-1">Kelola data rekanan supplier dan pemasok bahan baku SweetBrew</p>
      </div>
      <button
        @click="openAddModal"
        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-amber-600 hover:bg-amber-700 active:bg-amber-800 text-white font-medium text-sm rounded-lg shadow-sm transition"
      >
        <Plus class="w-4 h-4" />
        <span>Tambah Supplier</span>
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

    <!-- Search & Filter Card -->
    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col sm:flex-row gap-3">
      <div class="relative flex-1">
        <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-3" />
        <input
          v-model="searchQuery"
          @input="handleSearchInput"
          type="text"
          placeholder="Cari nama supplier, WhatsApp, atau alamat..."
          class="w-full pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
        />
      </div>
      <div class="flex items-center gap-2">
        <button
          v-if="searchQuery"
          @click="resetSearch"
          class="inline-flex items-center gap-1.5 px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 text-sm font-medium rounded-lg transition"
          title="Reset Pencarian"
        >
          <RotateCcw class="w-4 h-4" />
          <span>Reset</span>
        </button>
        <button
          @click="fetchSuppliers(pagination.current_page)"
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
        <p class="text-sm font-medium text-slate-600">Memuat data supplier...</p>
      </div>

      <!-- Empty State -->
      <div v-else-if="suppliers.length === 0" class="py-16 text-center px-4">
        <div class="w-14 h-14 bg-amber-50 text-amber-600 rounded-full flex items-center justify-center mx-auto mb-3">
          <Package class="w-7 h-7" />
        </div>
        <h3 class="text-base font-semibold text-slate-800">Tidak ada supplier ditemukan</h3>
        <p class="text-sm text-slate-500 max-w-sm mx-auto mt-1">
          {{ searchQuery ? 'Tidak ada hasil yang cocok dengan kata kunci pencarian Anda.' : 'Belum ada data supplier yang tersimpan. Mulai dengan menambahkan supplier baru.' }}
        </p>
        <button
          v-if="!searchQuery"
          @click="openAddModal"
          class="mt-4 inline-flex items-center gap-2 px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium rounded-lg transition"
        >
          <Plus class="w-4 h-4" />
          <span>Tambah Supplier Sekarang</span>
        </button>
      </div>

      <!-- Data Table -->
      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-sm text-slate-700">
          <thead class="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase tracking-wider">
            <tr>
              <th class="px-5 py-3.5">Nama Supplier</th>
              <th class="px-5 py-3.5">Kontak WhatsApp</th>
              <th class="px-5 py-3.5">Alamat</th>
              <th class="px-5 py-3.5">Catatan</th>
              <th class="px-5 py-3.5 text-center">Produk Terkait</th>
              <th class="px-5 py-3.5 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="supplier in suppliers"
              :key="supplier.id"
              class="hover:bg-amber-50/30 transition-colors"
            >
              <!-- Nama -->
              <td class="px-5 py-4 font-medium text-slate-900 whitespace-nowrap">
                {{ supplier.name }}
              </td>

              <!-- WhatsApp -->
              <td class="px-5 py-4 whitespace-nowrap">
                <a
                  :href="`https://wa.me/${formatWaNumber(supplier.whatsapp)}`"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="inline-flex items-center gap-1.5 text-emerald-700 hover:text-emerald-800 font-medium hover:underline"
                  title="Hubungi via WhatsApp"
                >
                  <Phone class="w-3.5 h-3.5 text-emerald-600" />
                  <span>{{ supplier.whatsapp }}</span>
                </a>
              </td>

              <!-- Alamat -->
              <td class="px-5 py-4 max-w-xs truncate text-slate-600" :title="supplier.address">
                <div class="flex items-center gap-1.5">
                  <MapPin v-if="supplier.address" class="w-3.5 h-3.5 text-slate-400 flex-shrink-0" />
                  <span>{{ supplier.address || '-' }}</span>
                </div>
              </td>

              <!-- Catatan -->
              <td class="px-5 py-4 max-w-xs truncate text-slate-500 text-xs" :title="supplier.notes">
                <div class="flex items-center gap-1.5">
                  <FileText v-if="supplier.notes" class="w-3.5 h-3.5 text-slate-400 flex-shrink-0" />
                  <span>{{ supplier.notes || '-' }}</span>
                </div>
              </td>

              <!-- Jumlah Produk -->
              <td class="px-5 py-4 text-center whitespace-nowrap">
                <span
                  class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold"
                  :class="supplier.products_count > 0 ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-slate-100 text-slate-500'"
                >
                  <Package class="w-3 h-3" />
                  {{ supplier.products_count }} Bahan
                </span>
              </td>

              <!-- Aksi -->
              <td class="px-5 py-4 text-right whitespace-nowrap">
                <div class="inline-flex items-center gap-1">
                  <button
                    @click="openEditModal(supplier)"
                    class="p-1.5 text-slate-600 hover:text-amber-700 hover:bg-amber-50 rounded-md transition"
                    title="Edit Supplier"
                  >
                    <Edit2 class="w-4 h-4" />
                  </button>
                  <button
                    @click="confirmDelete(supplier)"
                    class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-md transition"
                    title="Hapus Supplier"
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
        v-if="!isLoading && suppliers.length > 0"
        class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600"
      >
        <p>
          Menampilkan <span class="font-semibold text-slate-900">{{ pagination.from }}</span> -
          <span class="font-semibold text-slate-900">{{ pagination.to }}</span> dari
          <span class="font-semibold text-slate-900">{{ pagination.total }}</span> supplier
        </p>

        <div class="flex items-center gap-1">
          <button
            @click="fetchSuppliers(pagination.current_page - 1)"
            :disabled="pagination.current_page <= 1"
            class="px-3 py-1.5 rounded-md border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed font-medium transition"
          >
            Sebelumnya
          </button>
          <span class="px-3 py-1.5 text-slate-700 font-medium">
            Halaman {{ pagination.current_page }} dari {{ pagination.last_page }}
          </span>
          <button
            @click="fetchSuppliers(pagination.current_page + 1)"
            :disabled="pagination.current_page >= pagination.last_page"
            class="px-3 py-1.5 rounded-md border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed font-medium transition"
          >
            Berikutnya
          </button>
        </div>
      </div>
    </div>

    <!-- Modal Form Tambah / Edit Supplier (Center Screen) -->
    <div
      v-if="isModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-sm overflow-y-auto"
      @click.self="closeModal"
    >
      <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-lg overflow-hidden transform transition-all">
        <!-- Modal Header -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/50">
          <div>
            <h3 class="text-lg font-bold text-slate-900">
              {{ isEditing ? 'Edit Data Supplier' : 'Tambah Supplier Baru' }}
            </h3>
            <p class="text-xs text-slate-500 mt-0.5">
              {{ isEditing ? 'Perbarui informasi kontak dan alamat supplier' : 'Lengkapi data rekanan supplier baru' }}
            </p>
          </div>
          <button @click="closeModal" class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition">
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Modal Form Body -->
        <form @submit.prevent="submitForm" class="p-6 space-y-4">
          <!-- Nama Supplier -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Nama Supplier <span class="text-rose-500">*</span>
            </label>
            <input
              v-model="form.name"
              type="text"
              required
              placeholder="Contoh: CV Kopi Nusantara"
              class="w-full px-3.5 py-2.5 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
              :class="formErrors.name ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
            />
            <p v-if="formErrors.name" class="text-xs text-rose-500 mt-1">
              {{ formErrors.name[0] }}
            </p>
          </div>

          <!-- Kontak WhatsApp -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Nomor WhatsApp <span class="text-rose-500">*</span>
            </label>
            <div class="relative">
              <span class="absolute left-3.5 top-2.5 text-slate-400 text-sm font-medium">📞</span>
              <input
                v-model="form.whatsapp"
                type="text"
                required
                placeholder="Contoh: 081234567890"
                class="w-full pl-10 pr-3.5 py-2.5 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition"
                :class="formErrors.whatsapp ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
              />
            </div>
            <p v-if="formErrors.whatsapp" class="text-xs text-rose-500 mt-1">
              {{ formErrors.whatsapp[0] }}
            </p>
          </div>

          <!-- Alamat -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Alamat
            </label>
            <textarea
              v-model="form.address"
              rows="2"
              placeholder="Alamat kantor / gudang supplier..."
              class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition resize-none"
              :class="formErrors.address ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
            ></textarea>
            <p v-if="formErrors.address" class="text-xs text-rose-500 mt-1">
              {{ formErrors.address[0] }}
            </p>
          </div>

          <!-- Catatan -->
          <div>
            <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
              Catatan Khusus
            </label>
            <textarea
              v-model="form.notes"
              rows="2"
              placeholder="Catatan termin pembayaran, pengiriman, dll..."
              class="w-full px-3.5 py-2 bg-slate-50 border rounded-lg text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition resize-none"
              :class="formErrors.notes ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200'"
            ></textarea>
            <p v-if="formErrors.notes" class="text-xs text-rose-500 mt-1">
              {{ formErrors.notes[0] }}
            </p>
          </div>

          <!-- Modal Action Buttons -->
          <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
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
              <span>{{ isSubmitting ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Tambah Supplier') }}</span>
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
        <h3 class="text-lg font-bold text-slate-900">Hapus Supplier?</h3>
        <p class="text-sm text-slate-500 mt-2">
          Apakah Anda yakin ingin menghapus supplier
          <span class="font-semibold text-slate-800">"{{ supplierToDelete?.name }}"</span>?
          Tindakan ini tidak dapat dibatalkan.
        </p>

        <div v-if="supplierToDelete?.products_count > 0" class="mt-3 p-3 bg-rose-50 border border-rose-200 rounded-lg text-xs text-rose-800 text-left">
          <p class="font-semibold">Perhatian:</p>
          <p>Supplier ini masih memiliki {{ supplierToDelete.products_count }} produk bahan baku terkait. Sistem akan menolak penghapusan.</p>
        </div>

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
