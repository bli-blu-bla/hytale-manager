@extends('layouts.app')
@section('title', 'Verlauf')

@section('content')
{{-- The list is rendered by the server, so it is loaded afresh when somebody comes or goes. --}}
<div class="max-w-2xl space-y-10"
     x-init="$watch('$store.server.state + $store.server.players.join()', (now, before) => before.startsWith('null') || before === now || location.reload())">
    @forelse ($days as $day => $events)
        <section>
            <div class="mb-4 flex min-h-9 items-center justify-between gap-4">
                <h2 class="text-xl font-semibold">{{ $day }}</h2>
                @if ($loop->first)
                    <button type="button" class="btn btn-secondary btn-small" :disabled="$store.actions.busy" x-on:click="$store.actions.send('/history/clear', {}, { message: 'Den ganzen Verlauf leeren? Das lässt sich nicht rückgängig machen.', label: 'Leeren', danger: true })"><x-ui.icon name="trash" size="18" />Leeren</button>
                @endif
            </div>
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
        <p class="text-dim">Der Verlauf ist leer. Hier steht, wann der Server startet und stoppt und wer kommt und geht.</p>
    @endforelse
</div>
@endsection
