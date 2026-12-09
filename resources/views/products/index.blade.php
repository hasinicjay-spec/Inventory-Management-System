@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">Products</h1>
    <p class="mt-2 max-w-2xl text-stone-600">Each style, colour and size is its own SKU with a permanent Code 128 unit barcode. Every piece of that variant carries the same label. Packs add <span class="font-mono">-P6</span> or <span class="font-mono">-P12</span>.</p>
    <form method="POST" action="{{ route('products.import') }}" enctype="multipart/form-data" class="card mt-4 grid gap-3 p-5" data-no-refocus>
        @csrf
        <h2 class="font-semibold">Upload a spreadsheet</h2>
        <p class="max-w-2xl text-sm text-stone-600">Use one row per style, colour, and size. Columns: style number, colour, size. Unit barcode, factory barcode, and packs are optional. Leave the unit barcode blank to assign the next U number. If a code starts with zero, format that column as Text in Excel before typing it.</p>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <input class="field" type="file" name="sheet" accept=".xlsx,.csv,.txt,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" data-no-refocus required>
            <button class="btn btn-primary w-fit" type="submit">Upload</button>
            <a class="text-sm font-medium text-denim" href="{{ route('products.template') }}">Download a template</a>
        </div>
        @error('sheet')
            <p class="text-sm text-bad">{{ $message }}</p>
        @enderror
    </form>
    @if ($report = session('import_report'))
        @if ($report['errors'] !== [])
            <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-bad">
                @foreach ($report['errors'] as $rowError)
                    <li>{{ $rowError }}</li>
                @endforeach
            </ul>
        @endif
    @endif
    <form method="GET" class="mt-4 flex gap-2" data-no-refocus>
        <input class="field" data-no-refocus name="q" value="{{ $q }}" placeholder="Style, colour, size or barcode">
        <button class="btn btn-quiet" type="submit">Search</button>
    </form>
    <form method="POST" action="{{ route('products.store') }}" class="card mt-4 grid gap-3 p-5 md:grid-cols-2" data-no-refocus>
        @csrf
        <h2 class="md:col-span-2 font-semibold">New SKU</h2>
        <input class="field" name="style_number" placeholder="Style number" data-no-refocus required>
        <input class="field" name="colour" placeholder="Colour" data-no-refocus required>
        <input class="field" name="size" placeholder="Size" data-no-refocus required>
        <input class="field font-mono" name="unit_barcode" placeholder="Unit barcode, zeroes kept" data-no-refocus>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="generate_barcode" value="1"> Assign the next U number</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="pack_sizes[]" value="6"> Half-dozen</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="pack_sizes[]" value="12"> Dozen</label>
        <input class="field" name="custom_pack_size" type="number" min="2" placeholder="Other pack size" data-no-refocus>
        <button class="btn btn-primary w-fit" type="submit">Save SKU</button>
    </form>
    <div class="mt-6 grid gap-2">
        @foreach ($skus as $sku)
            <a class="card flex items-center justify-between px-4 py-3" href="{{ route('products.edit', $sku) }}">
                <span>{{ $sku->label() }}</span>
                <span class="font-mono text-sm">{{ $sku->unit_barcode }}</span>
            </a>
        @endforeach
    </div>
    <div class="mt-4">{{ $skus->links() }}</div>

    <form method="POST" action="{{ route('assortments.store') }}" class="card mt-8 grid gap-3 p-5" data-no-refocus>
        @csrf
        <h2 class="font-semibold">Mixed assortment</h2>
        <p class="text-sm text-stone-600">The barcode is derived from the sorted unit codes and quantities. Change the contents and you get a new code.</p>
        <input class="field" name="name" placeholder="Name, optional" data-no-refocus>
        @for ($i = 0; $i < 4; $i++)
            <div class="grid gap-2 sm:grid-cols-[1fr_6rem]">
                <select class="field" name="sku_id[]" data-no-refocus>
                    <option value="">SKU</option>
                    @foreach ($allSkus as $sku)
                        <option value="{{ $sku->id }}">{{ $sku->label() }} · {{ $sku->unit_barcode }}</option>
                    @endforeach
                </select>
                <input class="field" name="quantity[]" type="number" min="1" placeholder="Qty" data-no-refocus>
            </div>
        @endfor
        <button class="btn btn-primary w-fit" type="submit">Save assortment</button>
    </form>
    <div class="mt-4 grid gap-2">
        @foreach ($assortments as $assortment)
            <div class="card px-4 py-3">
                <p class="font-mono text-sm">{{ $assortment->barcode }}</p>
                <p class="text-sm text-stone-600">{{ $assortment->components->map(fn ($c) => $c->sku->label().' × '.$c->quantity)->join(', ') }}</p>
            </div>
        @endforeach
    </div>
@endsection
