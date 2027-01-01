@extends('user_layout.master')
@section('meta_title', $group.' - '.$businesses->map(fn ($b) => $b->translations->first()?->name)->implode(' vs '))
@section('content')
<style>@include('User.product.partials.comparison_styles')</style>
<section class="container py-5">
    <a href="{{ request()->url() }}">&larr; {{ static_text('comparison') ?: 'Comparison' }}</a>
    <h1>{{ $group }}</h1>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>{{ static_text('feature') ?: 'Feature' }}</th>
                @foreach($businesses as $business)
                    <th class="text-center">{{ $business->translations->first()?->name }}</th>
                @endforeach
            </tr></thead>
            <tbody>@include('User.product.partials.comparison_rows')</tbody>
        </table>
    </div>
    @if($next)<a rel="next" href="{{ $next }}">{{ static_text('next') ?: 'Next' }} &rarr;</a>@endif
</section>
@endsection
