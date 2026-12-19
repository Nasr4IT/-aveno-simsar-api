<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAdmin;
use Tests\TestCase;

// "إزالة الإعلان" in the admin panel: takes a live ad down with a reason the
// seller is told. Rules: App\Services\AdRemovalService.
class AdRemovalTest extends TestCase
{
    use InteractsWithAdmin, RefreshDatabase;

    private function report(Ad $ad): Report
    {
        return Report::create([
            'reporter_id' => User::factory()->create()->id,
            'reportable_type' => Ad::class, 'reportable_id' => $ad->id,
            'reason' => 'scam', 'status' => 'pending',
        ]);
    }

    public function test_removing_a_live_ad_takes_it_down_and_tells_the_seller_why(): void
    {
        $admin = $this->adminUser();
        $ad = Ad::factory()->create(['title' => 'هاتف مقلّد']);

        $this->actingAs($admin)
            ->post(route('admin.ads.remove', $ad), ['reason' => 'منتج مقلّد'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $ad->refresh();
        $this->assertSame('rejected', $ad->status);
        $this->assertSame('منتج مقلّد', $ad->rejection_reason);
        $this->assertSame($admin->id, $ad->reviewed_by);

        $data = $ad->user->notifications()->sole()->data;
        $this->assertSame('ad_rejected', $data['type']); // the type the app already handles
        $this->assertTrue($data['removed']);
        $this->assertSame('منتج مقلّد', $data['reason']);
        $this->assertSame('أزالت الإدارة إعلانك "هاتف مقلّد": منتج مقلّد', $data['message']);

        $this->actingAs($ad->user)->get(route('site.notifications'))
            ->assertOk()->assertSee('أزالت الإدارة إعلانك')->assertDontSee('تم رفض إعلانك');

        auth()->logout();
        $this->get(route('site.ads.show', $ad))->assertNotFound();
    }

    public function test_a_reason_is_required(): void
    {
        $ad = Ad::factory()->create();

        $this->actingAs($this->adminUser())
            ->post(route('admin.ads.remove', $ad), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertSame('approved', $ad->fresh()->status);
    }

    public function test_only_admins_can_remove_an_ad(): void
    {
        $ad = Ad::factory()->create();
        $this->adminUser();

        $this->actingAs(User::factory()->create())->post(route('admin.ads.remove', $ad), ['reason' => 'x']);

        $this->assertSame('approved', $ad->fresh()->status);
    }

    public function test_a_sold_ad_is_still_public_so_it_can_be_removed_but_a_pending_one_cannot(): void
    {
        $admin = $this->adminUser();
        $sold = Ad::factory()->create(['status' => 'sold']);
        $pending = Ad::factory()->create(['status' => 'pending']);

        $this->actingAs($admin)->post(route('admin.ads.remove', $sold), ['reason' => 'x'])->assertRedirect();
        $this->actingAs($admin)->post(route('admin.ads.remove', $pending), ['reason' => 'x'])->assertStatus(422);

        $this->assertSame('rejected', $sold->fresh()->status);
        $this->assertSame('pending', $pending->fresh()->status);
    }

    public function test_removing_an_ad_resolves_its_open_reports_only(): void
    {
        $admin = $this->adminUser();
        $ad = Ad::factory()->create();
        $first = $this->report($ad);
        $second = $this->report($ad);
        $dismissed = $this->report($ad);
        $dismissed->update(['status' => 'dismissed']);
        $other = $this->report(Ad::factory()->create());

        $this->actingAs($admin)->post(route('admin.ads.remove', $ad), ['reason' => 'احتيال']);

        $this->assertSame('resolved', $first->fresh()->status);
        $this->assertSame($admin->id, $first->fresh()->reviewed_by);
        $this->assertSame('resolved', $second->fresh()->status);
        $this->assertSame('dismissed', $dismissed->fresh()->status);
        $this->assertSame('pending', $other->fresh()->status);
    }

    public function test_the_button_shows_on_live_ads_and_on_reports_about_them(): void
    {
        $admin = $this->adminUser();
        $live = Ad::factory()->create();
        $pending = Ad::factory()->create(['status' => 'pending']);
        $this->report($live);
        $this->report($pending);

        foreach ([route('admin.ads.index', ['status' => 'approved']), route('admin.reports.index')] as $page) {
            $this->actingAs($admin)->get($page)->assertOk()
                ->assertSee(route('admin.ads.remove', $live), false)
                ->assertSee(route('site.ads.show', $live), false)
                ->assertDontSee(route('admin.ads.remove', $pending), false);
        }
    }

    public function test_the_reports_page_still_opens_when_the_reported_ad_was_deleted(): void
    {
        $ad = Ad::factory()->create();
        $this->report($ad);
        $ad->delete();

        $this->actingAs($this->adminUser())->get(route('admin.reports.index'))->assertOk()->assertSee('محذوف');
    }

    public function test_the_seller_can_fix_and_resubmit_a_removed_ad(): void
    {
        $ad = Ad::factory()->create();
        $this->actingAs($this->adminUser())->post(route('admin.ads.remove', $ad), ['reason' => 'x']);

        $this->actingAs($ad->user)->get(route('site.my.ads.edit', $ad))->assertOk();
    }
}
