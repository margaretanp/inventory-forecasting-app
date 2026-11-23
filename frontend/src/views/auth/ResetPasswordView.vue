<script setup>
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../api/axios';

const route = useRoute();
const router = useRouter();

const token = ref(route.query.token || '');
const email = ref(route.query.email || '');
const password = ref('');
const passwordConfirmation = ref('');
const errorMsg = ref('');
const isLoading = ref(false);

const handleReset = async () => {
  errorMsg.value = '';
  isLoading.value = true;
  try {
    await api.post('/reset-password', {
      token: token.value,
      email: email.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
    });
    router.push({ name: 'login' });
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Gagal mereset password.';
  } finally {
    isLoading.value = false;
  }
};
</script>

<template>
  <div class="min-h-screen flex items-center justify-center bg-slate-50 px-4">
    <div class="w-full max-w-md bg-white rounded-xl shadow-sm border border-slate-200 p-8">
      <h1 class="text-xl font-bold text-slate-800 mb-1">Reset Password</h1>
      <p class="text-sm text-slate-500 mb-6">Buat password baru untuk akun Anda.</p>

      <div v-if="errorMsg" class="mb-4 p-3 rounded-lg bg-red-50 text-red-600 text-sm">{{ errorMsg }}</div>

      <form @submit.prevent="handleReset" class="space-y-4">
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Password Baru</label>
          <input
            v-model="password"
            type="password"
            required
            minlength="8"
            class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-500"
          />
        </div>

        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Konfirmasi Password</label>
          <input
            v-model="passwordConfirmation"
            type="password"
            required
            minlength="8"
            class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-500"
          />
        </div>

        <button
          type="submit"
          :disabled="isLoading"
          class="w-full py-2.5 bg-amber-700 hover:bg-amber-800 text-white text-sm font-medium rounded-lg transition disabled:opacity-50"
        >
          {{ isLoading ? 'Menyimpan...' : 'Simpan Password Baru' }}
        </button>
      </form>
    </div>
  </div>
</template>