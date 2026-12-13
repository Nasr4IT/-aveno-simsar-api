<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Blocking another user (Apple requires it for apps with user content).
// Rules: App\Services\UserBlockService — the blocker stops seeing the other
// person's ads and chats, and neither can message or rate the other.
class UserBlockTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private User $troll;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->me = User::factory()->create();
        $this->troll = User::factory()->create();
    }

    private function block(): void
    {
        Sanctum::actingAs($this->me);
        $this->postJson("/api/users/{$this->troll->id}/block")->assertOk()->assertJsonPath('data.is_blocked', true);
    }

    public function test_block_and_unblock_are_idempotent_and_listed(): void
    {
        $this->block();
        $this->postJson("/api/users/{$this->troll->id}/block")->assertOk();
        $this->assertDatabaseCount('user_blocks', 1);

        $this->getJson('/api/my/blocked-users')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->troll->id)
            ->assertJsonPath('data.0.is_blocked', true)
            ->assertJsonMissingPath('data.0.phone');

        $this->getJson("/api/users/{$this->troll->id}")->assertJsonPath('data.is_blocked', true);

        $this->deleteJson("/api/users/{$this->troll->id}/block")->assertOk()->assertJsonPath('data.is_blocked', false);
        $this->deleteJson("/api/users/{$this->troll->id}/block")->assertOk();
        $this->assertDatabaseCount('user_blocks', 0);
        $this->getJson("/api/users/{$this->troll->id}")->assertJsonPath('data.is_blocked', false);
    }

    public function test_you_cannot_block_yourself_and_guests_cannot_block(): void
    {
        $this->postJson("/api/users/{$this->troll->id}/block")->assertUnauthorized();

        Sanctum::actingAs($this->me);
        $this->postJson("/api/users/{$this->me->id}/block")->assertUnprocessable();
    }

    public function test_the_blocked_sellers_ads_leave_the_blockers_feed_only(): void
    {
        $theirs = Ad::factory()->create(['user_id' => $this->troll->id, 'status' => 'approved', 'title' => 'Troll sofa']);
        $other = Ad::factory()->create(['status' => 'approved', 'title' => 'Nice sofa', 'category_id' => $theirs->category_id, 'price' => $theirs->price]);

        $this->block();

        $ids = collect($this->getJson('/api/ads')->assertOk()->json('data'))->pluck('id');
        $this->assertNotContains($theirs->id, $ids);
        $this->assertContains($other->id, $ids);

        $this->assertNotContains($theirs->id, collect($this->getJson("/api/ads/{$other->id}/similar")->json('data'))->pluck('id'));

        // Search too.
        $this->assertSame([], $this->getJson('/api/ads?q=Troll')->json('data'));

        // Guests and the blocked person themselves still see everything.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/ads?q=Troll')->assertJsonCount(1, 'data');
    }

    public function test_neither_side_can_message_the_other(): void
    {
        $myAd = Ad::factory()->create(['user_id' => $this->me->id, 'status' => 'approved']);
        $theirAd = Ad::factory()->create(['user_id' => $this->troll->id, 'status' => 'approved']);
        $chat = Conversation::create(['ad_id' => $myAd->id, 'buyer_id' => $this->troll->id, 'seller_id' => $this->me->id, 'last_message_at' => now()]);

        $this->block();

        // Me → them.
        $this->postJson("/api/ads/{$theirAd->id}/conversations")->assertForbidden();
        $this->postJson("/api/conversations/{$chat->id}/messages", ['body' => 'hi'])->assertForbidden();

        // Them → me: the thread they already had is read-only.
        Sanctum::actingAs($this->troll);
        $this->postJson("/api/conversations/{$chat->id}/messages", ['body' => 'hello?'])->assertForbidden();
        $this->postJson("/api/ads/{$myAd->id}/conversations")->assertForbidden();
        $this->getJson('/api/conversations')->assertJsonPath('data.0.id', $chat->id)->assertJsonPath('data.0.is_blocked', true);

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_the_blockers_chat_list_hides_the_blocked_persons_chats(): void
    {
        $myAd = Ad::factory()->create(['user_id' => $this->me->id, 'status' => 'approved']);
        $friend = User::factory()->create();
        $hidden = Conversation::create(['ad_id' => $myAd->id, 'buyer_id' => $this->troll->id, 'seller_id' => $this->me->id, 'last_message_at' => now()]);
        $kept = Conversation::create(['ad_id' => $myAd->id, 'buyer_id' => $friend->id, 'seller_id' => $this->me->id, 'last_message_at' => now()]);

        $this->block();

        $list = $this->getJson('/api/conversations')->assertOk()->json('data');
        $this->assertSame([$kept->id], array_column($list, 'id'));
        $this->assertFalse($list[0]['is_blocked']);

        // Unblocking brings it back.
        $this->deleteJson("/api/users/{$this->troll->id}/block");
        $this->assertCount(2, $this->getJson('/api/conversations')->json('data'));
        $this->assertNotNull($hidden->fresh());
    }

    public function test_neither_side_can_rate_the_other(): void
    {
        $this->block();
        $this->postJson("/api/users/{$this->troll->id}/ratings", ['score' => 1])->assertForbidden();

        Sanctum::actingAs($this->troll);
        $this->postJson("/api/users/{$this->me->id}/ratings", ['score' => 1])->assertForbidden();
        $this->assertDatabaseCount('ratings', 0);
    }

    // --- Website ---------------------------------------------------------

    public function test_the_website_blocks_hides_and_unblocks(): void
    {
        $theirs = Ad::factory()->create(['user_id' => $this->troll->id, 'status' => 'approved', 'title' => 'Troll sofa']);

        $this->actingAs($this->me)->post(route('site.users.block', $this->troll))->assertRedirect()->assertSessionHas('status');
        $this->assertDatabaseHas('user_blocks', ['blocker_id' => $this->me->id, 'blocked_id' => $this->troll->id]);

        $this->get('/explore')->assertOk()->assertDontSee('Troll sofa');
        $this->get('/')->assertOk()->assertDontSee('Troll sofa');
        $this->get(route('site.ads.show', $theirs))->assertOk()->assertDontSee(route('site.ads.message', $theirs), false);
        $this->get(route('site.profile'))->assertOk()->assertSee($this->troll->name)->assertSee(route('site.users.unblock', $this->troll), false);
        $this->get(route('site.users.show', $this->troll))->assertOk()
            ->assertSee(route('site.users.unblock', $this->troll), false)
            ->assertDontSee(route('site.users.rate', $this->troll), false);

        $this->post(route('site.ads.message', $theirs))->assertSessionHasErrors('message');
        $this->assertDatabaseCount('conversations', 0);

        $this->post(route('site.users.unblock', $this->troll))->assertRedirect();
        $this->get('/explore')->assertSee('Troll sofa');
    }

    public function test_the_website_chat_is_read_only_for_a_blocked_pair(): void
    {
        $myAd = Ad::factory()->create(['user_id' => $this->me->id, 'status' => 'approved']);
        $chat = Conversation::create(['ad_id' => $myAd->id, 'buyer_id' => $this->troll->id, 'seller_id' => $this->me->id, 'last_message_at' => now()]);
        $this->block();

        $this->actingAs($this->troll)->get(route('site.messages.show', $chat))->assertOk()
            ->assertSee(__('لا يمكنك مراسلة هذا المستخدم.'))
            ->assertDontSee('name="body"', false);
        $this->post(route('site.messages.send', $chat), ['body' => 'hello?'])->assertSessionHasErrors('body');
        $this->assertDatabaseCount('messages', 0);

        $this->actingAs($this->me)->get(route('site.messages'))->assertOk()->assertDontSee(route('site.messages.show', $chat), false);
    }

    // Regression: the report form used to sit inside the rating form, so
    // the browser dropped it and "send report" submitted the rating instead.
    public function test_the_seller_profile_report_form_is_not_nested_in_the_rating_form(): void
    {
        $html = $this->actingAs($this->me)->get(route('site.users.show', $this->troll))->assertOk()->getContent();

        $rateStart = strpos($html, 'action="'.route('site.users.rate', $this->troll).'"');
        $rateEnd = strpos($html, '</form>', $rateStart);
        $report = strpos($html, 'action="'.route('site.users.report', $this->troll).'"');

        $this->assertNotFalse($report);
        $this->assertGreaterThan($rateEnd, $report);

        $this->post(route('site.users.report', $this->troll), ['reason' => 'scam'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reports', ['reporter_id' => $this->me->id]);
    }
}
