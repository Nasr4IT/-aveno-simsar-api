<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Blocking another user — one set of rules for the app (API) and the website.
//
// When A blocks B:
//   - A no longer sees B's ads in the feed, search, home page or "similar ads";
//   - A's conversation list no longer shows chats with B;
//   - neither of them can start a chat, send a message or leave a rating
//     to the other (in both directions, so B can't keep harassing A);
//   - B is not told. A can unblock at any time from the blocked-users list.
// Reporting stays separate (Report) — blocking is the user's own shield,
// reporting is what brings in the admin.
class UserBlockService
{
    public function block(User $blocker, User $target): void
    {
        if ($blocker->id === $target->id) {
            throw ValidationException::withMessages(['user' => __('لا يمكنك حظر نفسك.')]);
        }

        DB::table('user_blocks')->insertOrIgnore([
            'blocker_id' => $blocker->id,
            'blocked_id' => $target->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function unblock(User $blocker, User $target): void
    {
        DB::table('user_blocks')->where('blocker_id', $blocker->id)->where('blocked_id', $target->id)->delete();
    }

    public function hasBlocked(?User $blocker, User|int $target): bool
    {
        if (! $blocker) {
            return false;
        }

        return DB::table('user_blocks')
            ->where('blocker_id', $blocker->id)
            ->where('blocked_id', $target instanceof User ? $target->id : $target)
            ->exists();
    }

    // Either of the two blocked the other — no messages or ratings between them.
    public function isBlockedBetween(User|int $a, User|int $b): bool
    {
        $a = $a instanceof User ? $a->id : $a;
        $b = $b instanceof User ? $b->id : $b;

        return DB::table('user_blocks')
            ->where(fn ($q) => $q->where('blocker_id', $a)->where('blocked_id', $b))
            ->orWhere(fn ($q) => $q->where('blocker_id', $b)->where('blocked_id', $a))
            ->exists();
    }

    // Everyone $user is in a block with, either direction (id list).
    public function blockedEitherWayIds(User $user): array
    {
        return DB::table('user_blocks')->where('blocker_id', $user->id)->pluck('blocked_id')
            ->merge(DB::table('user_blocks')->where('blocked_id', $user->id)->pluck('blocker_id'))
            ->unique()->values()->all();
    }
}
