<script setup>
import { ref } from 'vue';
import api from '../../api/axios';

const email = ref('');
const successMsg = ref('');
const errorMsg = ref('');
const isLoading = ref(false);

const handleSubmit = async () => {
  successMsg.value = '';
  errorMsg.value = '';
  isLoading.value = true;
  try {
    const res = await api.post('/forgot-password', { email: email.value });
    successMsg.value = res.data.message;
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Gagal mengirim tautan reset password.';
  } finally {
    isLoading.value = false;
  }
};
</script>

<template>
  <div class="min-h-screen flex items-center justify-center bg-slate-50 px-4">
    <div class="w-full max-w-md bg-white rounded-xl shadow-sm border border-slate-200 p-8">
      <h1 class="text-xl font-bold text-slate-800 mb-1">Lupa Password</h1>
      <p class="text-sm text-slate-500 mb-6">Masukkan email Anda untuk menerima tautan reset password.</p>

      <div v-if="successMsg" class="mb-4 p-3 rounded-lg bg-green-50 text-green-700 text-sm">{{ successMsg }}</div>
      <div v-if="errorMsg" class="mb-4 p-3 rounded-lg bg-red-50 text-red-600 text-sm">{{ errorMsg }}</div>

      <form @submit.prevent="handleSubmit" class="space-y-4">
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
          <input
            v-model="email"
            type="email"
            required
            placeholder="admin@sweetbrew.id"
            class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-500"
          />
        </div>

        <button
          type="submit"
          :disabled="isLoading"
          class="w-full py-2.5 bg-amber-700 hover:bg-amber-800 text-white text-sm font-medium rounded-lg transition disabled:opacity-50"
        >
          {{ isLoading ? 'Mengirim...' : 'Kirim Tautan Reset' }}
        </button>
      </form>

      <div class="mt-4 text-center">
        <router-link to="/login" class="text-xs text-slate-600 hover:underline">Kembali ke Login</router-link>
      </div>
    </div>
  </div>
</template>