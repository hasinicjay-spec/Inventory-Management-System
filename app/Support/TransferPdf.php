<?php

namespace App\Support;

use App\Models\Transfer;
use App\Models\TransferLine;
use Illuminate\Support\Collection;
use Picqer\Barcode\Types\TypeCode128;

class TransferPdf
{
    private const LEFT = 40;

    private const RIGHT = 555;

    public function render(Transfer $transfer): string
    {
        $pdf = new SimplePdf;
        $pdf->addPage();
        $y = 800.0;
        $y = $this->heading($pdf, $transfer, $y, true);
        $y = $this->barcode($pdf, (string) $transfer->number, $y);
        $y -= 18;
        $y = $this->table($pdf, $transfer, $y);
        $this->signatures($pdf, $y);

        return $pdf->render();
    }

    private function heading(SimplePdf $pdf, Transfer $transfer, float $y, bool $full): float
    {
        $pdf->text(self::LEFT, $y, 'Sarathee IMS', 12, true);
        $pdf->textRight(self::RIGHT, $y, 'Transfer of goods', 12, true);
        $y -= 16;
        $pdf->textRight(self::RIGHT, $y, (string) $transfer->number, 14, true);

        if (! $full) {
            $pdf->line(self::LEFT, $y - 8, self::RIGHT, $y - 8);

            return $y - 22;
        }

        $y -= 22;
        $when = $transfer->confirmed_at?->timezone(config('app.timezone'))->format('Y-m-d H:i');
        $rows = [
            'Date' => trim(($when ?? '').' Asia/Colombo'),
            'From' => (string) $transfer->source?->name,
            'To' => (string) $transfer->destination?->name,
            'Dispatcher' => (string) ($transfer->dispatcher?->name ?? ''),
        ];

        foreach ($rows as $label => $value) {
            $pdf->text(self::LEFT, $y, $label, 9);
            $pdf->text(110, $y, $value, 10, true);
            $y -= 14;
        }

        return $y - 6;
    }

    private function barcode(SimplePdf $pdf, string $code, float $y): float
    {
        $barcode = (new TypeCode128)->getBarcode($code);
        $height = 36.0;
        $module = min(1.25, (self::RIGHT - self::LEFT) / max(1, $barcode->getWidth()));
        $x = self::LEFT;
        $bottom = $y - $height;

        foreach ($barcode->getBars() as $bar) {
            $width = $bar->getWidth() * $module;

            if ($bar->isBar()) {
                $pdf->rect($x, $bottom, $width, $height);
            }

            $x += $width;
        }

        $pdf->text(self::LEFT, $bottom - 12, $code, 9);

        return $bottom - 20;
    }

    private function table(SimplePdf $pdf, Transfer $transfer, float $y): float
    {
        $columns = [
            ['Style', 78],
            ['Colour', 90],
            ['Size', 42],
            ['Source racks', 105],
            ['Packs', 115],
            ['Loose', 40],
            ['Total', 45],
        ];

        $drawHeader = function (float $cursor) use ($pdf, $columns): float {
            $x = self::LEFT;
            $pdf->line(self::LEFT, $cursor + 10, self::RIGHT, $cursor + 10);

            foreach ($columns as [$label, $width]) {
                $pdf->text($x, $cursor, $label, 8, true);
                $x += $width;
            }

            $pdf->line(self::LEFT, $cursor - 4, self::RIGHT, $cursor - 4);

            return $cursor - 16;
        };

        $y = $drawHeader($y);
        $groups = $transfer->lines->groupBy('sku_id');

        foreach ($groups as $lines) {
            $cells = $this->cells($lines);
            $wrapped = [];
            $linesHigh = 1;

            foreach ($columns as $index => [, $width]) {
                $wrapped[$index] = $this->wrap($cells[$index], (int) floor($width / 4.6));
                $linesHigh = max($linesHigh, count($wrapped[$index]));
            }

            $rowHeight = ($linesHigh * 11) + 6;

            if ($y - $rowHeight < 90) {
                $pdf->addPage();
                $y = $this->heading($pdf, $transfer, 800, false);
                $y = $drawHeader($y);
            }

            $top = $y;

            foreach ($columns as $index => [, $width]) {
                $x = self::LEFT + array_sum(array_column(array_slice($columns, 0, $index), 1));
                $lineY = $top;

                foreach ($wrapped[$index] as $line) {
                    $pdf->text($x, $lineY, $line, 9, $index === 6);
                    $lineY -= 11;
                }
            }

            $y = $top - $rowHeight;
            $pdf->line(self::LEFT, $y + 8, self::RIGHT, $y + 8);
        }

        $y -= 8;
        $pdf->text(self::LEFT, $y, 'Total '.$transfer->lines->sum('pieces').' pieces', 14, true);
        $pdf->text(self::LEFT, $y - 16, 'Reprints use this same TOG number.', 8);

        return $y - 36;
    }

    /**
     * @param  Collection<int, TransferLine>  $lines
     * @return list<string>
     */
    private function cells(Collection $lines): array
    {
        $sku = $lines->first()->sku;
        $packs = $lines->where('pack_type', '!=', 'unit')->where('pack_type', '!=', 'alias');
        $loose = (int) $lines->whereIn('pack_type', ['unit', 'alias'])->sum('pieces');
        $packText = $packs->isEmpty()
            ? '-'
            : $packs->map(fn ($line): string => $line->pack_count.' x '.$line->scan_barcode)->join(', ');

        return [
            (string) $sku->style_number,
            (string) $sku->colour,
            (string) $sku->size,
            $lines->pluck('rack.code')->unique()->join(', '),
            $packText,
            (string) $loose,
            (string) $lines->sum('pieces'),
        ];
    }

    private function signatures(SimplePdf $pdf, float $y): void
    {
        if ($y < 80) {
            $pdf->addPage();
            $y = 780;
        }

        $labels = ['Dispatcher', 'Receiver', 'Security'];
        $width = (self::RIGHT - self::LEFT) / 3;

        foreach ($labels as $index => $label) {
            $x = self::LEFT + ($index * $width);
            $pdf->line($x, $y, $x + $width - 16, $y);
            $pdf->text($x, $y - 14, $label, 9);
        }
    }

    /**
     * @return list<string>
     */
    private function wrap(string $text, int $width): array
    {
        $width = max(4, $width);
        $words = preg_split('/\s+/', trim($text)) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            while (strlen($word) > $width) {
                if ($current !== '') {
                    $lines[] = $current;
                    $current = '';
                }

                $lines[] = substr($word, 0, $width);
                $word = substr($word, $width);
            }

            $next = $current === '' ? $word : $current.' '.$word;

            if (strlen($next) > $width && $current !== '') {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $next;
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines === [] ? [''] : $lines;
    }
}
