@extends('layouts.public', ['title' => 'Recommended competition media · '.$title, 'footerLabel' => 'Competition media'])
@section('headerParentUrl', route('customer.media.index', ['tab' => 'events']))
@section('content')
@php($competitionRoutes = ['show' => 'customer.competitions.show', 'image' => 'customer.competitions.image'])
<section class="hero"><div class="container">@include('customers._heading', ['headingImageUrl' => $event->logoUrl() ?? $event->crewLogoUrl(), 'eyebrow' => 'Recommended competition media', 'heading' => $title, 'description' => 'Ready routines matching your dancers and studio.'])</div></section>
<section class="section"><div class="container">
    <x-gallery-breadcrumbs :items="[['label' => 'My Media', 'url' => route('customer.media.index', ['tab' => 'events'])], ['label' => $title]]" />
    <nav class="competition-tabs" aria-label="Recommended competition media">
        @foreach(['all' => 'All', 'dancers' => 'My dancers', 'studios' => 'My studio'] as $filter => $label)
            <a class="competition-tab" href="{{ route('customer.competitions.recommended', ['schedulingEvent' => $event, 'filter' => $filter]) }}" @if($recommendationFilter === $filter) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if(empty($routines))<div class="empty"><h2>No ready routines matched yet</h2><p>Check your dancers and studios in My Profile, or return as more sections become ready.</p></div>
    @else @include('customers.competitions.partials.routine-cards') @endif
    <p style="margin-top:24px">Suggestions depend on your profile and programme names. <a href="{{ route('customer.competitions.show', $event) }}">Browse the whole event →</a></p>
</div></section>
@endsection
@push('styles')
<style>.competition-tabs{display:flex;gap:4px;flex-wrap:wrap;margin:24px 0}.competition-tab{display:inline-flex;padding:10px 16px;border:1px solid var(--line);border-radius:7px;background:var(--paper);text-decoration:none;font-weight:600}.competition-tab[aria-current=page]{background:var(--brand);color:var(--navy);border-color:var(--brand)}</style>
@endpush

@include('customers.competitions.partials.recommendation-seen')
