<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $title ?? 'Sarathee IMS')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @page { size: A4; margin: 12mm; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body class="bg-white text-ink">
    <div class="no-print sticky top-0 z-30 flex items-center justify-between gap-4 border-b bg-sand px-6 py-4" style="position: sticky; top: 0; z-index: 30;">
        <a class="text-sm text-denim" href="javascript:history.back()">Back</a>
        <div class="flex items-center gap-2">
            @yield('print-actions')
            <button class="btn btn-primary" type="button" data-print>Print</button>
        </div>
    </div>
    <article class="mx-auto max-w-4xl px-6 py-8">
        @yield('content')
    </article>
</body>
</html>
