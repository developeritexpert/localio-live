@if (!(in_array(Route::currentRouteName(), ['category.detail', 'user.product_detail']) && isset($business)))
<link rel="stylesheet" href="{{ asset('front/css/business-detail-shared.css') }}?v=2" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="{{ asset('front/css/business-detail-shared.css') }}?v=2"></noscript>
@endif