#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Download and index official public numbering-plan datasets.
 *
 * Sources (no scraping of people-search / reverse-lookup sites):
 * - NANPA NPA report CSV + utilized CO codes ZIP
 * - CNA/CRTC CO-code status ZIP (Canada)
 * - Ofcom UK numbering CSV ZIP (when reachable)
 *
 * Usage: php bin/sync-public-data.php [--nanpa] [--crtc] [--ofcom] [--all]
 */

$base = dirname(__DIR__);
$dataDir = $base . '/var/data';
$tmpDir = $base . '/var/tmp';
@mkdir($dataDir, 0755, true);
@mkdir($tmpDir, 0755, true);

$args = array_slice($argv, 1);
$doNanpa = in_array('--nanpa', $args, true) || in_array('--all', $args, true) || $args === [];
$doCrtc = in_array('--crtc', $args, true) || in_array('--all', $args, true) || $args === [];
$doOfcom = in_array('--ofcom', $args, true) || in_array('--all', $args, true);

function download(string $url, string $dest): bool
{
    echo "Downloading {$url} ...\n";
    $ch = curl_init($url);
    if ($ch === false) {
        return false;
    }
    $fp = fopen($dest, 'w');
    if ($fp === false) {
        return false;
    }
    curl_setopt_array($ch, [
        CURLOPT_FILE => $fp,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 300,
        CURLOPT_USERAGENT => 'CarrierLookup-sync/1.0',
    ]);
    $ok = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fp);
    if ($ok === false || $status >= 400) {
        @unlink($dest);
        fwrite(STDERR, "Failed ({$status}) for {$url}\n");

        return false;
    }
    echo "  saved " . basename($dest) . ' (' . filesize($dest) . " bytes)\n";

    return true;
}

function parseNanpaUtilized(string $textPath): array
{
    $index = [];
    $fh = fopen($textPath, 'r');
    if ($fh === false) {
        return $index;
    }
    // Files are typically tab-delimited with a header row.
    $header = fgetcsv($fh, 0, "\t");
    if ($header === false) {
        // try comma
        rewind($fh);
        $header = fgetcsv($fh, 0, ',');
        $delim = ',';
    } else {
        $delim = "\t";
    }
    if ($header === false) {
        fclose($fh);

        return $index;
    }
    $header = array_map(static fn ($h) => strtolower(trim((string) $h)), $header);

    while (($row = fgetcsv($fh, 0, $delim)) !== false) {
        if (count($row) < 2) {
            continue;
        }
        $map = [];
        foreach ($header as $i => $name) {
            $map[$name] = $row[$i] ?? null;
        }
        $npaNxx = $map['npa-nxx'] ?? $map['npa_nxx'] ?? null;
        if ($npaNxx === null) {
            // Some dumps use separate columns or "NPA NXX"
            $npa = $map['npa'] ?? null;
            $nxx = $map['nxx'] ?? null;
            if ($npa && $nxx) {
                $npaNxx = $npa . '-' . $nxx;
            }
        }
        if (!$npaNxx || !preg_match('/^(\d{3})-?(\d{3})$/', (string) $npaNxx, $m)) {
            // State\tNPA-NXX\t... layout without header match — try positional
            if (isset($row[1]) && preg_match('/^(\d{3})-(\d{3})$/', trim((string) $row[1]), $m)) {
                $index[$m[1] . '-' . $m[2]] = [
                    'state' => trim((string) ($row[0] ?? '')),
                    'ocn' => trim((string) ($row[2] ?? '')),
                    'company' => trim((string) ($row[3] ?? ''), " \t\n\r\0\x0B\""),
                    'rate_center' => trim((string) ($row[4] ?? '')),
                    'use' => trim((string) ($row[6] ?? $row[5] ?? '')),
                ];
            }
            continue;
        }
        $index[$m[1] . '-' . $m[2]] = [
            'state' => trim((string) ($map['state'] ?? $map['state abbreviation'] ?? '')),
            'ocn' => trim((string) ($map['ocn'] ?? '')),
            'company' => trim((string) ($map['company'] ?? $map['company name'] ?? ''), " \t\n\r\0\x0B\""),
            'rate_center' => trim((string) ($map['rate center'] ?? $map['rate_center'] ?? '')),
            'use' => trim((string) ($map['use'] ?? '')),
        ];
    }
    fclose($fh);

    return $index;
}

function parseNanpaNpaCsv(string $path): array
{
    $index = [];
    $fh = fopen($path, 'r');
    if ($fh === false) {
        return $index;
    }
    $header = fgetcsv($fh);
    if ($header === false) {
        fclose($fh);

        return $index;
    }
    $header = array_map(static fn ($h) => strtolower(trim((string) $h)), $header);
    while (($row = fgetcsv($fh)) !== false) {
        $map = [];
        foreach ($header as $i => $name) {
            $map[$name] = $row[$i] ?? null;
        }
        $npa = $map['npa'] ?? $map['area_code'] ?? null;
        if (!$npa) {
            continue;
        }
        $npa = preg_replace('/\D/', '', (string) $npa);
        if ($npa === null || strlen($npa) !== 3) {
            continue;
        }
        $index[$npa] = [
            'location' => $map['location'] ?? $map['area_name'] ?? null,
            'country' => $map['country'] ?? null,
            'timezone' => $map['timezone'] ?? $map['time_zone'] ?? null,
            'in_service' => $map['in_service'] ?? $map['status'] ?? null,
        ];
    }
    fclose($fh);

    return $index;
}

if ($doNanpa) {
    echo "== NANPA ==\n";
    $zipPath = $tmpDir . '/allutlzd.zip';
    $csvPath = $tmpDir . '/npa_report.csv';
    if (download('https://nationalnanpa.com/nanp1/allutlzd.zip', $zipPath)) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) === true) {
            $extractTo = $tmpDir . '/nanpa_nxx';
            @mkdir($extractTo, 0755, true);
            $zip->extractTo($extractTo);
            $zip->close();
            $index = [];
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extractTo));
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $name = $file->getFilename();
                if (preg_match('/\.(txt|csv|dat)$/i', $name)) {
                    $part = parseNanpaUtilized($file->getPathname());
                    $index = array_merge($index, $part);
                }
            }
            file_put_contents(
                $dataDir . '/nanpa_npa_nxx.json',
                json_encode($index, JSON_PRETTY_PRINT)
            );
            echo '  indexed ' . count($index) . " NPA-NXX rows\n";
        }
    }
    if (download('https://nationalnanpa.com/nanp1/npa_report.csv', $csvPath)) {
        // Skip banner lines if present
        $raw = file_get_contents($csvPath);
        if (is_string($raw) && !str_starts_with(ltrim($raw), 'NPA') && preg_match('/^NPA,/m', $raw, $m, PREG_OFFSET_CAPTURE)) {
            $raw = substr($raw, $m[0][1]);
            file_put_contents($csvPath, $raw);
        }
        $npa = parseNanpaNpaCsv($csvPath);
        file_put_contents($dataDir . '/nanpa_npa.json', json_encode($npa, JSON_PRETTY_PRINT));
        echo '  indexed ' . count($npa) . " NPA rows\n";
    }
}

if ($doCrtc) {
    echo "== CNA / CRTC ==\n";
    $zipPath = $tmpDir . '/COCodeStatus_ALL.zip';
    if (download('https://cnac.ca/data/COCodeStatus_ALL.zip', $zipPath)) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) === true) {
            $extractTo = $tmpDir . '/crtc';
            @mkdir($extractTo, 0755, true);
            $zip->extractTo($extractTo);
            $zip->close();
            $index = [];
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extractTo));
            foreach ($iterator as $file) {
                if (!$file->isFile() || !preg_match('/\.csv$/i', $file->getFilename())) {
                    continue;
                }
                $fh = fopen($file->getPathname(), 'r');
                if ($fh === false) {
                    continue;
                }
                $header = fgetcsv($fh);
                if ($header === false) {
                    fclose($fh);
                    continue;
                }
                $header = array_map(static fn ($h) => strtolower(trim((string) $h)), $header);
                while (($row = fgetcsv($fh)) !== false) {
                    $map = [];
                    foreach ($header as $i => $name) {
                        $map[$name] = $row[$i] ?? null;
                    }
                    $npa = preg_replace('/\D/', '', (string) ($map['npa'] ?? ''));
                    $nxx = preg_replace('/\D/', '', (string) ($map['co_code'] ?? $map['nxx'] ?? $map['co code'] ?? ''));
                    if (!$npa || !$nxx || strlen($npa) !== 3 || strlen($nxx) !== 3) {
                        continue;
                    }
                    $index[$npa . '-' . $nxx] = [
                        'company' => $map['company'] ?? $map['company_name'] ?? $map['osp'] ?? null,
                        'ocn' => $map['ocn'] ?? null,
                        'status' => $map['status'] ?? $map['co_code_status'] ?? null,
                        'rate_center' => $map['rate_center'] ?? $map['exchange'] ?? null,
                        'province' => $map['province'] ?? $map['region'] ?? null,
                    ];
                }
                fclose($fh);
            }
            file_put_contents($dataDir . '/crtc_co_codes.json', json_encode($index, JSON_PRETTY_PRINT));
            echo '  indexed ' . count($index) . " CNA CO-code rows\n";
        }
    }
}

if ($doOfcom) {
    echo "== Ofcom ==\n";
    // Ofcom hosting paths change; try the documented all-CSV zip if available, else skip.
    $candidates = [
        'https://www.ofcom.org.uk/siteassets/resources/documents/phones-telecoms-and-internet/information-for-industry/numbering/numbering-data/s1.csv',
    ];
    $index = [];
    foreach ($candidates as $url) {
        $dest = $tmpDir . '/' . basename(parse_url($url, PHP_URL_PATH) ?: 'ofcom.csv');
        if (!download($url, $dest)) {
            continue;
        }
        $fh = fopen($dest, 'r');
        if ($fh === false) {
            continue;
        }
        $header = fgetcsv($fh);
        if ($header === false) {
            fclose($fh);
            continue;
        }
        $header = array_map(static fn ($h) => strtolower(trim((string) $h)), $header);
        while (($row = fgetcsv($fh)) !== false) {
            $map = [];
            foreach ($header as $i => $name) {
                $map[$name] = $row[$i] ?? null;
            }
            // Typical Ofcom columns vary; build a prefix from leading digit columns when present.
            $prefix = $map['s'] ?? $map['code'] ?? $map['prefix'] ?? null;
            if ($prefix === null && isset($map['sabc'])) {
                $prefix = $map['sabc'];
            }
            if ($prefix === null) {
                // Concatenate S/A/B/C/D/E style columns if present.
                $parts = [];
                foreach (['s', 'a', 'b', 'c', 'd', 'e'] as $col) {
                    if (isset($map[$col]) && $map[$col] !== '') {
                        $parts[] = $map[$col];
                    }
                }
                if ($parts !== []) {
                    $prefix = implode('', $parts);
                }
            }
            if ($prefix === null || $prefix === '') {
                continue;
            }
            $prefix = preg_replace('/\D/', '', (string) $prefix);
            if ($prefix === null || $prefix === '') {
                continue;
            }
            $index[$prefix] = [
                'prefix' => $prefix,
                'status' => $map['status'] ?? $map['allocation'] ?? null,
                'communications_provider' => $map['communications provider'] ?? $map['cp'] ?? $map['operator'] ?? null,
                'digit_length' => $map['number length'] ?? $map['digits'] ?? null,
                'notes' => $map['notes'] ?? null,
            ];
        }
        fclose($fh);
    }
    if ($index !== []) {
        file_put_contents($dataDir . '/ofcom_blocks.json', json_encode($index, JSON_PRETTY_PRINT));
        echo '  indexed ' . count($index) . " Ofcom prefixes\n";
    } else {
        echo "  Ofcom download unavailable or unparseable; see README for manual import.\n";
    }
}

echo "Done. Data directory: {$dataDir}\n";
