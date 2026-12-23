<script setup>
import { ref, watch, onMounted } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { SignIn, useAuth } from '@clerk/vue';

const clerkConfigured = Boolean(
  import.meta.env.VITE_CLERK_PUBLISHABLE_KEY &&
  !import.meta.env.VITE_CLERK_PUBLISHABLE_KEY.startsWith('pk_test_placeholder')
);

const { isSignedIn, getToken } = clerkConfigured ? useAuth() : { isSignedIn: ref(false), getToken: null };
const syncing = ref(false);
const clerkError = ref('');

async function syncClerkSession() {
  if (!clerkConfigured || !isSignedIn.value || syncing.value) return;
  syncing.value = true;
  clerkError.value = '';
  try {
    const token = await getToken.value();
    if (!token) {
      syncing.value = false;
      return;
    }
    const res = await window.axios.post(route('login.clerk'), { token });
    if (res.data?.redirect) {
      router.visit(res.data.redirect);
    }
  } catch (err) {
    clerkError.value = err.response?.data?.error || 'Gagal menyinkronkan sesi Clerk.';
    syncing.value = false;
  }
}

onMounted(() => {
  if (clerkConfigured && isSignedIn.value) {
    syncClerkSession();
  }
});

if (clerkConfigured) {
  watch(isSignedIn, (signedIn) => {
    if (signedIn) syncClerkSession();
  });
}

const form = useForm({
  email: '',
  password: '',
  remember: false,
});

function submit() {
  form.post(route('login.post'));
}
</script>

<template>
  <main class="min-h-screen flex items-center justify-center px-4 py-8 bg-slate-950 text-slate-100">
    <div class="w-full max-w-md">
      <div class="bg-slate-900/90 backdrop-blur-sm border border-slate-700/80 rounded-2xl shadow-2xl p-8">
        <div class="text-center mb-6">
          <h1 class="text-3xl font-bold text-amber-400 tracking-tight mb-1.5">Tender Bidding</h1>
          <p class="text-slate-300 text-sm">Live Reverse Auction System</p>
        </div>

        <div v-if="clerkError" role="alert" class="mb-4 p-3 bg-red-950/80 border border-red-700 rounded-lg text-xs text-red-200 flex items-start gap-2">
          <span aria-hidden="true" class="shrink-0 font-bold">!</span>
          <span>{{ clerkError }}</span>
        </div>

        <div v-if="syncing" class="py-12 text-center text-slate-200 text-sm" role="status" aria-live="polite">
          Menyinkronkan sesi Clerk...
        </div>

        <div v-else-if="clerkConfigured" class="flex justify-center">
          <SignIn
            :routing="'hash'"
            :appearance="{
              variables: {
                colorPrimary: '#f59e0b',
                colorBackground: '#0f172a',
                colorText: '#f1f5f9',
                colorTextSecondary: '#cbd5e1',
                colorInputBackground: '#020617',
                colorInputText: '#f8fafc',
                colorDanger: '#f87171',
                borderRadius: '0.5rem',
              },
            }"
          />
        </div>

        <div v-else class="space-y-5">
          <div class="p-3 bg-amber-950/60 border border-amber-700/80 rounded-lg text-xs text-amber-100 flex items-start gap-2">
            <span aria-hidden="true" class="shrink-0 font-bold text-amber-400">i</span>
            <span>
              Clerk belum dikonfigurasi: isi <code class="font-mono text-amber-300">VITE_CLERK_PUBLISHABLE_KEY</code> &amp; <code class="font-mono text-amber-300">CLERK_SECRET_KEY</code> di <code class="font-mono text-amber-300">.env</code> lalu jalankan <code class="font-mono text-amber-300">npm run build</code>.
            </span>
          </div>

          <form @submit.prevent="submit" class="space-y-5">
            <div>
              <label for="email" class="block text-sm font-medium text-slate-200 mb-2">Email</label>
              <input
                id="email"
                v-model="form.email"
                type="email"
                autocomplete="username"
                spellcheck="false"
                required
                autofocus
                :aria-invalid="Boolean(form.errors.email)"
                :aria-describedby="form.errors.email ? 'email-error' : undefined"
                class="w-full px-4 py-3 bg-slate-950 border border-slate-600 rounded-lg text-slate-100 placeholder-slate-400 focus:border-amber-400 transition"
                placeholder="user@example.com"
              />
              <div v-if="form.errors.email" id="email-error" role="alert" class="mt-2 text-sm text-red-300 flex items-center gap-1.5">
                <span aria-hidden="true">✕</span>
                <span>{{ form.errors.email }}</span>
              </div>
            </div>

            <div>
              <label for="password" class="block text-sm font-medium text-slate-200 mb-2">Password</label>
              <input
                id="password"
                v-model="form.password"
                type="password"
                autocomplete="current-password"
                required
                :aria-invalid="Boolean(form.errors.password)"
                :aria-describedby="form.errors.password ? 'password-error' : undefined"
                class="w-full px-4 py-3 bg-slate-950 border border-slate-600 rounded-lg text-slate-100 placeholder-slate-400 focus:border-amber-400 transition"
                placeholder="••••••••"
              />
              <div v-if="form.errors.password" id="password-error" role="alert" class="mt-2 text-sm text-red-300 flex items-center gap-1.5">
                <span aria-hidden="true">✕</span>
                <span>{{ form.errors.password }}</span>
              </div>
            </div>

            <div class="flex items-center">
              <input
                id="remember"
                v-model="form.remember"
                type="checkbox"
                class="w-4 h-4 bg-slate-950 border-slate-500 rounded accent-amber-500"
              />
              <label for="remember" class="ml-2 text-sm text-slate-200">Ingat saya</label>
            </div>

            <button
              type="submit"
              :disabled="form.processing"
              class="w-full py-3 px-4 bg-amber-500 hover:bg-amber-400 disabled:opacity-50 disabled:cursor-not-allowed text-slate-950 font-semibold rounded-lg shadow-lg shadow-amber-500/20 transition cursor-pointer"
            >
              <span v-if="form.processing">Memproses...</span>
              <span v-else>Masuk</span>
            </button>
          </form>
        </div>
      </div>
    </div>
  </main>
</template>
