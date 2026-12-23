<?php

namespace App\Http\Controllers;

use App\Events\TenderUpdated;
use App\Models\Bid;
use App\Models\Tender;
use App\Models\TenderEvent;
use App\Models\TenderParticipant;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class TenderController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = Tender::withCount(['participants', 'bids'])
            ->latest('id');

        if (! $user->isStaff()) {
            $vendorId = $user->activeVendorId();
            $query->whereHas('participants', fn ($q) => $q->where('vendor_id', $vendorId));
        }

        return Inertia::render('Tenders/Index', [
            'tenders' => $query->get(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->isStaff(), 403);

        return Inertia::render('Tenders/Create', [
            'vendors' => Vendor::where('status_verifikasi', 'VERIFIED')->orderBy('nama')->get(['id', 'nama', 'email']),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->isStaff(), 403);

        $data = $request->validate([
            'judul' => ['required', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string'],
            'fuel_type' => ['required', 'string', 'max:50'],
            'volume' => ['required', 'numeric', 'min:0.001'],
            'unit' => ['required', 'string', 'max:20'],
            'delivery_point' => ['required', 'string', 'max:255'],
            'delivery_method' => ['required', 'string', 'max:100'],
            'laycan_start' => ['nullable', 'date'],
            'laycan_end' => ['nullable', 'date'],
            'price_includes' => ['nullable', 'string', 'max:255'],
            'pagu' => ['nullable', 'numeric', 'min:0'],
            'pagu_visible' => ['boolean'],
            'harga_terbuka' => ['boolean'],
            'anti_sniping' => ['boolean'],
            'sniping_window_detik' => ['integer', 'min:30', 'max:1800'],
            'extend_detik' => ['integer', 'min:30', 'max:1800'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'vendor_ids' => ['required', 'array', 'min:1'],
            'vendor_ids.*' => ['integer', 'exists:vendors,id'],
            'open_now' => ['boolean'],
        ]);

        $tender = DB::transaction(function () use ($data, $request) {
            $nextNumber = (Tender::withTrashed()->max('id') ?? 0) + 1;
            $kode = sprintf('TND-%s-%04d', now()->format('Y'), $nextNumber);

            $openNow = (bool) ($data['open_now'] ?? false);
            $now = now();

            $tender = Tender::create([
                'kode' => $kode,
                'judul' => $data['judul'],
                'deskripsi' => $data['deskripsi'] ?? null,
                'fuel_type' => $data['fuel_type'],
                'volume' => $data['volume'],
                'unit' => $data['unit'],
                'delivery_point' => $data['delivery_point'],
                'delivery_method' => $data['delivery_method'],
                'laycan_start' => $data['laycan_start'] ?? null,
                'laycan_end' => $data['laycan_end'] ?? null,
                'price_includes' => $data['price_includes'] ?? 'PPN, PBBKB & Barging',
                'kategori' => 'BARANG',
                'metode' => 'LELANG_TERBALIK',
                'tipe_harga' => 'PER_ITEM',
                'pagu' => $data['pagu'] ?? null,
                'pagu_visible' => (bool) ($data['pagu_visible'] ?? false),
                'status' => $openNow ? 'BIDDING_OPEN' : 'PUBLISHED',
                'harga_terbuka' => (bool) ($data['harga_terbuka'] ?? true),
                'allow_revision' => true,
                'max_revision' => 99,
                'anti_sniping' => (bool) ($data['anti_sniping'] ?? true),
                'sniping_window_detik' => $data['sniping_window_detik'] ?? 180,
                'extend_detik' => $data['extend_detik'] ?? 180,
                'bid_start_at' => $openNow ? $now : null,
                'bid_end_at' => $openNow ? $now->copy()->addMinutes((int) $data['duration_minutes']) : null,
                'published_at' => $now,
                'created_by' => $request->user()->id,
            ]);

            $tender->items()->create([
                'no_urut' => 1,
                'nama' => "{$data['fuel_type']} Bunker ({$data['delivery_point']})",
                'spesifikasi' => $data['delivery_method'],
                'satuan' => $data['unit'],
                'qty' => $data['volume'],
                'hpp_satuan' => ($data['pagu'] ?? null) ? round($data['pagu'] / max(1, (float) $data['volume']), 2) : null,
            ]);

            foreach ($data['vendor_ids'] as $vendorId) {
                TenderParticipant::create([
                    'tender_id' => $tender->id,
                    'vendor_id' => $vendorId,
                    'status' => 'REGISTERED',
                    'invited_at' => $now,
                    'registered_at' => $now,
                ]);
            }

            TenderEvent::create([
                'tender_id' => $tender->id,
                'actor_id' => $request->user()->id,
                'event' => $openNow ? 'tender.opened' : 'tender.published',
                'payload' => ['duration_minutes' => $data['duration_minutes']],
            ]);

            return $tender;
        });

        return redirect()->route('tenders.room', $tender);
    }

    public function room(Request $request, Tender $tender)
    {
        $user = $request->user();
        $isStaff = $user->isStaff();
        $vendorId = $user->activeVendorId();

        if (! $isStaff) {
            $invited = $tender->participants()
                ->where('vendor_id', $vendorId)
                ->whereIn('status', ['INVITED', 'REGISTERED'])
                ->exists();
            abort_unless($invited, 403, 'Anda tidak terdaftar pada tender ini.');
        }

        $tender->load(['items', 'participants.vendor']);

        $bidsQuery = Bid::with(['vendor', 'revisions'])
            ->where('tender_id', $tender->id)
            ->where('is_late', false)
            ->orderBy('harga_total');

        $allBids = $bidsQuery->get();
        $lowestPrice = $allBids->min('harga_total');

        $leaderboard = $allBids->values()->map(function (Bid $bid, int $idx) use ($tender, $isStaff, $vendorId) {
            $isOwn = $vendorId && $bid->vendor_id === $vendorId;
            return [
                'id' => $bid->id,
                'rank' => $idx + 1,
                'vendor_anon' => Tender::anonCode($tender->id, $bid->vendor_id),
                'vendor_name' => ($isStaff || $isOwn) ? $bid->vendor->nama : null,
                'is_own' => $isOwn,
                'harga_total' => ($tender->harga_terbuka || $isStaff || $isOwn) ? (float) $bid->harga_total : null,
                'harga_satuan' => ($tender->harga_terbuka || $isStaff || $isOwn) && $tender->volume > 0
                    ? round((float) $bid->harga_total / (float) $tender->volume, 2)
                    : null,
                'revisions_count' => $bid->revisions->count(),
                'submitted_at' => optional($bid->submitted_at)->toIso8601String(),
            ];
        });

        $myBid = $vendorId ? $allBids->firstWhere('vendor_id', $vendorId) : null;

        $events = TenderEvent::where('tender_id', $tender->id)
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'event' => $e->event,
                'payload' => $e->payload,
                'created_at' => $e->created_at->toIso8601String(),
            ]);

        return Inertia::render('Tenders/Room', [
            'tender' => [
                'id' => $tender->id,
                'kode' => $tender->kode,
                'judul' => $tender->judul,
                'deskripsi' => $tender->deskripsi,
                'fuel_type' => $tender->fuel_type,
                'volume' => (float) $tender->volume,
                'unit' => $tender->unit,
                'delivery_point' => $tender->delivery_point,
                'delivery_method' => $tender->delivery_method,
                'laycan_start' => optional($tender->laycan_start)->format('Y-m-d'),
                'laycan_end' => optional($tender->laycan_end)->format('Y-m-d'),
                'price_includes' => $tender->price_includes,
                'pagu' => ($isStaff || $tender->pagu_visible) ? (float) $tender->pagu : null,
                'status' => $tender->status,
                'harga_terbuka' => $tender->harga_terbuka,
                'anti_sniping' => $tender->anti_sniping,
                'sniping_window_detik' => $tender->sniping_window_detik,
                'extend_detik' => $tender->extend_detik,
                'bid_start_at' => optional($tender->bid_start_at)->toIso8601String(),
                'bid_end_at' => optional($tender->bid_end_at)->toIso8601String(),
                'server_now' => now()->toIso8601String(),
                'items' => $tender->items,
            ],
            'leaderboard' => $leaderboard,
            'lowestPrice' => ($tender->harga_terbuka || $isStaff) && $lowestPrice !== null ? (float) $lowestPrice : null,
            'myBid' => $myBid ? [
                'id' => $myBid->id,
                'no_penawaran' => $myBid->no_penawaran,
                'harga_total' => (float) $myBid->harga_total,
                'submitted_at' => optional($myBid->submitted_at)->toIso8601String(),
            ] : null,
            'events' => $events,
            'isStaff' => $isStaff,
        ]);
    }

    public function control(Request $request, Tender $tender)
    {
        abort_unless($request->user()->isStaff(), 403);

        $data = $request->validate([
            'action' => ['required', 'in:open,pause,extend,close'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:120'],
        ]);

        DB::transaction(function () use ($tender, $data, $request) {
            $locked = Tender::whereKey($tender->id)->lockForUpdate()->firstOrFail();

            switch ($data['action']) {
                case 'open':
                    $minutes = (int) ($data['minutes'] ?? 30);
                    $locked->status = 'BIDDING_OPEN';
                    $locked->bid_start_at = $locked->bid_start_at ?? now();
                    if (! $locked->bid_end_at || now()->gte($locked->bid_end_at)) {
                        $locked->bid_end_at = now()->addMinutes($minutes);
                    }
                    $reason = 'Sesi bidding dibuka oleh moderator';
                    break;
                case 'pause':
                    $locked->status = 'AANWIJZING';
                    $reason = 'Sesi bidding dijeda oleh moderator';
                    break;
                case 'extend':
                    $minutes = (int) ($data['minutes'] ?? 5);
                    $base = ($locked->bid_end_at && $locked->bid_end_at->gt(now()))
                        ? $locked->bid_end_at
                        : now();
                    $locked->bid_end_at = $base->copy()->addMinutes($minutes);
                    $locked->status = 'BIDDING_OPEN';
                    $reason = "Waktu diperpanjang +{$minutes} menit oleh moderator";
                    break;
                case 'close':
                    $locked->status = 'BIDDING_CLOSED';
                    $locked->bid_end_at = now();
                    $reason = 'Sesi bidding ditutup oleh moderator';
                    break;
            }

            $locked->save();

            TenderEvent::create([
                'tender_id' => $locked->id,
                'actor_id' => $request->user()->id,
                'event' => 'tender.' . $data['action'],
                'payload' => ['reason' => $reason, 'bid_end_at' => optional($locked->bid_end_at)->toIso8601String()],
            ]);

            broadcast(new TenderUpdated(
                tenderId: $locked->id,
                status: $locked->status,
                bidEndAt: optional($locked->bid_end_at)->toIso8601String(),
                reason: $reason,
            ));
        });

        return back();
    }

    public function exportCsv(Request $request, Tender $tender)
    {
        abort_unless($request->user()->isStaff(), 403);

        $bids = Bid::with(['vendor', 'revisions'])
            ->where('tender_id', $tender->id)
            ->orderBy('harga_total')
            ->get();

        $filename = "{$tender->kode}-rekap-bidding.csv";
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        return response()->stream(function () use ($tender, $bids) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Kode Tender', $tender->kode, 'Judul', $tender->judul]);
            fputcsv($out, ['Fuel Type', $tender->fuel_type, 'Volume', "{$tender->volume} {$tender->unit}"]);
            fputcsv($out, ['Delivery Point', $tender->delivery_point, 'Metode', $tender->delivery_method]);
            fputcsv($out, []);
            fputcsv($out, ['Peringkat', 'Vendor', 'No Penawaran', 'Harga Satuan', 'Harga Total', 'Jumlah Revisi', 'Terlambat', 'Waktu Submit']);

            foreach ($bids->values() as $idx => $bid) {
                $unitPrice = $tender->volume > 0 ? round((float) $bid->harga_total / (float) $tender->volume, 2) : 0;
                fputcsv($out, [
                    $idx + 1,
                    $bid->vendor->nama,
                    $bid->no_penawaran,
                    $unitPrice,
                    $bid->harga_total,
                    $bid->revisions->count(),
                    $bid->is_late ? 'YA' : 'TIDAK',
                    optional($bid->submitted_at)->format('Y-m-d H:i:s'),
                ]);
            }
            fclose($out);
        }, 200, $headers);
    }
}
