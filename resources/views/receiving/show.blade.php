@extends('layouts.app')
@section('content')
    <p class="text-xs uppercase tracking-[0.16em] text-stone-500">{{ $receipt->transfer->number }} · {{ $receipt->transfer->destination->name }}</p>
    <h1 class="text-3xl font-semibold">Receive what arrived</h1>
    <p class="text-sm text-stone-600">Receiving rack: <strong>{{ $receipt->currentRack?->code ?? 'none yet' }}</strong></p>
    <div class="card mt-4 overflow-hidden">
        <table class="w-full text-left text-sm">
            <thead class="bg-sand text-xs uppercase tracking-wide text-stone-500">
                <tr>
                    <th class="px-4 py-3">SKU</th>
                    <th class="px-4 py-3">Expected</th>
                    <th class="px-4 py-3">Previously received</th>
                    <th class="px-4 py-3">Received now</th>
                    <th class="px-4 py-3">Outstanding</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    @php($now = $draft[$row['sku']->id] ?? 0)
                    <tr class="border-t border-[#f0e7db]">
                        <td class="px-4 py-3">{{ $row['sku']->label() }}</td>
                        <td class="nums px-4 py-3">{{ $row['expected'] }}</td>
                        <td class="nums px-4 py-3">{{ $row['received'] }}</td>
                        <td class="nums px-4 py-3">{{ $receipt->isDraft() ? $now : 0 }}</td>
                        <td class="nums px-4 py-3 font-semibold">{{ $row['outstanding'] - ($receipt->isDraft() ? $now : 0) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if ($receipt->isDraft())
        <div class="mt-4">
            @include('partials.scanner', [
                'action' => route('receiving.scan', $receipt),
                'racks' => $racks,
                'current' => $receipt->currentRack,
                'matches' => $matches,
                'total' => $total,
            ])
        </div>
        @include('partials.scan-groups', ['groups' => $groups, 'draft' => true, 'remove' => url('/receiving/'.$receipt->id.'/scans/')])
        <form method="POST" action="{{ route('receiving.post', $receipt) }}" class="mt-4">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $token }}">
            <button class="btn btn-primary" type="submit">Post receipt</button>
        </form>
    @else
        <p class="mt-4 text-sm text-stone-500">Posted {{ $receipt->posted_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }} Asia/Colombo</p>
        @include('partials.scan-groups', ['groups' => $groups, 'draft' => false])
    @endif
@endsection
