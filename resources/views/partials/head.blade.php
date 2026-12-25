<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<meta name="theme-color" content="#1c2b35">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="icon" href="/icon.svg" type="image/svg+xml">
<title>@yield('title') – {{ config('app.name') }}</title>
@vite('resources/js/app.js')
