<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BidPlaced implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $tenderId,
        public string $vendorAnon,
        public ?float $hargaTotal,
        public ?float $lowestPrice,
        public int $bidCount,
        public string $submittedAt,
        public bool $hargaTerbuka,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("tender.{$this->tenderId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'bid.placed';
    }

    public function broadcastWith(): array
    {
        return [
            'tender_id' => $this->tenderId,
            'vendor_anon' => $this->vendorAnon,
            'harga_total' => $this->hargaTerbuka ? $this->hargaTotal : null,
            'lowest_price' => $this->hargaTerbuka ? $this->lowestPrice : null,
            'bid_count' => $this->bidCount,
            'submitted_at' => $this->submittedAt,
        ];
    }
}
