@extends('layouts.app')
@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs uppercase tracking-[0.16em] text-stone-500">{{ $receipt->location->name }}</p>
            <h1 class="text-3xl font-semibold">{{ $receipt->number ?? 'Factory receipt' }}</h1>
            <p class="text-stone-600">Delivery note {{ $receipt->factory_reference }}</p>
        </div>
        @if ($receipt->status === 'posted')
            <a class="btn btn-quiet" href="{{ route('receipts.print', $receipt) }}">Print note</a>
        @endif
    </div>
    @if ($receipt->isDraft())
        <div class="mt-5">
            <p class="mb-2 text-sm">Unload the van, then scan the dozen and the slot. Either one can come first. A dozen is 12 pieces. Current slot: <strong>{{ $receipt->currentRack?->name ?? $receipt->currentRack?->code ?? 'none yet' }}</strong>.</p>
            @include('partials.scanner', [
                'action' => route('receipts.scan', $receipt),
                'racks' => $racks,
                'current' => $receipt->currentRack,
                'matches' => $matches,
                'total' => $total,
                'asDozen' => $receipt->location->isWarehouse(),
            ])
        </div>
    @endif
    @include('partials.scan-groups', [
        'groups' => $groups,
        'draft' => $receipt->isDraft(),
        'remove' => url('/receipts/'.$receipt->id.'/scans/'),
    ])
    @if ($receipt->isDraft())
        <form method="POST" action="{{ route('receipts.post', $receipt) }}" class="mt-4">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $token }}">
            <button class="btn btn-primary" type="submit">Post goods received note</button>
        </form>
    @else
        <p class="mt-4 text-sm text-stone-500">Posted {{ $receipt->posted_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }} by {{ $receipt->poster?->name }} · Asia/Colombo</p>
    @endif
@endsection
