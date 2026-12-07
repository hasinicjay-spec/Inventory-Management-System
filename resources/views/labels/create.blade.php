@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">Labels</h1>
    <p class="mt-2 max-w-2xl text-stone-600">Print unit, pack or rack labels. Sheets are for sticker paper. Thermal size is in millimetres. Each product label shows the readable text, size, colour and pieces per pack.</p>
    <form method="POST" action="{{ route('labels.print') }}" class="card mt-6 grid gap-4 p-5" data-no-refocus>
        @csrf
        <div class="flex flex-wrap gap-4 text-sm">
            <label><input type="radio" name="kind" value="unit" checked> Unit</label>
            <label><input type="radio" name="kind" value="pack"> Pack</label>
            <label><input type="radio" name="kind" value="rack"> Rack</label>
            <label><input type="radio" name="format" value="sheet" checked> Sticker sheet</label>
            <label><input type="radio" name="format" value="thermal"> Thermal</label>
        </div>
        <label class="text-sm">Copies <input class="field mt-1 w-28" name="copies" type="number" min="1" max="80" value="1" data-no-refocus></label>
        <label class="text-sm">Sheet columns <input class="field mt-1 w-28" name="columns" type="number" min="1" max="4" value="3" data-no-refocus></label>
        <div class="flex gap-3">
            <label class="text-sm">Width mm <input class="field mt-1 w-28" name="width_mm" type="number" value="50" data-no-refocus></label>
            <label class="text-sm">Height mm <input class="field mt-1 w-28" name="height_mm" type="number" value="30" data-no-refocus></label>
        </div>
        <div class="grid gap-4 md:grid-cols-3">
            <select class="field min-h-48" name="unit_ids[]" multiple data-no-refocus size="8">
                <optgroup label="Units">
                    @foreach ($skus as $sku)
                        <option value="{{ $sku->id }}" data-kind="unit">{{ $sku->label() }}</option>
                    @endforeach
                </optgroup>
            </select>
            <select class="field min-h-48" name="pack_ids[]" multiple data-no-refocus size="8">
                <optgroup label="Packs">
                    @foreach ($packs as $pack)
                        <option value="{{ $pack->id }}">{{ $pack->barcode }} · {{ $pack->sku->label() }}</option>
                    @endforeach
                </optgroup>
            </select>
            <select class="field min-h-48" name="rack_ids[]" multiple data-no-refocus size="8">
                <optgroup label="Racks">
                    @foreach ($racks as $rack)
                        <option value="{{ $rack->id }}">{{ $rack->location->name }} · {{ $rack->code }}</option>
                    @endforeach
                </optgroup>
            </select>
        </div>
        <p class="text-sm text-stone-500">Hold Ctrl or Command and choose rows in the list that matches the label type. Only that list is used.</p>
        <button class="btn btn-primary w-fit" type="submit">Preview and print</button>
    </form>
@endsection
