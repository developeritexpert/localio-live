@extends('user_layout.master')
@section('content')
<style>
.top-rated-hero-sec {
    margin-top: 115px;
    padding: 28px 0 32px;
    background: linear-gradient(125deg, #f4f8ff 0%, #eaf2ff 55%, #f5f9ff 100%);
    border-bottom: 1px solid #e2eaf5;
    position: relative;
    overflow: hidden;
}
.top-rated-hero-sec::before {
    content: '';
    position: absolute;
    right: -120px;
    top: -120px;
    width: 420px;
    height: 420px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(23, 72, 137, 0.06) 0%, rgba(23, 72, 137, 0) 70%);
    pointer-events: none;
}
.top-rated-hero-title {
    font-size: clamp(1.85rem, 3vw, 2.5rem);
    font-weight: 800;
    color: var(--color-dark-blue-text, #002347);
    letter-spacing: -0.02em;
    line-height: 1.15;
    margin: 0 0 6px;
}
.top-rated-hero-updated {
    font-size: 13.5px;
    color: #5b6b7a;
    margin: 0 0 12px;
}
.top-rated-hero-desc,
.top-rated-hero-desc p {
    font-size: 15.5px;
    color: #2c435c !important;
    line-height: 1.55;
    margin-bottom: 0;
    max-width: 610px;
}
.top-rated-hero-desc p:not(:first-of-type):not(:empty) {
    margin-top: 12px;
}
.top-rated-hero-art {
    display: flex;
    justify-content: flex-end;
    align-items: center;
}
.top-rated-hero-art svg {
    width: 100%;
    max-width: 310px;
    height: auto;
    display: block;
}
@media (max-width: 991.98px) {
    .top-rated-hero-sec {
        margin-top: 0;
        padding: 20px 0 24px;
    }
    .top-rated-hero-art {
        justify-content: center;
        margin-top: 18px;
    }
    .top-rated-hero-art svg {
        max-width: 240px;
    }
}
@media (max-width: 575.98px) {
    .top-rated-hero-art {
        display: none;
    }
}
</style>
    <section class="top-rated-hero-sec cat_main_page_sec">
        <div class="container position-relative">
            <div class="bread_row row align-items-center mb-3">
                <div class="col-8">
                    <nav style="--bs-breadcrumb-divider: '/';" aria-label="breadcrumb">
                        <ol class="breadcrumb m-0" style="background: transparent; padding: 0; display: flex; align-items: center;">
                            <li class="breadcrumb-item">
                                <a href="{{ url('/' . (request()->segment(1) ?? 'en-us') . '/categories') }}"
                                    style="color: #002347; text-decoration: none; font-size: 13px; font-weight: 500;">All</a>
                            </li>
                            <li class="breadcrumb-item active" aria-current="page"
                                style="font-size: 13px; color: #5b6b7a; text-decoration: none;">
                                {{ $topProductContents['top_rated_headline'] ?? 'Top rated on Localio' }}
                            </li>
                        </ol>
                    </nav>
                </div>
                <div class="col-4 d-flex justify-content-end">
                    <x-social-icon />
                </div>
            </div>

            <div class="row align-items-center g-4">
                <div class="col-lg-8 text-start">
                    <h1 class="top-rated-hero-title">{{ $topProductContents['top_rated_headline'] ?? 'Top rated on Localio' }}</h1>
                    <p class="top-rated-hero-updated">Last updated {{ now()->subDay()->format('F j, Y') }}</p>
                    <div class="top-rated-hero-desc">
                        {!! $topProductContents['top_rated_subheadline'] ?? 'Discover the highest-rated digital products and services across Localio. Compare trusted options, explore popular categories, and find the best solutions for your personal or business needs.' !!}
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="top-rated-hero-art" aria-hidden="true">
                        <svg viewBox="0 0 320 190" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <!-- Soft backdrop glow -->
                            <ellipse cx="160" cy="162" rx="135" ry="18" fill="#dbe8fb" opacity="0.75"/>
                            <!-- Left review card -->
                            <rect x="18" y="60" width="84" height="58" rx="12" fill="#ffffff" stroke="#dbe5f3" stroke-width="1.5"/>
                            <circle cx="38" cy="79" r="9" fill="#e5efff"/>
                            <circle cx="38" cy="77" r="3" fill="#4f86d9"/>
                            <path d="M32 85c1.5-2.8 10.5-2.8 12 0" fill="#4f86d9"/>
                            <rect x="53" y="75" width="38" height="4" rx="2" fill="#dbe5f3"/>
                            <rect x="53" y="83" width="26" height="3.5" rx="1.75" fill="#e9eff8"/>
                            <g transform="translate(29,98)">
                                <path d="M6 0l1.7 3.5 3.8.5-2.8 2.7.7 3.8L6 8.7 2.6 10.5l.7-3.8L.5 4l3.8-.5L6 0z" fill="#ff662e"/>
                                <path d="M20 0l1.7 3.5 3.8.5-2.8 2.7.7 3.8L20 8.7l-3.4 1.8.7-3.8L14.5 4l3.8-.5L20 0z" fill="#ff662e"/>
                                <path d="M34 0l1.7 3.5 3.8.5-2.8 2.7.7 3.8L34 8.7l-3.4 1.8.7-3.8L28.5 4l3.8-.5L34 0z" fill="#ff662e"/>
                                <path d="M48 0l1.7 3.5 3.8.5-2.8 2.7.7 3.8L48 8.7l-3.4 1.8.7-3.8L42.5 4l3.8-.5L48 0z" fill="#ff662e"/>
                                <path d="M62 0l1.7 3.5 3.8.5-2.8 2.7.7 3.8L62 8.7l-3.4 1.8.7-3.8L56.5 4l3.8-.5L62 0z" fill="#ff662e"/>
                            </g>
                            <!-- Right review card -->
                            <rect x="218" y="68" width="84" height="58" rx="12" fill="#ffffff" stroke="#dbe5f3" stroke-width="1.5"/>
                            <circle cx="238" cy="87" r="9" fill="#e5efff"/>
                            <circle cx="238" cy="85" r="3" fill="#4f86d9"/>
                            <path d="M232 93c1.5-2.8 10.5-2.8 12 0" fill="#4f86d9"/>
                            <rect x="253" y="83" width="38" height="4" rx="2" fill="#dbe5f3"/>
                            <rect x="253" y="91" width="24" height="3.5" rx="1.75" fill="#e9eff8"/>
                            <g transform="translate(229,106)">
                                <path d="M6 0l1.7 3.5 3.8.5-2.8 2.7.7 3.8L6 8.7 2.6 10.5l.7-3.8L.5 4l3.8-.5L6 0z" fill="#ff662e"/>
                                <path d="M20 0l1.7 3.5 3.8.5-2.8 2.7.7 3.8L20 8.7l-3.4 1.8.7-3.8L14.5 4l3.8-.5L20 0z" fill="#ff662e"/>
                                <path d="M34 0l1.7 3.5 3.8.5-2.8 2.7.7 3.8L34 8.7l-3.4 1.8.7-3.8L28.5 4l3.8-.5L34 0z" fill="#ff662e"/>
                                <path d="M48 0l1.7 3.5 3.8.5-2.8 2.7.7 3.8L48 8.7l-3.4 1.8.7-3.8L42.5 4l3.8-.5L48 0z" fill="#ff662e"/>
                                <path d="M62 0l1.7 3.5 3.8.5-2.8 2.7.7 3.8L62 8.7l-3.4 1.8.7-3.8L56.5 4l3.8-.5L62 0z" fill="#ff662e"/>
                            </g>
                            <!-- Side podium steps -->
                            <rect x="64" y="132" width="60" height="32" rx="6" fill="#cfe0fa"/>
                            <rect x="196" y="138" width="60" height="26" rx="6" fill="#d9e7fc"/>
                            <!-- Center #1 podium -->
                            <rect x="118" y="96" width="84" height="72" rx="10" fill="url(#podiumGrad)"/>
                            <rect x="118" y="96" width="84" height="10" rx="5" fill="#4f8ef7"/>
                            <text x="160" y="145" text-anchor="middle" fill="#ffffff" font-family="system-ui,-apple-system,sans-serif" font-size="34" font-weight="800">#1</text>
                            <!-- Medal ribbons -->
                            <path d="M146 66l-14 34 11-5 6 10 9-31z" fill="#ff5a1f"/>
                            <path d="M174 66l14 34-11-5-6 10-9-31z" fill="#e64a12"/>
                            <!-- Gold medal -->
                            <circle cx="160" cy="52" r="28" fill="url(#medalGrad)" stroke="#ffb830" stroke-width="3"/>
                            <circle cx="160" cy="52" r="20" fill="#ff9e1b" opacity="0.35"/>
                            <path d="M160 36l4.6 9.3 10.2 1.5-7.4 7.2 1.8 10.2-9.2-4.8-9.2 4.8 1.8-10.2-7.4-7.2 10.2-1.5L160 36z" fill="#ffdd7a"/>
                            <!-- Sparkles -->
                            <line x1="115" y1="28" x2="123" y2="38" stroke="#f5b841" stroke-width="2.5" stroke-linecap="round"/>
                            <line x1="160" y1="10" x2="160" y2="20" stroke="#f5b841" stroke-width="2.5" stroke-linecap="round"/>
                            <line x1="205" y1="28" x2="197" y2="38" stroke="#f5b841" stroke-width="2.5" stroke-linecap="round"/>
                            <defs>
                                <linearGradient id="podiumGrad" x1="160" y1="96" x2="160" y2="168" gradientUnits="userSpaceOnUse">
                                    <stop stop-color="#3a7be8"/>
                                    <stop offset="1" stop-color="#1d56b5"/>
                                </linearGradient>
                                <linearGradient id="medalGrad" x1="136" y1="28" x2="184" y2="76" gradientUnits="userSpaceOnUse">
                                    <stop stop-color="#ffd046"/>
                                    <stop offset="1" stop-color="#ff8d1a"/>
                                </linearGradient>
                            </defs>
                        </svg>
                    </div>
                </div>
            </div>
        </div>
    </section>
@livewire('top-rated-product', ['initialPage' => $page ?? 1, 'category' => $category ?? null])
@endsection
