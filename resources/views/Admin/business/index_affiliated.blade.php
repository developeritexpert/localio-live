@extends('admin_layout.master')

@section('content')
    @livewire('business-listing', ['affiliateOnly' => true])
@endsection
