<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversation extends Model
{
    protected $fillable = ['ad_id', 'buyer_id', 'seller_id', 'last_message_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function ad(): BelongsTo
    {
        // withTrashed (here and on buyer/seller): the chat history survives
        // the ad being deleted or either side deleting their account.
        return $this->belongsTo(Ad::class)->withTrashed();
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id')->withTrashed();
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id')->withTrashed();
    }

    public function messages(): HasMany
    {
        // id as tie-breaker: two messages in the same second keep send order.
        return $this->hasMany(Message::class)->orderBy('created_at')->orderBy('id');
    }

    // The newest message — the preview line in the chat list.
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany('id');
    }

    // $user's conversations (as buyer or seller), minus the ones with
    // people $user has blocked — blocking clears them out of the chat list.
    public function scopeVisibleTo($query, User $user)
    {
        $blocked = fn ($q) => $q->select('blocked_id')->from('user_blocks')->where('blocker_id', $user->id);

        return $query->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('buyer_id', $user->id)->whereNotIn('seller_id', $blocked))
            ->orWhere(fn ($w) => $w->where('seller_id', $user->id)->whereNotIn('buyer_id', $blocked)));
    }

    // The seller of an anonymous donation request (Ad::hidesOwnerFrom) is
    // shown as "صاحب الطلب" to the other side — the donor talks to them
    // without learning who they are.
    public function hidesSellerFrom(?User $viewer): bool
    {
        return (bool) $this->ad?->hidesOwnerFrom($viewer);
    }

    // The name $viewer sees for $participant in this conversation.
    public function nameShownTo(User $participant, ?User $viewer): string
    {
        return $participant->id === $this->seller_id && $this->hidesSellerFrom($viewer)
            ? User::anonymousName()
            : $participant->name;
    }

    // The participant who isn't $userId.
    public function otherParticipant(int $userId): ?User
    {
        return $this->buyer_id === $userId ? $this->seller : $this->buyer;
    }
}
