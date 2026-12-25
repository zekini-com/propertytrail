{{-- Every Laravel error page (403, 404, 419, 429, 500, 503 ...) extends this layout. --}}
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title')</title>
<style>
    body { margin: 0; background: #f8fafc; color: #0f172a; font: 16px/1.65 system-ui, -apple-system, Segoe UI, sans-serif; }
    main { display: flex; align-items: center; justify-content: center; gap: 1rem; min-height: 70vh; padding: 0 1.25rem; font-size: 1.125rem; }
    h1 { margin: 0; padding-right: 1rem; border-right: 1px solid #cbd5e1; font-size: 1.125rem; }
    p { margin: 0; }
    footer { padding: 1.25rem; text-align: center; color: #475569; font-size: .9rem; }
</style>
</head>
<body>
<main>
    <h1>@yield('code')</h1>
    <p>@yield('message')</p>
</main>
<x-zekini::footer />
</body>
</html>
