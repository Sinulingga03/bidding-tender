<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nama');
            $table->string('npwp')->nullable();
            $table->text('alamat')->nullable();
            $table->string('email')->nullable();
            $table->string('telepon')->nullable();
            $table->string('kontak_person')->nullable();
            $table->string('kategori')->nullable();
            $table->string('status_verifikasi')->default('PENDING'); // PENDING|VERIFIED|BLOCKED
            $table->timestamps();
        });

        Schema::create('vendor_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('bidder'); // owner|bidder|viewer
            $table->unique(['vendor_id', 'user_id']);
            $table->timestamps();
        });

        Schema::create('tenders', function (Blueprint $table) {
            $table->id();
            $table->string('kode')->unique();
            $table->string('judul');
            $table->text('deskripsi')->nullable();

            // bunker kapal
            $table->string('fuel_type')->nullable();          // HSD|MFO|MGO|B35
            $table->decimal('volume', 18, 3)->nullable();
            $table->string('unit')->default('Liter');         // Liter|KL|MT
            $table->string('delivery_point')->nullable();     // Port / Anchorage / Jetty
            $table->string('delivery_method')->nullable();    // Bunker Barge/STS|Tank Truck|Ex-Pipe
            $table->date('laycan_start')->nullable();
            $table->date('laycan_end')->nullable();
            $table->string('price_includes')->nullable();     // PPN|PBBKB|Barging

            $table->string('kategori')->default('BARANG');
            $table->string('metode')->default('LELANG_TERBALIK');
            $table->string('tipe_harga')->default('PER_ITEM');
            $table->decimal('pagu', 18, 2)->nullable();
            $table->boolean('pagu_visible')->default(false);
            $table->string('mata_uang', 3)->default('IDR');

            $table->string('status')->default('DRAFT');
            $table->boolean('harga_terbuka')->default(true);  // reverse auction
            $table->boolean('allow_revision')->default(true);
            $table->unsignedTinyInteger('max_revision')->default(99);
            $table->boolean('anti_sniping')->default(true);
            $table->unsignedInteger('sniping_window_detik')->default(300);
            $table->unsignedInteger('extend_detik')->default(300);

            $table->timestamp('bid_start_at')->nullable();
            $table->timestamp('bid_end_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('awarded_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tender_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('no_urut')->default(1);
            $table->string('nama');
            $table->text('spesifikasi')->nullable();
            $table->string('satuan')->default('Liter');
            $table->decimal('qty', 18, 3)->default(0);
            $table->decimal('hpp_satuan', 18, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('tender_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->string('tahap'); // REGISTRASI|AANWIJZING|PENAWARAN|PEMBUKAAN|EVALUASI|PENETAPAN
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->string('keterangan')->nullable();
            $table->timestamps();
        });

        Schema::create('tender_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('INVITED');
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->unique(['tender_id', 'vendor_id']);
            $table->timestamps();
        });

        Schema::create('bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('no_penawaran')->nullable();
            $table->string('status')->default('DRAFT');
            $table->decimal('harga_total', 18, 2)->default(0);
            $table->decimal('harga_terkoreksi', 18, 2)->nullable();
            $table->boolean('is_late')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->string('submitted_ip')->nullable();
            $table->string('user_agent')->nullable();
            $table->text('catatan')->nullable();
            $table->unique(['tender_id', 'vendor_id']);
            $table->timestamps();
        });

        Schema::create('bid_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bid_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tender_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('harga_satuan', 18, 2)->default(0);
            $table->decimal('qty', 18, 3)->default(0);
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->string('merek')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();
            $table->unique(['bid_id', 'tender_item_id']);
        });

        Schema::create('bid_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bid_id')->constrained()->cascadeOnDelete();
            $table->string('jenis')->default('ADMINISTRASI');
            $table->string('path');
            $table->string('original_name');
            $table->unsignedBigInteger('size')->default(0);
            $table->string('sha256', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('bid_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bid_id')->constrained()->cascadeOnDelete();
            $table->decimal('harga_sebelum', 18, 2)->nullable();
            $table->decimal('harga_sesudah', 18, 2)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('alasan')->nullable();
            $table->timestamps();
        });

        Schema::create('clarifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->text('pertanyaan');
            $table->text('jawaban')->nullable();
            $table->boolean('is_public')->default(true);
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bid_id')->constrained()->cascadeOnDelete();
            $table->string('jenis'); // ADMINISTRASI|TEKNIS|HARGA
            $table->decimal('skor', 5, 2)->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('evaluator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('awards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bid_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('harga_kontrak', 18, 2)->nullable();
            $table->string('no_surat')->nullable();
            $table->date('tanggal_surat')->nullable();
            $table->text('alasan')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tender_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tender_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bid_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event');
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->index(['tender_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach ([
            'tender_events', 'awards', 'evaluations', 'clarifications', 'bid_revisions',
            'bid_documents', 'bid_items', 'bids', 'tender_participants',
            'tender_schedules', 'tender_items', 'tenders', 'vendor_users', 'vendors',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
