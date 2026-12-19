{{-- "Remove ad" with a reason, for an ad the public can see. Needs $ad. --}}
<details class="reject-box">
    <summary>{{ __('إزالة الإعلان') }}</summary>
    <div class="card">
        <form method="POST" action="{{ route('admin.ads.remove', $ad) }}">
            @csrf
            <label>{{ __('سبب الإزالة (يصل للبائع)') }}</label>
            <textarea name="reason" rows="2" maxlength="500" required></textarea>
            <button class="btn btn-danger" style="margin-top:8px" type="submit">{{ __('تأكيد الإزالة') }}</button>
        </form>
    </div>
</details>
