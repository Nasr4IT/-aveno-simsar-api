<?php

namespace App\Http\Resources;

use App\Models\Favorite;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->when($request->routeIs('*.show'), $this->description),
            // sale | donation_request | free_giveaway (the section's kind). Only
            // sale ads have a price; show a "donation" / "free" badge otherwise.
            'kind' => $this->kind ?? 'sale',
            'price' => $this->price !== null ? (float) $this->price : null,
            'currency' => $this->currency,
            'status' => $this->status,
            // Owner (and admins) only — why the ad was rejected. Absent for
            // everyone else; null when the ad isn't rejected.
            'rejection_reason' => $this->when($this->viewerIsOwnerOrAdmin($request), fn () => $this->status === 'rejected' ? $this->rejection_reason : null),
            'is_featured' => $this->resource->isFeaturedNow(),
            'featured_until' => $this->resource->isFeaturedNow() ? $this->featured_until : null,
            'is_negotiable' => (bool) $this->is_negotiable,
            'address' => $this->address,
            'allow_chat' => (bool) $this->allow_chat,
            'allow_calls' => (bool) $this->allow_calls,
            'hide_phone' => (bool) $this->hide_phone,
            'hide_identity' => (bool) $this->hide_identity,
            // Detail only: the seller's phone, when they allow calls and
            // haven't hidden it, and only to a logged-in viewer (so the
            // numbers can't be scraped anonymously). null otherwise.
            'contact_phone' => $this->when($request->routeIs('*.show'), fn () => $this->contactPhoneFor($request)),
            'views_count' => $this->views_count,
            // Only present when the controller eager-loaded them via
            // withCount/loadCount (GET /ads/{id}, /my/ads, /my/ads/stats) —
            // omitted elsewhere rather than silently returning 0, so a
            // missing value in the response can't be misread as "zero".
            'is_favorited' => $this->isFavoritedByViewer($request),
            'favorites_count' => $this->whenCounted('favoritedBy'),
            'conversations_count' => $this->whenCounted('conversations'),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'governorate' => $this->whenLoaded('governorate'),
            'city' => $this->whenLoaded('city'),
            // An anonymous donation request shows a stand-in, not the poster.
            'user' => $this->whenLoaded('user', fn () => $this->resource->hidesOwnerFrom($request->user() ?? auth('sanctum')->user())
                ? UserResource::anonymous()
                : new UserResource($this->user)),
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($i) => [
                'id' => $i->id, 'url' => $i->url, 'is_cover' => $i->is_cover,
            ])),
            'attributes' => $this->whenLoaded('attributeValues', fn () => $this->attributeValues->map(fn ($v) => [
                'key' => $v->attribute->key,
                'label_ar' => $v->attribute->label_ar,
                'value' => $v->value,
            ])),
            'created_at' => $this->created_at,
            'published_at' => $this->published_at,
        ];
    }

    private function viewerIsOwnerOrAdmin(Request $request): bool
    {
        $viewer = $request->user() ?? auth('sanctum')->user();

        return $viewer && ($viewer->id === $this->user_id || $viewer->getRoleNames()->contains('admin'));
    }

    private function contactPhoneFor(Request $request): ?string
    {
        $viewer = $request->user() ?? auth('sanctum')->user();

        if (! $viewer || ! $this->resource->sharesPhone() || ! $this->relationLoaded('user') || ! $this->user || $this->user->trashed()) {
            return null;
        }

        return $this->user->phone;
    }

    // true when the viewer has this ad in their favorites; false for guests.
    // The public ad routes have no auth middleware, so the viewer comes from
    // the Sanctum guard directly. The viewer's favorite ids are loaded once
    // per request (cached on the request) — not one query per ad in a list.
    private function isFavoritedByViewer(Request $request): bool
    {
        $viewer = $request->user() ?? auth('sanctum')->user();

        if (! $viewer) {
            return false;
        }

        $ids = $request->attributes->get('viewer_favorite_ad_ids');

        if ($ids === null) {
            $ids = Favorite::where('user_id', $viewer->id)->pluck('ad_id')->flip()->all();
            $request->attributes->set('viewer_favorite_ad_ids', $ids);
        }

        return isset($ids[$this->id]);
    }
}
