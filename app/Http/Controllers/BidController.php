<?php

namespace App\Http\Controllers;

use App\Events\BidPlaced;
use App\Events\TenderUpdated;
use App\Models\Bid;
use App\Models\BidItem;
use App\Models\BidRevision;
use App\Models\Tender;
use App\Models\TenderEvent;
use App\Models\TenderParticipant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BidController extends Controller
{
    public function store(Request $request, Tender $tender)
    {
        $user = $request->user();
        $vendorId = $user->activeVendorId();

        if (! $vendorId) {
            throw ValidationException::withMessages([
                'harga_satuan' => 'Akun Anda tidak terhubung ke vendor manapun.',
            ]);
        }

        $data = $request->validate([
            'harga_satuan' => ['required', 'numeric', 'min:1'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($tender, $vendorId, $user, $data, $request) {
            $lockedTender = Tender::with('items')->whereKey($tender->id)->lockForUpdate()->firstOrFail();

            $isParticipant = TenderParticipant::where('tender_id', $lockedTender->id)
                ->where('vendor_id', $vendorId)
                ->whereIn('status', ['INVITED', 'REGISTERED'])
                ->exists();

            if (! $isParticipant) {
                throw ValidationException::withMessages([
                    'harga_satuan' => 'Vendor tidak terdaftar pada tender ini.',
                ]);
            }

            if ($lockedTender->status !== 'BIDDING_OPEN') {
                throw ValidationException::withMessages([
                    'harga_satuan' => 'Sesi bidding sedang tidak dibuka.',
                ]);
            }

            $now = now();
            $isLate = $lockedTender->bid_end_at !== null && $now->gt($lockedTender->bid_end_at);

            $qty = (float) ($lockedTender->volume ?: 1);
            $hargaSatuan = round((float) $data['harga_satuan'], 2);
            $hargaTotal = round($hargaSatuan * $qty, 2);

            if ($isLate) {
                Bid::updateOrCreate(
                    ['tender_id' => $lockedTender->id, 'vendor_id' => $vendorId],
                    [
                        'no_penawaran' => sprintf('BID-%d-%d', $lockedTender->id, $vendorId),
                        'status' => 'DISQUALIFIED',
                        'harga_total' => $hargaTotal,
                        'is_late' => true,
                        'submitted_at' => $now,
                        'submitted_ip' => $request->ip(),
                        'user_agent' => substr((string) $request->userAgent(), 0, 255),
                        'catatan' => $data['catatan'] ?? null,
                    ]
                );

                TenderEvent::create([
                    'tender_id' => $lockedTender->id,
                    'actor_id' => $user->id,
                    'event' => 'bid.late',
                    'payload' => ['vendor_anon' => Tender::anonCode($lockedTender->id, $vendorId)],
                ]);

                throw ValidationException::withMessages([
                    'harga_satuan' => 'Waktu bidding sudah berakhir (penawaran dicatat sebagai terlambat).',
                ]);
            }

            $existing = Bid::where('tender_id', $lockedTender->id)
                ->where('vendor_id', $vendorId)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! $lockedTender->allow_revision) {
                    throw ValidationException::withMessages([
                        'harga_satuan' => 'Revisi penawaran tidak diizinkan.',
                    ]);
                }

                $oldPrice = (float) $existing->harga_total;
                if ($lockedTender->harga_terbuka && $hargaTotal >= $oldPrice) {
                    throw ValidationException::withMessages([
                        'harga_satuan' => 'Pada reverse auction, penawaran baru harus lebih rendah dari penawaran Anda sebelumnya.',
                    ]);
                }

                $existing->update([
                    'status' => 'SUBMITTED',
                    'harga_total' => $hargaTotal,
                    'is_late' => false,
                    'submitted_at' => $now,
                    'submitted_ip' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 255),
                    'catatan' => $data['catatan'] ?? $existing->catatan,
                ]);

                BidRevision::create([
                    'bid_id' => $existing->id,
                    'harga_sebelum' => $oldPrice,
                    'harga_sesudah' => $hargaTotal,
                    'actor_id' => $user->id,
                    'alasan' => 'Revisi live bidding',
                ]);

                $bid = $existing;
            } else {
                $bid = Bid::create([
                    'tender_id' => $lockedTender->id,
                    'vendor_id' => $vendorId,
                    'no_penawaran' => sprintf('BID-%s-%04d-%03d', $now->format('Y'), $lockedTender->id, $vendorId),
                    'status' => 'SUBMITTED',
                    'harga_total' => $hargaTotal,
                    'is_late' => false,
                    'submitted_at' => $now,
                    'submitted_ip' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 255),
                    'catatan' => $data['catatan'] ?? null,
                ]);
            }

            if ($firstItem = $lockedTender->items->first()) {
                BidItem::updateOrCreate(
                    ['bid_id' => $bid->id, 'tender_item_id' => $firstItem->id],
                    [
                        'harga_satuan' => $hargaSatuan,
                        'qty' => $qty,
                        'subtotal' => $hargaTotal,
                    ]
                );
            }

            // Anti-sniping check
            $extended = false;
            if ($lockedTender->anti_sniping && $lockedTender->bid_end_at) {
                $secondsLeft = $now->diffInSeconds($lockedTender->bid_end_at, false);
                if ($secondsLeft >= 0 && $secondsLeft <= $lockedTender->sniping_window_detik) {
                    $lockedTender->bid_end_at = $lockedTender->bid_end_at->copy()->addSeconds($lockedTender->extend_detik);
                    $lockedTender->save();
                    $extended = true;
                }
            }

            $vendorAnon = Tender::anonCode($lockedTender->id, $vendorId);
            $lowest = (float) Bid::where('tender_id', $lockedTender->id)->where('is_late', false)->min('harga_total');
            $bidCount = Bid::where('tender_id', $lockedTender->id)->where('is_late', false)->count();

            TenderEvent::create([
                'tender_id' => $lockedTender->id,
                'bid_id' => $bid->id,
                'actor_id' => $user->id,
                'event' => 'bid.placed',
                'payload' => [
                    'vendor_anon' => $vendorAnon,
                    'harga_total' => $lockedTender->harga_terbuka ? $hargaTotal : null,
                ],
            ]);

            broadcast(new BidPlaced(
                tenderId: $lockedTender->id,
                vendorAnon: $vendorAnon,
                hargaTotal: $hargaTotal,
                lowestPrice: $lowest,
                bidCount: $bidCount,
                submittedAt: $now->toIso8601String(),
                hargaTerbuka: (bool) $lockedTender->harga_terbuka,
            ));

            if ($extended) {
                TenderEvent::create([
                    'tender_id' => $lockedTender->id,
                    'actor_id' => $user->id,
                    'event' => 'tender.extended',
                    'payload' => [
                        'reason' => "Anti-sniping: waktu otomatis ditambah {$lockedTender->extend_detik} detik",
                        'bid_end_at' => $lockedTender->bid_end_at->toIso8601String(),
                    ],
                ]);

                broadcast(new TenderUpdated(
                    tenderId: $lockedTender->id,
                    status: $lockedTender->status,
                    bidEndAt: $lockedTender->bid_end_at->toIso8601String(),
                    reason: "Anti-sniping: waktu ditambah {$lockedTender->extend_detik} detik",
                ));
            }
        });

        return back();
    }
}
