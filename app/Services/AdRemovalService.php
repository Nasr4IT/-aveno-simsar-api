<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\Report;
use App\Models\User;
use App\Notifications\AdRejected;
use Illuminate\Support\Facades\DB;

/**
 * An admin takes down an ad the public can already see (live or sold) — from
 * the ads list or from a report. The ad becomes "rejected" with the admin's
 * reason, so the seller sees why and can fix and resubmit it for review.
 * Open reports about the ad are closed with it: they've been dealt with.
 */
class AdRemovalService
{
    public function __construct(private PushNotificationService $push) {}

    public function remove(Ad $ad, User $admin, string $reason): void
    {
        abort_unless($ad->canBeRemoved(), 422, __('يمكن إزالة الإعلانات المنشورة أو المباعة فقط.'));

        DB::transaction(function () use ($ad, $admin, $reason) {
            $ad->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            Report::where('reportable_type', Ad::class)
                ->where('reportable_id', $ad->id)
                ->where('status', 'pending')
                ->update(['status' => 'resolved', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
        });

        $ad->user->notify(new AdRejected($ad, removed: true));
        // Push goes to the seller's phone — Arabic regardless of the admin's language.
        $this->push->sendToUser($ad->user, 'أزالت الإدارة إعلانك', $ad->title, ['type' => 'ad_rejected', 'ad_id' => $ad->id]);
    }
}
