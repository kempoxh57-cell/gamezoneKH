@extends('layout')
@section('title', __('Shopping cart'))
@section('content')
    <section class="wrap page stack">
        <div class="panel mx-auto w-full max-w-2xl">
            <h1 class="mb-5">{{ __('Shopping cart') }}</h1>
            @include('basket')
        </div>
    </section>
@endsection