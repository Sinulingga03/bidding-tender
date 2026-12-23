<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const auth = computed(() => page.props.auth);

defineProps({
  tenders: Array,
});
</script>

<template>
  <div class="min-h-screen bg-slate-950">
    <nav class="bg-slate-900 border-b border-slate-800">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
          <div class="flex items-center">
            <h1 class="text-xl font-bold text-amber-400">Tender Bidding</h1>
          </div>
          <div class="flex items-center space-x-4">
            <span class="text-slate-300">{{ auth.user.name }}</span>
            <span class="px-2 py-1 text-xs font-semibold rounded-full" :class="auth.user.is_staff ? 'bg-purple-900 text-purple-200' : 'bg-blue-900 text-blue-200'">
              {{ auth.user.role }}
            </span>
            <Link :href="route('logout')" method="post" as="button" class="px-4 py-2 text-sm text-slate-300 hover:text-white">Logout</Link>
          </div>
        </div>
      </div>
    </nav>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
      <div class="flex justify-between items-center mb-6">
        <h2 class="text-2xl font-bold text-slate-100">Daftar Tender</h2>
        <Link
          v-if="auth.user.is_staff"
          :href="route('tenders.create')"
          class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white font-semibold rounded-lg shadow transition"
        >
          + Buat Tender Baru
        </Link>
      </div>

      <div v-if="tenders.length === 0" class="text-center py-12 text-slate-400">
        <p>Belum ada tender aktif.</p>
      </div>

      <div v-else class="grid gap-4">
        <Link
          v-for="tender in tenders"
          :key="tender.id"
          :href="route('tenders.room', tender.id)"
          class="bg-slate-900 border border-slate-800 hover:border-amber-500/50 rounded-xl p-6 transition group"
        >
          <div class="flex justify-between items-start mb-3">
            <div>
              <h3 class="text-lg font-bold text-slate-100 group-hover:text-amber-400 transition">{{ tender.judul }}</h3>
              <p class="text-sm text-slate-400">{{ tender.kode }}</p>
            </div>
            <span
              class="px-3 py-1 text-xs font-semibold rounded-full"
              :class="{
                'bg-green-900 text-green-200': tender.status === 'BIDDING_OPEN',
                'bg-yellow-900 text-yellow-200': tender.status === 'PUBLISHED',
                'bg-red-900 text-red-200': tender.status === 'BIDDING_CLOSED',
                'bg-slate-700 text-slate-300': !['BIDDING_OPEN', 'PUBLISHED', 'BIDDING_CLOSED'].includes(tender.status),
              }"
            >
              {{ tender.status }}
            </span>
          </div>
          <p class="text-slate-300 text-sm mb-3">{{ tender.deskripsi }}</p>
          <div class="flex gap-4 text-xs text-slate-400">
            <span>{{ tender.participants_count }} peserta</span>
            <span>{{ tender.bids_count }} penawaran</span>
          </div>
        </Link>
      </div>
    </main>
  </div>
</template>
