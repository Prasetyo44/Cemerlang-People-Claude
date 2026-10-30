<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Penulis file Excel (.xlsx) sederhana tanpa paket tambahan. Angka ditulis sebagai angka, teks sebagai teks
 * (nomor rekening sengaja dikirim sebagai teks agar angka 0 di depan tidak hilang).
 */
class XlsxWriter
{
    /**
     * @param  array<string, list<list<string|int|float|null>>>  $sheets  Nama sheet => baris-baris sel
     * @return string Path file sementara
     */
    public function write(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Tidak dapat membuat file Excel.');
        }

        $names = array_keys($sheets);
        $sheetEntries = '';
        $relationshipEntries = '';
        $contentTypeEntries = '';

        foreach ($names as $index => $name) {
            $number = $index + 1;
            $sheetEntries .= '<sheet name="'.$this->escape(mb_substr($name, 0, 31)).'" sheetId="'.$number.'" r:id="rId'.$number.'"/>';
            $relationshipEntries .= '<Relationship Id="rId'.$number.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$number.'.xml"/>';
            $contentTypeEntries .= '<Override PartName="/xl/worksheets/sheet'.$number.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $zip->addFromString("xl/worksheets/sheet{$number}.xml", $this->sheetXml($sheets[$name]));
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .$contentTypeEntries.'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheetEntries.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relationshipEntries.'</Relationships>');
        $zip->close();

        return $path;
    }

    /**
     * @param  list<list<string|int|float|null>>  $rows
     */
    private function sheetXml(array $rows): string
    {
        $xml = '';

        foreach ($rows as $rowIndex => $row) {
            $rowNumber = $rowIndex + 1;
            $xml .= '<row r="'.$rowNumber.'">';

            foreach (array_values($row) as $columnIndex => $value) {
                $reference = $this->columnName($columnIndex).$rowNumber;

                if ($value === null || $value === '') {
                    continue;
                }

                $xml .= is_int($value) || is_float($value)
                    ? '<c r="'.$reference.'"><v>'.$value.'</v></c>'
                    : '<c r="'.$reference.'" t="inlineStr"><is><t xml:space="preserve">'.$this->escape($value).'</t></is></c>';
            }

            $xml .= '</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.$this->columnsXml($rows).'<sheetData>'.$xml.'</sheetData></worksheet>';
    }

    /**
     * Lebar kolom mengikuti isi terpanjang (maksimal 60 karakter) supaya file langsung enak dibaca.
     *
     * @param  list<list<string|int|float|null>>  $rows
     */
    private function columnsXml(array $rows): string
    {
        $widths = [];

        foreach ($rows as $row) {
            foreach (array_values($row) as $columnIndex => $value) {
                $widths[$columnIndex] = max($widths[$columnIndex] ?? 4, min(60, mb_strlen((string) $value) + 2));
            }
        }

        if ($widths === []) {
            return '';
        }

        $columns = '';

        foreach ($widths as $columnIndex => $width) {
            $number = $columnIndex + 1;
            $columns .= '<col min="'.$number.'" max="'.$number.'" width="'.$width.'" customWidth="1"/>';
        }

        return '<cols>'.$columns.'</cols>';
    }

    private function columnName(int $index): string
    {
        $name = '';

        for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
            $name = chr(65 + ($number - 1) % 26).$name;
        }

        return $name;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
