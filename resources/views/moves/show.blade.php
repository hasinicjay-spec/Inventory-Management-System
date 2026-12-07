@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">{{ $move->number ?? 'Rack move' }}</h1>
    <p class="text-stone-600">{{ $move->location->name }} · {{ $move->fromRack->code }} → {{ $move->toRack->code }}</p>
    @if ($move->isDraft())
        <div class="mt-4">
            @include('partials.scanner', ['action' => route('moves.scan', $move), 'matches' => $matches, 'total' => $total])
        </div>
    @endif
    @include('partials.scan-groups', ['groups' => $groups, 'draft' => $move->isDraft(), 'remove' => url('/moves/'.$move->id.'/scans/'), 'from' => $move->fromRack->code])
    @if ($move->isDraft())
        <form method="POST" action="{{ route('moves.post', $move) }}" class="mt-4">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ $token }}">
            <button class="btn btn-primary" type="submit">Post move</button>
        </form>
    @endif
@endsection
