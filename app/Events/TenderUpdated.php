<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TenderUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $tenderId,
        public string $status,
        public ?string $bidEndAt,
        public string $reason,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("tender.{$this->tenderId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'tender.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'tender_id' => $this->tenderId,
            'status' => $this->status,
            'bid_end_at' => $this->bidEndAt,
            'reason' => $this->reason,
        ];
    }
}
