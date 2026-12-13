@extends('site.layout')
@section('title', $user->name)
@section('content')
    <div class="detail" style="margin-top:20px">
        <div>
            <div class="card" style="margin-bottom:16px">
                <div class="seller">
                    @include('site.partials.avatar', ['user' => $user, 'size' => 64])
                    <div>
                        <h1 style="margin:0">{{ $user->name }}</h1>
                        <div>@include('site.partials.rating-stars', ['average' => $user->rating_average, 'count' => $user->rating_count])</div>
                        <div class="muted small">{{ __('عضو منذ :time', ['time' => $user->created_at->diffForHumans()]) }}</div>
                        <div class="muted small">{{ trans_choice('{0} لا إعلانات|{1} إعلان واحد|[2,*] :count إعلان', $ads->total(), ['count' => $ads->total()]) }} · {{ __(':count مُباع', ['count' => $soldCount]) }}</div>
                    </div>
                </div>
            </div>

            <div class="section-head"><h2>{{ __('إعلانات :name', ['name' => $user->name]) }}</h2></div>
            @if ($ads->isEmpty())
                <div class="card empty">{{ __('لا توجد إعلانات منشورة حاليًا.') }}</div>
            @else
                <div class="ad-grid">
                    @foreach ($ads as $ad)
                        @include('site.partials.ad-card', ['ad' => $ad])
                    @endforeach
                </div>
                @include('site.partials.pagination', ['paginator' => $ads])
            @endif
        </div>

        <aside>
            @auth
                @if ($user->id !== auth()->id())
                    @if ($iBlocked)
                        <div class="card" style="margin-bottom:16px">
                            <p style="margin-top:0">{{ __('لقد حظرت هذا المستخدم. لا تظهر لك إعلاناته ولا رسائله.') }}</p>
                        </div>
                    @elseif (! $blockedEitherWay)
                        <form class="card" method="POST" action="{{ route('site.users.rate', $user) }}" style="margin-bottom:16px">
                            @csrf
                            <h3 style="margin-top:0">{{ __('قيّم :name', ['name' => $user->name]) }}</h3>
                            <label for="score">{{ __('التقييم') }}</label>
                            <select id="score" name="score" required>
                                @for ($i = 5; $i >= 1; $i--)
                                    <option value="{{ $i }}" @selected(old('score') == $i)>{{ trans_choice('{1} نجمة واحدة|[2,*] :count نجوم', $i, ['count' => $i]) }}</option>
                                @endfor
                            </select>
                            <label for="comment">{{ __('تعليق (اختياري)') }}</label>
                            <textarea id="comment" name="comment" rows="2" maxlength="1000">{{ old('comment') }}</textarea>
                            <button class="btn btn-primary btn-block" type="submit" style="margin-top:10px">{{ __('إرسال التقييم') }}</button>
                        </form>
                    @endif
                    {{-- Report and block are their own forms (never nested inside the rating form). --}}
                    <div class="card" style="margin-bottom:16px; display:grid; gap:10px">
                        @include('site.partials.report-form', ['action' => route('site.users.report', $user), 'label' => __('الإبلاغ عن هذا المستخدم')])
                        @include('site.partials.block-button', ['user' => $user, 'iBlocked' => $iBlocked])
                    </div>
                @endif
            @else
                <div class="card" style="margin-bottom:16px">
                    <a class="btn btn-primary btn-block" href="{{ route('site.login') }}">{{ __('سجّل الدخول للتقييم أو المراسلة') }}</a>
                </div>
            @endauth

            <div class="card">
                <h3 style="margin-top:0">{{ __('التقييمات') }}</h3>
                @if ($summary['count'] > 0)
                    <div style="margin-bottom:12px">
                        @foreach ($summary['stars'] as $score => $total)
                            <div class="row" style="flex-wrap:nowrap; gap:8px; font-size:12.5px">
                                <span style="width:28px">{{ $score }}★</span>
                                <div style="flex:1; height:8px; border-radius:999px; background:var(--bg); overflow:hidden">
                                    <div style="height:100%; width:{{ round($total / $summary['count'] * 100) }}%; background:#f59e0b; border-radius:999px"></div>
                                </div>
                                <span class="muted" style="width:24px; text-align:end">{{ $total }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
                @forelse ($ratings as $rating)
                    <div class="rating-row">
                        <div class="row"><strong>{{ $rating->raterUser->name }}</strong> @include('site.partials.rating-stars', ['average' => $rating->score])</div>
                        @if ($rating->comment)<p style="margin:4px 0 0" class="small">{{ $rating->comment }}</p>@endif
                    </div>
                @empty
                    <p class="muted small">{{ __('لا توجد تقييمات بعد.') }}</p>
                @endforelse
                @include('site.partials.pagination', ['paginator' => $ratings])
            </div>
        </aside>
    </div>
@endsection
