<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#070A12">
<title>@yield('title', 'PC Games & Digital Keys') · {{ $site['name'] ?? 'GameZone KH' }}</title>
<meta name="description" content="Browse PC games and digital keys for Steam, Epic Games and more. Pay in USD with automatic KHQR verification in Cambodia.">
<link rel="icon" href="/mark.svg">
@vite(['resources/css/app.css', 'resources/js/app.js'])
