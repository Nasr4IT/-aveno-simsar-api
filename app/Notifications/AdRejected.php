<?php

namespace App\Notifications;

use App\Models\Ad;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

class AdRejected extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    // true: an admin took down an ad that was already live (AdRemovalService).
    // Same type, so the app needs no change — only the wording differs. A
    // default here (not a promoted property) keeps older queued jobs valid.
    private bool $removed = false;

    public function __construct(private readonly Ad $ad, bool $removed = false)
    {
        $this->removed = $removed;
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'ad_rejected',
            'ad_id' => $this->ad->id,
            'title' => $this->ad->title,
            'reason' => $this->ad->rejection_reason,
            'removed' => $this->removed,
            'message' => ($this->removed ? 'أزالت الإدارة إعلانك' : 'تم رفض إعلانك')." \"{$this->ad->title}\": {$this->ad->rejection_reason}",
        ];
    }
}
