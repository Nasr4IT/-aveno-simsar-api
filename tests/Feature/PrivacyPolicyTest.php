<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacyPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_privacy_policy_is_public_in_arabic_and_english(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('سياسة الخصوصية')->assertSee('Firebase Cloud Messaging');
        $this->get('/privacy?lang=en')->assertOk()->assertSee('Privacy policy')->assertSee('We do not sell your data');
    }

    public function test_it_shows_the_contact_details_the_admin_set(): void
    {
        $this->get('/privacy')->assertOk()->assertDontSee('mailto:');

        Setting::put(['contact_email' => 'privacy@simsar-sy.com']);
        $this->get('/privacy')->assertOk()->assertSee('mailto:privacy@simsar-sy.com', false);
    }

    public function test_it_is_linked_from_the_footer_and_the_sign_up_page(): void
    {
        $this->get('/')->assertSee(route('site.privacy'), false);
        $this->get('/register')->assertSee(route('site.privacy'), false);
    }

    public function test_the_terms_of_use_are_public_in_arabic_and_english(): void
    {
        $this->get('/terms')->assertOk()->assertSee('شروط الاستخدام')->assertSee('عدم تسامح مطلقًا');
        $this->get('/terms?lang=en')->assertOk()->assertSee('Terms of use')->assertSee('zero tolerance');
    }

    public function test_the_terms_are_linked_from_the_footer_the_sign_up_page_and_app_config(): void
    {
        $this->get('/')->assertSee(route('site.terms'), false);
        $this->get('/register')->assertSee(route('site.terms'), false)->assertSee(route('site.privacy'), false);

        $this->getJson('/api/app-config')->assertOk()
            ->assertJsonPath('data.terms_url', route('site.terms'))
            ->assertJsonPath('data.terms_url_en', route('site.terms', ['lang' => 'en']))
            ->assertJsonPath('data.privacy_policy_url', route('site.privacy'));
    }
}
