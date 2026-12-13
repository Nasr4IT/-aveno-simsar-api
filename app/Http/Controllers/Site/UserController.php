<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\RatingService;
use App\Services\UserBlockService;

// A seller's public profile: what a buyer sees about the person behind an
// ad — name, rating (with the per-star breakdown), their live listings, and
// the ratings others left. Same rules as the API's GET /users/{id}.
class UserController extends Controller
{
    public function show(User $user, RatingService $ratings)
    {
        abort_if($user->is_banned, 404);

        return view('site.users.show', [
            'user' => $user,
            'summary' => $ratings->summary($user),
            // Anonymous donation requests never appear on (or count toward) a profile.
            'soldCount' => $user->ads()->where('status', 'sold')->where('hide_identity', false)->count(),
            'ads' => $user->ads()->approved()->where('hide_identity', false)->with(['images', 'city'])->latest()->paginate(12, ['*'], 'ads'),
            'ratings' => $user->ratingsReceived()->with('raterUser')->latest()->paginate(10, ['*'], 'ratings'),
            'iBlocked' => app(UserBlockService::class)->hasBlocked(auth()->user(), $user),
            'blockedEitherWay' => auth()->check() && app(UserBlockService::class)->isBlockedBetween(auth()->user(), $user),
        ]);
    }
}
