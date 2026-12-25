@extends('layouts.app')
@section('title', 'Verlauf')

@section('content')
{{-- The list is rendered by the server, so it is loaded afresh when somebody comes or goes. --}}
<div class="max-w-2xl space-y-10"
     x-init="$watch('$store.server.state + $store.server.players.join()', (now, before) => before.startsWith('null') || before === now || location.reload())">
    @forelse ($days as $day => $events)
        <section>
            <h2 class="section-title">{{ $day }}</h2>
            <ol class="space-y-3">
                @foreach ($events as $event)
                    <li class="grid grid-cols-[3rem_1.25rem_1fr] items-start gap-x-3">
                        <time class="tabular-nums text-dim" datetime="{{ date('c', $event['time']) }}">{{ date('H:i', $event['time']) }}</time>
                        @if ($event['icon'])
                            <span class="mt-0.5 {{ $event['icon'] === 'warning-circle' ? 'text-danger' : 'text-dim' }}"><x-ui.icon :name="$event['icon']" size="20" /></span>
                            <p>{{ $event['text'] }}</p>
                        @else
                            <span class="mx-auto mt-1.5 size-3" :style="{ background: $store.server.color(@js($event['name'])) }"></span>
                            <p class="min-w-0 break-words"><span class="font-medium">{{ $event['name'] }}</span> {{ $event['text'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @empty
        <p class="text-dim">Noch nichts passiert. Hier steht, wann der Server lief und wer online war, sobald er das erste Mal gestartet ist.</p>
    @endforelse
</div>
@endsection
