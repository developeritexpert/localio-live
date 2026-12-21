<?php

namespace App\Services;

use App\Models\Country;
use App\Models\CountryLanguage;
use App\Models\Language;
use Illuminate\Database\Eloquent\Collection;

class PublicReferenceData
{
    private const GENERATION = 'localio:reference:v1:generation';
    private ?string $generation = null;
    private array $values = [];

    private function remember(string $key, \Closure $load)
    {
        // Never publish uncommitted admin edits into either shared cache.
        if ((new Language)->getConnection()->transactionLevel() > 0) {
            return $load();
        }

        // The file-backed default store owns the generation, even during a
        // Memcached outage. Old in-memory entries cannot reappear on recovery.
        $this->generation ??= cache()->rememberForever(self::GENERATION, fn () => bin2hex(random_bytes(12)));

        return $this->values[$key] ??= publicContentCache(
            "localio:reference:v1:{$this->generation}:$key", 900, $load
        );
    }

    public function languages(): Collection
    {
        return $this->remember('languages', fn () => Language::where('status', 1)->get());
    }

    public function language(?string $code): ?Language
    {
        // Keep the original database lookup for inactive or non-exact codes.
        return $this->languages()->firstWhere('lang_code', '===', $code)
            ?? Language::where('lang_code', $code)->first();
    }

    private function countries(): Collection
    {
        return $this->remember('countries', fn () => Country::with('language')->get());
    }

    public function footerCountries(): Collection
    {
        return $this->countries()->where('status', 1)->values();
    }

    public function country($id): ?Country
    {
        return $id ? $this->countries()->find($id) : null;
    }

    public function countryId(int $languageId): ?int
    {
        // This mapping can differ from languages.country_id. Preserve the
        // original first-match semantics, including absent/deleted countries.
        return $this->remember("mapping:$languageId", function () use ($languageId) {
            $id = CountryLanguage::where('language_id', $languageId)->value('country_id');
            return $id && Country::whereKey($id)->exists() ? (int) $id : false;
        }) ?: null;
    }

    public function invalidate(): void
    {
        cache()->forget(self::GENERATION);
        $this->generation = null;
        $this->values = [];
    }
}
