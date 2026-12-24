@extends('user_layout.master')

@php
    $c = $claimContent ?? \App\Services\ContentTemplateService::CLAIM_BUSINESS_DEFAULTS;
    $claimText = static function (string $key, string $part = 'headline') use ($c): string {
        return (string) ($c[$key][$part] ?? (\App\Services\ContentTemplateService::CLAIM_BUSINESS_DEFAULTS[$key][$part] ?? ''));
    };

    $whyBullets = array_values(array_filter(
        array_map('trim', preg_split('/\r\n|\r|\n/', $claimText('claim_why_bullets', 'headline'))),
        static fn ($line) => $line !== ''
    ));

    $resolvedMetaTitle = !empty($metaTitle) ? $metaTitle : 'Claim your Business Profile | Localio';
    $resolvedMetaDesc = !empty($metaDescription) ? $metaDescription : 'Claim your business profile on Localio to respond to customer reviews, get more ratings, manage your team, and build credibility.';
    $currentLocale = app()->getLocale() ?: 'en-us';
@endphp

@section('meta_title', format_meta_text($resolvedMetaTitle))
@section('meta_description', format_meta_text($resolvedMetaDesc))
@section('body_class', 'claim-page')

@push('styles')
<style>
    /* ── Claim Business Profile Page ───────────────────────────────────── */
    body.claim-page #main-content {
        background: #ffffff;
    }

    .claim-hero-sec {
        background: linear-gradient(180deg, #f3f7fc 0%, #f8fafd 100%);
        border-bottom: 1px solid #e6edf5;
        padding: 132px 0 38px;
    }
    .claim-hero-copy h1 {
        color: var(--color-dark-blue-text, #002347) !important;
        font-size: 34px !important;
        font-weight: 700 !important;
        line-height: 1.25 !important;
        margin: 0 0 10px;
        text-align: left;
    }
    .claim-hero-copy p {
        color: #334155;
        font-size: 16px;
        line-height: 1.55;
        margin: 0;
        max-width: 52ch;
    }
    .claim-hero-visual {
        width: 280px;
        max-width: 100%;
    }
    .claim-hero-visual svg {
        display: block;
        width: 100%;
        height: auto;
    }

    .claim-main-wrap {
        padding: 52px 0 76px;
    }

    /* Search Card (Matches Mockup) */
    .claim-search-card {
        background: #f1f5fb;
        border: 1px solid #e2eaf4;
        border-radius: 14px;
        padding: 28px 32px;
        margin: 0 auto 52px;
        max-width: 1040px;
    }
    .claim-search-card-inner {
        display: flex;
        align-items: flex-start;
        gap: 24px;
    }
    .claim-search-badge {
        flex: 0 0 68px;
        width: 68px;
        height: 68px;
        border-radius: 14px;
        background: #e6eef9;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #1e4273;
        font-size: 28px;
    }
    .claim-search-content {
        flex: 1 1 auto;
        min-width: 0;
    }
    .claim-search-content h2 {
        color: var(--color-dark-blue-text, #002347) !important;
        font-size: 24px !important;
        font-weight: 700 !important;
        line-height: 1.3 !important;
        margin: 0 0 6px;
    }
    .claim-search-content .claim-search-sub {
        color: #475569;
        font-size: 14.5px;
        line-height: 1.45;
        margin: 0 0 14px;
    }
    .claim-search-box {
        position: relative;
    }
    .claim-search-field {
        position: relative;
    }
    .claim-search-field i.fa-search {
        position: absolute;
        left: 15px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748b;
        font-size: 15px;
        pointer-events: none;
    }
    .claim-search-box input {
        height: 46px;
        border-radius: 8px;
        border: 1.5px solid #2b4c7e;
        background: #ffffff;
        padding: 0 42px;
        font-size: 15px;
        color: #0f172a;
        box-shadow: none;
    }
    .claim-search-box input:focus {
        border-color: #003f7d;
        box-shadow: 0 0 0 3px rgba(0, 63, 125, 0.12);
    }
    .claim-search-spinner {
        position: absolute;
        right: 14px;
        top: 50%;
        transform: translateY(-50%);
        display: none;
    }
    .claim-auth-note {
        margin-top: 10px;
        font-size: 12.5px;
        color: #64748b;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .search-results-dropdown {
        position: absolute;
        top: 50px;
        left: 0;
        right: 0;
        background: #ffffff;
        border-radius: 10px;
        box-shadow: 0 12px 32px rgba(15, 23, 42, 0.14);
        border: 1px solid #d7e1ed;
        z-index: 999;
        max-height: 360px;
        overflow-y: auto;
        display: none;
    }
    .search-item {
        padding: 12px 16px;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        transition: background 0.15s ease;
    }
    .search-item:last-child {
        border-bottom: 0;
    }
    .search-item:hover {
        background: #f4f8fd;
    }
    .biz-avatar {
        width: 42px;
        height: 42px;
        flex: 0 0 42px;
        border-radius: 8px;
        background: #e9f0f8;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        color: #003f7d;
        object-fit: contain;
    }

    /* 4-Column Benefits Strip */
    .claim-benefits-strip {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0;
        margin: 0 auto 52px;
        padding: 8px 0;
    }
    .claim-benefit-item {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        padding: 8px 20px;
        position: relative;
    }
    .claim-benefit-item + .claim-benefit-item::before {
        content: "";
        position: absolute;
        left: 0;
        top: 6px;
        bottom: 6px;
        width: 1px;
        background: #e5ebf3;
    }
    .claim-icon-box {
        flex: 0 0 42px;
        width: 42px;
        height: 42px;
        border-radius: 10px;
        background: #eef4fb;
        color: #1e4273;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 17px;
    }
    .claim-benefit-item h3 {
        color: #0f172a !important;
        font-size: 15px !important;
        font-weight: 700;
        line-height: 1.3 !important;
        margin: 0 0 4px;
    }
    .claim-benefit-item p {
        color: #475569;
        font-size: 13px;
        line-height: 1.45;
        margin: 0;
    }

    /* Why Claim + How It Works Cards Row */
    .claim-info-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 24px;
        margin-bottom: 52px;
    }
    .claim-info-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 26px 28px;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
    }
    .claim-info-card h2 {
        color: var(--color-dark-blue-text, #002347) !important;
        font-size: 24px !important;
        font-weight: 700 !important;
        line-height: 1.3 !important;
        margin: 0 0 8px;
    }
    .claim-info-card .claim-info-sub {
        color: #475569;
        font-size: 14px;
        line-height: 1.5;
        margin: 0 0 18px;
    }
    .claim-why-list {
        list-style: none;
        padding: 0;
        margin: 0;
        display: flex;
        flex-direction: column;
        gap: 12px;
    }
    .claim-why-list li {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        color: #1e293b;
        font-size: 14px;
        line-height: 1.45;
    }
    .claim-check-circle {
        flex: 0 0 20px;
        width: 20px;
        height: 20px;
        border-radius: 50%;
        background: #22c55e;
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 10px;
        margin-top: 1px;
    }

    /* How It Works Steps */
    .claim-how-steps {
        display: grid;
        grid-template-columns: 1fr auto 1fr auto 1fr;
        align-items: start;
        gap: 10px;
        margin-top: 14px;
    }
    .claim-how-step {
        text-align: center;
    }
    .claim-how-icon {
        width: 56px;
        height: 56px;
        border-radius: 12px;
        background: #eef4fb;
        color: #1e4273;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
        margin-bottom: 12px;
    }
    .claim-how-icon.is-primary {
        background: #2563eb;
        color: #ffffff;
    }
    .claim-how-step h3 {
        color: #0f172a !important;
        font-size: 14px !important;
        font-weight: 700;
        line-height: 1.3 !important;
        margin: 0 0 5px;
    }
    .claim-how-step p {
        color: #475569;
        font-size: 12.5px;
        line-height: 1.45;
        margin: 0;
    }
    .claim-how-arrow {
        color: #94a3b8;
        font-size: 14px;
        padding-top: 20px;
    }

    /* What You Can Do After Claiming */
    .claim-after-box {
        background: #f1f5fb;
        border: 1px solid #e2eaf4;
        border-radius: 14px;
        padding: 24px 26px;
    }
    .claim-after-box h2 {
        color: var(--color-dark-blue-text, #002347) !important;
        font-size: 24px !important;
        font-weight: 700 !important;
        line-height: 1.3 !important;
        margin: 0 0 6px;
    }
    .claim-after-box .claim-after-sub {
        color: #475569;
        font-size: 13.5px;
        line-height: 1.45;
        margin: 0 0 18px;
    }
    .claim-after-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
    }
    .claim-after-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 16px;
        display: flex;
        align-items: flex-start;
        gap: 12px;
        height: 100%;
    }
    .claim-after-card .claim-icon-box {
        flex: 0 0 38px;
        width: 38px;
        height: 38px;
        font-size: 15px;
    }
    .claim-after-card h3 {
        color: #0f172a !important;
        font-size: 14px !important;
        font-weight: 700;
        line-height: 1.3 !important;
        margin: 0 0 4px;
    }
    .claim-after-card p {
        color: #475569;
        font-size: 12.5px;
        line-height: 1.45;
        margin: 0;
    }

    /* Existing Claim Wizard Styling */
    .claim-wizard-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 32px;
        box-shadow: 0 6px 24px rgba(0, 35, 71, 0.06);
        max-width: 820px;
        margin: 0 auto 32px;
    }
    .selected-biz-header {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 18px 20px;
        margin-bottom: 24px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .claim-step-indicator {
        display: flex;
        align-items: center;
        margin-bottom: 26px;
        padding-bottom: 14px;
        border-bottom: 1px solid #eef2f6;
    }
    .step-pill {
        display: flex;
        align-items: center;
        font-weight: 600;
        font-size: 14px;
        color: #64748b;
    }
    .step-pill.active {
        color: #003f7d;
    }
    .step-num {
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: #e2e8f0;
        color: #475569;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-right: 8px;
        font-size: 13px;
        font-weight: 700;
        flex: none;
    }
    .step-pill.active .step-num {
        background: #003f7d;
        color: #fff;
    }
    .radio-card {
        border: 2px solid #e2e8f0;
        border-radius: 8px;
        padding: 14px 18px;
        cursor: pointer;
        margin-bottom: 12px;
        transition: border-color 0.15s ease, background 0.15s ease;
        display: flex;
        align-items: center;
    }
    .radio-card:hover {
        border-color: #94a3b8;
    }
    .radio-card.selected {
        border-color: #003f7d;
        background: #f0f6fc;
    }
    .radio-card input {
        margin-right: 12px;
    }
    .verify-tab-btn {
        padding: 12px 20px;
        border-radius: 8px;
        font-weight: 600;
        border: 1px solid #cbd5e1;
        background: #fff;
        color: #475569;
        cursor: pointer;
        transition: all 0.2s;
    }
    .verify-tab-btn.active {
        background: #003f7d;
        color: #fff;
        border-color: #003f7d;
    }
    .code-input-lg {
        font-size: 28px;
        letter-spacing: 12px;
        text-align: center;
        font-weight: 700;
        height: 60px;
        max-width: 260px;
        margin: 0 auto;
        color: #003f7d;
    }

    /* Responsive Breakpoints */
    @media (max-width: 991.98px) {
        body.claim-page header,
        body.claim-page header .sec_head {
            position: relative !important;
            inset: auto !important;
            height: auto;
        }
        .claim-hero-sec {
            padding: 28px 0 26px;
        }
        .claim-hero-sec .cat_img_header {
            justify-content: center;
        }
        .claim-hero-visual {
            width: 220px;
        }
        .claim-benefits-strip {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }
        .claim-benefit-item {
            padding: 8px 6px;
        }
        .claim-benefit-item + .claim-benefit-item::before {
            display: none;
        }
        .claim-info-grid {
            grid-template-columns: 1fr;
        }
        .claim-after-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .claim-search-card {
            padding: 20px;
        }
        .claim-search-badge {
            display: none;
        }
        .claim-wizard-card {
            padding: 20px;
        }
        .claim-wizard-card .search-results-dropdown,
        .claim-search-card .search-results-dropdown {
            position: static;
            margin-top: 8px;
            max-height: 42vh;
        }
        .claim-wizard-card .verify-options {
            flex-wrap: wrap;
        }
        .claim-wizard-card .verify-tab-btn {
            flex: 1 1 200px;
        }
        .claim-wizard-card .selected-biz-header {
            flex-wrap: wrap;
        }
        .claim-wizard-card .form-control {
            font-size: 16px;
        }
    }

    @media (max-width: 767.98px) {
        .claim-hero-copy h1 {
            font-size: 24px !important;
        }
        .claim-search-content h2,
        .claim-info-card h2,
        .claim-after-box h2 {
            font-size: 21px !important;
        }
    }

    @media (max-width: 575.98px) {
        .claim-hero-sec {
            padding: 22px 0;
        }
        .claim-main-wrap {
            padding: 36px 0 52px;
        }
        .claim-search-card,
        .claim-benefits-strip,
        .claim-info-grid {
            margin-bottom: 36px;
        }
        .claim-hero-copy p {
            font-size: 15px;
        }
        .claim-benefits-strip,
        .claim-after-grid {
            grid-template-columns: 1fr;
        }
        .claim-info-card,
        .claim-after-box {
            padding: 20px 18px;
        }
        .claim-how-steps {
            grid-template-columns: 1fr;
            gap: 16px;
        }
        .claim-how-arrow {
            padding: 0;
            transform: rotate(90deg);
            justify-self: center;
        }
        .claim-search-card {
            padding: 18px 16px;
        }
        .claim-search-box input {
            font-size: 15px;
            padding: 0 38px;
        }
        .claim-wizard-card .btn-lg {
            width: 100%;
        }
        #auto-actions-row,
        #verify-pane-manual > .d-flex.justify-content-between {
            flex-direction: column;
            gap: 10px;
        }
        #auto-actions-row[style*="display: none"] {
            display: none !important;
        }
    }
</style>
@endpush

@section('content')
<!-- HERO SECTION -->
<section class="claim-hero-sec">
    <div class="container">
        <div class="host-parra row align-items-center justify-content-between">
            <div class="col-md-6 text-start claim-hero-copy">
                <h1>{{ $claimText('claim_hero', 'headline') }}</h1>
                <p>{{ $claimText('claim_hero', 'subtext') }}</p>
            </div>
            <div class="col-md-6 mt-4 mt-md-0 text-end cat_img_header">
                <div class="cat-hero-img-wrap position-relative d-inline-block claim-hero-visual" aria-hidden="true">
                <svg viewBox="0 0 280 185" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <rect x="8" y="22" width="234" height="148" rx="14" fill="#FFFFFF" stroke="#6483A8" stroke-width="2"/>
                    <line x1="8" y1="50" x2="242" y2="50" stroke="#D7E2F0" stroke-width="2"/>
                    <circle cx="28" cy="36" r="4.5" fill="#22C55E"/>
                    <circle cx="43" cy="36" r="4.5" fill="#FBBF24"/>
                    <circle cx="58" cy="36" r="4.5" fill="#60A5FA"/>
                    <rect x="28" y="68" width="44" height="44" rx="10" fill="#EBF2FA"/>
                    <text x="50" y="99" text-anchor="middle" fill="#1E4B85" font-size="24" font-weight="800" font-family="Inter, Arial, sans-serif">Z</text>
                    <rect x="88" y="74" width="110" height="11" rx="5.5" fill="#E2E9F3"/>
                    <rect x="88" y="95" width="76" height="10" rx="5" fill="#ECF1F7"/>
                    <g transform="translate(28, 128)">
                        <path d="M9 1.5l2.3 4.7 5.2.8-3.8 3.6.9 5.2L9 13.3l-4.6 2.5.9-5.2L1.5 7l5.2-.8L9 1.5z" fill="#FF6B2C"/>
                        <path d="M31 1.5l2.3 4.7 5.2.8-3.8 3.6.9 5.2-4.6-2.5-4.6 2.5.9-5.2L23.5 7l5.2-.8L31 1.5z" fill="#FF6B2C"/>
                        <path d="M53 1.5l2.3 4.7 5.2.8-3.8 3.6.9 5.2-4.6-2.5-4.6 2.5.9-5.2L45.5 7l5.2-.8L53 1.5z" fill="#FF6B2C"/>
                        <path d="M75 1.5l2.3 4.7 5.2.8-3.8 3.6.9 5.2-4.6-2.5-4.6 2.5.9-5.2L67.5 7l5.2-.8L75 1.5z" fill="#FF6B2C"/>
                        <path d="M97 1.5l2.3 4.7 5.2.8-3.8 3.6.9 5.2-4.6-2.5-4.6 2.5.9-5.2L89.5 7l5.2-.8L97 1.5z" fill="#FF6B2C"/>
                    </g>
                    <path d="M214 68l-11 40 13-7 13 7-11-40z" fill="#60A5FA" opacity="0.9"/>
                    <path d="M236 68l13 40-13-7-10 6 10-39z" fill="#3B82F6"/>
                    <circle cx="231" cy="44" r="30" fill="#60A5FA" stroke="#FFFFFF" stroke-width="4"/>
                    <circle cx="231" cy="44" r="22" fill="#3B82F6"/>
                    <path d="M221 44.5l6.8 6.8L242 37" stroke="#FFFFFF" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- MAIN CONTENT -->
<div class="claim-main-wrap">
    <div class="container">

        <!-- SEARCH CARD -->
        <div id="section-search" class="claim-search-card" style="{{ $selectedBusiness ? 'display: none;' : '' }}">
            <div class="claim-search-card-inner">
                <div class="claim-search-badge" aria-hidden="true">
                    <i class="fas fa-search"></i>
                </div>
                <div class="claim-search-content">
                    <h2>{{ $claimText('claim_search', 'headline') }}</h2>
                    <p class="claim-search-sub">{{ $claimText('claim_search', 'subtext') }}</p>

                    <div class="claim-search-box">
                        <div class="claim-search-field">
                            <i class="fas fa-search" aria-hidden="true"></i>
                            <input type="text"
                                   id="biz-search-input"
                                   aria-label="{{ $claimText('claim_search', 'headline') }}"
                                   class="form-control"
                                   placeholder="{{ $claimText('claim_search_placeholder', 'headline') }}"
                                   autocomplete="off">
                            <div id="search-spinner" class="claim-search-spinner">
                                <i class="fas fa-spinner fa-spin text-primary"></i>
                            </div>
                        </div>
                        <div id="search-dropdown" class="search-results-dropdown" role="listbox" aria-label="Business search results"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- WIZARD SECTION (Shown when a business is selected) -->
        <div id="section-wizard" class="claim-wizard-card" style="{{ $selectedBusiness ? '' : 'display: none;' }}">
            <!-- Selected Business Card Header -->
            <div class="selected-biz-header">
                <div class="d-flex align-items-center" style="min-width: 0;">
                    <div id="selected-biz-icon-container" class="me-3" style="margin-right: 14px;">
                        @if(!empty($selectedBusinessIconUrl))
                            <img src="{{ $selectedBusinessIconUrl }}" class="biz-avatar" alt="">
                        @else
                            <div class="biz-avatar" id="selected-biz-avatar-letter">{{ strtoupper(mb_substr($selectedBusinessName ?? 'B', 0, 1)) }}</div>
                        @endif
                    </div>
                    <div style="min-width: 0;">
                        <h3 class="mb-1 fw-bold text-truncate" id="selected-biz-name" style="color: #0f172a; font-size: 1.25rem; line-height: 1.3;">
                            {{ $selectedBusinessName ?? 'Business Name' }}
                        </h3>
                        <div style="font-size: 13px; color: #64748b;">
                            <span id="selected-biz-domain"><i class="fas fa-globe me-1"></i> {{ $selectedBusiness?->website_domain ?: 'Domain not specified' }}</span>
                            <span class="mx-2">&bull;</span>
                            <span id="selected-biz-category">{{ $selectedBusinessCategory ?? 'Category' }}</span>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" onclick="resetToSearch()">
                    <i class="fas fa-search me-1"></i> Change
                </button>
            </div>

            <!-- Steps Indicator -->
            <div class="claim-step-indicator">
                <div class="step-pill active" id="step-pill-1">
                    <span class="step-num">1</span> Connection &amp; Role
                </div>
                <i class="fas fa-chevron-right text-muted mx-3" style="font-size: 12px;"></i>
                <div class="step-pill" id="step-pill-2">
                    <span class="step-num">2</span> Verification
                </div>
            </div>

            <!-- STEP 1: Connection & Role -->
            <div id="step-1-content">
                <h3 class="fw-bold mb-3" id="connection-question-title" style="font-size: 1.25rem; line-height: 1.3; color: #0f172a;">
                    How are you connected to {{ $selectedBusinessName ?? 'this business' }}?
                </h3>

                <div class="mb-4">
                    <label class="radio-card selected" onclick="selectRadio(this, 'owner')">
                        <input type="radio" name="connection_type" value="owner" checked>
                        <span>
                            <span class="d-block fw-bold text-dark">Owner</span>
                            <small class="text-muted d-block">I founded or own this business.</small>
                        </span>
                    </label>

                    <label class="radio-card" onclick="selectRadio(this, 'employee')">
                        <input type="radio" name="connection_type" value="employee">
                        <span>
                            <span class="d-block fw-bold text-dark">Employee</span>
                            <small class="text-muted d-block">I work directly at this business.</small>
                        </span>
                    </label>

                    <label class="radio-card" onclick="selectRadio(this, 'representative')">
                        <input type="radio" name="connection_type" value="representative">
                        <span>
                            <span class="d-block fw-bold text-dark">Authorized representative</span>
                            <small class="text-muted d-block">I am officially authorized to speak on behalf of this company.</small>
                        </span>
                    </label>

                    <label class="radio-card" onclick="selectRadio(this, 'agency')">
                        <input type="radio" name="connection_type" value="agency">
                        <span>
                            <span class="d-block fw-bold text-dark">Agency managing this business</span>
                            <small class="text-muted d-block">We manage public relations, marketing, or reviews for this client.</small>
                        </span>
                    </label>

                    <label class="radio-card" onclick="selectRadio(this, 'other')">
                        <input type="radio" name="connection_type" value="other">
                        <span>
                            <span class="d-block fw-bold text-dark">Other</span>
                            <small class="text-muted d-block">Other professional affiliation with this organization.</small>
                        </span>
                    </label>
                </div>

                <!-- Agency Confirmation Checkbox -->
                <div id="agency-confirmation-box" class="alert alert-warning mb-4" style="display: none;">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="agency_authorized_check">
                        <label class="form-check-label fw-bold text-dark" for="agency_authorized_check">
                            I confirm that our agency is legally authorized to act for and represent this business on Localio.
                        </label>
                    </div>
                </div>

                <!-- Role / Job Title -->
                <div class="mb-4">
                    <label class="form-label fw-bold" style="color: #0f172a;">Your role / job title <span class="text-danger">*</span></label>
                    <input type="text" id="job_title_input" class="form-control form-control-lg" placeholder="e.g. Founder, Marketing Manager, Customer Support Lead" value="{{ Auth::user()?->job_title ?? '' }}">
                    <small class="text-muted">This helps our team and community verify who represents this business.</small>
                </div>

                <div id="step-1-error" class="alert alert-danger mb-3" style="display: none;" role="alert"></div>

                <div class="d-flex justify-content-end">
                    <button type="button" class="btn btn-primary btn-lg px-4" onclick="goToStep2()" style="background: #003f7d; border-color: #003f7d;">
                        Continue to Verification <i class="fas fa-arrow-right ms-2"></i>
                    </button>
                </div>
            </div>

            <!-- STEP 2: Verification Choice -->
            <div id="step-2-content" style="display: none;">
                <h3 class="fw-bold mb-2" style="font-size: 1.25rem; line-height: 1.3; color: #0f172a;">Verify your authorization</h3>
                <p class="text-muted mb-4">Choose how you'd like to verify your connection to this business.</p>

                <!-- Method Tabs -->
                <div class="d-flex gap-2 mb-4 verify-options">
                    <button type="button" class="verify-tab-btn active" id="tab-btn-auto" onclick="switchVerifyTab('auto')">
                        <i class="fas fa-bolt text-warning me-1"></i> Automatic Verification (Fastest)
                    </button>
                    <button type="button" class="verify-tab-btn" id="tab-btn-manual" onclick="switchVerifyTab('manual')">
                        <i class="fas fa-shield-alt text-info me-1"></i> Manual Verification
                    </button>
                </div>

                <!-- TAB: AUTOMATIC -->
                <div id="verify-pane-auto">
                    <div class="card p-3 mb-4" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                        <h4 class="fw-bold text-dark mb-1" style="font-size: 1rem;">Verify using your work email</h4>
                        <p class="text-muted mb-2" style="font-size: 14px;">
                            Localio automatically verifies claims when your email domain strictly matches the business domain:
                            <strong class="text-primary" id="auto-biz-domain">{{ $selectedBusiness?->website_domain ? '@' . $selectedBusiness->website_domain : '@company.com' }}</strong>
                        </p>
                        <div class="badge bg-success p-2 text-start" style="width: fit-content; font-size: 13px;">
                            &#10003; Example: name@<span id="auto-example-domain">{{ $selectedBusiness?->website_domain ?: 'company.com' }}</span>
                        </div>
                        <small class="text-muted mt-2">
                            Personal email providers (e.g. @gmail.com, @yahoo.com) cannot be verified automatically.
                        </small>
                    </div>

                    <div class="mb-4" id="auto-email-input-box">
                        <label class="form-label fw-bold">Work email address <span class="text-danger">*</span></label>
                        <input type="email" id="work_email_input" class="form-control form-control-lg" placeholder="name@yourcompany.com">
                        <div id="auto-email-error" class="text-danger mt-2 fw-bold" style="display: none; font-size: 14px;" role="alert"></div>
                    </div>

                    <!-- CODE VERIFICATION SUB-STEP -->
                    <div id="auto-code-box" style="display: none;" class="text-center p-4 border rounded mb-4 bg-light">
                        <i class="fas fa-envelope-open-text fa-3x text-primary mb-3"></i>
                        <h4 class="fw-bold" style="font-size: 1.2rem;">Enter Verification Code</h4>
                        <p class="text-muted" style="font-size: 14px;">
                            We sent a 6-digit code to <strong id="sent-code-target-email"></strong>.<br>
                            You can also click the link in that email to verify instantly.
                        </p>
                        <div class="my-3">
                            <input type="text" id="verification_code_input" inputmode="numeric" aria-label="Six-digit verification code" maxlength="6" class="form-control form-control-lg code-input-lg" placeholder="123456" autocomplete="one-time-code">
                        </div>
                        <div id="code-error" class="text-danger fw-bold mb-3" style="display: none;" role="alert"></div>
                        <button type="button" id="btn-verify-code" class="btn btn-success btn-lg px-4" onclick="submitVerificationCode()">
                            <i class="fas fa-check-circle me-1"></i> Verify &amp; Claim Profile
                        </button>
                        <div class="mt-3">
                            <button type="button" id="btn-resend-code" onclick="resendVerificationCode()" class="btn btn-link text-muted p-0" style="font-size: 13px;">
                                Didn't receive code? Resend Code
                            </button>
                            <div id="resend-status" class="small mt-1" style="display: none;"></div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between" id="auto-actions-row">
                        <button type="button" class="btn btn-outline-secondary" onclick="goToStep1()">
                            <i class="fas fa-arrow-left me-1"></i> Back
                        </button>
                        <button type="button" class="btn btn-primary btn-lg px-4" id="btn-send-code" onclick="submitStartClaim('automatic')" style="background: #003f7d; border-color: #003f7d;">
                            Send Verification Code <i class="fas fa-paper-plane ms-2"></i>
                        </button>
                    </div>
                </div>

                <!-- TAB: MANUAL -->
                <div id="verify-pane-manual" style="display: none;">
                    <div class="card p-3 mb-4" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                        <h4 class="fw-bold text-dark mb-1" style="font-size: 1rem;">Request Manual Verification</h4>
                        <p class="text-muted mb-0" style="font-size: 14px;">
                            Can't use an official domain email? Provide evidence of authorization (company documents, official corporate registry, or official channel proof) and our team will review manually.
                        </p>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Contact email for updates</label>
                        <input type="email" id="manual_email_input" class="form-control" placeholder="your-email@example.com" value="{{ Auth::user()?->email ?? '' }}">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Role / Company details &amp; authorization explanation</label>
                        <textarea id="evidence_text_input" class="form-control" rows="3" placeholder="Explain your position, relationship with the business, and why manual verification is required..."></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Evidence from official business channel</label>
                        <input type="text" id="evidence_channel_input" class="form-control" placeholder="e.g. Link to official team page, LinkedIn verified company profile, or support ticket">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Official business documentation (Optional)</label>
                        <input type="file" id="evidence_doc_input" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                        <small class="text-muted">Accepts PDF, JPG, PNG, DOC (max 10MB). E.g. Certificate of incorporation, utility bill, or agency authorization letter.</small>
                    </div>

                    <div id="manual-error" class="alert alert-danger mb-3" style="display: none;" role="alert"></div>

                    <div class="d-flex justify-content-between">
                        <button type="button" class="btn btn-outline-secondary" onclick="goToStep1()">
                            <i class="fas fa-arrow-left me-1"></i> Back
                        </button>
                        <button type="button" class="btn btn-primary btn-lg px-4" id="btn-submit-manual" onclick="submitStartClaim('manual')" style="background: #003f7d; border-color: #003f7d;">
                            Submit for Manual Review <i class="fas fa-check ms-2"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- SUCCESS STATE -->
            <div id="claim-success-box" style="display: none;" class="text-center p-4">
                <div class="mb-3 text-success">
                    <i class="fas fa-check-circle fa-4x"></i>
                </div>
                <h3 class="fw-bold" id="success-title">Profile Claim Submitted!</h3>
                <p class="text-muted mb-4" id="success-message"></p>
                <a href="{{ route('user-dashboard', ['locale' => $currentLocale]) }}" class="btn btn-primary btn-lg px-4" id="success-action-btn" style="background: #003f7d; border-color: #003f7d;">
                    Go to Dashboard
                </a>
            </div>
        </div>

        <!-- 4-COLUMN BENEFITS STRIP -->
        <div class="claim-benefits-strip">
            <div class="claim-benefit-item">
                <div class="claim-icon-box" aria-hidden="true"><i class="far fa-comment-dots"></i></div>
                <div>
                    <h3>{{ $claimText('claim_benefit_1', 'headline') }}</h3>
                    <p>{{ $claimText('claim_benefit_1', 'subtext') }}</p>
                </div>
            </div>
            <div class="claim-benefit-item">
                <div class="claim-icon-box" aria-hidden="true"><i class="fas fa-chart-bar"></i></div>
                <div>
                    <h3>{{ $claimText('claim_benefit_2', 'headline') }}</h3>
                    <p>{{ $claimText('claim_benefit_2', 'subtext') }}</p>
                </div>
            </div>
            <div class="claim-benefit-item">
                <div class="claim-icon-box" aria-hidden="true"><i class="fas fa-users"></i></div>
                <div>
                    <h3>{{ $claimText('claim_benefit_3', 'headline') }}</h3>
                    <p>{{ $claimText('claim_benefit_3', 'subtext') }}</p>
                </div>
            </div>
            <div class="claim-benefit-item">
                <div class="claim-icon-box" aria-hidden="true"><i class="fas fa-shield-alt"></i></div>
                <div>
                    <h3>{{ $claimText('claim_benefit_4', 'headline') }}</h3>
                    <p>{{ $claimText('claim_benefit_4', 'subtext') }}</p>
                </div>
            </div>
        </div>

        <!-- WHY CLAIM + HOW IT WORKS -->
        <div class="claim-info-grid">
            <div class="claim-info-card">
                <h2>{{ $claimText('claim_why', 'headline') }}</h2>
                <p class="claim-info-sub">{{ $claimText('claim_why', 'subtext') }}</p>
                <ul class="claim-why-list">
                    @foreach($whyBullets as $bullet)
                        <li>
                            <span class="claim-check-circle" aria-hidden="true"><i class="fas fa-check"></i></span>
                            <span>{{ $bullet }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="claim-info-card">
                <h2>{{ $claimText('claim_how', 'headline') }}</h2>
                <p class="claim-info-sub">{{ $claimText('claim_how', 'subtext') }}</p>
                <div class="claim-how-steps">
                    <div class="claim-how-step">
                        <div class="claim-how-icon" aria-hidden="true"><i class="fas fa-search"></i></div>
                        <h3>{{ $claimText('claim_how_step_1', 'headline') }}</h3>
                        <p>{{ $claimText('claim_how_step_1', 'subtext') }}</p>
                    </div>
                    <div class="claim-how-arrow" aria-hidden="true"><i class="fas fa-arrow-right"></i></div>
                    <div class="claim-how-step">
                        <div class="claim-how-icon" aria-hidden="true"><i class="far fa-user"></i></div>
                        <h3>{{ $claimText('claim_how_step_2', 'headline') }}</h3>
                        <p>{{ $claimText('claim_how_step_2', 'subtext') }}</p>
                    </div>
                    <div class="claim-how-arrow" aria-hidden="true"><i class="fas fa-arrow-right"></i></div>
                    <div class="claim-how-step">
                        <div class="claim-how-icon" style="background: #214787; color:#fdfdfd;" aria-hidden="true"><i class="fas fa-check"></i></div>
                        <h3>{{ $claimText('claim_how_step_3', 'headline') }}</h3>
                        <p>{{ $claimText('claim_how_step_3', 'subtext') }}</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- WHAT YOU CAN DO AFTER CLAIMING -->
        <div class="claim-after-box">
            <h2>{{ $claimText('claim_after', 'headline') }}</h2>
            <p class="claim-after-sub">{{ $claimText('claim_after', 'subtext') }}</p>
            <div class="claim-after-grid">
                <div class="claim-after-card">
                    <div class="claim-icon-box" aria-hidden="true"><i class="far fa-comment"></i></div>
                    <div>
                        <h3>{{ $claimText('claim_after_1', 'headline') }}</h3>
                        <p>{{ $claimText('claim_after_1', 'subtext') }}</p>
                    </div>
                </div>
                <div class="claim-after-card">
                    <div class="claim-icon-box" aria-hidden="true"><i class="fas fa-pencil-alt"></i></div>
                    <div>
                        <h3>{{ $claimText('claim_after_2', 'headline') }}</h3>
                        <p>{{ $claimText('claim_after_2', 'subtext') }}</p>
                    </div>
                </div>
                <div class="claim-after-card">
                    <div class="claim-icon-box" aria-hidden="true"><i class="fas fa-users"></i></div>
                    <div>
                        <h3>{{ $claimText('claim_after_3', 'headline') }}</h3>
                        <p>{{ $claimText('claim_after_3', 'subtext') }}</p>
                    </div>
                </div>
                <div class="claim-after-card">
                    <div class="claim-icon-box" aria-hidden="true"><i class="fas fa-shield-alt"></i></div>
                    <div>
                        <h3>{{ $claimText('claim_after_4', 'headline') }}</h3>
                        <p>{{ $claimText('claim_after_4', 'subtext') }}</p>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
    let selectedBusinessId = {{ $selectedBusiness?->id ?? 'null' }};
    let currentBizDomain = @json($selectedBusiness?->website_domain ?? '');
    let activeClaimId = null;
    let searchTimeout = null;
    let searchController = null;
    let latestSearchResults = [];

    const isLoggedIn = {{ Auth::check() ? 'true' : 'false' }};
    const claimRoutes = {
        search: @json(route('claim.search', ['locale' => $currentLocale])),
        start: @json(route('claim.start', ['locale' => $currentLocale])),
        verifyCode: @json(route('claim.verify_code', ['locale' => $currentLocale])),
        resendCode: @json(route('claim.resend_code', ['locale' => $currentLocale])),
        dashboard: @json(route('user-dashboard', ['locale' => $currentLocale])),
        login: @json(route('login', ['locale' => $currentLocale])),
    };

    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || @json(csrf_token());
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function extractErrorMessage(data, fallback) {
        if (data && data.errors) {
            const firstKey = Object.keys(data.errors)[0];
            if (firstKey && Array.isArray(data.errors[firstKey]) && data.errors[firstKey].length) {
                return data.errors[firstKey][0];
            }
        }
        return (data && data.message) ? data.message : fallback;
    }

    function checkAuthOrPrompt() {
        if (!isLoggedIn) {
            const loginModal = document.getElementById('login-modal');
            if (loginModal) {
                loginModal.style.display = 'flex';
                loginModal.classList.remove('hidden');
                document.body.classList.add('modal-open');
            } else if (window.Livewire) {
                Livewire.dispatch('show-login-modal');
            } else {
                window.location.href = claimRoutes.login;
            }
            return false;
        }
        return true;
    }

    // ── SEARCH AUTOCOMPLETE (Debounced + AbortController + XSS-safe) ─────────
    const searchInput = document.getElementById('biz-search-input');
    const searchDropdown = document.getElementById('search-dropdown');
    const searchSpinner = document.getElementById('search-spinner');

    const claimMobile = window.matchMedia('(max-width: 991.98px)');
    function revealClaimStep(target = '.claim-step-indicator') {
        if (claimMobile.matches) {
            document.querySelector(target)?.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            clearTimeout(searchTimeout);
            const q = this.value.trim();

            if (q.length < 2) {
                if (searchController) {
                    searchController.abort();
                    searchController = null;
                }
                if (searchSpinner) searchSpinner.style.display = 'none';
                if (searchDropdown) searchDropdown.style.display = 'none';
                return;
            }

            if (searchSpinner) searchSpinner.style.display = 'block';
            searchTimeout = setTimeout(() => {
                if (searchController) {
                    searchController.abort();
                }
                searchController = new AbortController();

                fetch(`${claimRoutes.search}?q=${encodeURIComponent(q)}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: searchController.signal,
                })
                .then(async (res) => {
                    if (!res.ok) {
                        throw new Error('Search request failed');
                    }
                    return res.json();
                })
                .then((data) => {
                    if (searchSpinner) searchSpinner.style.display = 'none';
                    renderSearchResults(Array.isArray(data?.results) ? data.results : []);
                })
                .catch((err) => {
                    if (err && err.name === 'AbortError') return;
                    if (searchSpinner) searchSpinner.style.display = 'none';
                    if (searchDropdown) {
                        searchDropdown.innerHTML = '<div class="p-3 text-muted text-center">Unable to search right now. Please try again.</div>';
                        searchDropdown.style.display = 'block';
                    }
                });
            }, 300);
        });

        // Close dropdown when clicking outside
        document.addEventListener('click', function (e) {
            if (searchDropdown && !searchDropdown.contains(e.target) && e.target !== searchInput) {
                searchDropdown.style.display = 'none';
            }
        });
    }

    function renderSearchResults(items) {
        latestSearchResults = items;
        if (!searchDropdown) return;

        if (!items.length) {
            searchDropdown.innerHTML = '<div class="p-3 text-muted text-center">No businesses found matching your query.</div>';
            searchDropdown.style.display = 'block';
            return;
        }

        let html = '';
        items.forEach((item, idx) => {
            const name = escapeHtml(item.name || 'Business');
            const initial = escapeHtml((item.name || 'B').charAt(0).toUpperCase());
            const domain = escapeHtml(item.website_domain || '');
            const category = escapeHtml(item.category_name || 'Category');
            const metaText = domain ? `${domain} &bull; ${category}` : category;

            const avatarHtml = item.icon_url
                ? `<img src="${escapeHtml(item.icon_url)}" class="biz-avatar" alt="">`
                : `<div class="biz-avatar">${initial}</div>`;

            const claimStatus = item.is_claimed
                ? '<span class="badge bg-secondary">Claimed</span>'
                : '<span class="btn btn-sm btn-primary px-3" style="background:#003f7d; border-color:#003f7d;">Claim</span>';

            html += `
                <div class="search-item" role="option" data-result-index="${idx}">
                    <div class="d-flex align-items-center gap-3" style="min-width:0;">
                        ${avatarHtml}
                        <div style="min-width:0;">
                            <div class="fw-bold text-dark text-truncate">${name}</div>
                            <small class="text-muted text-truncate d-block">${metaText}</small>
                        </div>
                    </div>
                    <div class="flex-shrink-0">${claimStatus}</div>
                </div>
            `;
        });

        searchDropdown.innerHTML = html;
        searchDropdown.style.display = 'block';

        searchDropdown.querySelectorAll('.search-item').forEach((el) => {
            el.addEventListener('click', function () {
                const idx = parseInt(this.dataset.resultIndex, 10);
                if (!Number.isNaN(idx) && latestSearchResults[idx]) {
                    selectBusiness(latestSearchResults[idx]);
                }
            });
        });
    }

    function selectBusiness(biz) {
        if (!checkAuthOrPrompt()) return;

        selectedBusinessId = biz.id;
        currentBizDomain = biz.website_domain || '';

        document.getElementById('selected-biz-name').textContent = biz.name || 'Business';
        document.getElementById('selected-biz-domain').innerHTML = `<i class="fas fa-globe me-1"></i> ${escapeHtml(currentBizDomain || 'Domain not specified')}`;
        document.getElementById('selected-biz-category').textContent = biz.category_name || 'Category';
        document.getElementById('connection-question-title').textContent = `How are you connected to ${biz.name || 'this business'}?`;

        const iconContainer = document.getElementById('selected-biz-icon-container');
        if (biz.icon_url) {
            iconContainer.innerHTML = `<img src="${escapeHtml(biz.icon_url)}" class="biz-avatar" alt="">`;
        } else {
            iconContainer.innerHTML = `<div class="biz-avatar">${escapeHtml((biz.name || 'B').charAt(0).toUpperCase())}</div>`;
        }

        document.getElementById('auto-biz-domain').textContent = currentBizDomain ? `@${currentBizDomain}` : '@company.com';
        document.getElementById('auto-example-domain').textContent = currentBizDomain || 'company.com';

        if (searchDropdown) searchDropdown.style.display = 'none';
        document.getElementById('section-search').style.display = 'none';
        document.getElementById('section-wizard').style.display = 'block';
        revealClaimStep('.selected-biz-header');
    }

    function resetToSearch() {
        document.getElementById('section-wizard').style.display = 'none';
        document.getElementById('section-search').style.display = 'block';
        if (searchInput) searchInput.focus();
    }

    // ── RADIO SELECTION ──────────────────────────────────────────────────────
    function selectRadio(element, val) {
        document.querySelectorAll('.radio-card').forEach(card => card.classList.remove('selected'));
        element.classList.add('selected');
        const input = element.querySelector('input[type="radio"]');
        if (input) input.checked = true;

        const agencyBox = document.getElementById('agency-confirmation-box');
        if (agencyBox) {
            agencyBox.style.display = (val === 'agency') ? 'block' : 'none';
        }
    }

    function goToStep2() {
        if (!checkAuthOrPrompt()) return;

        const errBox = document.getElementById('step-1-error');
        if (errBox) errBox.style.display = 'none';

        const jobTitle = document.getElementById('job_title_input').value.trim();
        if (!jobTitle) {
            if (errBox) {
                errBox.textContent = 'Please enter your role or job title.';
                errBox.style.display = 'block';
            }
            document.getElementById('job_title_input').focus();
            return;
        }

        const connType = document.querySelector('input[name="connection_type"]:checked')?.value || 'owner';
        if (connType === 'agency') {
            const check = document.getElementById('agency_authorized_check');
            if (!check || !check.checked) {
                if (errBox) {
                    errBox.textContent = 'Please confirm that your agency is authorized to represent this business.';
                    errBox.style.display = 'block';
                }
                return;
            }
        }

        document.getElementById('step-1-content').style.display = 'none';
        document.getElementById('step-2-content').style.display = 'block';
        document.getElementById('step-pill-1').classList.remove('active');
        document.getElementById('step-pill-2').classList.add('active');
        revealClaimStep();
    }

    function goToStep1() {
        document.getElementById('step-2-content').style.display = 'none';
        document.getElementById('step-1-content').style.display = 'block';
        document.getElementById('step-pill-2').classList.remove('active');
        document.getElementById('step-pill-1').classList.add('active');
        revealClaimStep();
    }

    function switchVerifyTab(tab) {
        const isAuto = tab === 'auto';
        document.getElementById('tab-btn-auto').classList.toggle('active', isAuto);
        document.getElementById('tab-btn-manual').classList.toggle('active', !isAuto);
        document.getElementById('verify-pane-auto').style.display = isAuto ? 'block' : 'none';
        document.getElementById('verify-pane-manual').style.display = isAuto ? 'none' : 'block';
    }

    // ── SUBMIT CLAIM ─────────────────────────────────────────────────────────
    function submitStartClaim(method) {
        if (!checkAuthOrPrompt()) return;

        const connType = document.querySelector('input[name="connection_type"]:checked')?.value || 'owner';
        const jobTitle = document.getElementById('job_title_input').value.trim();
        const agencyAuth = (connType === 'agency' && document.getElementById('agency_authorized_check').checked) ? 1 : 0;

        const formData = new FormData();
        formData.append('_token', getCsrfToken());
        formData.append('business_id', selectedBusinessId);
        formData.append('connection_type', connType);
        formData.append('job_title', jobTitle);
        formData.append('agency_authorized', agencyAuth);
        formData.append('verification_method', method);

        if (method === 'automatic') {
            const email = document.getElementById('work_email_input').value.trim();
            const errDiv = document.getElementById('auto-email-error');
            errDiv.style.display = 'none';

            if (!email) {
                errDiv.textContent = 'Please enter your official business work email.';
                errDiv.style.display = 'block';
                return;
            }

            formData.append('work_email', email);
            const btn = document.getElementById('btn-send-code');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Sending Code...';

            fetch(claimRoutes.start, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': getCsrfToken() },
                body: formData,
            })
            .then(async (res) => {
                const data = await res.json().catch(() => null);
                if (res.status === 401) {
                    checkAuthOrPrompt();
                    return { handled: true };
                }
                return { ok: res.ok, status: res.status, data };
            })
            .then((result) => {
                if (!result || result.handled) return;
                const { data } = result;
                if (!data || !data.success) {
                    errDiv.textContent = result.status === 419
                        ? 'Your session expired. Please refresh the page and try again.'
                        : extractErrorMessage(data, 'Verification error. Please try again.');
                    errDiv.style.display = 'block';
                    return;
                }
                if (data.already_member && data.redirect_url) {
                    window.location.href = data.redirect_url;
                    return;
                }
                activeClaimId = data.claim_id;
                document.getElementById('sent-code-target-email').textContent = data.work_email;
                document.getElementById('auto-email-input-box').style.display = 'none';
                document.getElementById('auto-actions-row').style.display = 'none';
                document.getElementById('auto-code-box').style.display = 'block';
                document.getElementById('verification_code_input').focus();
            })
            .catch(() => {
                errDiv.textContent = 'A network error occurred. Please try again.';
                errDiv.style.display = 'block';
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = 'Send Verification Code <i class="fas fa-paper-plane ms-2"></i>';
            });
        } else {
            const manualErr = document.getElementById('manual-error');
            if (manualErr) manualErr.style.display = 'none';

            formData.append('work_email', document.getElementById('manual_email_input').value.trim());
            formData.append('evidence_text', document.getElementById('evidence_text_input').value.trim());
            formData.append('evidence_channel', document.getElementById('evidence_channel_input').value.trim());

            const docInput = document.getElementById('evidence_doc_input');
            if (docInput && docInput.files.length) {
                formData.append('evidence_document', docInput.files[0]);
            }

            const btn = document.getElementById('btn-submit-manual');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Submitting...';

            fetch(claimRoutes.start, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': getCsrfToken() },
                body: formData,
            })
            .then(async (res) => {
                const data = await res.json().catch(() => null);
                if (res.status === 401) {
                    checkAuthOrPrompt();
                    return { handled: true };
                }
                return { ok: res.ok, status: res.status, data };
            })
            .then((result) => {
                if (!result || result.handled) return;
                const { data } = result;
                if (!data || !data.success) {
                    if (manualErr) {
                        manualErr.textContent = result.status === 419
                            ? 'Your session expired. Please refresh the page and try again.'
                            : extractErrorMessage(data, 'Submission failed. Please check your details and try again.');
                        manualErr.style.display = 'block';
                    }
                    return;
                }
                showSuccessScreen(
                    'Manual Verification Submitted!',
                    data.message,
                    claimRoutes.dashboard,
                    'Back to Dashboard'
                );
            })
            .catch(() => {
                if (manualErr) {
                    manualErr.textContent = 'A network error occurred. Please try again.';
                    manualErr.style.display = 'block';
                }
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = 'Submit for Manual Review <i class="fas fa-check ms-2"></i>';
            });
        }
    }

    function submitVerificationCode() {
        const code = document.getElementById('verification_code_input').value.trim();
        const errDiv = document.getElementById('code-error');
        const btn = document.getElementById('btn-verify-code');
        errDiv.style.display = 'none';

        if (!/^\d{6}$/.test(code)) {
            errDiv.textContent = 'Please enter the 6-digit verification code.';
            errDiv.style.display = 'block';
            return;
        }

        if (btn) btn.disabled = true;

        fetch(claimRoutes.verifyCode, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({
                claim_id: activeClaimId,
                verification_code: code,
            }),
        })
        .then(async (res) => {
            const data = await res.json().catch(() => null);
            return { status: res.status, data };
        })
        .then(({ status, data }) => {
            if (!data || !data.success) {
                errDiv.textContent = status === 419
                    ? 'Your session expired. Please refresh the page and try again.'
                    : extractErrorMessage(data, 'Invalid code. Please try again.');
                errDiv.style.display = 'block';
                return;
            }
            showSuccessScreen(
                'Profile Verified Successfully!',
                'You now manage this business profile. You can respond to customer reviews, invite team members, and request updates.',
                data.redirect_url || claimRoutes.dashboard,
                'Manage Business Profile'
            );
        })
        .catch(() => {
            errDiv.textContent = 'A network error occurred. Please try again.';
            errDiv.style.display = 'block';
        })
        .finally(() => {
            if (btn) btn.disabled = false;
        });
    }

    function resendVerificationCode() {
        if (!activeClaimId) return;
        const btn = document.getElementById('btn-resend-code');
        const statusEl = document.getElementById('resend-status');
        if (btn) btn.disabled = true;
        if (statusEl) statusEl.style.display = 'none';

        fetch(claimRoutes.resendCode, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({ claim_id: activeClaimId }),
        })
        .then(async (res) => {
            const data = await res.json().catch(() => null);
            return { ok: res.ok, data };
        })
        .then(({ ok, data }) => {
            if (statusEl) {
                statusEl.className = 'small mt-1 ' + (ok && data?.success ? 'text-success' : 'text-danger');
                statusEl.textContent = (data && data.message) ? data.message : (ok ? 'Code resent.' : 'Unable to resend code right now.');
                statusEl.style.display = 'block';
            }
        })
        .catch(() => {
            if (statusEl) {
                statusEl.className = 'small mt-1 text-danger';
                statusEl.textContent = 'Network error. Please try again.';
                statusEl.style.display = 'block';
            }
        })
        .finally(() => {
            if (btn) btn.disabled = false;
        });
    }

    function showSuccessScreen(title, message, btnUrl, btnText) {
        document.getElementById('step-1-content').style.display = 'none';
        document.getElementById('step-2-content').style.display = 'none';
        document.querySelector('.claim-step-indicator').style.display = 'none';

        const successBox = document.getElementById('claim-success-box');
        document.getElementById('success-title').textContent = title;
        document.getElementById('success-message').textContent = message;

        const actionBtn = document.getElementById('success-action-btn');
        actionBtn.href = btnUrl;
        actionBtn.textContent = btnText;

        successBox.style.display = 'block';
        revealClaimStep('#claim-success-box');
    }
</script>
@endsection
