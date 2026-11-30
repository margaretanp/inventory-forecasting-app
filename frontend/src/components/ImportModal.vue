<script setup>
import { ref } from 'vue'
import { UploadCloud, X, FileText, CheckCircle2, AlertCircle } from 'lucide-vue-next'
import api from '../api/axios'

const props = defineProps({
  isOpen: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['close', 'imported'])

const fileInput = ref(null)
const isDragging = ref(false)
const selectedFile = ref(null)
const replaceExisting = ref(true)
const isLoading = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const triggerFileInput = () => {
  fileInput.value?.click()
}

const handleFileSelect = (event) => {
  const file = event.target.files?.[0]
  if (file) {
    selectedFile.value = file
    errorMessage.value = ''
  }
}

const handleDrop = (event) => {
  isDragging.value = false
  const file = event.dataTransfer?.files?.[0]
  if (file && (file.name.endsWith('.csv') || file.name.endsWith('.xlsx') || file.name.endsWith('.txt'))) {
    selectedFile.value = file
    errorMessage.value = ''
  } else {
    errorMessage.value = 'Hanya file CSV atau Excel yang didukung.'
  }
}

const submitImport = async () => {
  if (!selectedFile.value) {
    errorMessage.value = 'Silakan pilih file CSV terlebih dahulu.'
    return
  }

  isLoading.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const formData = new FormData()
    formData.append('file', selectedFile.value)
    formData.append('replace_existing', replaceExisting.value ? '1' : '0')

    const res = await api.post('/dashboard/import', formData, {
      headers: {
        'Content-Type': 'multipart/form-data',
      },
    })

    successMessage.value = res.data?.message || 'Data inventaris berhasil diimpor!'
    setTimeout(() => {
      emit('imported')
      emit('close')
      selectedFile.value = null
      successMessage.value = ''
    }, 1200)
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Gagal mengimpor file. Pastikan format CSV sesuai.'
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <div
    v-if="isOpen"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-sm transition-opacity"
  >
    <div class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-7 shadow-2xl border border-[#EFECE6] transform transition-all animate-in fade-in zoom-in-95 duration-200">
      
      <!-- Modal Header -->
      <div class="flex items-center justify-between pb-4 border-b border-[#F0ECE1] mb-5">
        <div class="flex items-center gap-3">
          <div class="w-10 h-10 rounded-2xl bg-[#FDF0EB] border border-[#F6DCD2] flex items-center justify-center text-[#C85A32]">
            <UploadCloud class="w-5 h-5" />
          </div>
          <div>
            <h3 class="font-bold text-base sm:text-lg text-[#2C2623]">Import Data Inventaris</h3>
            <p class="text-xs text-gray-500 font-medium">Unggah berkas CSV / Excel untuk memuat data master & historis</p>
          </div>
        </div>
        <button
          type="button"
          @click="$emit('close')"
          class="w-8 h-8 rounded-full flex items-center justify-center text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors"
        >
          <X class="w-4 h-4" />
        </button>
      </div>

      <!-- Drag & Drop Zone -->
      <div
        @dragover.prevent="isDragging = true"
        @dragleave.prevent="isDragging = false"
        @drop.prevent="handleDrop"
        :class="[
          'border-2 border-dashed rounded-2xl p-6 text-center transition-all cursor-pointer mb-4',
          isDragging ? 'border-[#C85A32] bg-[#FDF0EB]/60' : 'border-[#E8E4DC] hover:border-[#C85A32] bg-[#FAF7F2]'
        ]"
        @click="triggerFileInput"
      >
        <input
          ref="fileInput"
          type="file"
          accept=".csv,.xlsx,.txt"
          class="hidden"
          @change="handleFileSelect"
        />

        <div v-if="!selectedFile" class="flex flex-col items-center">
          <div class="w-12 h-12 rounded-full bg-[#FDF0EB] flex items-center justify-center text-[#C85A32] mb-3">
            <UploadCloud class="w-6 h-6" />
          </div>
          <p class="text-sm font-semibold text-[#2C2623] mb-1">Klik untuk pilih file atau tarik ke sini</p>
          <p class="text-xs text-gray-500">Format yang didukung: .csv, .xlsx (Maks 5MB)</p>
        </div>

        <div v-else class="flex items-center justify-between bg-white p-3 rounded-xl border border-[#E8E4DC] shadow-sm">
          <div class="flex items-center gap-3">
            <FileText class="w-6 h-6 text-[#C85A32]" />
            <div class="text-left">
              <p class="text-xs font-bold text-[#2C2623] truncate max-w-[220px]">{{ selectedFile.name }}</p>
              <p class="text-[10px] text-gray-400">{{ (selectedFile.size / 1024).toFixed(1) }} KB</p>
            </div>
          </div>
          <button
            type="button"
            @click.stop="selectedFile = null"
            class="text-gray-400 hover:text-rose-500 text-xs font-semibold px-2 py-1"
          >
            Ganti
          </button>
        </div>
      </div>

      <!-- Options -->
      <div class="bg-[#FAF7F2] rounded-xl p-3.5 mb-4 flex items-center justify-between text-xs border border-[#EFECE6]">
        <div>
          <span class="font-semibold text-[#2C2623]">Timpa data yang sudah ada</span>
          <p class="text-[10px] text-gray-500">Perbarui data stok dan mutasi dengan data dari berkas baru</p>
        </div>
        <input
          type="checkbox"
          v-model="replaceExisting"
          class="w-4 h-4 rounded text-[#C85A32] focus:ring-[#C85A32] border-gray-300 cursor-pointer"
        />
      </div>

      <!-- Feedback Alerts -->
      <div v-if="errorMessage" class="flex items-center gap-2 p-3 rounded-xl bg-rose-50 border border-rose-100 text-rose-700 text-xs mb-4">
        <AlertCircle class="w-4 h-4 shrink-0" />
        <span>{{ errorMessage }}</span>
      </div>

      <div v-if="successMessage" class="flex items-center gap-2 p-3 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-700 text-xs mb-4">
        <CheckCircle2 class="w-4 h-4 shrink-0" />
        <span>{{ successMessage }}</span>
      </div>

      <!-- Actions -->
      <div class="flex items-center justify-end gap-3 pt-2">
        <button
          type="button"
          @click="$emit('close')"
          class="px-5 py-2.5 rounded-xl text-xs font-semibold text-gray-600 hover:bg-gray-100 transition-colors"
        >
          Batal
        </button>
        <button
          type="button"
          @click="submitImport"
          :disabled="!selectedFile || isLoading"
          class="flex items-center gap-2 bg-[#C85A32] hover:bg-[#B34E2A] disabled:opacity-50 text-white px-6 py-2.5 rounded-xl font-semibold text-xs shadow-sm transition-all active:scale-95"
        >
          <UploadCloud class="w-4 h-4" />
          <span>{{ isLoading ? 'Mengunggah...' : 'Unggah & Proses' }}</span>
        </button>
      </div>

    </div>
  </div>
</template>
