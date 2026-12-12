@extends('marketing.layout')

@section('content')
<div class="prose">
    {{-- The notice's own heading is the page's one h1. --}}
    {!! $body !!}
    <p><a href="/terms">Terms of Service</a> · <a href="/">Back to the home page</a></p>
</div>
@endsection
