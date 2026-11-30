# Uptime USA Business Operating System

Internal operating system for Uptime USA. Department managers enter numbers, executives review performance, and the CEO sees company health. It is a scorecard, a meeting rhythm, and a place to record the work, not only a report.

The application is Core PHP 8.3+ and MySQL 8. It does not use Laravel or any other framework. Bootstrap 5.3.3 and Chart.js 4.4.6 are vendored under `public/assets/vendor` (both MIT).

Company data stays on this server. There is no cloud upload, object storage, SaaS sync, telemetry, or outbound post of business data. KPI history, meetings, imports, and the audit log are the local MySQL database and files under `storage/`. CSV import and export are local files. Autotask, Datto RMM, Halo PSA, CRM, accounting, and HR connectors do not call external APIs.

`App\Core\LocalOnly` runs at startup. The process refuses to boot if `.env` sets a cloud, telemetry, or outbound endpoint, or if application code adds an HTTP client. There is no switch to turn that guard off. Do not add cloud storage later.

## Requirements

- Linux server or VPS
- PHP 8.3 or newer with `pdo_mysql`, `mbstring`, `json`, `session`, `openssl`, and `zip`
- MySQL 8
- Apache with `mod_rewrite`, or Nginx with PHP-FPM
- A cron daemon

## Install

```bash
sudo apt update
sudo apt install php8.3-cli php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml php8.3-zip
```

Create the database and a dedicated user:

```sql
CREATE DATABASE uptime_bos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'uptime_bos'@'localhost' IDENTIFIED BY 'a-long-random-password';
GRANT ALL PRIVILEGES ON uptime_bos.* TO 'uptime_bos'@'localhost';
FLUSH PRIVILEGES;
```

Copy the environment file and set the database password. `.env` is gitignored.

```bash
cp .env.example .env
```

`DB_SOCKET` can be set when PHP should use the MySQL socket (for example `/var/run/mysqld/mysqld.sock`). Leave it empty to connect with `DB_HOST` and `DB_PORT`.

Apply the schema and load the illustrative sample:

```bash
php bin/migrate.php
DEMO_PASSWORD='UptimeDemo!2026' php bin/seed.php
```

`DEMO_PASSWORD` is the shared demo password. It is read once at seed time and stored only as a `password_hash` value. Repeat seeding with `php bin/seed.php --force` replaces the sample rows.

Point the web root at `public/`, not the project root. Example vhosts are in `deploy/apache-vhost.conf` and `deploy/nginx-site.conf`.

Apache needs `AllowOverride All` so `public/.htaccess` can route requests to `index.php`. Nginx should use `try_files $uri $uri/ /index.php?$query_string;` and pass PHP to PHP-FPM.

Schedule the maintenance job:

```bash
sudo cp deploy/uptime-bos.cron /etc/cron.d/uptime-bos
```

The job runs `bin/cron.php` every 15 minutes. It records the run and notifies a KPI owner when the previous period has no actual.

For a local check without Apache or Nginx:

```bash
php -S 127.0.0.1:8080 -t public public/index.php
```

Open `http://127.0.0.1:8080`.

## Demo logins

Every demo account uses the password `UptimeDemo!2026`. Multi-factor authentication is off until that person enrolls. It is not enforced globally.

| Email | Name | Role |
| --- | --- | --- |
| ceo@uptimeusa.example | Alexandra Chen | CEO |
| cfo@uptimeusa.example | Marcus Hale | CFO |
| coo@uptimeusa.example | Priya Shah | COO |
| cro@uptimeusa.example | Jordan Ellis | CRO |
| svc.head@uptimeusa.example | Dana Brooks | Service department head |
| sales.head@uptimeusa.example | Chris Nguyen | Sales department head |
| cs.head@uptimeusa.example | Riley Morgan | Customer Success department head |
| people.head@uptimeusa.example | Samira Patel | People department head |
| fin.head@uptimeusa.example | Owen Clarke | Finance department head |
| corp.head@uptimeusa.example | Elena Vasquez | Corporate development department head |
| svc.mgr@uptimeusa.example | Taylor Quinn | Service manager |
| sales.mgr@uptimeusa.example | Avery Kim | Sales manager |
| employee@uptimeusa.example | Jamie Ortiz | Employee |
| board@uptimeusa.example | Helen Wright | Board member (read only) |
| admin@uptimeusa.example | System Administrator | System administrator |

The CEO lands on the executive dashboard. A department head or manager lands on their department dashboard. An employee lands on assigned to-dos and goals. Board members can read the executive dashboard, financials, strategy, rocks, and M&A, and cannot post changes.

## Sample data

The seed is illustrative and labeled in the product ("Illustrative sample data"). It is not live Uptime USA performance.

- Revenue YTD $24.8M, +8.4% versus the prior year
- Adjusted EBITDA $4.2M, +6.2% versus budget
- EBITDA margin 16.9%
- Net revenue retention 104.2%, on target
- Customer retention 97.8%, on target
- Company scorecard: revenue growth 12% / 8.4% Watch; EBITDA margin 18% / 16.9% Watch; new MRR $100K / $112K Good; SLA compliance 95% / 97.2% Good; employee turnover 15% / 11% Good; open customer escalations 3 / 5 Off track
- Rocks: Standardize service delivery 75%, Improve sales pipeline 50%, Complete acquisition integration 90%

The customer list is a watchlist excerpt, not the full book, so a handful of rows is not the retention calculation. Retention and NRR are entered KPI measurements.

`database/samples/kpi_measurements.csv` is an example import. It is not applied by the seed.

## Modules

The navigation shows each module the signed-in role is allowed to open.

1. Executive Dashboard. Company scorecard, revenue trend, rock progress, and status colors.
2. KPI Scorecards. Definitions, targets, history, thresholds, comments, and corrective actions. Metrics are rows in `kpi_definitions`, not hardcoded names.
3. Financial Management. Revenue, EBITDA, margin, cash flow, and accounts receivable.
4. Sales & Marketing. Pipeline, MRR, bookings, and win rate.
5. Customer Success. Retention, churn, NRR, CSAT, renewals, and a customer watchlist.
6. Service Operations. Monday pack for SLA, first response, tickets resolved, backlog, and utilization, plus MTTR and service margin.
7. People Management. Headcount, turnover, requisitions, and time to fill.
8. Quarterly Rocks. Company and department objectives, milestones, and percent complete.
9. Level 10 Meetings. Segue, scorecard, rocks, headlines, to-dos, issues, IDS, and a meeting rating. Open to-dos and unresolved issues are attached to the next meeting.
10. Issues & To-Dos. Owners, deadlines, and status.
11. M&A Integration. Acquisitions, milestones, and synergies.
12. Strategic Planning. Vision, values, annual goals, budgets, long-term targets, the accountability chart, and SOPs.

Administrators also get users, integration sources, and the audit log. Security (password and optional TOTP) is on every account.

## How a number moves

A manager submits a period actual on the KPI page, the Monday service pack, the people snapshot, the finance form, or a department actual form. The system stores a new measurement row, keeps earlier rows, compares the actual with the period target, and sets Good, Watch, or Off track from that KPI's thresholds. Watch and Off track require a corrective-action note and open or update an issue for the next Level 10. A later Good measurement closes that exception. Restating a period clears `is_current` on the prior row instead of deleting it.

CSV import uses the same rules. Export is available as CSV and Excel from KPI Scorecards. Company scorecard print view is at `/reports/scorecard` (use the browser's Print / Save PDF).

## Integrations

`app/Integrations` defines a connector interface. CSV is the live inbound path, and the uploaded file is stored under `storage/imports` on this server. Autotask, Datto RMM, Halo PSA, CRM, accounting, and HR are stub adapters: an administrator can save a source and run Test, and the test states that no vendor API is called. A saved base URL or API key stays in MySQL and is never sent. Import history is on the Integrations screen.

## Security

- Front controller in `public/index.php`
- PDO prepared statements
- Session cookies are HttpOnly and SameSite=Lax
- CSRF token on every POST
- `password_hash` / `password_verify`
- Role checks on every action, with department scope for heads, managers, and employees
- Output is escaped
- Material writes are appended to `audit_log`
- Optional TOTP enrollment under Security. Login asks for a code only when that user has confirmed MFA. Recovery codes are shown once.

## Code map

```
public/                 web root and front controller
app/Core                config, database, auth, CSRF, RBAC, TOTP, views
app/Domain              KPI math, measurements, meetings, access scope
app/Http                one controller per module
app/Integrations        connector interface, CSV, stubs
app/Views               templates
database/migrations     versioned SQL, applied in filename order
bin/migrate.php         create the database if needed and apply migrations
bin/seed.php            illustrative sample
bin/cron.php            missing-period notifications
```

## Phases

All eight phases are in this tree.

1. Foundation. Front controller, PDO, sessions, CSRF, password hashing, RBAC, audit log, `.env`, migrations, and the shared layout.
2. KPI engine. Definitions, targets, measurements, history, green/yellow/red thresholds, comments, and corrective actions.
3. Executive dashboard. Company scorecard, trends, rock progress, and status colors, including the sample snapshot above.
4. Operating modules. Finance, sales, customer success, the Monday service pack, and people snapshots. Saving revenue or EBITDA refreshes revenue growth and EBITDA margin.
5. Quarterly rocks and milestones.
6. Level 10 meetings. Segue through rating, IDS, and carry-forward of open to-dos and unresolved issues.
7. Issues, to-dos, M&A integration, and strategic planning (vision, accountability chart, data, issues, process, traction).
8. CSV import, CSV and Excel export, printable scorecard, connector stubs, optional TOTP, cron, and the VPS install notes.
