@extends('user_layout.master')
@section('content')
<style>
.top-rated-heading-sec{margin-top:95px;padding-top:30px;background-color:#f7f9fb;border-bottom:1px solid #e2e8f0}
.top-rated-heading-block{padding-bottom:20px;margin-bottom:24px}
@media(min-width:769px){.top-rated-heading-block{margin-bottom:24px;padding-bottom:16px}}
.top-rated-heading-block p{font-size:15px;color:#7a8ea8;margin:0;font-weight:400}
</style>
    <section class="top-rated-heading-sec">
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

                            <li class="breadcrumb-item">
                                <!-- <a href="#"
                                    style="font-size: 13px; color: #1e3050 !important; text-decoration:none; font-weight: 500;">
                                    Top rated on Localio
                                </a> -->
                                <span
                                    style=" color: #002347 !important; text-decoration:none; font-weight: 500; margin-left:2px;">Top
                                    rated on Localio</span>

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
                        <p class="text-meta">Last updated {{ now()->subDay()->format('F j, Y') }}</p>
                        <div style=" margin-bottom: 0;">
                            {!! $topProductContents['top_rated_subheadline'] ?? 'Learn more from our team about Website
                            Builder Software pricing features and benefits in our Website Builder Buyers Guide' !!}
                        </div>
                    </div>
                    <div class="col-md-4 mt-4 mt-md-0 text-start">
                        <div class="verified-insights-card"
                            style="background-color: #f8fafc; border-radius: 8px; padding: 16px; border: 1px solid #e2e8f0; text-align: left; min-height: 120px;">
                            <div class="d-flex align-items-center justify-content-between mb-2 gap-2">
                                <p style="margin: 0; font-weight: 600; color: #002347; font-size: 16px;">
                                    {{ static_text('community_insights_title') ?: 'Real user ratings' }}</p>
                                <img src="{{ asset('front/img/top_rated_img.webp') }}" alt="Real users"
                                    width="154" height="32"
                                    style="height: 30px; width: auto; object-fit: contain;">
                            </div>
                            <p style=" margin-bottom: 8px; ">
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
