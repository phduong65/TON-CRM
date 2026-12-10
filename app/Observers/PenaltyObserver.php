<?php

namespace App\Observers;

use App\Models\Penalty;
use App\Services\Integrations\PenaltyWebhookNotifier;

/** Phát hiện thời điểm phiếu phạt "có hiệu lực" (status chuyển sang approved, hoặc tạo thẳng approved). */
class PenaltyObserver
{
    public function __construct(private readonly PenaltyWebhookNotifier $notifier)
    {
    }

    public function created(Penalty $penalty): void
    {
        if ($penalty->status === 'approved') {
            $this->notifier->queue($penalty);
        }
    }

    public function updated(Penalty $penalty): void
    {
        if ($penalty->status === 'approved' && $penalty->wasChanged('status')) {
            $this->notifier->queue($penalty);
        }
    }
}
