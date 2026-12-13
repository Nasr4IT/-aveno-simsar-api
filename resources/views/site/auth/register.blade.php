@extends('site.layout')
@section('title', __('إنشاء حساب'))
@section('hide-errors', true)
@section('content')
    <div class="card auth-box">
        <div class="logo"><img src="{{ asset('images/admin/semsar-logo.png') }}" alt="Simsar"></div>
        <h1>{{ __('إنشاء حساب') }}</h1>
        <p class="sub">{{ __('حساب واحد للتطبيق والموقع') }}</p>

        @if ($errors->any())
            <div class="errors">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('site.register.attempt') }}">
            @csrf
            <label for="name">{{ __('الاسم') }}</label>
            <input type="text" id="name" name="name" value="{{ old('name') }}" required maxlength="100">

            <label for="phone">{{ __('رقم الهاتف') }}</label>
            <input type="tel" id="phone" name="phone" value="{{ old('phone') }}" required>

            <label for="email">{{ __('البريد الإلكتروني (اختياري)') }}</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}">

            <div class="form-grid">
                <div>
                    <label for="password">{{ __('كلمة المرور') }}</label>
                    <input type="password" id="password" name="password" required minlength="8">
                </div>
                <div>
                    <label for="password_confirmation">{{ __('تأكيد كلمة المرور') }}</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8">
                </div>
            </div>

            @include('site.partials.location-select', ['governorates' => $governorates])

            <p class="muted small" style="margin:14px 0 0">{!! __('بإنشاء حساب فإنك توافق على :terms و:privacy.', [
                'terms' => '<a href="'.route('site.terms').'" target="_blank" rel="noopener">'.e(__('شروط الاستخدام')).'</a>',
                'privacy' => '<a href="'.route('site.privacy').'" target="_blank" rel="noopener">'.e(__('سياسة الخصوصية')).'</a>',
            ]) !!}</p>
            <button class="btn btn-primary btn-block" type="submit" style="margin-top:12px">{{ __('إنشاء الحساب') }}</button>
        </form>

        <p class="muted small" style="text-align:center; margin:16px 0 0">{{ __('لديك حساب؟') }} <a href="{{ route('site.login') }}">{{ __('سجّل الدخول') }}</a></p>
    </div>
@endsection
