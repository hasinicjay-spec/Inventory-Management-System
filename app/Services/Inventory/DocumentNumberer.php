<?php

namespace App\Services\Inventory;

use App\Models\DocumentSequence;
use Illuminate\Database\UniqueConstraintViolationException;

class DocumentNumberer
{
    public function next(string $series): string
    {
        $year = (int) now()->year;

        return sprintf('%s-%d-%06d', $series, $year, $this->nextRaw($series, $year));
    }

    public function nextRaw(string $series, int $year = 0): int
    {
        $row = DocumentSequence::query()
            ->where('series', $series)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if (! $row) {
            try {
                DocumentSequence::query()->create([
                    'series' => $series,
                    'year' => $year,
                    'last_number' => 0,
                ]);
            } catch (UniqueConstraintViolationException) {
                // The other transaction created the row. Lock it below.
            }

            $row = DocumentSequence::query()
                ->where('series', $series)
                ->where('year', $year)
                ->lockForUpdate()
                ->firstOrFail();
        }

        $row->last_number++;
        $row->save();

        return (int) $row->last_number;
    }
}
