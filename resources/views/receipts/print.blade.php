@extends('layouts.print')
@section('content')
    @include('partials.print-heading', ['heading' => 'Goods received note', 'number' => $receipt->number])
    <dl class="mt-6 grid gap-3 text-sm sm:grid-cols-2">
        <div><dt class="text-stone-500">Date</dt><dd>{{ $receipt->posted_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }} Asia/Colombo</dd></div>
        <div><dt class="text-stone-500">Location</dt><dd>{{ $receipt->location->name }}</dd></div>
        <div><dt class="text-stone-500">Factory delivery note</dt><dd>{{ $receipt->factory_reference }}</dd></div>
        <div><dt class="text-stone-500">Received by</dt><dd>{{ $receipt->poster?->name }}</dd></div>
    </dl>
    <div class="mt-6"><x-barcode :code="$receipt->number" /></div>
    <table class="mt-6 w-full text-left text-sm">
        <thead><tr class="border-b"><th class="py-2">SKU</th><th>Rack</th><th>Scan</th><th>Pieces</th></tr></thead>
        <tbody>
            @foreach ($receipt->lines as $line)
                <tr class="border-b border-stone-200">
                    <td class="py-2">{{ $line->sku->label() }}</td>
                    <td>{{ $line->rack->code }}</td>
                    <td class="font-mono text-xs">{{ $line->scan_barcode }} · {{ $line->pack_count }} × {{ $line->pack_type }}</td>
                    <td class="nums">{{ $line->pieces }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="nums mt-4 text-xl font-semibold">Total {{ $receipt->lines->sum('pieces') }} pieces</p>
    <div class="mt-12 grid grid-cols-2 gap-8 text-sm">
        <div class="border-t border-stone-400 pt-2">Received by</div>
        <div class="border-t border-stone-400 pt-2">Checked by</div>
    </div>
@endsection
