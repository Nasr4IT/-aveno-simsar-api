<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ad extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id', 'category_id', 'governorate_id', 'city_id',
        'title', 'slug', 'description', 'price', 'currency',
        'latitude', 'longitude', 'status', 'rejection_reason',
        'reviewed_by', 'reviewed_at', 'published_at',
        'is_featured', 'ad_package_id', 'featured_until',
        'is_negotiable', 'address', 'allow_chat', 'allow_calls', 'hide_phone', 'hide_identity',
    ];

    // The publish-form options. CONTACT_OPTIONS only change how buyers reach
    // the seller, not what the ad says, so editing just those doesn't send
    // the ad back for review.
    // hide_identity: a donation request whose poster stays anonymous (see
    // hidesOwnerFrom()). It changes who is shown, not what the ad says, so
    // it's treated like a contact option.
    public const OPTION_FIELDS = ['is_negotiable', 'address', 'allow_chat', 'allow_calls', 'hide_phone', 'hide_identity'];

    public const CONTACT_OPTIONS = ['allow_chat', 'allow_calls', 'hide_phone', 'hide_identity'];

    public const PUBLIC_STATUSES = ['approved', 'sold'];

    // Same defaults as the migration, so a freshly created model reports
    // them correctly before it is ever re-read from the database.
    protected $attributes = [
        'is_negotiable' => false,
        'allow_chat' => true,
        'allow_calls' => true,
        'hide_phone' => false,
        'hide_identity' => false,
        'kind' => Category::KIND_SALE,
    ];

    protected static function booted(): void
    {
        // The section decides the rules: ads.kind copies the category's kind;
        // only sale ads carry a price / "negotiable"; only donation requests
        // may hide who posted them. Enforced here so the app, the website
        // and the admin panel can't disagree.
        static::saving(function (Ad $ad) {
            if ($ad->isDirty('category_id') || ! $ad->exists) {
                $ad->kind = Category::whereKey($ad->category_id)->value('kind') ?? Category::KIND_SALE;
            }

            if ($ad->kind !== Category::KIND_SALE) {
                $ad->price = null;
                $ad->is_negotiable = false;
            }

            if ($ad->kind !== Category::KIND_DONATION_REQUEST) {
                $ad->hide_identity = false;
            }

            // A phone number identifies its owner, so an anonymous request
            // never shows one — donors reach the requester through the chat.
            if ($ad->hide_identity) {
                $ad->hide_phone = true;
            }
        });
    }

    public function isForSale(): bool
    {
        return $this->kind === Category::KIND_SALE;
    }

    // An anonymous donation request: everyone except its poster and admins
    // sees "صاحب الطلب" instead of the poster — on the ad, in lists and in
    // chats. The poster is never linked to it publicly.
    public function hidesOwnerFrom(?User $viewer): bool
    {
        if (! $this->hide_identity) {
            return false;
        }

        return ! $viewer || ($viewer->id !== $this->user_id && ! $viewer->getRoleNames()->contains('admin'));
    }

    public static function optionRules(bool $partial = false): array
    {
        $prefix = $partial ? ['sometimes'] : [];

        return [
            'is_negotiable' => [...$prefix, 'boolean'],
            'address' => [...$prefix, 'nullable', 'string', 'max:255'],
            'allow_chat' => [...$prefix, 'boolean'],
            'allow_calls' => [...$prefix, 'boolean'],
            'hide_phone' => [...$prefix, 'boolean'],
            'hide_identity' => [...$prefix, 'boolean'],
        ];
    }

    // Who may open this ad's detail page (API GET /ads/{id} and the website):
    // anyone while it's public (approved, or sold — still viewable), and its
    // owner (or an admin) in any status, so the seller can review and edit a
    // pending or rejected ad before it's approved.
    public function isVisibleTo(?User $viewer): bool
    {
        if ($this->isPublic()) {
            return true;
        }

        return $viewer && ($viewer->id === $this->user_id || $viewer->getRoleNames()->contains('admin'));
    }

    // Live: listed in the feed, can be favorited and messaged about.
    public function isLive(): bool
    {
        return $this->status === 'approved' && ! $this->user?->is_banned;
    }

    // Public: anyone can open its page — live, or sold. Ads of a banned
    // seller are hidden from everyone else until the ban is lifted.
    public function isPublic(): bool
    {
        return in_array($this->status, self::PUBLIC_STATUSES, true) && ! $this->user?->is_banned;
    }

    // Whether an admin can take it down (AdRemovalService).
    public function canBeRemoved(): bool
    {
        return in_array($this->status, self::PUBLIC_STATUSES, true);
    }

    public function isOwnedBy(?User $viewer): bool
    {
        return $viewer !== null && $viewer->id === $this->user_id;
    }

    // The seller's phone as shown on the ad: only when they allow calls and
    // haven't hidden their number.
    public function sharesPhone(): bool
    {
        return $this->allow_calls && ! $this->hide_phone;
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_featured' => 'boolean',
            'is_negotiable' => 'boolean',
            'allow_chat' => 'boolean',
            'allow_calls' => 'boolean',
            'hide_phone' => 'boolean',
            'hide_identity' => 'boolean',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
            'featured_until' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function adPackage(): BelongsTo
    {
        return $this->belongsTo(AdPackage::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function images(): HasMany
    {
        return $this->hasMany(AdImage::class)->orderBy('sort_order');
    }

    public function attributeValues(): HasMany
    {
        return $this->hasMany(AdAttributeValue::class);
    }

    public function favoritedBy(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    // Live ads, as the public sees them (the query version of isLive()).
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved')->notFromBannedSellers();
    }

    // The ban is checked when reading, never written to the ads, so lifting
    // it brings every ad back exactly as it was.
    public function scopeNotFromBannedSellers($query)
    {
        return $query->whereNotIn('user_id', fn ($q) => $q->select('id')->from('users')->where('is_banned', true));
    }

    // Hides ads from sellers $viewer has blocked (feed, search, home, similar).
    // A guest or null viewer sees everything. Subquery, so no extra round trip.
    public function scopeNotBlockedBy($query, ?User $viewer)
    {
        if (! $viewer) {
            return $query;
        }

        return $query->whereNotIn('user_id', fn ($q) => $q->select('blocked_id')->from('user_blocks')->where('blocker_id', $viewer->id));
    }

    // "Featured" always means featured *right now*: a paid package ends at
    // featured_until, and from then on the ad is an ordinary listing again
    // everywhere (feed order, home rail, the ⭐ badge) — no cron job needed.
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true)->where('featured_until', '>', now());
    }

    // Currently-featured ads first, then whatever order follows.
    public function scopeFeaturedFirst($query)
    {
        return $query->orderByRaw('CASE WHEN is_featured = 1 AND featured_until > ? THEN 1 ELSE 0 END DESC', [now()]);
    }

    public function isFeaturedNow(): bool
    {
        return (bool) $this->is_featured && $this->featured_until !== null && $this->featured_until->isFuture();
    }

    public function hasPendingFeatureRequest(): bool
    {
        return $this->payments()->where('status', Payment::PENDING)->exists();
    }
}
