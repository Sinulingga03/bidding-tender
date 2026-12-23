<script setup>
import { useForm, Link } from '@inertiajs/vue3';

const props = defineProps({
  vendors: Array,
});

const form = useForm({
  judul: '',
  deskripsi: '',
  fuel_type: 'HSD (B35)',
  volume: 100000,
  unit: 'Liter',
  delivery_point: 'Tanjung Priok Anchorage',
  delivery_method: 'Bunker Barge / STS',
  laycan_start: '',
  laycan_end: '',
  price_includes: 'PPN, PBBKB & Biaya Barging',
  pagu: '',
  pagu_visible: false,
  harga_terbuka: true,
  anti_sniping: true,
  sniping_window_detik: 180,
  extend_detik: 180,
  duration_minutes: 30,
  vendor_ids: props.vendors.map((v) => v.id),
  open_now: true,
});

function submit() {
  form.post(route('tenders.store'));
}
</script>

<template>
  <div class="min-h-screen bg-slate-950 py-8 px-4">
    <div class="max-w-3xl mx-auto">
      <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-amber-400">Buat Tender Bunker Kapal</h1>
        <Link :href="route('tenders.index')" class="text-sm text-slate-400 hover:text-white">&larr; Kembali</Link>
      </div>

      <form @submit.prevent="submit" class="bg-slate-900 border border-slate-800 rounded-xl p-6 space-y-6">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div class="md:col-span-2">
            <label class="block text-sm font-medium text-slate-300 mb-1">Judul Tender</label>
            <input v-model="form.judul" type="text" required class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100" placeholder="Pengadaan Bunker HSD Kapal MV Sillo ..." />
            <div v-if="form.errors.judul" class="text-xs text-red-400 mt-1">{{ form.errors.judul }}</div>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-300 mb-1">Jenis BBM</label>
            <select v-model="form.fuel_type" class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100">
              <option value="HSD (B35)">HSD (B35)</option>
              <option value="MFO 180">MFO 180</option>
              <option value="MGO">MGO</option>
              <option value="HSD Non-Subsidi">HSD Non-Subsidi</option>
            </select>
          </div>

          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="block text-sm font-medium text-slate-300 mb-1">Volume</label>
              <input v-model="form.volume" type="number" step="0.001" required class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100" />
            </div>
            <div>
              <label class="block text-sm font-medium text-slate-300 mb-1">Satuan</label>
              <select v-model="form.unit" class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100">
                <option value="Liter">Liter</option>
                <option value="KL">KL</option>
                <option value="MT">MT</option>
              </select>
            </div>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-300 mb-1">Lokasi Serah (Port / Anchorage)</label>
            <input v-model="form.delivery_point" type="text" required class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100" />
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-300 mb-1">Metode Kirim</label>
            <select v-model="form.delivery_method" class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100">
              <option value="Bunker Barge / STS">Bunker Barge / STS</option>
              <option value="Tank Truck">Tank Truck</option>
              <option value="Ex-Pipe Jetty">Ex-Pipe Jetty</option>
            </select>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-300 mb-1">Laycan Mulai</label>
            <input v-model="form.laycan_start" type="date" class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100" />
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-300 mb-1">Laycan Selesai</label>
            <input v-model="form.laycan_end" type="date" class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100" />
          </div>

          <div class="md:col-span-2">
            <label class="block text-sm font-medium text-slate-300 mb-1">Komponen Harga</label>
            <input v-model="form.price_includes" type="text" class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100" />
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-300 mb-1">Durasi Live Bidding (Menit)</label>
            <input v-model="form.duration_minutes" type="number" min="5" max="1440" required class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100" />
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-300 mb-1">Pagu / HPS Total (Opsional)</label>
            <input v-model="form.pagu" type="number" step="0.01" class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100" />
          </div>

          <div class="md:col-span-2">
            <label class="block text-sm font-medium text-slate-300 mb-1">Deskripsi / Catatan</label>
            <textarea v-model="form.deskripsi" rows="2" class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-lg text-slate-100"></textarea>
          </div>
        </div>

        <div class="border-t border-slate-800 pt-4 space-y-3">
          <div class="flex flex-wrap gap-6">
            <label class="flex items-center gap-2 text-sm text-slate-300">
              <input v-model="form.harga_terbuka" type="checkbox" class="rounded bg-slate-950 border-slate-700 text-amber-500" />
              Reverse Auction (harga terendah tampil realtime)
            </label>
            <label class="flex items-center gap-2 text-sm text-slate-300">
              <input v-model="form.anti_sniping" type="checkbox" class="rounded bg-slate-950 border-slate-700 text-amber-500" />
              Anti-sniping (+3 menit jika bid di 3 menit terakhir)
            </label>
            <label class="flex items-center gap-2 text-sm text-slate-300">
              <input v-model="form.open_now" type="checkbox" class="rounded bg-slate-950 border-slate-700 text-amber-500" />
              Langsung buka sesi bidding sekarang
            </label>
          </div>
        </div>

        <div class="border-t border-slate-800 pt-4">
          <label class="block text-sm font-medium text-slate-300 mb-2">Vendor Diundang ({{ form.vendor_ids.length }})</label>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <label v-for="v in vendors" :key="v.id" class="flex items-center gap-2 p-2 bg-slate-950 border border-slate-800 rounded-lg text-sm text-slate-200">
              <input v-model="form.vendor_ids" :value="v.id" type="checkbox" class="rounded bg-slate-900 border-slate-700 text-amber-500" />
              <span>{{ v.nama }}</span>
            </label>
          </div>
        </div>

        <div class="flex justify-end">
          <button type="submit" :disabled="form.processing" class="px-6 py-2.5 bg-amber-500 hover:bg-amber-600 disabled:opacity-50 text-white font-semibold rounded-lg">
            Simpan & Masuk Room
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
