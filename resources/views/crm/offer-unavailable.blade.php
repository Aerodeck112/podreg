@extends('crm._layout', ['title' => trans('offers.public.'.$state.'_title', [], $l), 'l' => $l])
@section('content')
    <h1>{{ trans('offers.public.'.$state.'_title', [], $l) }}</h1>
    <p>{{ trans('offers.public.'.$state.'_body', [], $l) }}</p>
    <p><a class="btn" href="tel:{{ config('podreg.company.phone') }}">{{ config('podreg.company.phone_display') }}</a></p>
@endsection
