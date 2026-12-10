@extends('layouts.print')
@section('title', $transfer->number)
@section('print-actions')
    <a class="btn btn-quiet" href="{{ route('transfers.pdf', $transfer) }}">Save PDF</a>
@endsection
@section('content')
    @include('partials.print-heading', ['heading' => 'Transfer of goods', 'number' => $transfer->number])
    @php
        $bySku = $transfer->lines->groupBy('sku_id');
    @endphp
    <dl class="mt-6 grid gap-3 text-sm sm:grid-cols-2">
        <div><dt class="text-stone-500">Date</dt><dd>{{ $transfer->confirmed_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }} Asia/Colombo</dd></div>
        <div><dt class="text-stone-500">From</dt><dd>{{ $transfer->source->name }}</dd></div>
        <div><dt class="text-stone-500">To</dt><dd>{{ $transfer->destination->name }}</dd></div>
        <div><dt class="text-stone-500">Dispatcher</dt><dd>{{ $transfer->dispatcher?->name }}</dd></div>
    </dl>
    <div class="mt-6"><x-barcode :code="$transfer->number" /></div>
    <table class="mt-6 w-full text-left text-sm">
        <thead>
            <tr class="border-b">
                <th class="py-2">Style</th><th>Colour</th><th>Size</th><th>Source racks</th><th>Packs</th><th>Loose</th><th>Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($bySku as $lines)
                @php
                    $sku = $lines->first()->sku;
                    $packs = $lines->where('pack_type', '!=', 'unit')->where('pack_type', '!=', 'alias');
                    $loose = $lines->whereIn('pack_type', ['unit', 'alias'])->sum('pieces');
                @endphp
                <tr class="border-b border-stone-200 align-top">
                    <td class="py-2">{{ $sku->style_number }}</td>
                    <td>{{ $sku->colour }}</td>
                    <td>{{ $sku->size }}</td>
                    <td>{{ $lines->pluck('rack.code')->unique()->join(', ') }}</td>
                    <td>{{ $packs->isEmpty() ? '—' : $packs->map(fn ($line) => $line->pack_count.' × '.$line->scan_barcode)->join(', ') }}</td>
                    <td class="nums">{{ $loose }}</td>
                    <td class="nums font-semibold">{{ $lines->sum('pieces') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="nums mt-4 text-xl font-semibold">Total {{ $transfer->lines->sum('pieces') }} pieces</p>
    <p class="mt-2 text-xs text-stone-500">Reprints use this same TOG number.</p>
    <div class="mt-14 grid grid-cols-3 gap-6 text-sm">
        <div class="h-16 border-t border-stone-400 pt-2">Dispatcher</div>
        <div class="h-16 border-t border-stone-400 pt-2">Receiver</div>
        <div class="h-16 border-t border-stone-400 pt-2">Security</div>
    </div>
@endsection
