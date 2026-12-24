@foreach ($subCategories as $sub)
    <tr class="category-row subcategory-row bg-light" data-parent-group="{{ $parentId }}" data-cat-id="{{ $sub->id }}" data-cat-name="{{ strtolower($sub->metaData['name']) }}" data-parent-name="{{ strtolower($parentName) }}">
        <td class="align-top py-3 ps-4 border-start border-3 border-primary">
            <div class="d-flex align-items-center">
                <em class="icon ni ni-curve-down-right text-muted me-2 fs-14px"></em>
                <div>
                    <strong class="fs-14px text-dark d-block">{{ $sub->metaData['name'] }}</strong>
                    <span class="text-muted small">#{{ $sub->id }} &bull; Under {{ $parentName }}</span>
                </div>
            </div>
        </td>
        <td class="align-top py-3">
            <div class="meta-field-wrap" data-limit="{{ $rule->title_char_limit }}">
                <div class="input-group input-group-sm mb-1">
                    <input type="text"
                           name="meta_title[{{ $sub->id }}]"
                           id="title_{{ $sub->id }}"
                           class="form-control meta-title-input"
                           placeholder="{{ $sub->metaData['auto_title'] }}"
                           value="{{ $sub->metaData['manual_title'] }}">
                </div>
                <div class="d-flex justify-content-between align-items-center mt-1">
                    <span class="badge badge-status {{ $sub->metaData['has_custom_title'] ? 'bg-info text-white' : 'bg-light text-secondary border' }}">
                        {{ $sub->metaData['has_custom_title'] ? 'Custom Override' : 'Auto (' . ucfirst($sub->metaData['title_source']) . ')' }}
                    </span>
                    <span class="char-count {{ $sub->metaData['title_length'] > $rule->title_char_limit ? 'exceeded' : '' }}">
                        <span class="current-chars">{{ $sub->metaData['title_length'] }}</span>/{{ $rule->title_char_limit }}
                    </span>
                </div>
            </div>
        </td>
        <td class="align-top py-3">
            <div class="meta-field-wrap" data-limit="{{ $rule->description_char_limit }}">
                <div class="input-group input-group-sm mb-1">
                    <textarea name="meta_description[{{ $sub->id }}]"
                              id="desc_{{ $sub->id }}"
                              rows="2" style="min-height: 50px; height: 50px; resize: vertical;"
                              class="form-control meta-desc-input"
                              placeholder="{{ $sub->metaData['auto_description'] }}">{{ $sub->metaData['manual_description'] }}</textarea>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-1">
                    <span class="badge badge-status {{ $sub->metaData['has_custom_description'] ? 'bg-info text-white' : 'bg-light text-secondary border' }}">
                        {{ $sub->metaData['has_custom_description'] ? 'Custom Override' : 'Auto (' . ucfirst($sub->metaData['description_source']) . ')' }}
                    </span>
                    <span class="char-count {{ $sub->metaData['description_length'] > $rule->description_char_limit ? 'exceeded' : '' }}">
                        <span class="current-chars">{{ $sub->metaData['description_length'] }}</span>/{{ $rule->description_char_limit }}
                    </span>
                </div>
            </div>
        </td>
        <td class="text-end align-top py-3 pe-3">
            <div class="btn-group btn-group-sm">
                <button type="button"
                        class="btn btn-primary btn-save-single"
                        data-cat-id="{{ $sub->id }}"
                        title="Save this subcategory">
                    <em class="icon ni ni-check"></em>
                </button>
                <button type="button"
                        class="btn btn-warning btn-reset-single {{ ($sub->metaData['has_custom_title'] || $sub->metaData['has_custom_description']) ? '' : 'd-none' }}"
                        data-cat-id="{{ $sub->id }}"
                        title="Reset to dynamic auto rule">
                    <em class="icon ni ni-undo"></em>
                </button>
            </div>
        </td>
    </tr>
@endforeach
