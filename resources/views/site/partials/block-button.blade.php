{{-- Block / unblock $user. Expects $user and $iBlocked (the viewer already blocked them). --}}
@if ($iBlocked)
    <form method="POST" action="{{ route('site.users.unblock', $user) }}">
        @csrf
        <button class="btn btn-outline btn-sm" type="submit">{{ __('إلغاء حظر هذا المستخدم') }}</button>
    </form>
@else
    <form method="POST" action="{{ route('site.users.block', $user) }}" onsubmit="return confirm({{ Js::from(__('حظر :name؟ لن ترى إعلاناته، ولن تستطيعا مراسلة أو تقييم بعضكما. يمكنك إلغاء الحظر لاحقًا من صفحة حسابي.', ['name' => $user->name])) }});">
        @csrf
        <button class="btn btn-muted btn-sm" type="submit">@include('site.partials.icon', ['name' => 'block', 'size' => 14]) {{ __('حظر هذا المستخدم') }}</button>
    </form>
@endif
