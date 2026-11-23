<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import api from '../../api/axios';

const router = useRouter();
const email = ref('');
const password = ref('');
const errorMsg = ref('');
const isLoading = ref(false);

const handleLogin = async () => {
  errorMsg.value = '';
  isLoading.value = true;
  try {
    const res = await api.post('/login', {
      email: email.value,
      password: password.value,
    });
    localStorage.setItem('token', res.data.data.token);
    localStorage.setItem('user', JSON.stringify(res.data.data.user));
    router.push({ name: 'dashboard' });
  } catch (err) {
    errorMsg.value = err.response?.data?.message || 'Login gagal. Periksa email dan password Anda.';
  } finally {
    isLoading.value = false;
  }
};
</script>

<template>
  <div class="min-h-screen flex items-center justify-center bg-slate-50 px-4">
    <div class="w-full max-w-md bg-white rounded-xl shadow-sm border border-slate-200 p-8">
      <div class="mb-6 text-center">
        <h1 class="text-2xl font-bold text-amber-800">SweetBrew</h1>
        <p class="text-sm text-slate-500 mt-1">Masuk ke sistem Inventory & Forecasting</p>
      </div>

      <div v-if="errorMsg" class="mb-4 p-3 rounded-lg bg-red-50 text-red-600 text-sm">
        {{ errorMsg }}
      </div>

      <form @submit.prevent="handleLogin" class="space-y-4">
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

        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Password</label>
          <input
            v-model="password"
            type="password"
            required
            placeholder="••••••••"
            class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-500"
          />
        </div>

        <div class="text-right">
          <router-link to="/forgot-password" class="text-xs text-amber-700 hover:underline">
            Lupa password?
          </router-link>
        </div>

        <button
          type="submit"
          :disabled="isLoading"
          class="w-full py-2.5 bg-amber-700 hover:bg-amber-800 text-white text-sm font-medium rounded-lg transition disabled:opacity-50"
        >
          {{ isLoading ? 'Memproses...' : 'Masuk' }}
        </button>
      </form>
    </div>
  </div>
</template>