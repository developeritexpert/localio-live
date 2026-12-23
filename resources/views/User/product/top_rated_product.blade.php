@extends('user_layout.master')
@section('content')
<style>
.top-rated-heading-sec {
    margin-top: 115px;
    padding-top: 30px;
    padding-bottom: 20px;
    background-color: #f7f9fb;
    border-bottom: 1px solid #e8eef6;
}
.top-rated-heading-block {
    padding-bottom: 0;
    margin-bottom: 0;
}
.top-rated-heading-sec .size-16.txt-gry {
    font-size: 16px;
    color: #5b6b7a;
    margin: 0 0 14px 0;
}
.top-rated-heading-sec .category-description-text,
.top-rated-heading-sec .category-description-text p {
    font-size: 16px;
    color: var(--color-dark-blue-text, #002347) !important;
    line-height: 1.55;
    margin-bottom: 0;
}
.top-rated-heading-sec .category-description-text p:not(:first-of-type):not(:empty) {
    margin-top: 16px;
}
.top-rated-heading-sec .verified-insights-card {
    background-color: #fcfcfc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 14px 16px;
    text-align: left;
}
.top-rated-heading-sec .verified-insights-card p {
    font-size: 14px;
    color: var(--color-dark-blue-text, #002347);
    line-height: 1.45;
    margin-bottom: 0;
}
@media (max-width: 991.98px) {
    .top-rated-heading-sec {
        margin-top: 0;
        padding-top: 24px;
        padding-bottom: 20px;
    }
}
</style>
    <section class="top-rated-heading-sec cat_main_page_sec">
        <div class="container">
            <div class=" bread_row row align-items-center mb-2">
                <div class="col-8">
                    <nav style="--bs-breadcrumb-divider: '>';" aria-label="breadcrumb">
                        <ol class="breadcrumb m-0"
                            style="background: transparent;padding: 0;display: flex;align-items: center;">
                            <li class="breadcrumb-item">
                                <a href="{{ url('/' . (request()->segment(1) ?? 'en-us') . '/categories') }}"
                                    style="color: inherit; text-decoration: none; font-size: 13px;"
                                    onmouseout="this.style.color=''">All</a>
                            </li>

                            <li class="breadcrumb-item active" aria-current="page"
                                style="font-size: 13px; color: #6c757d; text-decoration: none;">
                                Top rated on Localio
                            </li>


                        </ol>
                    </nav>
                </div>
                <div class="col-4 d-flex justify-content-end">
                    <x-social-icon />
                </div>
            </div>
            <div class="top-rated-heading-block">
                <div class="row align-items-start">
                    <div class="col-md-8 text-start">
                        <h1>{{ $topProductContents['top_rated_headline'] ?? 'Top rated on Localio' }} </h1>
                        <p class="size-16 txt-gry">Last updated {{ now()->subDay()->format('F j, Y') }}</p>
                        <div class="category-description-text">
                            {!! $topProductContents['top_rated_subheadline'] ?? 'Learn more from our team about Website
                            Builder Software pricing features and benefits in our Website Builder Buyers Guide' !!}
                        </div>
                    </div>
                    <div class="col-md-4 mt-4 mt-md-0 text-start">
                        <div class="verified-insights-card">
                            <div class="d-flex align-items-center justify-content-between mb-2 gap-2">
                                <p style="margin: 0; font-weight: 600; color: #002347; font-size: 16px;">
                                    {{ static_text('community_insights_title') ?: 'Real user ratings' }}</p>
                                <img src="{{ asset('front/img/top_rated_img.webp') }}" alt="Real users"
                                    width="154" height="32"
                                    style="height: 30px; width: auto; object-fit: contain;">
                            </div>
                            <p style="margin-bottom: 8px;">
                                {{ static_text('community_insights_desc') ?: 'Ratings and reviews come from real Localio users.' }}
                            </p>
                            <button type="button" onclick="openRankingsModal()"
                                class="learn_mre_btn" style="background:transparent;border:none;padding:0;cursor:pointer;">{{ static_text('how_rankings_work') ?: 'How rankings work' }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@livewire('top-rated-product', ['initialPage' => $page ?? 1, 'category' => $category ?? null])
@endsection
