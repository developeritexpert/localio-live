<?php

namespace App\Services;

use App\Models\Language;
use Illuminate\Http\Request;

/**
 * Request-side observation only. A match says nothing about response safety
 * or whether a proxy will bypass a cached page for a returning visitor.
 */
final class PublicPageCachePolicy
{
    public const ATTRIBUTE = 'localio.public_page_candidate_locale';

    private const PATHS = [
        'privacy-policy' => 'privacy-policy',
        'cookie-policy' => 'cookie-policy',
        'terms-condition' => 'Terms-of-service',
        'community-guidelines' => 'community-guidelines',
        'affiliate-disclosure' => 'affiliate-disclosure',
        'copyright-dmca-policy' => 'copyright-dmca-policy',
        'legal-notice' => 'legal-notice',
    ];

    public function __construct(private PublicReferenceData $reference) {}

    // The locale middleware supplies the active language matched to the URL.
    public function inspect(Request $request, Language $language): void
    {
        $request->attributes->remove(self::ATTRIBUTE);
        if (config('cache.public_page_candidates') !== true) {
            return;
        }

        try {
            $path = self::PATHS[$request->route()?->getName()] ?? null;
            $code = strtolower(trim((string) $language->lang_code));
            if (!$path || !$language->status || !$language->id || $code === ''
                || $request->route('locale') !== $code
                || $request->getRequestUri() !== "/$code/$path"
                || $request->getSchemeAndHttpHost() !== rtrim(config('app.url'), '/')
                || !$request->isMethod('GET') || $request->getRealMethod() !== 'GET'
                || $request->query->count() || $request->cookies->count()
                || $request->ajax() || $request->expectsJson() || !$request->acceptsHtml()) {
                return;
            }

            foreach (['Cookie', 'Authorization', 'X-Livewire', 'X-Livewire-Navigate',
                'X-CSRF-TOKEN', 'X-XSRF-TOKEN', 'X-Requested-With', 'Range'] as $header) {
                if ($request->headers->has($header)) {
                    return;
                }
            }

            // StartSession can already have generated a token for a brand-new visitor.
            if ($request->user() !== null || ($request->hasSession()
                && array_diff(array_keys($request->session()->all()), ['_token']))) {
                return;
            }

            $countryId = $this->reference->countryId((int) $language->id);
            if ($countryId) {
                $request->attributes->set(self::ATTRIBUTE, [
                    'lang_code' => $code,
                    'lang_id' => (int) $language->id,
                    'lang_name' => ucfirst($language->name),
                    'country_id' => $countryId,
                ]);
            }
        } catch (\Throwable $exception) {
            // A failed optional lookup must leave the normal web request intact.
            report($exception);
        }
    }
}
