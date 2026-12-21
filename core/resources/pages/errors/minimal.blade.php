{{-- Replaces Laravel's own page, whose inline style the content security policy blocks (SEC-6). Plain HTML until there is a design (DS-0). --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
</head>
<body>
    <main>
        <h1>@yield('code')</h1>
        <p>@yield('message')</p>
    </main>
</body>
</html>
