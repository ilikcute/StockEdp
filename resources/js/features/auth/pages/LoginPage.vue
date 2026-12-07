<template>
  <div class="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-10">
    <div class="w-full max-w-md rounded-3xl bg-white p-8 shadow-lg border border-slate-200">
      <div class="mb-6 text-center">
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-indigo-50 border border-indigo-100 text-indigo-700 text-xs font-bold mb-3">
          <span class="w-2 h-2 rounded-full bg-indigo-600" />
          StockEdp · Inventory &amp; WMS
        </div>
        <h2 class="text-2xl sm:text-3xl font-bold text-slate-900 tracking-tight">
          Sistem Inventory EDP
        </h2>
        <p class="mt-1.5 text-sm text-slate-500">
          Masuk ke portal manajemen stok EDP Yogyakarta.
        </p>
      </div>

      <!-- Error Banner -->
      <div
        v-if="authStore.error && !hasValidationErrors"
        class="mb-5 p-3.5 bg-rose-50 border border-rose-200 rounded-2xl text-xs sm:text-sm text-rose-700"
        role="alert"
      >
        {{ authStore.error }}
      </div>

      <form
        class="space-y-5"
        @submit.prevent="handleSubmit"
      >
        <!-- Identity Field -->
        <div>
          <label
            for="login-identity"
            class="block text-sm font-semibold text-slate-700 mb-2"
          >
            Email atau Username
          </label>
          <input
            id="login-identity"
            v-model="form.login"
            type="text"
            autocomplete="username"
            required
            :disabled="authStore.isLoading"
            class="w-full rounded-2xl border bg-slate-50 px-4 py-3 text-sm text-slate-900 placeholder-slate-400 outline-none focus:bg-white focus:ring-2 transition disabled:opacity-60"
            :class="authStore.validationErrors.login
              ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-100'
              : 'border-slate-300 focus:border-indigo-500 focus:ring-indigo-100'"
            placeholder="Masukkan username atau email"
          >
          <p
            v-if="authStore.validationErrors.login"
            class="mt-1.5 text-xs text-rose-600"
          >
            {{ authStore.validationErrors.login[0] }}
          </p>
        </div>

        <!-- Password Field -->
        <div>
          <label
            for="login-password"
            class="block text-sm font-semibold text-slate-700 mb-2"
          >
            Kata Sandi
          </label>
          <div class="relative">
            <input
              id="login-password"
              v-model="form.password"
              :type="showPassword ? 'text' : 'password'"
              autocomplete="current-password"
              required
              :disabled="authStore.isLoading"
              class="w-full rounded-2xl border bg-slate-50 pl-4 pr-11 py-3 text-sm text-slate-900 placeholder-slate-400 outline-none focus:bg-white focus:ring-2 transition disabled:opacity-60"
              :class="authStore.validationErrors.password
                ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-100'
                : 'border-slate-300 focus:border-indigo-500 focus:ring-indigo-100'"
              placeholder="Masukkan kata sandi"
            >
            <button
              type="button"
              class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600 transition cursor-pointer"
              tabindex="-1"
              :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
              @click="showPassword = !showPassword"
            >
              <svg
                v-if="showPassword"
                class="w-5 h-5"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"
                />
              </svg>
              <svg
                v-else
                class="w-5 h-5"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"
                />
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"
                />
              </svg>
            </button>
          </div>
          <p
            v-if="authStore.validationErrors.password"
            class="mt-1.5 text-xs text-rose-600"
          >
            {{ authStore.validationErrors.password[0] }}
          </p>
        </div>

        <button
          type="submit"
          :disabled="authStore.isLoading"
          class="w-full rounded-2xl bg-indigo-600 px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 disabled:opacity-55 disabled:cursor-not-allowed cursor-pointer"
        >
          <span v-if="authStore.isLoading">Memverifikasi...</span>
          <span v-else>Masuk</span>
        </button>
      </form>
    </div>
  </div>
</template>

<script setup>
import { reactive, ref, computed } from 'vue';
import { useAuthStore } from '../stores/use_auth_store.js';
import { useRouter, useRoute } from 'vue-router';

const authStore = useAuthStore();
const router = useRouter();
const route = useRoute();

const showPassword = ref(false);
const form = reactive({
    login: '',
    password: '',
});

const hasValidationErrors = computed(() => {
    return Object.keys(authStore.validationErrors).length > 0;
});

async function handleSubmit() {
    try {
        const success = await authStore.login({
            login: form.login,
            password: form.password,
        });

        if (success) {
            // Redirect ke halaman yang dituju sebelumnya, atau default ke /dashboard
            const redirectPath = route.query.redirect ?? '/dashboard';
            router.push(redirectPath);
        }
    } catch {
        // Error validation dan banner ditangani oleh Store secara otomatis.
    }
}
</script>
