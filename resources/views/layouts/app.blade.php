<!doctype html>
<html lang="de">
<head>
    {{-- Before the first paint, so a closed sidebar doesn't flash open. --}}
    <script>if (localStorage.getItem('sidebar') === 'closed') document.documentElement.classList.add('sidebar-closed')</script>
    @include('partials.head')
</head>
<body x-data>
    <header class="topbar">
        <button type="button" class="icon-btn" x-on:click="$store.sidebar.toggle()" aria-label="Menü" aria-controls="sidebar" :aria-expanded="$store.sidebar.visible.toString()">
            <x-ui.icon name="list" size="24" />
        </button>
        <h1 class="text-lg font-semibold">@yield('title')</h1>
    </header>

    <div class="sidebar-backdrop" x-on:click="$store.sidebar.close()"></div>
    <nav id="sidebar" class="sidebar" aria-label="Hauptmenü" x-on:keydown.escape.window="$store.sidebar.close()">
        <p class="sidebar-name" x-text="$store.server.name || @js(config('app.name'))">{{ config('app.name') }}</p>
        <ul class="flex-1 space-y-1">
            @foreach ([
                ['/', 'house', 'Übersicht'],
                ['/console', 'terminal-window', 'Konsole'],
                ['/mods', 'puzzle-piece', 'Mods'],
                ['/worlds', 'globe-hemisphere-west', 'Welten'],
                ['/players', 'users', 'Whitelist'],
                ['/history', 'clock-counter-clockwise', 'Verlauf'],
                ['/updates', 'cloud-arrow-down', 'Updates'],
                ['/settings', 'gear', 'Einstellungen'],
            ] as [$href, $icon, $label])
                <li>
                    <a href="{{ $href }}" class="nav-link" @if (is_active($href)) aria-current="page" @endif>
                        <x-ui.icon :name="$icon" :weight="is_active($href) ? 'fill' : 'regular'" />{{ $label }}
                    </a>
                </li>
            @endforeach
        </ul>
        <form method="post" action="/logout">
            @csrf
            <button class="nav-link w-full"><x-ui.icon name="sign-out" />Abmelden</button>
        </form>
    </nav>

    <main class="content">
        @include('partials.job')
        @yield('content')</main>

    @include('partials.toasts')
    @include('partials.confirm')
</body>
</html>
