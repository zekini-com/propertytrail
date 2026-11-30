@extends('marketing.layout')

@section('content')
<h1>Help</h1>
<p class="lede">Short steps, written for a phone. Stuck? Ask the property staff who sent you the link.</p>

@foreach ($audiences as $audience => $label)
    <h2>{{ $label }}</h2>
    <div class="grid two">
        @foreach ($articles as $slug => $article)
            @if ($article['audience'] === $audience)
                <div class="card">
                    <h3><a href="/help/{{ $slug }}">{{ $article['title'] }}</a></h3>
                    <p>{{ $article['description'] }}</p>
                </div>
            @endif
        @endforeach
    </div>
@endforeach
@endsection
