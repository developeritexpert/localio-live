@once
    @include('partials.faq-rating-assets')
@endonce
@php
    $ratingPrompt = app()->getLocale() === 'en-us' ? 'Was this helpful?' : (static_text('was_this_helpful_question') ?: __('Was this helpful?'));
@endphp
<div class="faq-rating" data-faq-key="{{ $ratingKey }}" role="group" aria-label="{{ $ratingPrompt }}">
    <span>{{ $ratingPrompt }}</span>
    <button type="button" value="1" aria-pressed="false">{{ __('Yes') }}</button>
    <button type="button" value="0" aria-pressed="false">{{ __('No') }}</button>
    <small role="status" class="text-danger"></small>
</div>
