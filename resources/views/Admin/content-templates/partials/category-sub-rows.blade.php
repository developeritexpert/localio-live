@foreach ($subCategories as $sub)
    @php
        $sTrans = $sub->categoryTranslations->where('lang_id', $lang_id)->first()
            ?? $sub->categoryTranslations->where('lang_id', 1)->first()
            ?? $sub->categoryTranslations->first();
        $subName = $sTrans?->name ?? ('Subcategory #' . $sub->id);
        $subAssignments = $assignments->get($sub->id, collect())->keyBy('field_key');
    @endphp
    <tr class="category-row subcategory-row bg-light" data-parent-group="{{ $parentId }}" data-cat-id="{{ $sub->id }}" data-cat-name="{{ strtolower($subName) }}" data-parent-name="{{ strtolower($parentName) }}">
        <td class="py-2 ps-4">
            <div class="d-flex align-items-center">
                <span class="text-muted me-2">&bull;</span>
                <div>
                    <span class="fs-13px text-dark fw-bold d-block">{{ $subName }}</span>
                    <span class="text-muted small">#{{ $sub->id }} (Sub of {{ $parentName }})</span>
                </div>
            </div>
        </td>
        @foreach(array_keys($fieldDefs) as $fKey)
            @php
                $sAsgn = $subAssignments->get($fKey);
                $sTpl = $sAsgn?->template;
            @endphp
            <td class="text-center py-2">
                @if($sTpl)
                    <span class="fw-bold text-primary cursor-pointer fs-13px"
                          data-toggle="tooltip" data-bs-toggle="tooltip"
                          title="{{ $sTpl->headline ? \Illuminate\Support\Str::limit($sTpl->headline, 70) : 'Option #' . $sTpl->option_number }}">
                        {{ $sTpl->option_number }}
                    </span>
                @else
                    <span class="text-muted fs-13px">-</span>
                @endif
            </td>
        @endforeach
        <td class="text-end pe-3 py-2">
            <div class="d-inline-flex align-items-center gap-1">
                <button type="button" class="btn btn-sm btn-dark btn-view-assign p-1 px-2"
                        data-cat-id="{{ $sub->id }}"
                        data-cat-name="{{ $subName }}"
                        data-assignments="{{ json_encode($subAssignments->map(fn($a) => ['template_id' => $a->template_id, 'option_number' => $a->template?->option_number])) }}"
                        title="Edit Assignments" data-toggle="tooltip">
                    <em class="icon ni ni-edit"></em>
                </button>
                <button type="button" class="btn btn-sm btn-danger btn-reset-entity p-1 px-2 ms-1"
                        data-entity-type="category"
                        data-entity-id="{{ $sub->id }}"
                        data-entity-name="{{ $subName }}"
                        title="Reset Assignments" data-toggle="tooltip">
                    <em class="icon ni ni-reload"></em>
                </button>
            </div>
        </td>
    </tr>
@endforeach
