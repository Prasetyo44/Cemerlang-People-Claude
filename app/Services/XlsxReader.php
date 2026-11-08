<?php

namespace App\Services;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Pembaca file Excel (.xlsx) dan CSV sederhana tanpa paket tambahan. Mengambil sheet pertama sebagai baris-baris teks.
 */
class XlsxReader
{
    /**
     * @return list<list<string>> baris sel, sel kosong menjadi ''
     */
    public function rows(string $path, ?string $originalName = null): array
    {
        $extension = strtolower(pathinfo($originalName ?? $path, PATHINFO_EXTENSION));

        return in_array($extension, ['csv', 'txt'], true) ? $this->csv($path) : $this->xlsx($path);
    }

    /**
     * @return list<list<string>>
     */
    private function xlsx(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('File tidak bisa dibaca. Pastikan formatnya Excel (.xlsx), bukan .xls lama. Di Excel: File → Save As → Excel Workbook (.xlsx).');
        }

        try {
            $sheetPath = $this->firstSheetPath($zip);
            $sheetXml = $zip->getFromName($sheetPath);

            if ($sheetXml === false) {
                throw new RuntimeException('Sheet pertama di file Excel tidak ditemukan.');
            }

            $shared = $this->sharedStrings($zip);
            $sheet = $this->xml($sheetXml);
            $rows = [];

            foreach ($sheet->sheetData->row ?? [] as $row) {
                $cells = [];

                foreach ($row->c as $cell) {
                    $reference = (string) $cell['r'];
                    $index = $reference !== '' ? $this->columnIndex($reference) : count($cells);
                    $cells[$index] = $this->cellValue($cell, $shared);
                }

                $number = (int) $row['r'] > 0 ? (int) $row['r'] - 1 : count($rows);
                $rows[$number] = $cells === [] ? [] : array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells);
            }

            if ($rows === []) {
                return [];
            }

            $filled = [];
            for ($i = 0; $i <= max(array_keys($rows)); $i++) {
                $filled[] = $rows[$i] ?? [];
            }

            return $filled;
        } finally {
            $zip->close();
        }
    }

    private function firstSheetPath(ZipArchive $zip): string
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $relationships = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbook === false || $relationships === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $book = $this->xml($workbook);
        $first = $book->sheets->sheet[0] ?? null;
        $relationshipId = $first?->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? null;

        foreach ($this->xml($relationships)->Relationship as $relationship) {
            if ((string) $relationship['Id'] === (string) $relationshipId) {
                $target = ltrim((string) $relationship['Target'], '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(ZipArchive $zip): array
    {
        $content = $zip->getFromName('xl/sharedStrings.xml');

        if ($content === false) {
            return [];
        }

        $strings = [];

        foreach ($this->xml($content)->si as $item) {
            $strings[] = $this->text($item);
        }

        return $strings;
    }

    /**
     * @param  list<string>  $shared
     */
    private function cellValue(SimpleXMLElement $cell, array $shared): string
    {
        return trim(match ((string) $cell['t']) {
            's' => $shared[(int) $cell->v] ?? '',
            'inlineStr' => $this->text($cell->is),
            'b' => (string) $cell->v === '1' ? 'Ya' : 'Tidak',
            default => $this->number((string) $cell->v),
        });
    }

    /**
     * Angka bulat ditulis tanpa ".0", supaya NIK atau nominal yang diketik sebagai angka tetap rapi.
     */
    private function number(string $value): string
    {
        if (is_numeric($value) && (float) $value == (int) $value && abs((float) $value) < PHP_INT_MAX) {
            return (string) (int) $value;
        }

        return $value;
    }

    private function text(?SimpleXMLElement $node): string
    {
        if ($node === null) {
            return '';
        }

        if (isset($node->t)) {
            return (string) $node->t;
        }

        $text = '';

        foreach ($node->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private function columnIndex(string $reference): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($reference));
        $index = 0;

        foreach (str_split((string) $letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private function xml(string $content): SimpleXMLElement
    {
        $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET);

        if ($xml === false) {
            throw new RuntimeException('Isi file Excel rusak atau tidak dikenali.');
        }

        return $xml;
    }

    /**
     * @return list<list<string>>
     */
    private function csv(string $path): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $firstLine = strtok($content, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        $rows = [];

        foreach (preg_split('/\r\n|\n|\r/', $content) ?: [] as $line) {
            $rows[] = array_map(fn ($cell): string => trim((string) $cell), str_getcsv($line, $delimiter, '"', ''));
        }

        while ($rows !== [] && end($rows) === ['']) {
            array_pop($rows);
        }

        return $rows;
    }
}
