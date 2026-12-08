@if (session('error'))
    <div class="mb-4 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-bad">{{ session('error') }}</div>
@endif

@if (session('status'))
    <div class="mb-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-ok">{{ session('status') }}</div>
@endif

@if ($last = session('last_scan'))
    <div class="mb-4 rounded-2xl border border-emerald-200 bg-white px-4 py-3">
        <p class="text-xs uppercase tracking-[0.16em] text-ok">Last accepted</p>
        <p class="mt-1 text-lg font-semibold">{{ $last['label'] }}</p>
        <p class="nums text-stone-600">{{ $last['barcode'] }} · {{ $last['pack_count'] }} scan{{ $last['pack_count'] === 1 ? '' : 's' }} · {{ $last['pieces'] }} pieces</p>
    </div>
@endif
