<!doctype html>
<html lang="de">
<head>
    @section('title', 'Anmelden')
    @include('partials.head')
</head>
<body x-data class="grid min-h-dvh place-items-center p-6">
    <main class="w-full max-w-sm">
        <h1 class="mb-8 text-3xl font-bold tracking-tight">{{ config('app.name') }}</h1>
        @if ($configured)
            <form method="post" action="/login">
                @csrf
                <input type="hidden" name="redirect" value="{{ $redirect }}">
                <label for="password" class="mb-2 block">Passwort</label>
                <div x-data="reveal" class="relative">
                    <input id="password" name="password" type="password" :type="shown ? 'text' : 'password'" class="field w-full pr-12" required autofocus autocomplete="current-password"
                           @if ($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif>
                    <button type="button" class="absolute inset-y-0 right-0 grid w-12 place-items-center text-dim hover:text-fg" x-on:click="toggle" :aria-label="shown ? 'Passwort verbergen' : 'Passwort anzeigen'">
                        <x-ui.icon name="eye" size="20" x-show="!shown" /><x-ui.icon name="eye-slash" size="20" x-show="shown" x-cloak />
                    </button>
                </div>
                @error('password')<p id="password-error" class="mt-2 text-danger">{{ $message }}</p>@enderror
                <x-ui.button class="mt-6 w-full">Anmelden</x-ui.button>
            </form>
        @else
            <p class="mb-3">Es ist noch kein Passwort gesetzt. Lege es auf dem Rechner an, auf dem das Dashboard läuft:</p>
            <code class="block rounded bg-deep px-4 py-3 font-mono text-sm">php cmd.php password</code>
        @endif
    </main>
</body>
</html>
