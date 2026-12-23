<?php

namespace App\Livewire;

use App\Services\PublicReferenceData;
use App\Services\SiteSearch;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SearchBar extends Component
{
    public string $query = '';
    #[Locked]
    public array $results = [];
    public string $placeholder;
    #[Locked]
    public string $locale;
    public bool $searched = false;

    public function mount($placeholder = 'Search digital products & services')
    {
        $this->placeholder = $placeholder === 'Search digital products & services'
            ? (static_text('write_review_search_placeholder') ?: $placeholder)
            : $placeholder;
        $this->locale = app()->getLocale();
        if (request()->routeIs('site.search')) {
            $this->query = SiteSearch::term(request()->query('query'));
        }
    }

    public function updatedQuery(): void
    {
        $term = SiteSearch::term($this->query);
        $this->searched = $term !== '';
        $this->results = [];
        if ($this->searched) {
            $language = pageLanguageId($this->locale);
            $country = app(PublicReferenceData::class)->countryId($language);
            $this->results = (new SiteSearch($term, $language, $country))->preview();
        }
    }

    public function render()
    {
        return view('livewire.search-bar');
    }
}
