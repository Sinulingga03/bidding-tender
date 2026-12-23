<?php

use App\Models\TenderParticipant;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('tender.{tenderId}', function ($user, int $tenderId) {
    if ($user->isStaff()) {
        return true;
    }

    $vendorId = $user->activeVendorId();
    if (! $vendorId) {
        return false;
    }

    return TenderParticipant::where('tender_id', $tenderId)
        ->where('vendor_id', $vendorId)
        ->whereIn('status', ['INVITED', 'REGISTERED'])
        ->exists();
});
