@extends('marketing.layout')

@section('content')
<article class="prose">
    <h1>{{ $article['title'] }}</h1>
    <p class="lede">{{ $article['description'] }}</p>
    <ol>
        @foreach ($article['steps'] as $step)
            <li>{{ $step }}</li>
        @endforeach
    </ol>
    <p><a href="/help">Back to all help</a></p>
</article>
@endsection
