@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">{{ $sku->label() }}</h1>
    <p class="mt-1 font-mono">{{ $sku->unit_barcode }}</p>
    <div class="mt-4"><x-barcode :code="$sku->unit_barcode" /></div>
    <form method="POST" action="{{ route('products.update', $sku) }}" class="card mt-6 grid gap-3 p-5 md:grid-cols-2" data-no-refocus>
        @csrf @method('PUT')
        <input class="field" name="style_number" value="{{ $sku->style_number }}" data-no-refocus required>
        <input class="field" name="colour" value="{{ $sku->colour }}" data-no-refocus required>
        <input class="field" name="size" value="{{ $sku->size }}" data-no-refocus required>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($sku->is_active)> Active</label>
        <button class="btn btn-primary w-fit" type="submit">Save</button>
    </form>
    <form method="POST" action="{{ route('products.aliases.store', $sku) }}" class="card mt-4 flex gap-2 p-4" data-no-refocus>
        @csrf
        <input class="field font-mono" name="barcode" placeholder="Factory barcode, keep leading zeroes" data-no-refocus required>
        <button class="btn btn-quiet" type="submit">Add alias</button>
    </form>
    @foreach ($sku->aliases as $alias)
        <form method="POST" action="{{ route('products.aliases.destroy', [$sku, $alias]) }}" class="mt-2 flex items-center justify-between">
            @csrf @method('DELETE')
            <span class="font-mono">{{ $alias->barcode }}</span>
            <button class="btn btn-danger" type="submit">Remove</button>
        </form>
    @endforeach
    <form method="POST" action="{{ route('products.packs.store', $sku) }}" class="card mt-4 flex gap-2 p-4" data-no-refocus>
        @csrf
        <input class="field" name="pack_size" type="number" min="2" placeholder="Pieces per pack" data-no-refocus required>
        <button class="btn btn-quiet" type="submit">Create pack code</button>
    </form>
    @foreach ($sku->packs as $pack)
        <div class="mt-3 flex items-center justify-between gap-3">
            <div>
                <p class="font-mono text-sm">{{ $pack->barcode }} · {{ $pack->pack_size }} pieces {{ $pack->is_active ? '' : '(inactive)' }}</p>
                <x-barcode :code="$pack->barcode" :height="42" />
            </div>
            @if ($pack->is_active)
                <form method="POST" action="{{ route('products.packs.destroy', [$sku, $pack]) }}">
                    @csrf @method('DELETE')
                    <button class="btn btn-danger" type="submit">Deactivate</button>
                </form>
            @endif
        </div>
    @endforeach
@endsection
