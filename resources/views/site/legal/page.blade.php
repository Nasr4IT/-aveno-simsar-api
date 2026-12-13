@extends('site.layout')
{{-- A legal page (privacy policy, terms of use): $title, $updated (Y-m-d) and
     $body (the view prefix — "-ar" / "-en" is added for the language). --}}
@section('title', $title)
@section('content')
    @php $contactEmail = \App\Models\Setting::get('contact_email'); $contactPhone = \App\Models\Setting::get('contact_phone'); @endphp
    <article class="card legal" style="margin:20px auto; max-width:820px">
        <h1>{{ $title }}</h1>
        <p class="muted small" style="margin-top:0">{{ __('آخر تحديث: :date', ['date' => \Illuminate\Support\Carbon::parse($updated)->translatedFormat('j F Y')]) }}</p>

        @include($body.(app()->getLocale() === 'en' ? '-en' : '-ar'))

        <h2>{{ __('تواصل معنا') }}</h2>
        @if ($contactEmail || $contactPhone)
            <p>{{ __('لأي سؤال أو طلب بخصوص بياناتك الشخصية:') }}</p>
            <ul>
                @if ($contactEmail)<li>{{ __('البريد الإلكتروني:') }} <a href="mailto:{{ $contactEmail }}" dir="ltr">{{ $contactEmail }}</a></li>@endif
                @if ($contactPhone)<li>{{ __('الهاتف:') }} <a href="tel:{{ preg_replace('/[^\d+]/', '', $contactPhone) }}" dir="ltr">{{ $contactPhone }}</a></li>@endif
            </ul>
        @else
            <p>{{ __('لأي سؤال أو طلب بخصوص بياناتك الشخصية، تواصل مع إدارة سمسار عبر التطبيق أو الموقع.') }}</p>
        @endif
    </article>

    @push('head')
        <style>
            .legal h2 { margin-top: 26px; font-size: 17px; }
            .legal p, .legal li { line-height: 1.85; }
            .legal ul { padding-inline-start: 22px; }
            .legal li { margin-bottom: 6px; }
        </style>
    @endpush
@endsection
