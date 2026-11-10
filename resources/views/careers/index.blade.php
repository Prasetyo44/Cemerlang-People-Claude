@extends('careers.layout')

@section('title', $settings['title'])

@section('content')
    <h1>{{ $settings['title'] }}</h1>
    @if (filled($settings['intro']))
        <p class="intro">{{ $settings['intro'] }}</p>
    @endif

    @if ($vacancies->isEmpty())
        <div class="card empty">Saat ini belum ada lowongan yang dibuka. Silakan kembali lagi nanti.</div>
    @else
        <div class="list">
            @foreach ($vacancies as $vacancy)
                <a class="card job" href="{{ route('careers.show', $vacancy) }}">
                    <h2>{{ $vacancy->title }}</h2>
                    <div class="meta">
                        @if ($vacancy->department)<span class="chip">{{ $vacancy->department->name }}</span>@endif
                        @if ($vacancy->employment_type)<span class="chip">{{ $vacancy->employment_type->getLabel() }}</span>@endif
                        @if ($vacancy->location ?? $vacancy->branch?->name)<span class="chip">{{ $vacancy->location ?? $vacancy->branch?->name }}</span>@endif
                        @if ($vacancy->closes_on)<span class="chip chip-gold">Ditutup {{ $vacancy->closes_on->translatedFormat('j F Y') }}</span>@endif
                    </div>
                    <div class="more">Lihat dan lamar →</div>
                </a>
            @endforeach
        </div>
    @endif
@endsection
