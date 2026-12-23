<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenderItem extends Model
{
    protected $fillable = [
        'tender_id', 'no_urut', 'nama', 'spesifikasi', 'satuan', 'qty', 'hpp_satuan',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'hpp_satuan' => 'decimal:2',
        ];
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }
}
