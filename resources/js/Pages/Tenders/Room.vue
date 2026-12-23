<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  tender: Object,
  leaderboard: Array,
  lowestPrice: Number,
  myBid: Object,
  events: Array,
  isStaff: Boolean,
});

const page = usePage();
const auth = computed(() => page.props.auth);

const wsConnected = ref(false);
const serverOffsetMs = ref(Date.now() - new Date(props.tender.server_now).getTime());
const nowMs = ref(Date.now() - serverOffsetMs.value);
let timerInterval = null;

const remainingSeconds = computed(() => {
  if (!props.tender.bid_end_at) return 0;
  const endMs = new Date(props.tender.bid_end_at).getTime();
  return Math.max(0, Math.floor((endMs - nowMs.value) / 1000));
});

const countdownText = computed(() => {
  const s = remainingSeconds.value;
  const h = Math.floor(s / 3600);
  const m = Math.floor((s % 3600) / 60);
  const sec = s % 60;
  return [h, m, sec].map((v) => String(v).padStart(2, '0')).join(':');
});

const isOpen = computed(() => props.tender.status === 'BIDDING_OPEN' && remainingSeconds.value > 0);

const myUnitPrice = computed(() => {
  if (!props.myBid || !props.tender.volume) return null;
  return Math.round((props.myBid.harga_total / props.tender.volume) * 100) / 100;
});

const bidForm = useForm({
  harga_satuan: myUnitPrice.value ? String(myUnitPrice.value) : '',
  catatan: '',
});

const estimatedTotal = computed(() => {
  const p = Number(bidForm.harga_satuan || 0);
  const v = Number(props.tender.volume || 0);
  return p > 0 && v > 0 ? p * v : 0;
});

function formatIdr(val) {
  if (val === null || val === undefined) return '—';
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(val);
}

function submitBid() {
  bidForm.post(route('tenders.bids.store', props.tender.id), {
    preserveScroll: true,
    onSuccess: () => {
      bidForm.catatan = '';
    },
  });
}

function controlTender(action, minutes = null) {
  router.post(
    route('tenders.control', props.tender.id),
    { action, minutes },
    { preserveScroll: true }
  );
}

let channel = null;

function syncTimer() {
  nowMs.value = Date.now() - serverOffsetMs.value;
}

function handleVisibility() {
  if (document.visibilityState === 'hidden') {
    if (timerInterval) {
      clearInterval(timerInterval);
      timerInterval = null;
    }
  } else {
    syncTimer();
    if (!timerInterval) {
      timerInterval = setInterval(syncTimer, 1000);
    }
  }
}

onMounted(() => {
  timerInterval = setInterval(syncTimer, 1000);
  document.addEventListener('visibilitychange', handleVisibility);

  if (window.Echo) {
    channel = window.Echo.private(`tender.${props.tender.id}`);
    channel.subscribed(() => {
      wsConnected.value = true;
    });
    const refreshRoom = () => {
      router.reload({
        only: ['tender', 'leaderboard', 'lowestPrice', 'myBid', 'events'],
        preserveScroll: true,
        preserveState: true,
      });
    };
    channel.listen('.bid.placed', refreshRoom);
    channel.listen('.tender.updated', refreshRoom);
  }
});

onUnmounted(() => {
  if (timerInterval) clearInterval(timerInterval);
  document.removeEventListener('visibilitychange', handleVisibility);
  if (window.Echo && channel) {
    window.Echo.leave(`tender.${props.tender.id}`);
  }
});
</script>

<template>
  <div class="min-h-screen bg-slate-950 text-slate-100">
    <nav class="bg-slate-900 border-b border-slate-800">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
        <div class="flex items-center gap-4">
          <Link :href="route('tenders.index')" class="text-sm text-slate-400 hover:text-white">&larr; Daftar Tender</Link>
          <span class="text-slate-600">|</span>
          <span class="font-mono text-amber-400 font-semibold">{{ tender.kode }}</span>
        </div>
        <div class="flex items-center gap-3 text-sm">
          <span class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium" :class="wsConnected ? 'bg-emerald-950 text-emerald-300 border border-emerald-800' : 'bg-slate-800 text-slate-400'">
            <span class="w-2 h-2 rounded-full" :class="wsConnected ? 'bg-emerald-400 animate-pulse' : 'bg-slate-500'"></span>
            {{ wsConnected ? 'WebSocket Live' : 'Connecting...' }}
          </span>
          <span class="text-slate-300">{{ auth.user.name }}</span>
          <Link :href="route('logout')" method="post" as="button" class="text-slate-400 hover:text-white">Logout</Link>
        </div>
      </div>
    </nav>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
      <!-- Header & Timer -->
      <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
        <div>
          <div class="flex items-center gap-3 mb-2">
            <span
              class="px-3 py-1 text-xs font-bold rounded-full"
              :class="{
                'bg-emerald-900 text-emerald-200': tender.status === 'BIDDING_OPEN',
                'bg-amber-900 text-amber-200': tender.status === 'AANWIJZING',
                'bg-red-900 text-red-200': tender.status === 'BIDDING_CLOSED',
                'bg-slate-800 text-slate-300': !['BIDDING_OPEN', 'AANWIJZING', 'BIDDING_CLOSED'].includes(tender.status),
              }"
            >
              {{ tender.status }}
            </span>
            <span class="text-xs text-slate-400">{{ tender.harga_terbuka ? 'Reverse Auction (Terbuka)' : 'Sealed Bid' }}</span>
          </div>
          <h1 class="text-2xl font-bold text-white">{{ tender.judul }}</h1>
          <div class="mt-2 flex flex-wrap gap-x-6 gap-y-1 text-sm text-slate-300">
            <span>BBM: <strong class="text-amber-300">{{ tender.fuel_type }}</strong></span>
            <span>Volume: <strong>{{ Number(tender.volume).toLocaleString('id-ID') }} {{ tender.unit }}</strong></span>
            <span>Lokasi: <strong>{{ tender.delivery_point }}</strong></span>
            <span>Metode: <strong>{{ tender.delivery_method }}</strong></span>
            <span v-if="tender.price_includes">Include: <strong>{{ tender.price_includes }}</strong></span>
          </div>
        </div>

        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-4">
          <div class="bg-slate-950 border border-slate-800 rounded-xl px-5 py-3 text-center">
            <div class="text-xs uppercase tracking-wider text-slate-400">Harga Terendah Saat Ini</div>
            <div class="text-2xl font-bold tabular-nums text-emerald-400 mt-0.5">{{ formatIdr(lowestPrice) }}</div>
          </div>
          <div class="bg-slate-950 border border-slate-800 rounded-xl px-5 py-3 text-center min-w-[160px]">
            <div class="text-xs uppercase tracking-wider text-slate-400">Sisa Waktu</div>
            <div class="text-2xl font-mono font-bold tabular-nums mt-0.5" :class="remainingSeconds <= 180 && isOpen ? 'text-red-400 animate-pulse' : 'text-amber-400'">
              {{ countdownText }}
            </div>
          </div>
        </div>
      </div>

      <!-- Panel Kontrol Moderator -->
      <div v-if="isStaff" class="bg-slate-900 border border-purple-900/50 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="text-sm font-semibold text-purple-300">Kontrol Moderator</div>
        <div class="flex flex-wrap gap-2">
          <button v-if="tender.status !== 'BIDDING_OPEN'" @click="controlTender('open', 30)" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg">
            Buka Sesi (30m)
          </button>
          <button v-if="tender.status === 'BIDDING_OPEN'" @click="controlTender('pause')" class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold rounded-lg">
            Jeda Sesi
          </button>
          <button @click="controlTender('extend', 5)" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-lg">
            +5 Menit
          </button>
          <button v-if="tender.status !== 'BIDDING_CLOSED'" @click="controlTender('close')" class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg">
            Tutup Sesi
          </button>
          <a :href="route('tenders.export', tender.id)" class="px-3 py-1.5 bg-slate-700 hover:bg-slate-600 text-white text-xs font-semibold rounded-lg">
            Export CSV Rekap
          </a>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Kiri: Leaderboard + Log -->
        <div class="lg:col-span-2 space-y-6">
          <div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-800 flex justify-between items-center">
              <h2 class="font-bold text-slate-100">Peringkat Penawaran (Live)</h2>
              <span class="text-xs text-slate-400">{{ leaderboard.length }} penawaran masuk</span>
            </div>
            <div tabindex="0" role="region" aria-label="Peringkat Penawaran Live" class="table-wrapper">
              <table class="leaderboard-table text-sm text-left">
                <thead class="text-slate-400 text-xs uppercase">
                  <tr>
                    <th class="px-6 py-3.5 font-semibold tracking-wider">Rank</th>
                    <th class="px-6 py-3.5 font-semibold tracking-wider">Peserta</th>
                    <th class="px-6 py-3.5 text-right font-semibold tracking-wider">Harga / {{ tender.unit }}</th>
                    <th class="px-6 py-3.5 text-right font-semibold tracking-wider">Harga Total</th>
                    <th class="px-6 py-3.5 text-right font-semibold tracking-wider">Revisi</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="leaderboard.length === 0">
                    <td colspan="5" class="px-6 py-8 text-center text-slate-500">Belum ada penawaran masuk.</td>
                  </tr>
                  <tr
                    v-for="row in leaderboard"
                    :key="row.id"
                    :class="row.is_own ? 'bg-amber-500/10' : 'hover:bg-slate-800/40'"
                    class="transition-colors"
                  >
                    <td data-label="Rank" class="px-6 py-3.5 font-bold">
                      <span class="px-2.5 py-1 rounded-md text-xs font-semibold" :class="row.rank === 1 ? 'bg-emerald-900/80 text-emerald-200 ring-1 ring-emerald-700/50' : 'bg-slate-800 text-slate-300'">
                        #{{ row.rank }}
                      </span>
                    </td>
                    <td data-label="Peserta" class="px-6 py-3.5">
                      <span class="font-medium text-slate-100">{{ row.vendor_name ?? row.vendor_anon }}</span>
                      <span v-if="row.is_own" class="ml-2 text-xs text-amber-400 font-semibold">(Anda)</span>
                    </td>
                    <td data-label="Harga Satuan" class="px-6 py-3.5 text-right font-mono tabular-nums text-slate-200">{{ formatIdr(row.harga_satuan) }}</td>
                    <td data-label="Harga Total" class="px-6 py-3.5 text-right font-mono tabular-nums font-semibold text-emerald-400">{{ formatIdr(row.harga_total) }}</td>
                    <td data-label="Revisi" class="px-6 py-3.5 text-right text-slate-400 tabular-nums">{{ row.revisions_count }}x</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5">
            <h3 class="font-bold text-slate-200 mb-3 text-sm">Log Aktivitas Realtime</h3>
            <div class="space-y-2 max-h-60 overflow-y-auto text-xs">
              <div v-for="ev in events" :key="ev.id" class="activity-log-item flex justify-between items-center py-1.5 border-b border-slate-800/60 text-slate-300">
                <span>
                  <strong class="text-amber-400">{{ ev.event }}</strong>
                  <span v-if="ev.payload?.vendor_anon" class="ml-2">{{ ev.payload.vendor_anon }}</span>
                  <span v-if="ev.payload?.harga_total" class="ml-2 text-emerald-400">{{ formatIdr(ev.payload.harga_total) }}</span>
                  <span v-if="ev.payload?.reason" class="ml-2 text-slate-400">{{ ev.payload.reason }}</span>
                </span>
                <span class="text-slate-500 font-mono">{{ new Date(ev.created_at).toLocaleTimeString('id-ID') }}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Kanan: Form Bid Vendor -->
        <div class="space-y-6">
          <div v-if="!isStaff" class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
            <h2 class="font-bold text-lg text-white mb-1">Kirim Penawaran</h2>
            <p class="text-xs text-slate-400 mb-4">Masukkan harga per {{ tender.unit }} ({{ tender.price_includes }}).</p>

            <div v-if="myBid" class="mb-4 p-3 bg-slate-950 border border-slate-800 rounded-lg text-xs">
              <div class="text-slate-400">Penawaran aktif Anda:</div>
              <div class="text-base font-bold text-amber-400 mt-0.5">{{ formatIdr(myBid.harga_total) }}</div>
              <div class="text-slate-500 mt-0.5">{{ formatIdr(myUnitPrice) }} / {{ tender.unit }}</div>
            </div>

            <form @submit.prevent="submitBid" class="space-y-4">
              <div>
                <label class="block text-sm font-medium text-slate-300 mb-1">Harga Satuan (IDR / {{ tender.unit }})</label>
                <input
                  v-model="bidForm.harga_satuan"
                  type="number"
                  step="0.01"
                  min="1"
                  :disabled="!isOpen || bidForm.processing"
                  required
                  class="w-full px-3 py-2.5 bg-slate-950 border border-slate-700 rounded-lg text-slate-100 font-mono text-lg focus:border-amber-500"
                  placeholder="Contoh: 12500"
                />
                <div v-if="bidForm.errors.harga_satuan" class="text-xs text-red-400 mt-1">{{ bidForm.errors.harga_satuan }}</div>
              </div>

              <div class="p-3 bg-slate-950 rounded-lg border border-slate-800 text-xs flex justify-between">
                <span class="text-slate-400">Estimasi Total ({{ Number(tender.volume).toLocaleString('id-ID') }} {{ tender.unit }}):</span>
                <span class="font-bold text-emerald-400">{{ formatIdr(estimatedTotal) }}</span>
              </div>

              <div>
                <label class="block text-sm font-medium text-slate-300 mb-1">Catatan (Opsional)</label>
                <input
                  v-model="bidForm.catatan"
                  type="text"
                  :disabled="!isOpen || bidForm.processing"
                  class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100 text-sm"
                  placeholder="Keterangan armada/laycan..."
                />
              </div>

              <button
                type="submit"
                :disabled="!isOpen || bidForm.processing"
                class="w-full py-3 bg-gradient-to-r from-amber-500 to-orange-500 hover:from-amber-600 hover:to-orange-600 disabled:opacity-40 disabled:cursor-not-allowed text-white font-bold rounded-xl shadow-lg shadow-amber-500/20 transition"
              >
                {{ isOpen ? (myBid ? 'Update Penawaran Lebih Rendah' : 'Submit Penawaran') : 'Sesi Belum Dibuka / Selesai' }}
              </button>
            </form>
          </div>

          <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5 text-xs text-slate-400 space-y-2">
            <div class="font-semibold text-slate-200">Aturan Live Bidding</div>
            <p>1. Waktu server menjadi acuan mutlak penutupan.</p>
            <p v-if="tender.anti_sniping">2. Anti-sniping aktif: bid di {{ tender.sniping_window_detik }} detik terakhir menambah waktu {{ tender.extend_detik }} detik.</p>
            <p>3. Pada mode reverse auction, revisi harga wajib lebih rendah dari penawaran Anda sebelumnya.</p>
          </div>
        </div>
      </div>
    </main>
  </div>
</template>
