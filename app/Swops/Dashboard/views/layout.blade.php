<!DOCTYPE html>
{{--
	The frame of the Software Ops dashboard: the head basics of `resources/views/dashboard.blade.php`
	(favicons, Effra), but no Vite bundle; the styles are plain CSS in `swops::styles`.
--}}
<html lang="de-CH">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>@yield('title') – Software Ops</title>
	<link rel="icon" type="image/png" href="/favicon-96x96.png" sizes="96x96">
	<link rel="icon" type="image/svg+xml" href="/favicon.svg">
	<link rel="shortcut icon" href="/favicon.ico">
	<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
	<x-layout.fonts />
	@include('swops::styles')
</head>
<body>
	<header class="site">
		<div class="wrap">
			<a class="brand" href="{{ route('swops.dashboard') }}">Software Ops</a>
			<a class="out" href="{{ url('/dashboard') }}">Zum VIAK-Dashboard</a>
		</div>
	</header>
	<main>
		@yield('content')
	</main>
</body>
</html>
