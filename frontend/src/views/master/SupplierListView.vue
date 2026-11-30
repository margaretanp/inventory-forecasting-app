<script setup>
import { ref, reactive, onMounted } from 'vue';
import api from '../../api/axios';
import {
  Search,
  Plus,
  Pen,
  Trash2,
  Phone,
  MapPin,
  AlertTriangle,
  AlertCircle,
  CheckCircle2,
  X,
  Loader2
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
        <h2 class="text-2xl font-bold text-slate-900 tracking-tight">Master Data · Supplier</h2>
        <p class="text-xs sm:text-sm text-slate-500 mt-1">Direktori pemasok roastery, dairy, sirup, dan kemasan untuk pengadaan rutin</p>
      </div>
      <button
        @click="openAddModal"
        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-medium text-xs sm:text-sm rounded-xl shadow-xs transition cursor-pointer"
      >
        <Plus class="w-4 h-4" />
        <span>Tambah Supplier</span>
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

    <!-- Sub-bar: Info Count & Search Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <!-- Info Count (Left) -->
      <div class="text-xs font-mono text-slate-400 tracking-tight">
        Menampilkan {{ suppliers.length }} dari {{ pagination.total }} supplier terdaftar
      </div>

      <!-- Search Bar (Right) -->
      <div class="relative w-full sm:w-80">
        <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
        <input
          v-model="searchQuery"
          @input="handleSearchInput"
          type="text"
          placeholder="Cari nama toko, WhatsApp, alamat..."
          class="w-full pl-9 pr-4 py-2 bg-white border border-slate-200/90 rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition shadow-2xs"
        />
      </div>
    </div>

    <!-- Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
      <!-- Loading State -->
      <div v-if="isLoading" class="py-20 text-center">
        <Loader2 class="w-8 h-8 animate-spin text-emerald-600 mx-auto mb-3" />
        <p class="text-sm font-medium text-slate-600">Memuat direktori supplier...</p>
      </div>

      <!-- Empty State -->
      <div v-else-if="suppliers.length === 0" class="py-20 text-center px-4">
        <p class="text-sm font-semibold text-slate-800">Tidak ada supplier ditemukan</p>
        <p class="text-xs text-slate-400 mt-1">
          {{ searchQuery ? 'Tidak ada hasil yang cocok dengan kata kunci pencarian Anda.' : 'Belum ada data supplier yang tersimpan.' }}
        </p>
      </div>

      <!-- Data Table -->
      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-xs sm:text-sm text-slate-700">
          <thead class="bg-slate-50/70 border-b border-slate-100 text-[11px] font-semibold text-slate-500 tracking-normal">
            <tr>
              <th class="px-6 py-3.5">Nama Toko / Supplier</th>
              <th class="px-6 py-3.5">Kontak WhatsApp</th>
              <th class="px-6 py-3.5">Alamat</th>
              <th class="px-6 py-3.5 text-center">
                <div class="leading-tight">
                  <div>SKU</div>
                  <div>Terkait</div>
                </div>
              </th>
              <th class="px-6 py-3.5 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="supplier in suppliers"
              :key="supplier.id"
              class="hover:bg-slate-50/60 transition-colors"
            >
              <!-- Nama & Catatan Subtext -->
              <td class="px-6 py-4">
                <div class="font-bold text-xs sm:text-sm text-slate-900 leading-snug">
                  {{ supplier.name }}
                </div>
                <div v-if="supplier.notes" class="text-xs text-slate-400 font-normal mt-0.5 line-clamp-1" :title="supplier.notes">
                  {{ supplier.notes }}
                </div>
              </td>

              <!-- WhatsApp -->
              <td class="px-6 py-4 whitespace-nowrap">
                <a
                  :href="`https://wa.me/${formatWaNumber(supplier.whatsapp)}`"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="inline-flex items-center gap-1.5 text-emerald-700 hover:text-emerald-800 text-xs font-mono font-medium hover:underline"
                  title="Hubungi via WhatsApp"
                >
                  <Phone class="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                  <span>{{ supplier.whatsapp }}</span>
                </a>
              </td>

              <!-- Alamat -->
              <td class="px-6 py-4 text-xs text-slate-500 max-w-xs truncate" :title="supplier.address">
                <div class="flex items-center gap-1.5">
                  <MapPin v-if="supplier.address" class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                  <span class="truncate">{{ supplier.address || '-' }}</span>
                </div>
              </td>

              <!-- SKU Terkait -->
              <td class="px-6 py-4 text-center whitespace-nowrap">
                <span class="text-xs font-bold text-slate-800">
                  {{ supplier.products_count ?? 0 }} SKU
                </span>
              </td>

              <!-- Aksi -->
              <td class="px-6 py-4 text-right whitespace-nowrap">
                <div class="inline-flex items-center justify-end gap-2">
                  <button
                    @click="openEditModal(supplier)"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-slate-200/90 hover:bg-slate-50 text-slate-700 text-xs font-medium rounded-xl transition cursor-pointer shadow-2xs"
                    title="Edit Supplier"
                  >
                    <Pen class="w-3 h-3 text-slate-500" />
                    <span>Edit</span>
                  </button>
                  <button
                    @click="confirmDelete(supplier)"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-rose-50 hover:bg-rose-100 border border-rose-200/60 text-rose-600 text-xs font-medium rounded-xl transition cursor-pointer"
                    title="Hapus Supplier"
                  >
                    <Trash2 class="w-3 h-3 text-rose-500" />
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
        v-if="!isLoading && pagination.last_page > 1"
        class="px-6 py-3.5 bg-slate-50/50 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500"
      >
        <span>
          Halaman {{ pagination.current_page }} dari {{ pagination.last_page }}
        </span>
        <div class="flex items-center gap-2">
          <button
            @click="fetchSuppliers(pagination.current_page - 1)"
            :disabled="pagination.current_page <= 1"
            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed font-medium transition cursor-pointer shadow-2xs"
          >
            Sebelumnya
          </button>
          <button
            @click="fetchSuppliers(pagination.current_page + 1)"
            :disabled="pagination.current_page >= pagination.last_page"
            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed font-medium transition cursor-pointer shadow-2xs"
          >
            Berikutnya
          </button>
        </div>
      </div>
    </div>

    <!-- Modal Form Tambah / Edit Supplier -->
    <div
      v-if="isModalOpen"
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
            {{ isEditing ? 'Edit Data Supplier' : 'Tambah Supplier Baru' }}
          </h3>
          <p class="text-xs text-slate-400 mt-1">
            Lengkapi kontak WhatsApp dan alamat pengiriman pemasok.
          </p>
        </div>

        <!-- Form Body -->
        <form @submit.prevent="submitForm" class="space-y-4">
          <!-- Nama Toko / Supplier -->
          <div>
            <label class="block text-xs font-semibold text-slate-800 mb-1.5">
              Nama Toko / Supplier
            </label>
            <input
              v-model="form.name"
              type="text"
              required
              placeholder="Contoh: PT Nusantara Kopi Roastery"
              class="w-full px-3.5 py-2.5 bg-slate-50/70 border rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition"
              :class="formErrors.name ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200/80'"
            />
            <p v-if="formErrors.name" class="text-xs text-rose-500 mt-1 font-medium">
              {{ formErrors.name[0] }}
            </p>
          </div>

          <!-- Kontak WhatsApp -->
          <div>
            <label class="block text-xs font-semibold text-slate-800 mb-1.5">
              Kontak WhatsApp
            </label>
            <input
              v-model="form.whatsapp"
              type="text"
              required
              placeholder="+62 812-xxxx-xxxx"
              class="w-full px-3.5 py-2.5 bg-slate-50/70 border rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition font-mono"
              :class="formErrors.whatsapp ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200/80'"
            />
            <p v-if="formErrors.whatsapp" class="text-xs text-rose-500 mt-1 font-medium">
              {{ formErrors.whatsapp[0] }}
            </p>
          </div>

          <!-- Alamat -->
          <div>
            <label class="block text-xs font-semibold text-slate-800 mb-1.5">
              Alamat
            </label>
            <textarea
              v-model="form.address"
              rows="2"
              placeholder="Alamat gudang atau toko supplier"
              class="w-full px-3.5 py-2.5 bg-slate-50/70 border rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition resize-none"
              :class="formErrors.address ? 'border-rose-400 bg-rose-50/30' : 'border-slate-200/80'"
            ></textarea>
            <p v-if="formErrors.address" class="text-xs text-rose-500 mt-1 font-medium">
              {{ formErrors.address[0] }}
            </p>
          </div>

          <!-- Catatan Pengiriman (Opsional) -->
          <div>
            <label class="block text-xs font-semibold text-slate-800 mb-1.5">
              Catatan Pengiriman (Opsional)
            </label>
            <input
              v-model="form.notes"
              type="text"
              placeholder="Contoh: Kirim setiap Senin & Kamis"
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
              <span>{{ isSubmitting ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Simpan Supplier') }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Confirm Delete Modal -->
    <div
      v-if="isDeleteModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs overflow-y-auto"
      @click.self="closeDeleteModal"
    >
      <div class="bg-white rounded-3xl shadow-2xl border border-slate-100 w-full max-w-md p-6 text-center relative">
        <div class="w-10 h-10 rounded-2xl bg-rose-50 text-rose-500 border border-rose-100 flex items-center justify-center mx-auto mb-3.5">
          <AlertTriangle class="w-5 h-5 text-rose-500" />
        </div>

        <h3 class="text-base font-bold text-slate-900">Hapus Supplier?</h3>
        
        <p class="text-xs text-slate-500 mt-2 leading-relaxed">
          Anda akan menghapus <span class="font-bold text-slate-800">{{ supplierToDelete?.name }}</span> dari direktori pemasok. Tindakan ini tidak dapat dibatalkan.
        </p>

        <!-- 422 Protection Warning if products are linked -->
        <div v-if="supplierToDelete?.products_count > 0" class="mt-3.5 p-3 bg-rose-50/80 border border-rose-200/80 rounded-xl text-xs text-rose-800 text-left">
          <p class="font-semibold">Perhatian:</p>
          <p class="mt-0.5">Supplier ini masih memiliki {{ supplierToDelete.products_count }} produk bahan baku terkait. Sistem akan menolak penghapusan.</p>
        </div>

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
            <Loader2 v-if="isDeleting" class="w-4 h-4 animate-spin" />
            <span>{{ isDeleting ? 'Menghapus...' : 'Ya, Hapus Supplier' }}</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
