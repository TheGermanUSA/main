<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;
use ZipArchive;

final class Xlsx
{
    /** @param list<string> $headers @param list<list<string|int|float|null>> $rows */
    public static function spreadsheet(string $sheetName, array $headers, array $rows): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The zip extension is required for Excel export.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'ubos');
        if ($tmp === false) {
            throw new RuntimeException('Could not create a temporary file.');
        }
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not open the spreadsheet archive.');
        }
        $zip->addFromString('[Content_Types].xml', self::contentTypes());
        $zip->addFromString('_rels/.rels', self::rootRels());
        $zip->addFromString('xl/workbook.xml', self::workbook($sheetName));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheet($headers, $rows));
        $zip->close();
        $binary = file_get_contents($tmp);
        unlink($tmp);
        if ($binary === false) {
            throw new RuntimeException('Could not read the spreadsheet.');
        }
        return $binary;
    }

    public static function download(string $filename, string $contentType, string $body): never
    {
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
        header('Content-Length: ' . (string) strlen($body));
        header('X-Content-Type-Options: nosniff');
        echo $body;
        exit;
    }

    /** @param list<string> $headers @param list<list<string|int|float|null>> $rows */
    private static function sheet(array $headers, array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        $xml .= self::row(1, $headers);
        $line = 2;
        foreach ($rows as $row) {
            $cells = [];
            foreach ($row as $value) {
                $cells[] = $value === null ? '' : (string) $value;
            }
            $xml .= self::row($line, $cells);
            $line++;
        }
        return $xml . '</sheetData></worksheet>';
    }

    /** @param list<string> $cells */
    private static function row(int $number, array $cells): string
    {
        $xml = '<row r="' . $number . '">';
        foreach ($cells as $index => $value) {
            $ref = self::column($index) . $number;
            $text = htmlspecialchars(self::csvSafe($value), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . $text . '</t></is></c>';
        }
        return $xml . '</row>';
    }

    public static function csvSafe(string $value): string
    {
        if (preg_match('/^[=+\-@]/', $value) === 1) {
            return "'" . $value;
        }
        return $value;
    }

    private static function column(int $index): string
    {
        $index++;
        $letters = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letters = chr(65 + $mod) . $letters;
            $index = intdiv($index - 1, 26);
        }
        return $letters;
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>';
    }

    private static function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbook(string $sheetName): string
    {
        $name = htmlspecialchars(mb_substr($sheetName, 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $name . '" sheetId="1" r:id="rId1"/></sheets></workbook>';
    }

    private static function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '</Relationships>';
    }
}
