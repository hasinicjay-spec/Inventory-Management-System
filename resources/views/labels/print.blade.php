<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Labels · Sarathee IMS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @if ($format === 'thermal')
            @page { size: {{ $width }}mm {{ $height }}mm; margin: 2mm; }
            .label { width: {{ $width - 4 }}mm; height: {{ $height - 4 }}mm; break-after: page; }
        @else
            @page { size: A4; margin: 8mm; }
            .sheet { display: grid; grid-template-columns: repeat({{ $columns }}, 1fr); gap: 3mm; }
            .label { border: 1px dashed #d6d3d1; padding: 2mm; break-inside: avoid; }
        @endif
    </style>
</head>
<body class="bg-white text-ink">
    <div class="no-print sticky top-0 z-30 flex items-center justify-between bg-sand px-4 py-3 shadow-sm" style="position: sticky; top: 0; z-index: 30;">
        <div class="flex items-center gap-3">
            <img src="{{ asset('brand/sarathee-logo-sm.png') }}" alt="සාරතී" class="h-8 w-auto">
            <span class="text-sm font-semibold tracking-wide">Sarathee IMS labels</span>
        </div>
        <button class="btn btn-primary" type="button" data-print>Print or save as PDF</button>
    </div>
    <div class="{{ $format === 'sheet' ? 'sheet p-2' : '' }}">
        @foreach ($labels as $label)
            <section class="label">
                <p class="text-[10px] font-semibold uppercase tracking-wide">{{ $label['title'] }}</p>
                @foreach ($label['lines'] as $line)
                    <p class="text-[11px] leading-tight">{{ $line }}</p>
                @endforeach
                <div class="mt-1"><x-barcode :code="$label['code']" :height="36" /></div>
            </section>
        @endforeach
    </div>
</body>
</html>
