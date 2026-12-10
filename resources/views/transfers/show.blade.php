@extends('layouts.app')
@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs uppercase tracking-[0.16em] text-stone-500">{{ $transfer->source->name }} → {{ $transfer->destination->name }}</p>
            <h1 class="text-3xl font-semibold">{{ $transfer->number ?? 'Dispatch draft' }}</h1>
        </div>
        @unless ($transfer->isDraft())
            <a class="btn btn-quiet" href="{{ route('transfers.print', $transfer) }}">Print TOG</a>
            <a class="btn btn-primary" href="{{ route('transfers.pdf', $transfer) }}">Save PDF</a>
        @endunless
    </div>
    @if ($transfer->isDraft())
        <p class="mt-3 text-sm">Scan the dozen and the slot it leaves. Either one can come first. Nothing leaves until you confirm. Current slot: <strong>{{ $transfer->currentRack?->name ?? $transfer->currentRack?->code ?? 'none yet' }}</strong>.</p>
        <div class="mt-4">
            @include('partials.scanner', [
                'action' => route('transfers.scan', $transfer),
                'racks' => $racks,
                'current' => $transfer->currentRack,
                'matches' => $matches,
                'total' => $total,
                'asDozen' => $transfer->source->isWarehouse(),
            ])
        </div>
    @endif
    @include('partials.scan-groups', [
        'groups' => $groups,
        'draft' => $transfer->isDraft(),
        'remove' => url('/transfers/'.$transfer->id.'/scans/'),
    ])
    @if ($transfer->isDraft())
        <form method="POST" action="{{ route('transfers.post', $transfer) }}" class="mt-4">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $token }}">
            <button class="btn btn-primary" type="submit">Confirm and issue TOG</button>
        </form>
    @endif

    @if ($progress->isNotEmpty())
        <h2 class="mt-8 text-xl font-semibold">Outstanding</h2>
        <div class="card mt-3 overflow-hidden">
            <table class="w-full text-left text-sm">
                <thead class="bg-sand text-xs uppercase tracking-wide text-stone-500">
                    <tr><th class="px-4 py-3">SKU</th><th class="px-4 py-3">Expected</th><th class="px-4 py-3">Received</th><th class="px-4 py-3">Resolved</th><th class="px-4 py-3">Outstanding</th></tr>
                </thead>
                <tbody>
                    @foreach ($progress as $row)
                        <tr class="border-t border-[#f0e7db]">
                            <td class="px-4 py-3">{{ $row['sku']->label() }}</td>
                            <td class="nums px-4 py-3">{{ $row['expected'] }}</td>
                            <td class="nums px-4 py-3">{{ $row['received'] }}</td>
                            <td class="nums px-4 py-3">{{ $row['resolved'] }}</td>
                            <td class="nums px-4 py-3 font-semibold">{{ $row['outstanding'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-2 text-sm text-stone-500">Shortages stay visible until the pieces arrive, or an admin records a verified loss or a return to a source rack. The original dispatch is not rewritten.</p>
    @endif

    @if (auth()->user()->isAdmin() && $progress->contains(fn ($row) => $row['outstanding'] > 0))
        <form method="POST" action="{{ route('transfers.resolve', $transfer) }}" class="card mt-4 grid gap-3 p-5" data-no-refocus>
            @csrf
            <h2 class="font-semibold">Resolve a shortage</h2>
            <input type="hidden" name="idempotency_key" value="{{ $resolveToken }}">
            <select class="field" name="sku_id" data-no-refocus>
                @foreach ($progress as $row)
                    @if ($row['outstanding'] > 0)
                        <option value="{{ $row['sku']->id }}">{{ $row['sku']->label() }} · {{ $row['outstanding'] }} outstanding</option>
                    @endif
                @endforeach
            </select>
            <select class="field" name="resolution_type" data-no-refocus>
                <option value="verified_loss">Verified loss</option>
                <option value="physical_return">Physical return to source rack</option>
            </select>
            <select class="field" name="return_rack_id" data-no-refocus>
                <option value="">Return rack, if sending pieces back</option>
                @foreach ($sourceRacks as $rack)
                    <option value="{{ $rack->id }}">{{ $rack->code }}</option>
                @endforeach
            </select>
            <input class="field" name="pieces" type="number" min="1" placeholder="Pieces" data-no-refocus required>
            <input class="field" name="reason" placeholder="Reason" data-no-refocus required>
            <button class="btn btn-primary w-fit" type="submit">Record resolution</button>
        </form>
    @endif
@endsection
