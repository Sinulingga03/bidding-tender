<?php

namespace Database\Seeders;

use App\Models\Tender;
use App\Models\TenderEvent;
use App\Models\TenderParticipant;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $moderator = User::updateOrCreate(
            ['email' => 'moderator@sillo.local'],
            [
                'name' => 'Moderator Procurement',
                'password' => Hash::make('password123'),
                'role' => 'moderator',
                'is_active' => true,
            ]
        );

        $vendorsData = [
            ['nama' => 'PT Samudra Energi Marine', 'email' => 'vendor1@sillo.local', 'pic' => 'Budi Santoso'],
            ['nama' => 'PT Nusantara Bunker Line', 'email' => 'vendor2@sillo.local', 'pic' => 'Andi Wijaya'],
            ['nama' => 'PT Bahari Prima Fuel', 'email' => 'vendor3@sillo.local', 'pic' => 'Siti Rahma'],
        ];

        $vendorIds = [];
        foreach ($vendorsData as $idx => $v) {
            $user = User::updateOrCreate(
                ['email' => $v['email']],
                [
                    'name' => $v['pic'],
                    'password' => Hash::make('password123'),
                    'role' => 'vendor',
                    'is_active' => true,
                ]
            );

            $vendor = Vendor::updateOrCreate(
                ['email' => $v['email']],
                [
                    'user_id' => $user->id,
                    'nama' => $v['nama'],
                    'kontak_person' => $v['pic'],
                    'kategori' => 'Bunker BBM',
                    'status_verifikasi' => 'VERIFIED',
                ]
            );

            $user->update(['vendor_id' => $vendor->id]);
            $vendorIds[] = $vendor->id;
        }

        $tender = Tender::updateOrCreate(
            ['kode' => 'TND-2026-0001'],
            [
                'judul' => 'Pengadaan Bunker HSD (B35) Kapal MV Sillo Pratama',
                'deskripsi' => 'Live reverse auction pengadaan BBM kapal bunker.',
                'fuel_type' => 'HSD (B35)',
                'volume' => 100000,
                'unit' => 'Liter',
                'delivery_point' => 'Tanjung Priok Anchorage',
                'delivery_method' => 'Bunker Barge / STS',
                'laycan_start' => now()->addDays(2),
                'laycan_end' => now()->addDays(4),
                'price_includes' => 'PPN, PBBKB & Biaya Barging',
                'kategori' => 'BARANG',
                'metode' => 'LELANG_TERBALIK',
                'tipe_harga' => 'PER_ITEM',
                'pagu' => 1450000000,
                'pagu_visible' => false,
                'status' => 'BIDDING_OPEN',
                'harga_terbuka' => true,
                'allow_revision' => true,
                'max_revision' => 99,
                'anti_sniping' => true,
                'sniping_window_detik' => 180,
                'extend_detik' => 180,
                'bid_start_at' => now(),
                'bid_end_at' => now()->addMinutes(45),
                'published_at' => now(),
                'created_by' => $moderator->id,
            ]
        );

        $tender->items()->firstOrCreate(
            ['no_urut' => 1],
            [
                'nama' => 'HSD (B35) Bunker (Tanjung Priok Anchorage)',
                'spesifikasi' => 'Bunker Barge / STS',
                'satuan' => 'Liter',
                'qty' => 100000,
                'hpp_satuan' => 14500,
            ]
        );

        foreach ($vendorIds as $vid) {
            TenderParticipant::updateOrCreate(
                ['tender_id' => $tender->id, 'vendor_id' => $vid],
                ['status' => 'REGISTERED', 'invited_at' => now(), 'registered_at' => now()]
            );
        }

        if ($tender->events()->count() === 0) {
            TenderEvent::create([
                'tender_id' => $tender->id,
                'actor_id' => $moderator->id,
                'event' => 'tender.opened',
                'payload' => ['reason' => 'Sesi demo dibuka oleh seeder'],
            ]);
        }
    }
}
