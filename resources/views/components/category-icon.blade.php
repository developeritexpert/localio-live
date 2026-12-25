@props(['category', 'size' => 28])

@php
    $iconMedia = $category->iconMedia ?? null;
    $iconUrl = ($iconMedia && !empty($iconMedia->dir_path) && !empty($iconMedia->file_name))
        ? asset($iconMedia->dir_path . '/' . $iconMedia->file_name)
        : null;
@endphp

@if($iconUrl)
    <img src="{{ $iconUrl }}" alt="" width="{{ $size }}" height="{{ $size }}" loading="lazy" decoding="async"
        style="width: {{ $size }}px; height: {{ $size }}px; object-fit: contain; display: block;">
@else
    <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="#1d65e1" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <rect x="3" y="3" width="7" height="7" rx="1.5"></rect>
        <rect x="14" y="3" width="7" height="7" rx="1.5"></rect>
        <rect x="3" y="14" width="7" height="7" rx="1.5"></rect>
        <rect x="14" y="14" width="7" height="7" rx="1.5"></rect>
    </svg>
@endif
