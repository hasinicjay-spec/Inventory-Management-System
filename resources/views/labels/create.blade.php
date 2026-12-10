@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">Labels</h1>
    <p class="mt-2 max-w-2xl text-stone-600">Tick the dozens and slots you want, then print them together. A product label is always one dozen: 12 pieces of that style, colour and size.</p>
    <form method="POST" action="{{ route('labels.print') }}" class="card mt-6 grid gap-4 p-5" data-no-refocus>
        @csrf
        <div class="flex flex-wrap items-center justify-between gap-3">
            <input class="field max-w-md" data-no-refocus data-label-search type="search" placeholder="Search style, colour, size or slot">
            <button class="btn btn-primary" type="submit">Print selected</button>
        </div>
        <div class="flex flex-wrap gap-4 text-sm">
            <label><input type="radio" name="format" value="sheet" checked> Sticker sheet</label>
            <label><input type="radio" name="format" value="thermal"> Thermal</label>
            <label class="text-sm">Copies <input class="field mt-1 w-24" name="copies" type="number" min="1" max="20" value="1" data-no-refocus></label>
            <label class="text-sm">Columns <input class="field mt-1 w-24" name="columns" type="number" min="1" max="4" value="3" data-no-refocus></label>
        </div>
        <section>
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold">Dozens</h2>
                <label class="text-sm"><input type="checkbox" data-no-refocus data-check-shown="dozen"> Tick all shown</label>
            </div>
            <div class="mt-2 max-h-80 space-y-1 overflow-auto rounded-xl border border-[#eadfce] p-2">
                @forelse ($skus as $sku)
                    <label class="flex items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-sand" data-label-row="{{ strtolower($sku->label()) }}" data-label-group="dozen">
                        <input type="checkbox" name="sku_ids[]" value="{{ $sku->id }}" data-no-refocus>
                        <span>{{ $sku->label() }} <span class="font-mono text-xs text-stone-500">{{ $sku->unit_barcode }}-P12</span></span>
                    </label>
                @empty
                    <p class="px-2 py-3 text-sm text-stone-500">No products yet. Add them on the Products page first.</p>
                @endforelse
            </div>
        </section>
        <section>
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold">Slots</h2>
                <label class="text-sm"><input type="checkbox" data-no-refocus data-check-shown="slot"> Tick all shown</label>
            </div>
            <div class="mt-2 max-h-80 space-y-1 overflow-auto rounded-xl border border-[#eadfce] p-2">
                @foreach ($racks as $rack)
                    <label class="flex items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-sand" data-label-row="{{ strtolower($rack->location->name.' '.$rack->code.' '.$rack->name) }}" data-label-group="slot">
                        <input type="checkbox" name="rack_ids[]" value="{{ $rack->id }}" data-no-refocus>
                        <span class="font-mono">{{ $rack->code }}</span>
                        <span class="text-sm text-stone-600">{{ $rack->name }}</span>
                    </label>
                @endforeach
            </div>
        </section>
    </form>
    <script>
        document.querySelector('[data-label-search]')?.addEventListener('input', (event) => {
            const query = event.target.value.trim().toLowerCase();
            document.querySelectorAll('[data-label-row]').forEach((row) => {
                row.hidden = query !== '' && ! (row.getAttribute('data-label-row') || '').includes(query);
            });
        });
        document.querySelectorAll('[data-check-shown]').forEach((box) => {
            box.addEventListener('change', () => {
                document.querySelectorAll(`[data-label-group="${box.getAttribute('data-check-shown')}"]`).forEach((row) => {
                    if (row.hidden) {
                        return;
                    }
                    const input = row.querySelector('input[type="checkbox"]');
                    if (input) {
                        input.checked = box.checked;
                    }
                });
            });
        });
    </script>
@endsection
