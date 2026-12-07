<div class="card mt-4 overflow-hidden">
    <table class="w-full text-left text-sm">
        <thead class="bg-sand text-xs uppercase tracking-wide text-stone-500">
            <tr>
                <th class="px-4 py-3">Scan</th>
                <th class="px-4 py-3">Where</th>
                <th class="px-4 py-3">Packs</th>
                <th class="px-4 py-3">Pieces</th>
                @if ($draft ?? false)
                    <th class="px-4 py-3"></th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($groups as $group => $lines)
                @php($first = $lines->first())
                <tr class="border-t border-[#f0e7db]">
                    <td class="px-4 py-3">
                        <p class="font-mono text-xs">{{ $first->scan_barcode }}</p>
                        <p>{{ $lines->map(fn ($line) => $line->sku->label().' × '.$line->pieces)->join(', ') }}</p>
                    </td>
                    <td class="px-4 py-3">{{ $first->rack_id ? $first->rack->code : ($from ?? '') }}</td>
                    <td class="nums px-4 py-3">{{ $first->pack_count }} × {{ $first->pack_type }}</td>
                    <td class="nums px-4 py-3 font-semibold">{{ $lines->sum('pieces') }}</td>
                    @if ($draft ?? false)
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ $remove }}{{ $group }}">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-danger" type="submit">Remove</button>
                            </form>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td class="px-4 py-8 text-stone-500" colspan="5">Nothing scanned yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
