<div class="scan-well p-4 sm:p-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-stone-500">
            <span data-scan-badge data-state="off" class="mr-2 inline-block h-2.5 w-2.5 rounded-full bg-stone-300 data-[state=on]:bg-ok"></span>
            Scanner ready. It sends Enter after each code.
        </p>
        <p class="nums text-sm font-semibold">{{ $total ?? 0 }} pieces on this draft</p>
    </div>
    <form method="POST" action="{{ $action }}" class="mt-3 flex flex-col gap-3 sm:flex-row">
        @csrf
        @if (! empty($asDozen))
            <input type="hidden" name="as_dozen" value="1">
        @endif
        <input data-scan-input name="barcode" autocomplete="off" inputmode="text" placeholder="{{ ! empty($asDozen) ? 'Scan slot or dozen' : 'Scan barcode' }}" class="field font-mono text-lg tracking-wide" autofocus>
        <input data-no-refocus name="pack_count" type="number" min="1" value="1" class="field w-full sm:w-24" title="{{ ! empty($asDozen) ? 'How many dozens' : 'How many times this scan counts' }}">
        <button class="btn btn-primary" type="submit">Add</button>
    </form>
    @if (! empty($racks))
        <form method="POST" action="{{ $action }}" class="mt-3 flex flex-wrap items-center gap-2" data-no-refocus>
            @csrf
            <label class="text-sm text-stone-600" for="rack_id">Or choose a rack</label>
            <select class="field w-auto" id="rack_id" name="rack_id" data-no-refocus>
                @foreach ($racks as $rack)
                    <option value="{{ $rack->id }}" @selected(optional($current ?? null)->id === $rack->id)>{{ $rack->label() }}</option>
                @endforeach
            </select>
            <button class="btn btn-quiet" type="submit">Use rack</button>
        </form>
    @endif
    <form method="GET" class="mt-3 flex gap-2" data-no-refocus>
        <input class="field" data-no-refocus type="search" name="find" value="{{ request('find') }}" placeholder="Find a style, colour or size">
        <button class="btn btn-quiet" type="submit">Search</button>
    </form>
    @if (($matches ?? collect())->isNotEmpty())
        <div class="mt-3 grid gap-2" data-no-refocus>
            @foreach ($matches as $sku)
                <form method="POST" action="{{ $action }}" class="flex items-center justify-between gap-3 rounded-xl bg-sand px-3 py-2">
                    @csrf
                    <input type="hidden" name="sku_id" value="{{ $sku->id }}">
                    <span>{{ $sku->label() }} <span class="font-mono text-xs text-stone-500">{{ $sku->unit_barcode }}</span></span>
                    <button class="btn btn-quiet" type="submit">Add one piece</button>
                </form>
            @endforeach
        </div>
    @endif
</div>
