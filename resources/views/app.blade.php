<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}"><meta name="color-scheme" content="light dark">
<title inertia>{{ config('app.name') }}</title>
<script>try{document.documentElement.classList.toggle('dark',localStorage.getItem('theme')==='dark')}catch(e){}</script>
<link rel="preconnect" href="https://fonts.bunny.net"><link href="https://fonts.bunny.net/css?family=poppins:400,500,600,700" rel="stylesheet">
@viteReactRefresh @vite(['resources/css/app.css','resources/js/app.tsx']) @inertiaHead
</head><body>@inertia</body></html>
