@extends('user_layout.master')

@section('content')
@livewire('exclusive-businesses', ['initialPage' => $page ?? 1])
@endsection
