<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use CarrierLookup\Bootstrap;

$basePath = dirname(__DIR__);
Bootstrap::boot($basePath);

$result = null;
$error = null;
$input = trim((string) ($_GET['number'] ?? $_POST['number'] ?? ''));
$didLookup = false;

if ($input !== '') {
    $didLookup = true;
    if (strlen($input) > 40) {
        $error = 'Phone number input is too long.';
    } else {
        $limiter = Bootstrap::createRateLimiter($basePath);
        $clientIp = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'web';
        if (is_string($clientIp) && str_contains($clientIp, ',')) {
            $clientIp = trim(explode(',', $clientIp)[0]);
        }
        $rate = $limiter->attempt('web:' . $clientIp);
        if (!$rate['allowed']) {
            $error = 'Rate limit exceeded. Try again in ' . $rate['retry_after'] . 's.';
        } else {
            $service = Bootstrap::createLookupService($basePath);
            $result = $service->lookup($input);
            if ($result->getError() !== null) {
                $error = $result->getError();
            }
        }
    }
}

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fmt(mixed $value): string
{
    if (is_bool($value)) {
        return $value ? 'yes' : 'no';
    }
    if (is_array($value)) {
        return implode(', ', array_map(static fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $value));
    }

    return (string) $value;
}

$displayKeys = [
    'e164' => 'E.164',
    'valid' => 'Valid',
    'region_code' => 'Country / region',
    'country_name' => 'Country name',
    'number_type' => 'Number type',
    'line_type' => 'Line type',
    'carrier' => 'Carrier',
    'caller_name' => 'Caller / owner name',
    'region_description' => 'Region',
    'timezones' => 'Timezones',
    'rate_center' => 'Rate center',
    'ocn' => 'OCN',
    'npa' => 'NPA',
    'nxx' => 'NXX',
    'ported' => 'Ported',
    'ported_carrier' => 'Ported carrier',
    'national_format' => 'National format',
    'international_format' => 'International format',
    'numbering_authority' => 'Numbering authority',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Carrier Lookup</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600&family=IBM+Plex+Mono:wght@400;500&family=Source+Sans+3:wght@400;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
  <main class="wrap">
    <h1 class="brand">Carrier Lookup</h1>
    <p class="tagline">
      Normalize any phone number to E.164, then enrich it from local numbering-plan data
      and every licensed API you configure. Each field shows its source; conflicts are listed separately.
    </p>

    <form class="lookup" method="get" action="/">
      <input type="tel" name="number" placeholder="+1 (415) 555-2671" value="<?= h($input) ?>" required autofocus>
      <button type="submit">Look up</button>
    </form>

    <?php if ($error !== null): ?>
      <div class="error"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if ($result !== null && $error === null): ?>
      <?php
        $payload = $result->jsonSerialize();
        $fields = $result->all();
      ?>
      <div class="meta">
        <span class="pill <?= $result->isFromCache() ? 'warn' : 'ok' ?>">
          <?= $result->isFromCache() ? 'cached' : 'live' ?>
        </span>
        <?php if ($payload['has_conflicts']): ?>
          <span class="pill warn">conflicts detected</span>
        <?php endif; ?>
        <span class="pill"><?= count($payload['providers_used']) ?> providers used</span>
      </div>

      <div class="grid">
        <?php foreach ($displayKeys as $key => $label): ?>
          <?php if (!$result->has($key)) {
              continue;
          } ?>
          <?php $agg = $fields[$key];
          $primary = $agg->primary(); ?>
          <div class="row">
            <div class="label"><?= h($label) ?></div>
            <div class="value">
              <?= h(fmt($primary?->value)) ?>
              <span class="source">source: <?= h($primary?->source ?? 'unknown') ?><?= $agg->hasConflicts() ? ' · has conflicts' : '' ?></span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <?php if ($payload['has_conflicts']): ?>
        <section class="conflicts">
          <h2>Conflicting values</h2>
          <?php foreach ($payload['conflicts'] as $key => $items): ?>
            <div class="conflict-item">
              <strong><?= h($displayKeys[$key] ?? $key) ?></strong>
              <div>
                Primary: <code><?= h(fmt($fields[$key]->primary()?->value)) ?></code>
                (<?= h($fields[$key]->primary()?->source ?? '') ?>)
              </div>
              <?php foreach ($items as $item): ?>
                <div>
                  Also: <code><?= h(fmt($item['value'] ?? '')) ?></code>
                  (<?= h((string) ($item['source'] ?? '')) ?>)
                </div>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        </section>
      <?php endif; ?>

      <div class="providers">
        <div><strong>Providers used:</strong> <?= h(implode(', ', $payload['providers_used'] ?: ['none'])) ?></div>
        <?php if ($payload['providers_skipped'] !== []): ?>
          <div><strong>Skipped:</strong> <?= h(implode('; ', $payload['providers_skipped'])) ?></div>
        <?php endif; ?>
        <div style="margin-top:0.5rem">
          JSON: <a href="/api.php?number=<?= urlencode($input) ?>">/api.php?number=<?= h($input) ?></a>
        </div>
      </div>
    <?php elseif ($didLookup === false): ?>
      <div class="providers">
        Tip: local libphonenumber works with no API keys. Sync NANPA/CNA/Ofcom data with
        <code>php bin/sync-public-data.php</code>. Configure optional keys in <code>.env</code>.
      </div>
    <?php endif; ?>

    <footer class="footer">
      Owner/caller-name fields come only from licensed APIs (Twilio CNAM, Ekata, Trestle, IPQS, etc.)
      when credentials are set. People-search and reverse-lookup sites are intentionally not scraped.
      See the project README for the full source list.
    </footer>
  </main>
</body>
</html>
