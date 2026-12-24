@extends('admin_layout.master')
@section('content')
<div class="nk-block-head nk-block-head-sm">
    <div class="nk-block-between">
        <h3 class="nk-block-title page-title">FAQ helpfulness</h3>
        <a href="{{ route('faqs') }}" class="btn btn-outline-primary">Manage FAQs</a>
    </div>
</div>
<div class="card card-bordered">
    <div class="card-inner">
        <form method="get" class="row g-3 align-items-end">
            @foreach(['source'=>$sources,'filter'=>$filters,'sort'=>$sorts] as $name=>$choices)
                <div class="col-md-3">
                    <label for="{{ $name }}" class="form-label">{{ ucfirst($name) }}</label>
                    <select class="form-select" name="{{ $name }}" id="{{ $name }}">
                        @foreach($choices as $value=>$text)
                            <option value="{{ $value }}" @selected($$name === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            <div class="col-md-3"><button class="btn btn-primary">Apply</button>
                <a class="btn btn-outline-light" href="{{ route('admin.faq.ratings') }}">Reset</a></div>
        </form>
        <p class="text-soft mt-3">Positive means more Yes than No. Negative means more No than Yes. Unrated answers have no percentage.</p>
        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead><tr><th>Question</th><th>Entity ID</th><th>Language ID</th><th>Yes</th><th>No</th><th>Total</th><th>Helpful</th><th></th></tr></thead>
                <tbody>
                @forelse($ratings as $rating)
                    <tr>
                        <td>{{ $rating->question }}</td><td>{{ $rating->entity_id }}</td>
                        <td>{{ $rating->lang_id ?? 'Unknown' }}</td>
                        <td>{{ $rating->yes_count }}</td><td>{{ $rating->no_count }}</td><td>{{ $rating->total }}</td>
                        <td>{{ $rating->total ? number_format($rating->percentage, 1).'%' : 'Unrated' }}</td>
                        <td><a class="btn btn-sm btn-outline-primary" href="{{ match ($source) {
                            'category'=>route('admin-category-faqs', $rating->entity_id),
                            'help'=>route('faq-edit', $rating->entity_id),
                            'top'=>route('top-product-page-content'),
                            default=>route('admin.business.faq', $rating->entity_id)
                        } }}">Manage</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center">No matching FAQs.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $ratings->links('pagination::simple-bootstrap-4') }}
    </div>
</div>
@endsection
