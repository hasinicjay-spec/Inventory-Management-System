@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">Locations</h1>
    <p class="mt-2 text-stone-600">The warehouse has four aisles. Row A is the upper 8 slots. Row B is the lower row: 16 slots, and aisle 4 has 15. Scan the slot code, such as 1-A-01. Shops and the factory each have one receiving bin.</p>
    <div class="mt-6 grid gap-4">
        @foreach ($locations as $location)
            <section class="card p-5">
                <form method="POST" action="{{ route('locations.update', $location) }}" class="flex flex-wrap items-end gap-3" data-no-refocus>
                    @csrf @method('PUT')
                    <div>
                        <p class="text-xs uppercase tracking-wide text-stone-500">{{ $location->typeLabel() }} · {{ $location->code }}</p>
                        <input class="field mt-1" name="name" value="{{ $location->name }}" data-no-refocus>
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($location->is_active)> Active</label>
                    <button class="btn btn-quiet" type="submit">Save name</button>
                </form>
                @if ($location->isWarehouse())
                    <div class="mt-4 grid gap-2 text-sm">
                        @foreach ([1 => [8, 16], 2 => [8, 16], 3 => [8, 16], 4 => [8, 15]] as $aisle => [$up, $down])
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-sand px-3 py-2">
                                <p>Aisle {{ $aisle }} · A {{ $up }} ({{ $aisle }}-A-01 to {{ $aisle }}-A-{{ str_pad((string) $up, 2, '0', STR_PAD_LEFT) }}) · B {{ $down }} ({{ $aisle }}-B-01 to {{ $aisle }}-B-{{ str_pad((string) $down, 2, '0', STR_PAD_LEFT) }})</p>
                                <form method="POST" action="{{ route('labels.aisle') }}">
                                    @csrf
                                    <input type="hidden" name="aisle" value="{{ $aisle }}">
                                    <button class="btn btn-quiet" type="submit">Print slot labels</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
                <div class="mt-4 grid gap-2">
                    @foreach ($location->racks as $rack)
                        @continue($location->isWarehouse())
                        <form method="POST" action="{{ route('racks.update', $rack) }}" class="grid gap-2 rounded-xl bg-sand p-3 sm:grid-cols-[8rem_1fr_auto_auto_auto] sm:items-center" data-no-refocus>
                            @csrf @method('PUT')
                            <input class="field font-mono" name="code" value="{{ $rack->code }}" data-no-refocus>
                            <input class="field" name="name" value="{{ $rack->name }}" placeholder="Name" data-no-refocus>
                            <label class="text-xs"><input type="checkbox" name="is_default_receiving" value="1" @checked($rack->is_default_receiving)> Default bin</label>
                            <label class="text-xs"><input type="checkbox" name="is_active" value="1" @checked($rack->is_active)> Active</label>
                            <button class="btn btn-quiet" type="submit">Save</button>
                        </form>
                    @endforeach
                </div>
                <form method="POST" action="{{ route('locations.racks.store', $location) }}" class="mt-3 flex flex-wrap gap-2" data-no-refocus>
                    @csrf
                    <input class="field w-40 font-mono" name="code" placeholder="A-04-01" data-no-refocus required>
                    <input class="field w-56" name="name" placeholder="Name" data-no-refocus>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_default_receiving" value="1"> Default receiving bin</label>
                    <button class="btn btn-primary" type="submit">Add rack</button>
                </form>
            </section>
        @endforeach
    </div>
@endsection
