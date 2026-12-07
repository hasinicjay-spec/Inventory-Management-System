@props(['code', 'height' => 58])

<div {{ $attributes->merge(['class' => 'inline-block']) }}>
    <div class="bg-white px-2 py-1">{!! app(\App\Support\BarcodeRenderer::class)->svg($code, (float) $height) !!}</div>
    <p class="mt-1 text-center font-mono text-xs tracking-wider text-stone-700">{{ $code }}</p>
</div>
