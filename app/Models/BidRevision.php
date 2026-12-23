<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BidRevision extends Model
{
    protected $fillable = [
        'bid_id', 'harga_sebelum', 'harga_sesudah', 'actor_id', 'alasan',
    ];

    protected function casts(): array
    {
        return [
            'harga_sebelum' => 'decimal:2',
            'harga_sesudah' => 'decimal:2',
        ];
    }

    public function bid(): BelongsTo
    {
        return $this->belongsTo(Bid::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
