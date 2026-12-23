<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Award extends Model
{
    protected $fillable = [
        'tender_id', 'bid_id', 'vendor_id', 'harga_kontrak',
        'no_surat', 'tanggal_surat', 'alasan', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'harga_kontrak' => 'decimal:2',
            'tanggal_surat' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function bid(): BelongsTo
    {
        return $this->belongsTo(Bid::class);
    }
}
