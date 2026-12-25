<!doctype html>
<html lang="de">
<head>
    @section('title', $message)
    @include('partials.head')
</head>
<body class="grid min-h-dvh place-items-center p-6">
    <main class="w-full max-w-sm">
        <h1 class="text-3xl font-bold tracking-tight">{{ $message }}</h1>
        <p class="mt-3 mb-8 text-dim">@if ($status === 419) Die Seite war zu lange offen. Lade sie neu und versuche es noch einmal. @elseif ($status === 404) Diese Adresse gibt es im Dashboard nicht. @else Fehler {{ $status }}. Details stehen in der Ausgabe des Dashboards. @endif</p>
        <x-ui.button href="/">Zur Übersicht</x-ui.button>
    </main>
</body>
</html>
