<?php

namespace App\Support;

class SimplePdf
{
    private const PAGE_WIDTH = 595.28;

    private const PAGE_HEIGHT = 841.89;

    /** @var list<string> */
    private array $pages = [];

    private string $content = '';

    public function addPage(): void
    {
        if ($this->content !== '' || $this->pages !== []) {
            $this->pages[] = $this->content;
        }

        $this->content = "0 0 0 rg\n0 0 0 RG\n0.6 w\n";
    }

    public function text(float $x, float $y, string $text, float $size = 11, bool $bold = false): void
    {
        $font = $bold ? 'F2' : 'F1';
        $encoded = $this->escape($this->winAnsi($text));
        $this->content .= sprintf("BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n", $font, $size, $x, $y, $encoded);
    }

    public function textRight(float $right, float $y, string $text, float $size = 11, bool $bold = false): void
    {
        $width = strlen($this->winAnsi($text)) * $size * 0.5;
        $this->text($right - $width, $y, $text, $size, $bold);
    }

    public function rect(float $x, float $y, float $width, float $height): void
    {
        $this->content .= sprintf("%.2F %.2F %.2F %.2F re f\n", $x, $y, $width, $height);
    }

    public function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->content .= sprintf("%.2F %.2F m %.2F %.2F l S\n", $x1, $y1, $x2, $y2);
    }

    public function render(): string
    {
        $this->pages[] = $this->content;
        $this->content = '';

        $pageCount = count($this->pages);
        $objects = [];
        $objects[] = '';
        $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];

        for ($index = 0; $index < $pageCount; $index++) {
            $kids[] = (3 + ($index * 2)).' 0 R';
        }

        $objects[] = '<< /Type /Pages /Kids ['.implode(' ', $kids)."] /Count {$pageCount} >>";

        foreach ($this->pages as $index => $stream) {
            $pageId = 3 + ($index * 2);
            $contentId = $pageId + 1;
            $fontId = 3 + ($pageCount * 2);
            $boldId = $fontId + 1;
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::PAGE_WIDTH.' '.self::PAGE_HEIGHT."] /Contents {$contentId} 0 R /Resources << /Font << /F1 {$fontId} 0 R /F2 {$boldId} 0 R >> >> >>";
            $objects[$contentId] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}endstream";
        }

        $fontId = 3 + ($pageCount * 2);
        $objects[$fontId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[$fontId + 1] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';

        $body = "%PDF-1.4\n";
        $offsets = [0];

        for ($id = 1; $id < count($objects); $id++) {
            if (! isset($objects[$id])) {
                continue;
            }

            $offsets[$id] = strlen($body);
            $body .= "{$id} 0 obj\n{$objects[$id]}\nendobj\n";
        }

        $xref = strlen($body);
        $size = count($objects);
        $body .= "xref\n0 {$size}\n";
        $body .= "0000000000 65535 f \n";

        for ($id = 1; $id < $size; $id++) {
            $body .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
        }

        $body .= "trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $body;
    }

    private function winAnsi(string $text): string
    {
        $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);

        if ($converted === false) {
            $converted = preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '?', $text) ?? '';
        }

        return str_replace(["\r", "\n", "\t"], ' ', $converted);
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
