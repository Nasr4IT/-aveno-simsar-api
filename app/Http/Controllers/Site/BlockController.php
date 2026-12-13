<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserBlockService;
use Illuminate\Http\Request;

// Mirrors Api\BlockController. The blocked-users list lives on the profile page.
class BlockController extends Controller
{
    public function __construct(private UserBlockService $blocks) {}

    public function store(Request $request, User $user)
    {
        $this->blocks->block($request->user(), $user);

        return back()->with('status', __('تم حظر :name. لن ترى إعلاناته ورسائله بعد الآن.', ['name' => $user->name]));
    }

    public function destroy(Request $request, User $user)
    {
        $this->blocks->unblock($request->user(), $user);

        return back()->with('status', __('ألغيت حظر :name.', ['name' => $user->name]));
    }
}
