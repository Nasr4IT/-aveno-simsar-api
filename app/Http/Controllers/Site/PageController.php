<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;

// Static legal pages. They live on the website and the app links to them
// (GET /api/app-config → privacy_policy_url, terms_url) — one text for both,
// and the public URLs Google Play / the App Store require.
class PageController extends Controller
{
    // Bump when the text changes (resources/views/site/legal/).
    public const PRIVACY_UPDATED = '2026-12-14';

    public const TERMS_UPDATED = '2026-12-14';

    public function privacy()
    {
        return view('site.legal.page', [
            'title' => __('سياسة الخصوصية'),
            'updated' => self::PRIVACY_UPDATED,
            'body' => 'site.legal.privacy',
        ]);
    }

    public function terms()
    {
        return view('site.legal.page', [
            'title' => __('شروط الاستخدام'),
            'updated' => self::TERMS_UPDATED,
            'body' => 'site.legal.terms',
        ]);
    }
}
