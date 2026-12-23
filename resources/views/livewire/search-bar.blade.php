<form class="search-box" style="position:relative" role="search" method="get"
      action="{{ route('site.search', ['locale' => $locale]) }}"
      x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
    <input type="text" name="query" value="{{ $query }}" maxlength="100" style="padding-right:80px" autocomplete="off"
           wire:model.live.debounce.300ms="query" @input="open = true" @focus="open = true"
           aria-label="{{ __('Search') }}" placeholder="{{ $placeholder }}">
    <button type="submit" aria-label="{{ __('Search') }}" style="border:0;padding:0;background:none;position:absolute;right:0;top:0;height:100%;width:54px">
        <i class="{{ ($header ?? false) ? 'fa-solid fa-magnifying-glass' : 'fa fa-search' }}" aria-hidden="true"></i>
    </button>
    @if ($searched)
        <div x-show="open" class="search-results bg-white shadow rounded-bottom"
             style="position:absolute;left:0;top:100%;width:100%;z-index:10;max-height:250px;overflow-y:auto">
            @forelse ($results as $result)
                <a class="d-block text-start p-2 border-bottom text-dark"
                   href="{{ route('user.product_detail', ['locale' => $locale, 'id' => $result['slug']]) }}">{{ $result['name'] }}</a>
            @empty
                <div class="p-2 text-muted">{{ __('No results found') }}</div>
            @endforelse
        </div>
    @endif
</form>
