<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithAdmin;
use Tests\TestCase;

// A banned seller's ads disappear everywhere for everyone else. Nothing is
// written to the ads, so lifting the ban brings them back as they were.
class BannedSellerAdsTest extends TestCase
{
    use InteractsWithAdmin, RefreshDatabase;

    private User $seller;

    private Ad $ad;

    private Ad $sold;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seller = User::factory()->create();
        $this->ad = Ad::factory()->for($this->seller)->create(['title' => 'دراجة المحظور', 'is_featured' => true, 'featured_until' => now()->addWeek()]);
        $this->sold = Ad::factory()->for($this->seller)->create(['title' => 'قطعة مباعة', 'status' => 'sold']);
    }

    private function ban(): void
    {
        $this->seller->forceFill(['is_banned' => true])->save();
    }

    public function test_the_ads_leave_every_public_list_and_page(): void
    {
        $other = Ad::factory()->create(['category_id' => $this->ad->category_id, 'price' => $this->ad->price]);
        $this->ban();

        $this->getJson('/api/ads')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other->id);
        $this->getJson("/api/ads?user_id={$this->seller->id}")->assertJsonCount(0, 'data');
        $this->getJson("/api/ads/{$other->id}/similar")->assertJsonCount(0, 'data');
        $this->getJson("/api/ads/{$this->ad->id}")->assertNotFound();
        $this->getJson("/api/ads/{$this->sold->id}")->assertNotFound();
        $this->getJson("/api/ads/{$this->ad->id}/similar")->assertNotFound();

        $this->get(route('site.home'))->assertOk()->assertDontSee('دراجة المحظور');
        $this->get(route('site.explore'))->assertOk()->assertDontSee('دراجة المحظور');
        $this->get(route('site.ads.show', $this->ad))->assertNotFound();
    }

    public function test_the_home_page_category_count_leaves_them_out(): void
    {
        $this->ban();

        $count = $this->get(route('site.home'))->viewData('categories')->firstWhere('id', $this->ad->category_id)->ads_count;

        $this->assertSame(0, $count);
    }

    public function test_they_leave_favorites_and_cannot_be_favorited_messaged_or_reported(): void
    {
        $buyer = User::factory()->create();
        $buyer->favorites()->create(['ad_id' => $this->ad->id]);
        $this->ban();

        Sanctum::actingAs($buyer);
        $this->getJson('/api/favorites')->assertJsonCount(0, 'data');
        $this->postJson("/api/ads/{$this->ad->id}/favorite")->assertNotFound();
        $this->postJson("/api/ads/{$this->ad->id}/conversations")->assertNotFound();
        $this->postJson("/api/ads/{$this->ad->id}/report", ['reason' => 'scam'])->assertNotFound();

        $this->actingAs($buyer, 'web');
        $this->get(route('site.favorites'))->assertOk()->assertDontSee('دراجة المحظور');
        $this->post(route('site.ads.favorite', $this->ad))->assertNotFound();
        $this->post(route('site.ads.message', $this->ad))->assertNotFound();
        $this->post(route('site.ads.report', $this->ad), ['reason' => 'scam'])->assertNotFound();
    }

    public function test_admins_still_see_them_and_see_that_the_seller_is_banned(): void
    {
        $this->ban();
        $this->actingAs($this->adminUser());

        $this->get(route('site.ads.show', $this->ad))->assertOk();
        $this->get(route('admin.ads.index', ['status' => 'approved']))->assertSee('دراجة المحظور')->assertSee('محظور</span>', false);
    }

    public function test_banning_from_the_panel_hides_them_and_unbanning_brings_them_back(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)->post(route('admin.users.ban', $this->seller));
        $this->getJson('/api/ads')->assertJsonCount(0, 'data');

        $this->actingAs($admin)->post(route('admin.users.unban', $this->seller));
        $this->getJson('/api/ads')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->ad->id)
            ->assertJsonPath('data.0.is_featured', true);
        $this->assertSame('sold', $this->sold->fresh()->status);
    }
}
