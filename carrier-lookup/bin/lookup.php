#!/usr/bin/env php
<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use CarrierLookup\Bootstrap;

$basePath = dirname(__DIR__);
Bootstrap::boot($basePath);

$args = array_slice($argv, 1);
$json = false;
$nocache = false;
$number = null;

foreach ($args as $arg) {
    if ($arg === '--json') {
        $json = true;
        continue;
    }
    if ($arg === '--nocache') {
        $nocache = true;
        continue;
    }
    if ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, <<<HELP
Carrier Lookup CLI

Usage:
  php bin/lookup.php <phone-number> [--json] [--nocache]

Examples:
  php bin/lookup.php "+1 (415) 555-2671"
  php bin/lookup.php 4155552671 --json
  php bin/lookup.php +441712345678 --nocache

Options:
  --json      Print full JSON result (includes all_sources + conflicts)
  --nocache   Bypass result cache
  -h, --help  Show this help

Environment variables: see .env.example
Public data sync: php bin/sync-public-data.php

HELP);
        exit(0);
    }
    if (str_starts_with($arg, '-')) {
        fwrite(STDERR, "Unknown option: {$arg}\n");
        exit(1);
    }
    $number = $arg;
}

if ($number === null || trim($number) === '') {
    fwrite(STDERR, "Error: phone number required. Try --help.\n");
    exit(1);
}

$limiter = Bootstrap::createRateLimiter($basePath);
$rate = $limiter->attempt('cli:' . getmypid());
if (!$rate['allowed']) {
    fwrite(STDERR, "Rate limit exceeded. Retry after {$rate['retry_after']}s.\n");
    exit(2);
}

$service = Bootstrap::createLookupService($basePath);
$result = $service->lookup($number, $nocache);

if ($json) {
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit($result->getError() === null ? 0 : 1);
}

if ($result->getError() !== null) {
    fwrite(STDERR, 'Error: ' . $result->getError() . PHP_EOL);
    exit(1);
}

$fields = $result->all();
$get = static function (string $key) use ($fields): string {
    if (!isset($fields[$key]) || $fields[$key]->primary() === null) {
        return '—';
    }
    $value = $fields[$key]->primary()->value;
    if (is_array($value)) {
        return implode(', ', $value);
    }
    if (is_bool($value)) {
        return $value ? 'yes' : 'no';
    }

    return (string) $value;
};
$src = static function (string $key) use ($fields): string {
    if (!isset($fields[$key]) || $fields[$key]->primary() === null) {
        return '';
    }
    $extra = $fields[$key]->hasConflicts() ? ', conflicts' : '';

    return ' [' . $fields[$key]->primary()->source . $extra . ']';
};

echo "Phone lookup result" . ($result->isFromCache() ? ' (cached)' : '') . PHP_EOL;
echo str_repeat('-', 48) . PHP_EOL;
printf("E.164:          %s%s\n", $get('e164'), $src('e164'));
printf("Valid:          %s%s\n", $get('valid'), $src('valid'));
printf("Country:        %s%s\n", $get('region_code'), $src('region_code'));
printf("Number type:    %s%s\n", $get('number_type'), $src('number_type'));
printf("Line type:      %s%s\n", $get('line_type'), $src('line_type'));
printf("Carrier:        %s%s\n", $get('carrier'), $src('carrier'));
printf("Region:         %s%s\n", $get('region_description'), $src('region_description'));
printf("Timezones:      %s%s\n", $get('timezones'), $src('timezones'));
printf("Caller name:    %s%s\n", $get('caller_name'), $src('caller_name'));
printf("Rate center:    %s%s\n", $get('rate_center'), $src('rate_center'));
printf("OCN:            %s%s\n", $get('ocn'), $src('ocn'));
printf("National:       %s%s\n", $get('national_format'), $src('national_format'));
printf("International:  %s%s\n", $get('international_format'), $src('international_format'));
echo PHP_EOL;

$payload = $result->jsonSerialize();
echo 'Providers used: ' . implode(', ', $payload['providers_used'] ?: ['none']) . PHP_EOL;
if ($payload['providers_skipped'] !== []) {
    echo 'Providers skipped: ' . implode('; ', $payload['providers_skipped']) . PHP_EOL;
}
if ($payload['has_conflicts']) {
    echo PHP_EOL . 'Conflicts:' . PHP_EOL;
    foreach ($payload['conflicts'] as $key => $items) {
        echo "  {$key}:\n";
        foreach ($fields[$key]->observations() as $obs) {
            $val = is_array($obs->value) ? implode(',', $obs->value) : (is_bool($obs->value) ? ($obs->value ? 'yes' : 'no') : (string) $obs->value);
            echo "    - {$obs->source}: {$val}\n";
        }
    }
}

exit(0);
