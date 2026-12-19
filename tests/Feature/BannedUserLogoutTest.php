<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// A ban ends a website login that is already open, on the very next request
// (App\Http\Middleware\LogOutBannedUsers). App tokens are revoked by the ban
// itself — see AdminModerationTest.
class BannedUserLogoutTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    // A real login through the form, then a ban behind the user's back.
    private function logInThenGetBanned(array $extra = []): void
    {
        $this->post(route('site.login'), ['phone' => $this->user->phone, 'password' => 'password', ...$extra])->assertRedirect();
        $this->assertAuthenticatedAs($this->user);

        User::whereKey($this->user->id)->update(['is_banned' => true]);
        $this->nextRequest();
    }

    // The guard caches the user between requests in a test; real ones don't.
    private function nextRequest(): void
    {
        auth()->forgetGuards();
    }

    public function test_the_next_page_logs_them_out_and_says_why(): void
    {
        $this->logInThenGetBanned();

        $this->get(route('site.my.ads'))->assertRedirect(route('site.login'));
        $this->assertGuest();
        $this->get(route('site.login'))->assertOk()->assertSee('تم إيقاف هذا الحساب.');

        $this->nextRequest();
        $this->get(route('site.home'))->assertOk();
        $this->assertGuest();
    }

    public function test_they_cannot_send_a_message(): void
    {
        $ad = Ad::factory()->create();
        $conversation = Conversation::create(['ad_id' => $ad->id, 'buyer_id' => $this->user->id, 'seller_id' => $ad->user_id]);
        $this->logInThenGetBanned();

        $this->post(route('site.messages.send', $conversation), ['body' => 'مرحبا'])->assertRedirect(route('site.login'));

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_the_open_chat_page_stops_receiving_messages(): void
    {
        $ad = Ad::factory()->create();
        $conversation = Conversation::create(['ad_id' => $ad->id, 'buyer_id' => $this->user->id, 'seller_id' => $ad->user_id]);
        $this->logInThenGetBanned();

        $this->getJson(route('site.messages.poll', $conversation))->assertForbidden()->assertJsonMissingPath('messages');
    }

    public function test_remember_me_does_not_log_them_back_in(): void
    {
        $this->logInThenGetBanned(['remember' => '1']);
        $before = $this->user->fresh()->remember_token;

        $this->get(route('site.home'))->assertRedirect(route('site.login'));

        $this->assertNotSame($before, $this->user->fresh()->remember_token);
    }

    public function test_the_website_login_cannot_be_used_on_the_api_either(): void
    {
        $this->logInThenGetBanned();

        $this->withHeader('Referer', config('app.url'))->getJson('/api/my/ads')->assertForbidden();
    }

    public function test_users_who_are_not_banned_stay_logged_in(): void
    {
        $this->post(route('site.login'), ['phone' => $this->user->phone, 'password' => 'password']);
        $this->nextRequest();

        $this->get(route('site.my.ads'))->assertOk();
        $this->assertAuthenticatedAs($this->user);
    }
}
