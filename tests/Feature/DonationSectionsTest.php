<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\AdPackage;
use App\Models\Category;
use App\Models\City;
use App\Models\Conversation;
use App\Models\User;
use Database\Seeders\NewSectionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithAdmin;
use Tests\TestCase;

// The client's four new sections (2026-12): pets and animals are ordinary
// sale sections; "donation requests" and "free giveaways" have no price,
// can't be paid-featured, and a donation request can hide who posted it —
// everywhere, including in the chat.
class DonationSectionsTest extends TestCase
{
    use InteractsWithAdmin, RefreshDatabase;

    private Category $donations;

    private Category $free;

    private User $requester;

    private User $donor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(NewSectionsSeeder::class);
        $this->donations = Category::where('slug', 'donation-requests')->firstOrFail();
        $this->free = Category::where('slug', 'free-giveaway')->firstOrFail();
        $this->requester = User::factory()->create(['name' => 'Secret Requester']);
        $this->donor = User::factory()->create(['name' => 'Kind Donor']);
    }

    private function anonymousRequest(array $extra = []): Ad
    {
        return Ad::factory()->create([
            'user_id' => $this->requester->id, 'category_id' => $this->donations->id, 'status' => 'approved',
            'title' => 'Need a winter coat', 'hide_identity' => true, ...$extra,
        ]);
    }

    public function test_the_seeder_adds_the_four_sections_once_with_their_kinds(): void
    {
        $this->seed(NewSectionsSeeder::class);

        $kinds = collect(['pets', 'animals', 'donation-requests', 'free-giveaway'])
            ->mapWithKeys(fn ($slug) => [$slug => Category::where('slug', $slug)->value('kind')])->all();
        $this->assertSame(['pets' => 'sale', 'animals' => 'sale', 'donation-requests' => 'donation_request', 'free-giveaway' => 'free_giveaway'], $kinds);
        $this->assertSame(1, Category::where('slug', 'pets')->count());
        $this->getJson('/api/categories')->assertOk()->assertJsonFragment(['slug' => 'donation-requests', 'kind' => 'donation_request']);
    }

    public function test_donation_ads_never_carry_a_price_and_only_requests_can_hide_identity(): void
    {
        $request = Ad::factory()->create(['category_id' => $this->donations->id, 'price' => 500, 'is_negotiable' => true, 'hide_identity' => true]);
        $giveaway = Ad::factory()->create(['category_id' => $this->free->id, 'price' => 20, 'hide_identity' => true]);
        $car = Ad::factory()->create(['price' => 9000, 'hide_identity' => true]);

        $this->assertSame('donation_request', $request->kind);
        $this->assertNull($request->price);
        $this->assertFalse($request->is_negotiable);
        $this->assertTrue($request->hide_identity);
        $this->assertTrue($request->hide_phone, 'an anonymous request never shows a phone number');

        $this->assertSame('free_giveaway', $giveaway->kind);
        $this->assertNull($giveaway->price);
        $this->assertFalse($giveaway->hide_identity);

        $this->assertSame('sale', $car->kind);
        $this->assertEquals(9000, $car->price);
        $this->assertFalse($car->hide_identity);
    }

    public function test_posting_through_the_api_follows_the_section_rules(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->requester);

        $id = $this->postJson('/api/ads', [
            'category_id' => $this->donations->id, 'governorate_id' => ($city = City::factory()->create())->governorate_id,
            'city_id' => $city->id, 'title' => 'Need school books', 'description' => 'Two kids',
            'price' => 100, 'hide_identity' => true, 'attributes' => ['need_type' => 'أدوات مدرسية'],
            'images' => [UploadedFile::fake()->image('a.jpg')],
        ])->assertCreated()->assertJsonPath('data.kind', 'donation_request')->assertJsonPath('data.price', null)
            ->assertJsonPath('data.hide_identity', true)->json('data.id');

        // The owner sees themselves on their own ad.
        $this->getJson("/api/ads/{$id}")->assertJsonPath('data.user.id', $this->requester->id);
    }

    public function test_an_anonymous_request_hides_the_poster_from_everyone_else(): void
    {
        $ad = $this->anonymousRequest();
        $admin = $this->adminUser(); // before any Sanctum::actingAs (role guard)

        // Guest and another user: stand-in, no id.
        foreach ([null, $this->donor] as $viewer) {
            $viewer ? Sanctum::actingAs($viewer) : null;
            $this->getJson("/api/ads/{$ad->id}")->assertOk()
                ->assertJsonPath('data.user.id', null)
                ->assertJsonPath('data.user.is_anonymous', true)
                ->assertJsonPath('data.contact_phone', null)
                ->assertDontSee('Secret Requester');
            $this->getJson('/api/ads')->assertDontSee('Secret Requester');
        }

        // Not traceable through the poster's profile either.
        $this->assertSame([], $this->getJson("/api/ads?user_id={$this->requester->id}")->json('data'));
        $this->getJson("/api/users/{$this->requester->id}")->assertJsonPath('data.active_ads_count', 0);

        // An admin sees who it is.
        Sanctum::actingAs($admin);
        $this->getJson("/api/ads/{$ad->id}")->assertJsonPath('data.user.id', $this->requester->id);
    }

    public function test_the_chat_keeps_the_requester_anonymous_to_the_donor(): void
    {
        $ad = $this->anonymousRequest();

        Sanctum::actingAs($this->donor);
        $conversationId = $this->postJson("/api/ads/{$ad->id}/conversations")->assertSuccessful()->json('data.id');
        $this->postJson("/api/conversations/{$conversationId}/messages", ['body' => 'I have a coat for you']);

        Sanctum::actingAs($this->requester);
        $this->postJson("/api/conversations/{$conversationId}/messages", ['body' => 'Thank you so much'])->assertSuccessful();
        // The requester sees the donor's real name.
        $this->getJson('/api/conversations')->assertJsonPath('data.0.buyer.name', 'Kind Donor');

        Sanctum::actingAs($this->donor);
        $this->getJson('/api/conversations')->assertOk()
            ->assertJsonPath('data.0.seller.id', null)
            ->assertJsonPath('data.0.seller.is_anonymous', true)
            ->assertDontSee('Secret Requester');
        $this->getJson("/api/conversations/{$conversationId}/messages")->assertOk()
            ->assertJsonPath('data.1.sender.id', null)
            ->assertJsonPath('data.0.sender.name', 'Kind Donor')
            ->assertDontSee('Secret Requester');

        // The donor's notification doesn't name or link the requester.
        $data = $this->donor->notifications()->first()->data;
        $this->assertTrue($data['sender_anonymous']);
        $this->assertNull($data['sender_id']);
        $this->assertStringNotContainsString('Secret', json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    public function test_donation_ads_cannot_be_featured(): void
    {
        Storage::fake('local');
        $ad = $this->anonymousRequest();
        $package = AdPackage::create(['name_ar' => 'أسبوع', 'duration_days' => 7, 'price' => 5, 'currency' => 'USD', 'is_active' => true]);

        Sanctum::actingAs($this->requester);
        $this->postJson("/api/ads/{$ad->id}/feature-requests", [
            'ad_package_id' => $package->id, 'receipt' => UploadedFile::fake()->image('r.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors('ad');
    }

    public function test_feed_can_be_filtered_by_kind(): void
    {
        $this->anonymousRequest();
        Ad::factory()->create(['category_id' => $this->free->id, 'status' => 'approved', 'title' => 'Free sofa']);
        Ad::factory()->create(['status' => 'approved', 'title' => 'Car for sale']);

        $this->assertSame(['Free sofa'], array_column($this->getJson('/api/ads?kind=free_giveaway')->json('data'), 'title'));
        $this->assertCount(3, $this->getJson('/api/ads')->json('data'));
    }

    public function test_a_subcategory_and_its_ads_follow_the_parents_kind(): void
    {
        $child = Category::create(['parent_id' => $this->free->id, 'name_ar' => 'ملابس', 'slug' => 'free-clothes']);
        $this->assertSame('free_giveaway', $child->kind);

        $sofa = Ad::factory()->create(['category_id' => $this->free->id, 'price' => 3]);
        $this->free->update(['kind' => 'sale']);

        $this->assertSame('sale', $child->fresh()->kind);
        $this->assertSame('sale', $sofa->fresh()->kind);
    }

    // --- Website ---------------------------------------------------------

    public function test_the_website_shows_badges_and_keeps_the_requester_anonymous(): void
    {
        $ad = $this->anonymousRequest();
        Ad::factory()->create(['category_id' => $this->free->id, 'status' => 'approved', 'title' => 'Free sofa']);

        $this->get('/')->assertOk()->assertSee('طلبات تبرع')->assertSee('تبرعات مجانية')->assertSee('مجاني');
        $this->get(route('site.ads.show', $ad))->assertOk()
            ->assertSee('صاحب الطلب')->assertSee('طلب تبرع')
            ->assertDontSee('Secret Requester')
            ->assertDontSee(route('site.users.show', $this->requester), false);
        $this->get(route('site.users.show', $this->requester))->assertOk()->assertDontSee('Need a winter coat');

        // Chat, from the donor's side.
        $this->actingAs($this->donor)->post(route('site.ads.message', $ad))->assertRedirect();
        $chat = Conversation::firstOrFail();
        $this->get(route('site.messages.show', $chat))->assertOk()->assertSee('صاحب الطلب')->assertDontSee('Secret Requester')
            ->assertDontSee(route('site.users.block', $this->requester), false);
        $this->get(route('site.messages'))->assertOk()->assertDontSee('Secret Requester');
    }

    public function test_the_website_publish_form_adapts_to_the_section(): void
    {
        $this->actingAs($this->requester);

        $this->get(route('site.sell', ['category_id' => $this->donations->id]))->assertOk()
            ->assertSee('name="hide_identity"', false)->assertDontSee('name="price"', false);
        $this->get(route('site.sell', ['category_id' => $this->free->id]))->assertOk()
            ->assertDontSee('name="hide_identity"', false)->assertDontSee('name="price"', false);
        $pets = Category::where('slug', 'pets')->first();
        $this->get(route('site.sell', ['category_id' => $pets->id]))->assertOk()
            ->assertDontSee('name="hide_identity"', false)->assertSee('name="price"', false);

        $ad = $this->anonymousRequest();
        $this->get(route('site.my.ads'))->assertOk()->assertDontSee(route('site.my.ads.feature', $ad), false);
        $this->get(route('site.my.ads.feature', $ad))->assertRedirect(route('site.my.ads'));
    }

    public function test_the_admin_can_set_a_sections_kind(): void
    {
        $this->actingAs($this->adminUser())
            ->post(route('admin.categories.store'), ['name_ar' => 'مساعدات', 'kind' => 'donation_request'])
            ->assertRedirect();
        $this->assertSame('donation_request', Category::where('name_ar', 'مساعدات')->value('kind'));

        $this->get(route('admin.categories.index'))->assertOk()->assertSee('name="kind"', false);
    }
}
