# Carrier Lookup

PHP tool for phone-number normalization (E.164) and multi-source carrier / line-type / region enrichment.

Provides:

- **Web UI** — `public/index.php`
- **JSON API** — `public/api.php`
- **CLI** — `bin/lookup.php`

Local data comes from [giggsey/libphonenumber-for-php](https://github.com/giggsey/libphonenumber-for-php) plus optional official numbering-plan dumps (NANPA, CNA/CRTC, Ofcom). Online enrichment uses a pluggable provider architecture; every commercial adapter is **optional** and skipped when its credentials are unset. HTTP providers run **concurrently** (`curl_multi`). Each field keeps **all sources**; conflicts are returned and shown in the UI.

## Privacy & design choice (no scraping)

**Owner / caller-name data is only requested from official, licensed APIs** (Twilio CNAM, Ekata/Whitepages Pro, Trestle, IPQS when the plan includes name, Vonage caller-name packages, etc.) and **only when you configure credentials**.

This project deliberately does **not**:

- scrape people-search, reverse-lookup, or “who called me” websites
- bypass CAPTCHAs, login walls, or site terms of use
- harvest personal data without a licensed API relationship

Public numbering-plan files (NPA-NXX assignments, Ofcom blocks, etc.) identify **carriers and rate centers**, not subscribers.

## Requirements

- PHP 8.1+ with extensions: `curl`, `json`, `mbstring`, `zip`
- Composer

## Setup

```bash
cd carrier-lookup
composer install
cp .env.example .env
# edit .env with any API keys you have

# optional: download official public numbering-plan datasets
php bin/sync-public-data.php --all
```

## Usage

### Web UI + API

```bash
composer serve
# or: php -S 127.0.0.1:8080 -t public
```

- UI: http://127.0.0.1:8080/
- API: `GET /api.php?number=+14155552671` or `POST` JSON `{"number":"+14155552671"}`

### CLI

```bash
php bin/lookup.php "+1 (415) 555-2671"
php bin/lookup.php 41555552671 --json
php bin/lookup.php +442071838750 --nocache
```

### Tests

```bash
composer test
```

#### What was verified how

| Layer | Verification |
| --- | --- |
| libphonenumber (local) | **Live** — PHPUnit + CLI/UI against real library datasets |
| NANPA assignment | **Fixtures** in `tests/fixtures/` (+ optional local sync); not a live download in CI |
| FCC metadata | **Live** path exercised (no network; static authority fields) |
| CRTC/CNA, Ofcom | **Skip path** unless `bin/sync-public-data.php` has populated `var/data/` |
| All commercial HTTP adapters | **Not live-called** without credentials; PHPUnit asserts they skip cleanly when unset |
| NPAC / portability adapter | **Requires an operator-supplied endpoint**: set both `NANP_PORTABILITY_API_URL` and `NANP_PORTABILITY_API_KEY`. There is no built-in free NPAC URL |

GitHub Actions runs PHPUnit on changes under `carrier-lookup/` (see `.github/workflows/carrier-lookup.yml`).

## Architecture

| Piece | Role |
| --- | --- |
| `PhoneNormalizer` | Parse common formats → E.164 + national/international/RFC3966 |
| `PhoneLookupService` | Cache, run local providers, fan out HTTP providers concurrently |
| `LookupResult` | Per-field multi-source observations + conflict list |
| `Providers\*` | Pluggable adapters (local or HTTP) |
| `bin/sync-public-data.php` | Fetch official public numbering dumps into `var/data/` |
| `RateLimiter` | Fixed-window limits for web/API/CLI |
| `FileCache` | JSON cache under `var/cache/` (gitignored) |

API keys live only in environment / `.env` (gitignored). Nothing secret is committed.

---

## Full source list

### Always-on / local

| Source | What you get | Needs |
| --- | --- | --- |
| **libphonenumber** (`giggsey/libphonenumber-for-php`) | Validity, country, number type, formats, historical carrier, region description, timezones, line-type hint | Composer package only |
| **NANPA NPA + NPA-NXX** | Area-code metadata; CO-code assignee company, OCN, rate center, use code | `php bin/sync-public-data.php --nanpa` (public files from [nationalnanpa.com](https://nationalnanpa.com/nanp1/allutlzd.zip), [npa_report.csv](https://nationalnanpa.com/nanp1/npa_report.csv)) |
| **FCC numbering context** | Authority metadata for US NANP numbers; points at NANPA as the assignment source | None (metadata). Live assignments = NANPA files above. See [FCC NANP](https://www.fcc.gov/north-american-numbering-plan) |
| **CNA / CRTC (Canada)** | Canadian CO-code status, company, OCN, rate center | `php bin/sync-public-data.php --crtc` ([cnac.ca COCodeStatus_ALL.zip](https://cnac.ca/data/COCodeStatus_ALL.zip)) |
| **Ofcom (UK)** | Number-block status / communications provider (when dump is synced) | `php bin/sync-public-data.php --ofcom` or manual import from [Ofcom numbering data](https://www.ofcom.org.uk/phones-and-broadband/phone-numbers/numbering-data) |

**Note on NANPA / thousands-blocks:** NANPA also publishes [thousands-block reports](https://nanpa.com/reports/thousands-block-reports). The sync script indexes utilized CO codes (NPA-NXX), which is the practical carrier/OCN/rate-center layer for offline lookup. Thousands-block files can be added the same way if you need block-level pooling detail.

### Number portability (licensed)

| Source | What you get | Needs |
| --- | --- | --- |
| **NPAC-derived / Port PS-style API** | Current serving carrier, LRN, ported flag (authoritative US portability) | `NANP_PORTABILITY_API_URL` + `NANP_PORTABILITY_API_KEY` — requires authorized NPAC user agreement; **not free/public** ([iconectiv NPAC](https://www.numberportability.com/npac-service), [Port PS](https://api-portps.neustar.biz/)) |

Public NANPA assignment data is **not** live portability. After a number ports, the CO-code assignee may differ from the serving carrier.

### Commercial HTTP APIs (optional, concurrent)

| Source | Typical fields | Env vars | Caller/owner name? |
| --- | --- | --- | --- |
| **Twilio Lookup v2** | Line type, carrier, MCC/MNC, CNAM | `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN` | Yes — licensed CNAM package |
| **Numverify** | Valid, carrier, line type, location | `NUMVERIFY_ACCESS_KEY` | No |
| **Telnyx** | Carrier, line type, portability/LRN | `TELNYX_API_KEY` | No |
| **Vonage / Nexmo Number Insight** | Carrier, network type, porting, optional caller name | `VONAGE_API_KEY`, `VONAGE_API_SECRET` | Only if your Vonage product returns it |
| **Plivo Lookup** | Carrier, type, ported (US/CA) | `PLIVO_AUTH_ID`, `PLIVO_AUTH_TOKEN` | No |
| **Bandwidth** | Line type / provider (async on some plans) | `BANDWIDTH_ACCOUNT_ID`, `BANDWIDTH_API_USER`, `BANDWIDTH_API_PASSWORD` | No |
| **AbstractAPI Phone** | Valid, carrier, type, location | `ABSTRACTAPI_API_KEY` | No |
| **Veriphone** | Valid, carrier, type, region | `VERIPHONE_API_KEY` | No |
| **NumLookupAPI** | Valid, carrier, line type, location | `NUMLOOKUPAPI_API_KEY` | No |
| **IPQualityScore** | Valid, carrier, line type, fraud signals, optional name | `IPQS_API_KEY` | Yes — when included in your IPQS plan |
| **Ekata / Whitepages Pro** | Line type, carrier, identity | `EKATA_API_KEY` | Yes — licensed identity API |
| **Trestle** | Line type, carrier, activity, optional identity | `TRESTLE_API_KEY` | Yes — when add-ons/plan include it |

Adapters are skipped cleanly when keys are missing (see `providers_skipped` in JSON).

### Free / public research notes

| Resource | Useful for | Limitation |
| --- | --- | --- |
| NANPA NPA reports & CO-code ZIPs | US/territory prefix → company, OCN, rate center | Original assignee, not post-port carrier |
| NANPA thousands-block reports | Pooling / block assignment | Same assignee caveat; larger files |
| FCC numbering pages | Policy / authority context | No open per-TN carrier API; points to NANPA/NPAC |
| CNA (cnac.ca) CO-code CSVs | Canadian prefix assignment | Public status data; not subscriber CNAM |
| Ofcom numbering CSVs | UK block allocation / CP | Block-level, not live portability or subscriber name |
| National regulators generally | Numbering-plan downloads where published | Vary by country; import via `var/data` JSON indexes |

There is **no legitimate free public API** for US subscriber caller-name (CNAM) or live NPAC portability for arbitrary third-party apps. Those require licensed commercial or industry agreements.

---

## Rate limiting & validation

- Inputs longer than 40 characters are rejected.
- Unparseable / impossible numbers return HTTP 422 (API) or a CLI error.
- Default rate limit: 60 requests / 60 seconds per client key (`RATE_LIMIT_*`).

## Project layout

```
carrier-lookup/
  bin/lookup.php
  bin/sync-public-data.php
  public/index.php
  public/api.php
  public/assets/style.css
  src/
  tests/
  var/cache/ var/data/ var/rate-limit/
  .env.example
  composer.json
  README.md
```
