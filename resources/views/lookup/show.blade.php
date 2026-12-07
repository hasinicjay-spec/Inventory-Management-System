@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">{{ $sku->label() }}</h1>
    <p class="font-mono text-stone-600">{{ $sku->unit_barcode }}</p>
    <h2 class="mt-6 text-lg font-semibold">On hand</h2>
    <div class="card mt-2 overflow-hidden">
        <table class="w-full text-left text-sm">
            <thead class="bg-sand text-xs uppercase text-stone-500"><tr><th class="px-4 py-3">Location</th><th class="px-4 py-3">Rack</th><th class="px-4 py-3">Pieces</th></tr></thead>
            <tbody>
                @forelse ($balances as $balance)
                    <tr class="border-t border-[#f0e7db]"><td class="px-4 py-3">{{ $balance->rack->location->name }}</td><td>{{ $balance->rack->code }}</td><td class="nums font-semibold">{{ $balance->quantity }}</td></tr>
                @empty
                    <tr><td class="px-4 py-6 text-stone-500" colspan="3">No on-hand pieces in your locations.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <h2 class="mt-6 text-lg font-semibold">In transit</h2>
    <div class="card mt-2 overflow-hidden">
        <table class="w-full text-left text-sm">
            <thead class="bg-sand text-xs uppercase text-stone-500"><tr><th class="px-4 py-3">Transfer</th><th class="px-4 py-3">Route</th><th class="px-4 py-3">Pieces</th></tr></thead>
            <tbody>
                @forelse ($transit as $row)
                    <tr class="border-t border-[#f0e7db]">
                        <td class="px-4 py-3"><a class="text-denim underline" href="{{ route('transfers.show', $row->transfer) }}">{{ $row->transfer->number }}</a></td>
                        <td>{{ $row->transfer->source->name }} → {{ $row->transfer->destination->name }}</td>
                        <td class="nums font-semibold">{{ $row->quantity }}</td>
                    </tr>
                @empty
                    <tr><td class="px-4 py-6 text-stone-500" colspan="3">None in transit.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <h2 class="mt-6 text-lg font-semibold">Movements</h2>
    <div class="mt-2 grid gap-2">
        @foreach ($ledger as $entry)
            <div class="card px-4 py-3 text-sm">
                <p class="nums">{{ $entry->occurred_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }} · {{ $entry->quantity_delta > 0 ? '+' : '' }}{{ $entry->quantity_delta }} {{ $entry->bucket === 'in_transit' ? 'in transit' : 'on hand' }}</p>
                <p>{{ $entry->documentLabel() }}
                    @if ($entry->documentUrl())
                        · <a class="text-denim underline" href="{{ $entry->documentUrl() }}">open</a>
                    @endif
                    @if ($entry->rack) · {{ $entry->rack->code }} @endif
                </p>
                <p class="text-stone-500">{{ $entry->note }} · before {{ $entry->balance_before }} after {{ $entry->balance_after }}</p>
            </div>
        @endforeach
    </div>
@endsection
