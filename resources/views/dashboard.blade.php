@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <img src="{{ asset('brand/sarathee-logo-sm.png') }}" alt="" class="mb-3 h-8 w-auto lg:hidden">
            <h1 class="text-3xl font-semibold tracking-tight">Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening') }}, {{ auth()->user()->name }}.</h1>
            <p class="mt-2 max-w-2xl text-stone-600">Receive dozens from Sarathee Factory into a warehouse slot. Send goods on to Sarathee Collection, Sarathee Fashion, Gaiko Denim, or through Sarathee Factory.</p>
        </div>
    </div>

    <div class="mt-6 grid gap-4 sm:grid-cols-2">
        <div class="card p-5">
            <p class="text-xs uppercase tracking-[0.16em] text-stone-500">On hand</p>
            <p class="nums mt-2 text-4xl font-semibold">{{ number_format($onHand) }}</p>
            <p class="text-sm text-stone-500">pieces you can see</p>
        </div>
        <div class="card p-5">
            <p class="text-xs uppercase tracking-[0.16em] text-stone-500">In transit</p>
            <p class="nums mt-2 text-4xl font-semibold">{{ number_format($inTransit) }}</p>
            <p class="text-sm text-stone-500">pieces on open transfers</p>
        </div>
    </div>

    <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ([
            ['receipts.index', 'Receive from factory', 'Scan the slot, then the dozen. Confirm to put 12 pieces in that slot.'],
            ['transfers.index', 'Dispatch transfer', 'A draft does nothing. Confirming issues a TOG.'],
            ['receiving.start', 'Receive a transfer', 'Scan the TOG, then only what physically arrived.'],
            ['moves.index', 'Move racks', 'Shift pieces inside one location.'],
            ['lookup.index', 'Look up stock', 'Style, colour, size or barcode. In transit stays separate.'],
            ['labels.create', 'Print labels', 'Unit, pack and rack codes on sheets or thermal labels.'],
        ] as [$route, $label, $copy])
            <a href="{{ route($route) }}" class="card block p-5 transition hover:-translate-y-0.5">
                <h2 class="text-lg font-semibold">{{ $label }}</h2>
                <p class="mt-1 text-sm text-stone-600">{{ $copy }}</p>
            </a>
        @endforeach
    </div>
@endsection
