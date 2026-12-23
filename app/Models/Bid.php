<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bid extends Model
{
    protected $fillable = [
        'tender_id', 'vendor_id', 'no_penawaran', 'status',
        'harga_total', 'harga_terkoreksi', 'is_late',
        'submitted_at', 'submitted_ip', 'user_agent', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'harga_total' => 'decimal:2',
            'harga_terkoreksi' => 'decimal:2',
            'is_late' => 'boolean',
            'submitted_at' => 'datetime',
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

    public function items(): HasMany
    {
        return $this->hasMany(BidItem::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(BidRevision::class)->latest('id');
    }
}
