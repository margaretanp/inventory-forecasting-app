<script setup>
import { ref, reactive, computed } from 'vue'
import {
  UploadCloud,
  X,
  FileSpreadsheet,
  CheckCircle2,
  AlertCircle,
  Loader2,
  ArrowLeft,
  Check,
  Table
} from 'lucide-vue-next'
import api from '../api/axios'

defineProps({
  isOpen: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['close', 'imported'])

// Step state: 1 = Upload File, 2 = Confirm Column Mapping & Preview
const currentStep = ref(1)

// File & upload state
const fileInput = ref(null)
const selectedFile = ref(null)
const isDragging = ref(false)
const replaceExisting = ref(true)

// Loading & message states
const isLoadingPreview = ref(false)
const isSubmittingImport = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

// Preview & mapping state from Backend
const previewData = ref({
  headers: [],
  sample_rows: [],
  suggested_mapping: {},
})

const mapping = reactive({
  name: '',
  qty_out: '',
  period_month: '',
  current_stock: '',
  sku: '',
  unit: '',
  lead_time_days: '',
  purchase_price: '',
})

// Field metadata for SweetBrew
const fieldDefs = [
  {
    key: 'name',
    label: 'Nama Bahan Baku',
    required: true,
    description: 'Nama komoditas bahan baku kedai (contoh: Biji Kopi Gayo, Fresh Milk)',
    defaultHint: 'Wajib dipetakan',
  },
  {
    key: 'qty_out',
    label: 'Pemakaian / Qty Out',
    required: true,
    description: 'Jumlah konsumsi operasional bulanan atau pemakaian aktual',
    defaultHint: 'Wajib dipetakan',
  },
  {
    key: 'period_month',
    label: 'Periode / Bulan',
    required: false,
    description: 'Bulan pencatatan (format YYYY-MM atau nama bulan)',
    defaultHint: 'Bulan berjalan (YYYY-MM)',
  },
  {
    key: 'current_stock',
    label: 'Stok Saat Ini',
    required: false,
    description: 'Sisa stok fisik di gudang / bar saat ini',
    defaultHint: '0 (Nol)',
  },
  {
    key: 'sku',
    label: 'Kode SKU',
    required: false,
    description: 'Kode unik inventaris (contoh: SB-KOPI-01)',
    defaultHint: 'Auto-generate (SB-XXX)',
  },
  {
    key: 'unit',
    label: 'Satuan (Unit)',
    required: false,
    description: 'Satuan takaran (kg, pack, liter, botol, pcs)',
    defaultHint: 'pcs',
  },
  {
    key: 'lead_time_days',
    label: 'Lead Time (Hari)',
    required: false,
    description: 'Waktu tunggu pengiriman dari rekanan supplier',
    defaultHint: '3 hari',
  },
  {
    key: 'purchase_price',
    label: 'Harga Beli Satuan (Rp)',
    required: false,
    description: 'Harga perolehan bahan baku dari supplier',
    defaultHint: 'Rp 0',
  },
]

const isMappingValid = computed(() => {
  return Boolean(mapping.name && mapping.qty_out)
})

const openFilePicker = () => {
  if (fileInput.value) {
    fileInput.value.click()
  }
}

// Step 1: Handle File Selection and automatically fetch Preview
const handleFileSelect = (event) => {
  const file = event.target.files?.[0]
  if (file) {
    processSelectedFile(file)
  }
}

const handleDrop = (event) => {
  isDragging.value = false
  const file = event.dataTransfer?.files?.[0]
  if (file) {
    const isSupported =
      file.name.endsWith('.csv') || file.name.endsWith('.xlsx') || file.name.endsWith('.txt')
    if (isSupported) {
      processSelectedFile(file)
    } else {
      errorMessage.value = 'Format file tidak didukung. Harap pilih file .csv atau .xlsx.'
    }
  }
}

const processSelectedFile = async (file) => {
  selectedFile.value = file
  errorMessage.value = ''
  successMessage.value = ''
  isLoadingPreview.value = true

  try {
    const formData = new FormData()
    formData.append('file', file)

    const response = await api.post('/dashboard/import/preview', formData, {
      headers: {
        'Content-Type': 'multipart/form-data',
      },
    })

    const data = response.data
    previewData.value = {
      headers: data.headers || [],
      sample_rows: data.sample_rows || [],
      suggested_mapping: data.suggested_mapping || {},
    }

    // Populate mapping with suggested mapping from auto-detect
    const suggested = data.suggested_mapping || {}
    mapping.name = suggested.name || ''
    mapping.qty_out = suggested.qty_out || ''
    mapping.period_month = suggested.period_month || ''
    mapping.current_stock = suggested.current_stock || ''
    mapping.sku = suggested.sku || ''
    mapping.unit = suggested.unit || ''
    mapping.lead_time_days = suggested.lead_time_days || ''
    mapping.purchase_price = suggested.purchase_price || ''

    currentStep.value = 2
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Gagal menganalisis berkas CSV. Periksa format berkas Anda.'
    selectedFile.value = null
    if (fileInput.value) {
      fileInput.value.value = ''
    }
  } finally {
    isLoadingPreview.value = false
  }
}

const goToStep1 = () => {
  currentStep.value = 1
  selectedFile.value = null
  if (fileInput.value) {
    fileInput.value.value = ''
  }
  errorMessage.value = ''
  successMessage.value = ''
}

const closeModal = () => {
  if (isLoadingPreview.value || isSubmittingImport.value) return
  currentStep.value = 1
  selectedFile.value = null
  if (fileInput.value) {
    fileInput.value.value = ''
  }
  errorMessage.value = ''
  successMessage.value = ''
  emit('close')
}

// Step 2: Submit final import with mapped columns
const submitImport = async () => {
  if (!selectedFile.value) {
    errorMessage.value = 'Silakan pilih berkas CSV atau Excel terlebih dahulu.'
    return
  }

  if (!isMappingValid.value) {
    errorMessage.value = 'Kolom wajib (Nama Bahan Baku dan Pemakaian) harus dipetakan.'
    return
  }

  isSubmittingImport.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const formData = new FormData()
    formData.append('file', selectedFile.value)
    formData.append('replace_existing', replaceExisting.value ? '1' : '0')
    formData.append('mapping', JSON.stringify(mapping))

    const response = await api.post('/dashboard/import', formData, {
      headers: {
        'Content-Type': 'multipart/form-data',
      },
    })

    successMessage.value =
      response.data?.message ||
      'Data inventaris berhasil diimpor & peramalan stok telah diperbarui!'

    setTimeout(() => {
      emit('imported')
      closeModal()
    }, 1200)
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message || 'Gagal mengimpor data. Pastikan pemetaan kolom sesuai.'
  } finally {
    isSubmittingImport.value = false
  }
}

const isAutoDetected = (fieldKey) => {
  return (
    Boolean(mapping[fieldKey]) &&
    mapping[fieldKey] === previewData.value.suggested_mapping?.[fieldKey]
  )
}
</script>

<template>
  <div
    v-if="isOpen"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs transition-opacity"
  >
    <!-- Backdrop Click -->
    <div class="fixed inset-0" @click="closeModal"></div>

    <!-- Modal Card Container -->
    <div
      class="relative bg-white rounded-3xl w-full shadow-2xl border border-slate-200 z-10 animate-in fade-in zoom-in-95 duration-200 max-h-[92vh] flex flex-col overflow-hidden"
      :class="currentStep === 1 ? 'max-w-lg' : 'max-w-3xl'"
    >
      <!-- Modal Header -->
      <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between shrink-0">
        <div class="flex items-center gap-3">
          <div
            class="w-10 h-10 rounded-2xl bg-emerald-50 border border-emerald-100 flex items-center justify-center text-emerald-600 shrink-0"
          >
            <UploadCloud class="w-5 h-5" />
          </div>
          <div>
            <div class="flex items-center gap-2">
              <h3 class="font-bold text-base sm:text-lg text-slate-900">Import Data Inventaris</h3>
              <span
                class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/80"
              >
                Langkah {{ currentStep }} dari 2
              </span>
            </div>
            <p class="text-xs text-slate-500 mt-0.5 font-medium">
              {{
                currentStep === 1
                  ? 'Unggah berkas CSV / Excel untuk memuat data master & historis'
                  : 'Konfirmasi pemetaan kolom dan periksa pratinjau sampel data'
              }}
            </p>
          </div>
        </div>
        <button
          type="button"
          @click="closeModal"
          class="w-8 h-8 rounded-full flex items-center justify-center text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer"
        >
          <X class="w-4 h-4" />
        </button>
      </div>

      <!-- Hidden Input for File Picker -->
      <input
        ref="fileInput"
        type="file"
        accept=".csv,.xlsx,.txt"
        class="hidden"
        @change="handleFileSelect"
      />

      <!-- Modal Body (Scrollable) -->
      <div class="p-6 overflow-y-auto space-y-5">
        <!-- Error Alert -->
        <div
          v-if="errorMessage"
          class="flex items-start gap-2.5 p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs"
        >
          <AlertCircle class="w-4 h-4 shrink-0 mt-0.5" />
          <span>{{ errorMessage }}</span>
        </div>

        <!-- Success Alert -->
        <div
          v-if="successMessage"
          class="flex items-start gap-2.5 p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs"
        >
          <CheckCircle2 class="w-4 h-4 shrink-0 mt-0.5" />
          <span>{{ successMessage }}</span>
        </div>

        <!-- STEP 1: UNGGAH BERKAS -->
        <div v-if="currentStep === 1" class="space-y-4">
          <!-- Drag & Drop Zone -->
          <div
            v-if="!isLoadingPreview"
            @dragover.prevent="isDragging = true"
            @dragleave.prevent="isDragging = false"
            @drop.prevent="handleDrop"
            @click="openFilePicker"
            :class="[
              'border-2 border-dashed rounded-2xl p-8 text-center transition-all cursor-pointer',
              isDragging
                ? 'border-emerald-600 bg-emerald-50/60'
                : 'border-slate-300 hover:border-emerald-600 bg-slate-50/70 hover:bg-slate-50',
            ]"
          >
            <div class="flex flex-col items-center">
              <div
                class="w-12 h-12 rounded-full bg-emerald-50 flex items-center justify-center text-emerald-600 mb-3 border border-emerald-100"
              >
                <UploadCloud class="w-6 h-6" />
              </div>
              <p class="text-sm font-semibold text-slate-800 mb-1">
                Klik untuk pilih berkas CSV / Excel atau tarik ke sini
              </p>
              <p class="text-xs text-slate-400">
                Sistem otomatis mendeteksi header & pemisah kolom (Maks. 5MB)
              </p>
            </div>
          </div>

          <!-- Loading state during file parsing -->
          <div
            v-else
            class="py-14 text-center border-2 border-dashed border-emerald-300 rounded-2xl bg-emerald-50/40"
          >
            <Loader2 class="w-8 h-8 animate-spin text-emerald-600 mx-auto mb-3" />
            <p class="text-sm font-bold text-slate-800">Menganalisis Kolom & Membaca Sampel...</p>
            <p class="text-xs text-slate-500 mt-1">
              Mendeteksi struktur header file dan mencocokkan field SweetBrew
            </p>
          </div>

          <!-- Replace Existing Checkbox Option -->
          <div
            class="bg-slate-50 rounded-2xl p-4 flex items-center justify-between text-xs border border-slate-200/80"
          >
            <div>
              <span class="font-semibold text-slate-800">Timpa data yang sudah ada</span>
              <p class="text-[11px] text-slate-500 mt-0.5">
                Bersihkan data inventaris lama dan muat ulang produk & mutasi dari berkas ini
              </p>
            </div>
            <input
              type="checkbox"
              v-model="replaceExisting"
              class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-600 border-slate-300 cursor-pointer"
            />
          </div>
        </div>

        <!-- STEP 2: KONFIRMASI PEMETAAN KOLOM & PRATINJAU -->
        <div v-else class="space-y-6">
          <!-- File Information Pill -->
          <div
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-slate-50 p-3.5 rounded-2xl border border-slate-200"
          >
            <div class="flex items-center gap-3 min-w-0">
              <div
                class="w-10 h-10 rounded-xl bg-emerald-50 flex items-center justify-center text-emerald-600 shrink-0 border border-emerald-100"
              >
                <FileSpreadsheet class="w-5 h-5" />
              </div>
              <div class="text-left min-w-0">
                <p class="text-xs font-bold text-slate-900 truncate">{{ selectedFile?.name }}</p>
                <p class="text-[11px] text-slate-400">
                  {{ ((selectedFile?.size || 0) / 1024).toFixed(1) }} KB ·
                  {{ previewData.headers.length }} Kolom Terdeteksi
                </p>
              </div>
            </div>

            <button
              type="button"
              @click="goToStep1"
              class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-emerald-700 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 transition cursor-pointer self-start sm:self-auto shrink-0"
            >
              <ArrowLeft class="w-3.5 h-3.5" />
              <span>Ganti Berkas</span>
            </button>
          </div>

          <!-- Section: Mapping Fields -->
          <div>
            <div class="flex items-center justify-between mb-3">
              <div>
                <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">
                  Pemetaan Kolom (Column Mapping)
                </h4>
                <p class="text-[11px] text-slate-500">
                  Cocokkan nama kolom di file Anda dengan field data SweetBrew
                </p>
              </div>
            </div>

            <div class="space-y-3">
              <div
                v-for="field in fieldDefs"
                :key="field.key"
                class="p-3.5 rounded-2xl border transition-all"
                :class="
                  field.required && !mapping[field.key]
                    ? 'bg-rose-50/40 border-rose-200'
                    : 'bg-white border-slate-200 hover:border-slate-300'
                "
              >
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                  <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                      <span class="text-xs font-bold text-slate-800">{{ field.label }}</span>
                      <span
                        v-if="field.required"
                        class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-600 border border-rose-200/60"
                      >
                        Wajib
                      </span>
                      <span
                        v-else
                        class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-500"
                      >
                        Opsional
                      </span>
                      <span
                        v-if="isAutoDetected(field.key)"
                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/80"
                      >
                        <Check class="w-3 h-3 text-emerald-600" />
                        Terdeteksi Otomatis
                      </span>
                    </div>
                    <p class="text-[11px] text-slate-400 mt-0.5">
                      {{ field.description }} · Default:
                      <span class="font-medium text-slate-600">{{ field.defaultHint }}</span>
                    </p>
                  </div>

                  <!-- Dropdown Select -->
                  <div class="w-full sm:w-60 shrink-0">
                    <select
                      v-model="mapping[field.key]"
                      class="w-full px-3 py-2 bg-slate-50 border rounded-xl text-xs text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 transition"
                      :class="
                        field.required && !mapping[field.key]
                          ? 'border-rose-300'
                          : 'border-slate-200'
                      "
                    >
                      <option value="">
                        {{ field.required ? '— Pilih Kolom Berkas —' : '— Lewati / Isi Otomatis —' }}
                      </option>
                      <option v-for="h in previewData.headers" :key="h" :value="h">
                        {{ h }}
                      </option>
                    </select>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Section: Sample Data Preview Table -->
          <div v-if="previewData.sample_rows.length > 0">
            <div class="flex items-center gap-2 mb-2">
              <Table class="w-4 h-4 text-slate-500" />
              <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">
                Pratinjau Data Sampel (3 Baris Pertama)
              </h4>
            </div>

            <div
              class="border border-slate-200 rounded-2xl overflow-hidden bg-white shadow-2xs max-w-full"
            >
              <div class="overflow-x-auto max-h-48">
                <table class="w-full text-left text-xs text-slate-700 whitespace-nowrap">
                  <thead class="bg-slate-50 border-b border-slate-100 text-[11px] font-semibold text-slate-500">
                    <tr>
                      <th
                        v-for="h in previewData.headers"
                        :key="h"
                        class="px-3.5 py-2.5 font-mono"
                      >
                        {{ h }}
                      </th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100">
                    <tr
                      v-for="(row, idx) in previewData.sample_rows"
                      :key="idx"
                      class="hover:bg-slate-50/50"
                    >
                      <td
                        v-for="h in previewData.headers"
                        :key="h"
                        class="px-3.5 py-2 font-mono text-slate-600"
                      >
                        {{ row[h] || '-' }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Modal Footer -->
      <div
        class="px-6 py-4 bg-slate-50/80 border-t border-slate-100 flex items-center justify-between shrink-0"
      >
        <button
          v-if="currentStep === 2"
          type="button"
          @click="goToStep1"
          :disabled="isSubmittingImport"
          class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-medium rounded-xl transition cursor-pointer shadow-2xs disabled:opacity-50"
        >
          <ArrowLeft class="w-3.5 h-3.5" />
          <span>Kembali</span>
        </button>
        <button
          v-else
          type="button"
          @click="closeModal"
          :disabled="isLoadingPreview"
          class="px-4 py-2 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-medium rounded-xl transition cursor-pointer shadow-2xs disabled:opacity-50"
        >
          Batal
        </button>

        <div class="flex items-center gap-2">
          <button
            v-if="currentStep === 2"
            type="button"
            @click="submitImport"
            :disabled="!isMappingValid || isSubmittingImport"
            class="inline-flex items-center gap-2 px-5 py-2.5 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 disabled:opacity-50 text-white font-medium text-xs rounded-xl shadow-xs transition cursor-pointer"
          >
            <Loader2 v-if="isSubmittingImport" class="w-3.5 h-3.5 animate-spin" />
            <UploadCloud v-else class="w-3.5 h-3.5" />
            <span>{{ isSubmittingImport ? 'Mengimpor & Menghitung...' : 'Unggah & Proses' }}</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
