{{-- What goes where a price would be. Donation sections have no price: they show what kind of ad it is instead. Expects $ad. --}}
@if ($ad->kind === \App\Models\Category::KIND_DONATION_REQUEST)
    {{ __('طلب تبرع') }}
@elseif ($ad->kind === \App\Models\Category::KIND_FREE_GIVEAWAY)
    {{ __('مجاني') }}
@else
    {{ $ad->price !== null ? number_format($ad->price, 0).' '.$ad->currency : __('السعر عند التواصل') }}
@endif
