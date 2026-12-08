@extends('layouts.app')
@section('content')
    <p class="text-xs uppercase tracking-[0.16em] text-stone-500">{{ $adjustment->location->name }} · {{ $adjustment->rack->code }}</p>
    <h1 class="text-3xl font-semibold">{{ $adjustment->number ?? $adjustment->typeLabel() }}</h1>
    <p class="text-stone-600">{{ $adjustment->reason }}</p>
    @if ($adjustment->reversalOf)
        <p class="mt-2 text-sm">Reverses <a class="text-denim underline" href="{{ route('adjustments.show', $adjustment->reversalOf) }}">{{ $adjustment->reversalOf->number }}</a></p>
    @endif
    @foreach ($adjustment->reversals as $reversal)
        <p class="mt-2 text-sm">Reversed by <a class="text-denim underline" href="{{ route('adjustments.show', $reversal) }}">{{ $reversal->number ?? 'draft '.$reversal->id }}</a></p>
    @endforeach

    @if ($adjustment->isDraft() && $adjustment->type === 'count')
        <form method="POST" action="{{ route('adjustments.load', $adjustment) }}" class="mt-4">
            @csrf
            <button class="btn btn-quiet" type="submit">Load system quantities</button>
        </form>
        <form method="POST" action="{{ route('adjustments.count', $adjustment) }}" class="card mt-4 grid gap-3 p-4 sm:grid-cols-[1fr_8rem_auto] sm:items-end" data-no-refocus>
            @csrf
            <label class="text-sm">SKU
                <select class="field mt-1" name="sku_id" data-no-refocus required>
                    @foreach ($skus as $sku)
                        <option value="{{ $sku->id }}">{{ $sku->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">Counted
                <input class="field mt-1" name="counted_quantity" type="number" min="0" data-no-refocus required>
            </label>
            <button class="btn btn-primary" type="submit">Save count</button>
        </form>
    @elseif ($adjustment->isDraft())
        <form method="POST" action="{{ route('adjustments.scan', $adjustment) }}" class="scan-well mt-4 p-4">
            @csrf
            <input data-scan-input class="field font-mono text-lg" name="barcode" placeholder="Scan barcode" autocomplete="off" autofocus>
            <div class="mt-3 flex gap-2">
                <input class="field w-24" data-no-refocus name="pack_count" type="number" min="1" value="1">
                <button class="btn btn-primary" type="submit">Add</button>
            </div>
        </form>
    @endif

    <div class="card mt-4 overflow-hidden">
        <table class="w-full text-left text-sm">
            <thead class="bg-sand text-xs uppercase tracking-wide text-stone-500">
                <tr>
                    <th class="px-4 py-3">SKU</th>
                    <th class="px-4 py-3">System</th>
                    <th class="px-4 py-3">Counted</th>
                    <th class="px-4 py-3">Difference</th>
                    <th class="px-4 py-3">Before</th>
                    <th class="px-4 py-3">After</th>
                    @if ($adjustment->isDraft())<th></th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse ($adjustment->lines as $line)
                    <tr class="border-t border-[#f0e7db]">
                        <td class="px-4 py-3">{{ $line->sku->label() }} <span class="block font-mono text-xs text-stone-500">{{ $line->scan_barcode }}</span></td>
                        <td class="nums px-4 py-3">{{ $line->expected_quantity }}</td>
                        <td class="nums px-4 py-3">{{ $line->counted_quantity ?? '—' }}</td>
                        <td class="nums px-4 py-3">{{ $adjustment->type === 'count' && $line->counted_quantity !== null ? $line->counted_quantity - $line->expected_quantity : $line->quantity_delta }}</td>
                        <td class="nums px-4 py-3">{{ $line->balance_before ?? '—' }}</td>
                        <td class="nums px-4 py-3">{{ $line->balance_after ?? '—' }}</td>
                        @if ($adjustment->isDraft())
                            <td class="px-4 py-3">
                                <form method="POST" action="{{ route('adjustments.lines.destroy', [$adjustment, $line]) }}">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-danger" type="submit">Remove</button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td class="px-4 py-8 text-stone-500" colspan="7">No lines yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($adjustment->isDraft())
        <form method="POST" action="{{ route('adjustments.post', $adjustment) }}" class="mt-4">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $token }}">
            <button class="btn btn-primary" type="submit">Post adjustment</button>
        </form>
    @elseif ($adjustment->type !== 'reversal' && $adjustment->reversals->where('status', 'posted')->isEmpty())
        <form method="POST" action="{{ route('adjustments.reverse', $adjustment) }}" class="card mt-4 grid gap-3 p-4 sm:grid-cols-[1fr_auto]" data-no-refocus>
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $token }}-rev">
            <input class="field" name="reason" placeholder="Reason for reversal" data-no-refocus required>
            <button class="btn btn-quiet" type="submit">Post reversal</button>
        </form>
    @endif
    @if ($adjustment->posted_at)
        <p class="mt-4 text-sm text-stone-500">Posted {{ $adjustment->posted_at->timezone(config('app.timezone'))->format('Y-m-d H:i') }} by {{ $adjustment->poster?->name }} · Asia/Colombo</p>
    @endif
@endsection
