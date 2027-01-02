@if (isset($alternativeBusiness) && $alternativeBusiness->count() > 0 && !$business->isAffiliatedForCountry())
<section class="software-like alt-cards-redesign p_50 light" id="section9">
    @once
    <style>
        .alt-cards-redesign {
            background: transparent !important;
            padding: 20px 0 32px !important;
            border-radius: 0 !important;
        }
        .alt-cards-redesign .alt-cards-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
        }
        .alt-cards-redesign .alt-card-item {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 18px;
            display: flex;
            flex-direction: column;
            min-width: 0;
            box-shadow: 0 2px 8px rgba(0, 35, 71, 0.04);
            cursor: pointer;
        }
        .alt-cards-redesign .alt-card-head {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }
        .alt-cards-redesign .alt-card-logo {
            width: 46px;
            height: 46px;
            flex: 0 0 46px;
            border-radius: 8px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #e8f1ff;
        }
        .alt-cards-redesign .alt-card-logo img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }
        .alt-cards-redesign .alt-card-logo .business-initial-logo {
            font-size: 22px !important;
            width: 46px;
            height: 46px;
            border-radius: 8px;
            background: #e8f1ff;
            color: #007bff;
        }
        .alt-cards-redesign .alt-card-name {
            font-size: 15px;
            font-weight: 700;
            color: #002347;
            line-height: 1.25;
            margin: 0 0 3px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .alt-cards-redesign .alt-card-rating {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 13px;
            color: #002347;
            line-height: 1;
        }
        .alt-cards-redesign .alt-card-rating .rating-stars {
            display: inline-flex;
            align-items: center;
            gap: 1px;
            font-size: 12px;
        }
        .alt-cards-redesign .alt-card-desc {
            font-size: 13px;
            color: #475569;
            line-height: 1.45;
            margin: 0 0 12px;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .alt-cards-redesign .alt-card-usps {
            list-style: none;
            margin: 0 0 14px;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .alt-cards-redesign .alt-card-usps li {
            display: flex;
            align-items: flex-start;
            gap: 7px;
            font-size: 12.5px;
            color: #002347;
            line-height: 1.35;
        }
        .alt-cards-redesign .alt-card-usps li i {
            color: #16a34a;
            font-size: 12px;
            margin-top: 2px;
            flex-shrink: 0;
        }
        .alt-cards-redesign .alt-card-actions {
            margin-top: auto;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .alt-cards-redesign .alt-card-actions a {
            flex: 1 1 0%;
            min-width: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            padding: 9px 10px;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 600;
            line-height: 1.2;
            text-decoration: none;
            white-space: nowrap;
        }
        .alt-cards-redesign .alt-btn-profile {
            background: #ffffff;
            color: #002347;
            border: 1px solid #cbd5e1;
        }
        .alt-cards-redesign .alt-btn-profile:hover {
            background: #f8fafc;
            color: #002347;
            border-color: #94a3b8;
        }
        .alt-cards-redesign .alt-btn-visit {
            background: var(--color-primary-orange, #fb5c28);
            color: #ffffff;
            border: 1px solid var(--color-primary-orange, #fb5c28);
        }
        .alt-cards-redesign .alt-btn-visit:hover {
            background: var(--color-orange-hover, #e64a19);
            color: #ffffff;
        }
        @media (max-width: 991.98px) {
            .alt-cards-redesign .alt-cards-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 575.98px) {
            .alt-cards-redesign .alt-cards-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
    @endonce
    @php
        $bNameAlt = $business->translations->first()->name ?? $business->name ?? 'Business';
        $bizAltFallbackH2 = 'Best ' . $bNameAlt . ' alternatives';
        $bizAltFallbackSub = "Looking for alternatives to {$bNameAlt}? Compare top-rated alternatives and competitors to find the best match.";
        $resolvedBizAlternatives = \App\Services\ContentTemplateService::resolveBusinessSection(
            $business,
            'profile_alternatives',
            getCurrentLanguageID()
        );
        $finalBizAltH2 = !empty($resolvedBizAlternatives['headline']) ? $resolvedBizAlternatives['headline'] : $bizAltFallbackH2;
        $finalBizAltSubtext = !empty($resolvedBizAlternatives['subtext']) ? $resolvedBizAlternatives['subtext'] : $bizAltFallbackSub;
        $languageObjAlt = \App\Models\Language::where('lang_code', app()->getLocale())->first();
        $expectedAlternativesSlug = !empty($languageObjAlt->alternatives_slug) ? $languageObjAlt->alternatives_slug : 'alternatives';
        $currentBizSlugAlt = !empty($business->translations->first()->slug)
            ? $business->translations->first()->slug
            : (!empty($business->slug) ? $business->slug : (string) $business->id);
    @endphp
    <div class="sftwre-asana-hd mb-3">
        <h2 style="font-size: 24px; font-weight: 700; color: #002347; margin-bottom: 6px;">
            {!! \App\Services\ContentTemplateService::cleanHeading($finalBizAltH2) !!}
        </h2>
        @if(!empty($finalBizAltSubtext))
            <div style="font-size: 15px; color: #475569; line-height: 1.5;">
                {!! $finalBizAltSubtext !!}
            </div>
        @endif
    </div>

    <div class="alt-cards-grid">
        @foreach ($alternativeBusiness as $altbusiness)
            @if ($altbusiness->id == $business->id)
                @continue
            @endif
            @php
                $altTrans = $altbusiness->translations->first();
                $altName = $altTrans?->name ?? $altbusiness->name ?? 'Business';
                $altSlug = !empty($altTrans?->slug) ? $altTrans->slug : (!empty($altbusiness->slug) ? $altbusiness->slug : (string) $altbusiness->id);
                $altProfileUrl = route('user.product_detail', ['locale' => app()->getLocale(), 'id' => $altSlug]);
                $altTrackedUrl = $altbusiness->isAffiliatedForCountry() ? $altbusiness->getTrackedUrl() : null;
                $altStats = $alternativeRatings[$altbusiness->id] ?? ['overall' => 0];
                $altRatingAvg = (float) ($altStats['overall'] ?? 0);
                if ($altRatingAvg <= 0 && !empty($altbusiness->display_rating)) {
                    $altRatingAvg = (float) $altbusiness->display_rating;
                }
                $altDescRaw = trim(strip_tags((string) ($altTrans?->short_description ?? $altTrans?->description ?? '')));
                $altUsps = $altbusiness->relationLoaded('usps') ? $altbusiness->usps->take(3) : collect();
            @endphp
            <div class="alt-card-item"
                onclick="if(!event.target.closest('a')) { window.location.href = '{{ $altProfileUrl }}'; }">
                <div class="alt-card-head">
                    <div class="alt-card-logo">
                        <x-business-logo :business="$altbusiness" :name="$altName" />
                    </div>
                    <div style="min-width: 0; flex: 1;">
                        <p class="alt-card-name" title="{{ $altName }}">{{ $altName }}</p>
                        @if ($altRatingAvg > 0)
                        <div class="alt-card-rating">
                            <span class="fw-semibold">{{ formatRating($altRatingAvg) }}</span>
                            <div class="rating-stars" aria-hidden="true">
                                @for ($i = 1; $i <= 5; $i++)
                                    @if ($i <= floor($altRatingAvg))
                                        <i class="fas fa-star text-warning"></i>
                                    @elseif ($i - 0.5 <= $altRatingAvg)
                                        <i class="fas fa-star-half-alt text-warning"></i>
                                    @else
                                        <i class="far fa-star text-warning"></i>
                                    @endif
                                @endfor
                            </div>
                        </div>
                        @endif
                    </div>
                </div>

                @if ($altDescRaw !== '')
                    <p class="alt-card-desc">{{ \Illuminate\Support\Str::limit($altDescRaw, 120) }}</p>
                @endif

                @if ($altUsps->isNotEmpty())
                    <ul class="alt-card-usps">
                        @foreach ($altUsps as $altUsp)
                            <li>
                                <i class="fas fa-check" aria-hidden="true"></i>
                                <span>{{ $altUsp->text }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <div class="alt-card-actions">
                    <a href="{{ $altProfileUrl }}" class="alt-btn-profile">
                        {{ static_text('profile_and_reviews') ?: 'Profile & reviews' }}
                    </a>
                    @if ($altTrackedUrl)
                        <a href="{{ $altTrackedUrl }}" target="_blank" rel="sponsored noopener" class="alt-btn-visit">
                            <span>{{ static_text('visit_website') ?: 'Visit website' }}</span>
                            <i class="fas fa-external-link-alt" style="font-size: 10px;" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <div class="text-center mt-3">
        <a href="{{ route('business.alternatives', ['locale' => app()->getLocale(), 'business_slug' => $currentBizSlugAlt, 'alternatives_slug' => $expectedAlternativesSlug]) }}"
            class="view-more-link"
            style="font-size: 14px; font-weight: 600; color: #002347; text-decoration: none;">
            View more alternatives
        </a>
    </div>
</section>
@endif
