@extends('eduhub.layout')

@section('content')
    {{-- Section order mirrors src/routes/index.tsx: hero → journey → bento →
         (drawers mounted separately, portal-only) → trust → team →
         white-label → resources → contact. --}}
    @include('eduhub.partials.sections.hero')
    @include('eduhub.partials.sections.journey')
    @include('eduhub.partials.sections.bento')

    {{-- Drawers stay mounted; their overlay/panel is x-shown only when the
         store opens them (Alpine renders in place, so no hidden wrapper —
         unlike the React portals that escaped the original hidden div). --}}
    @include('eduhub.partials.drawers')

    @include('eduhub.partials.sections.trust')
    @include('eduhub.partials.sections.team')
    @include('eduhub.partials.sections.white-label')
    @include('eduhub.partials.sections.resources')
    @include('eduhub.partials.sections.contact')
@endsection
