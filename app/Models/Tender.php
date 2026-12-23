<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tender extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'kode', 'judul', 'deskripsi',
        'fuel_type', 'volume', 'unit', 'delivery_point', 'delivery_method',
        'laycan_start', 'laycan_end', 'price_includes',
        'kategori', 'metode', 'tipe_harga', 'pagu', 'pagu_visible', 'mata_uang',
        'status', 'harga_terbuka', 'allow_revision', 'max_revision',
        'anti_sniping', 'sniping_window_detik', 'extend_detik',
        'bid_start_at', 'bid_end_at', 'published_at', 'awarded_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'volume' => 'decimal:3',
            'pagu' => 'decimal:2',
            'pagu_visible' => 'boolean',
            'harga_terbuka' => 'boolean',
            'allow_revision' => 'boolean',
            'anti_sniping' => 'boolean',
            'laycan_start' => 'date',
            'laycan_end' => 'date',
            'bid_start_at' => 'datetime',
            'bid_end_at' => 'datetime',
            'published_at' => 'datetime',
            'awarded_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TenderItem::class)->orderBy('no_urut');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(TenderSchedule::class)->orderBy('start_at');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(TenderParticipant::class);
    }

    public function bids(): HasMany
    {
        return $this->hasMany(Bid::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(TenderEvent::class)->latest('id');
    }

    public function award(): HasMany
    {
        return $this->hasMany(Award::class);
    }

    public function isBiddingOpen(): bool
    {
        return $this->status === 'BIDDING_OPEN'
            && ($this->bid_end_at === null || now()->lte($this->bid_end_at));
    }

    public static function anonCode(int $tenderId, int $vendorId): string
    {
        return 'V-' . strtoupper(substr(hash('sha256', "t{$tenderId}:v{$vendorId}"), 0, 5));
    }
}
