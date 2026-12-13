<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserBlockService;
use Illuminate\Http\Request;

// Block / unblock another user. What blocking does: App\Services\UserBlockService.
// See docs/API_CONTRACT.md § Blocking.
class BlockController extends Controller
{
    public function __construct(private UserBlockService $blocks) {}

    // GET /api/my/blocked-users — newest block first, for the "Blocked users" screen.
    public function index(Request $request)
    {
        $users = $request->user()->blockedUsers()->orderByPivot('created_at', 'desc')->paginate(50);
        $users->getCollection()->each(fn ($u) => $u->setAttribute('is_blocked', true));

        return UserResource::collection($users);
    }

    // POST /api/users/{user}/block — idempotent.
    public function store(Request $request, User $user)
    {
        $this->blocks->block($request->user(), $user);

        return response()->json(['data' => ['user_id' => $user->id, 'is_blocked' => true]]);
    }

    // DELETE /api/users/{user}/block — idempotent.
    public function destroy(Request $request, User $user)
    {
        $this->blocks->unblock($request->user(), $user);

        return response()->json(['data' => ['user_id' => $user->id, 'is_blocked' => false]]);
    }
}
