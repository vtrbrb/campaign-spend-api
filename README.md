# Campaign Spend API

[![CI](https://github.com/vtrbrb/campaign-spend-api/actions/workflows/ci.yml/badge.svg)](https://github.com/vtrbrb/campaign-spend-api/actions/workflows/ci.yml)

A small Laravel API for marketing spend. It imports a large ad-spend CSV export (Google, Meta and TikTok rows) and serves spend, cost per acquisition (CPA) and return on ad spend (ROAS) by channel and date range.

Laravel 13 · PHP 8.5 · MySQL 8.4 · Docker via Laravel Sail · Pest · GitHub Actions

## Getting started

You only need Docker. PHP and Composer run inside containers.

```bash
make install   # first run: Composer dependencies, containers, database
make test      # the test suite, against MySQL
make help      # every target
```

The API is served at http://localhost.

## A tour of the code

| Where | What |
| --- | --- |
| [`app/Imports/CsvFile.php`](app/Imports/CsvFile.php) | Streams a CSV and splits it into byte-offset chunks |
| [`app/Imports/SpendRowParser.php`](app/Imports/SpendRowParser.php) | Validates one row; money becomes cents without passing through a float |
| [`app/Jobs/`](app/Jobs) | The queued pipeline: split the file, then import each chunk |
| [`app/Imports/SpendRowWriter.php`](app/Imports/SpendRowWriter.php) | Idempotent writes that parallel workers can run side by side |
| [`app/Reports/SpendReport.php`](app/Reports/SpendReport.php) | The SQL behind every report |
| [`tests/`](tests) | Pest: unit tests for parsing, feature tests for each endpoint, the queue and the commands |

## Development

`make ci` runs the same checks as GitHub Actions:

| Check | Tool | Make target |
| --- | --- | --- |
| Code style | Laravel Pint | `make lint` (`make fix` to apply) |
| Static analysis | Larastan, level 8 | `make analyse` |
| Tests | Pest, on MySQL 8.4 | `make test` |

A third CI job runs the quick start as written, `make install` then `make test`, on a clean machine with nothing but Docker.

## Data model

| Table | One row per | Columns |
| --- | --- | --- |
| `campaigns` | campaign on a channel | `channel` (google, meta, tiktok), `external_id` (the platform's campaign id), `name` |
| `campaign_daily_stats` | campaign per day | `date`, `campaign_id`, `spend_cents`, `conversions`, `revenue_cents` |

Each key exists for a specific write or query:

- **`campaigns (channel, external_id)`, unique.** A platform's campaign id is only unique within that platform. The import finds and creates campaigns by this key, and filters by channel use its leading column.
- **`campaign_daily_stats` primary key `(date, campaign_id)`.** One row per campaign per day, so importing a day again overwrites the row instead of duplicating it. As the primary key it also decides how InnoDB stores the rows: in date order, so the date range every report filters on is one contiguous read.
- **`campaign_daily_stats (campaign_id)`.** The foreign key, and one campaign's history.

The daily stats have no auto-increment id: the [load test](#what-the-load-test-found) shows why. Money is stored as integer cents, so sums are exact on every database.

## CSV format

One row per campaign per day. Column order doesn't matter and extra columns are ignored.

| Column | Example | Rule |
| --- | --- | --- |
| `date` | `2026-11-03` | `YYYY-MM-DD` |
| `channel` | `meta` | `google`, `meta` or `tiktok`, any case |
| `campaign_id` | `120210` | the platform's campaign id, up to 64 characters |
| `campaign_name` | `DE - Winter Sale - Prospecting` | up to 255 characters |
| `spend` | `1250.40` | euros, dot as decimal separator, at most two decimals |
| `conversions` | `31` | whole number |
| `revenue` | `4890.10` | euros, same format as `spend` |

Files are UTF-8, comma-separated, quoted the RFC 4180 way. Excel's byte order mark and Windows line endings are fine. A row that breaks a rule is reported with its row number (the header is row 1, as in a spreadsheet) and the reason.

## Importing a CSV

Upload it through the API (below), or, for files bigger than the 100 MB upload limit, put the file in the project folder and run:

```bash
./vendor/bin/sail artisan spend:import storage/app/export.csv
```

Either way the import runs on the queue: `make up` starts a worker container next to the app.

```mermaid
flowchart LR
    A["spend:import"] -->|"store the file, record the import"| B["job batch"]
    B --> C["SplitImportIntoChunks<br/>one pass, a byte offset every 1,000 rows"]
    C -->|"adds"| D["ImportChunk × N<br/>seek, parse, upsert"]
    D -->|"last chunk done"| E["import completed"]
```

How it handles a very large file:

- **Streamed, never loaded.** `CsvFile` reads one record at a time, so memory stays flat whether the file has a hundred rows or ten million.
- **Chunked by byte offset.** One job reads the file once and notes where every 1,000th row starts. Each chunk job seeks straight to its offset, so the queued jobs are tiny (a few numbers each) and as many workers as you start can import chunks in parallel.
- **Tracked by a job batch.** All chunk jobs belong to one Laravel job batch. When the last one finishes the import is marked `completed`; if one fails for good, `failed`.
- **Safe to re-run.** Rows are upserted on their unique keys, so importing the same file twice changes nothing, and an export with restated numbers updates the days in place. Ad platforms keep attributing conversions to a click for days afterwards (Meta's default is a 7-day click window), so re-importing overlapping date ranges is the normal case.
- **Clean retries.** A chunk writes its daily stats, its rejected rows and the import's counters in one transaction, so a failed attempt counts nothing and its retry starts clean. Chunk jobs get three attempts with backoff.
- **Parallel workers don't block each other.** Campaigns are only written when they are new or renamed, and daily stats are upserted on their primary key in key order. Four workers import the demo file with no deadlocks ([numbers below](#what-the-load-test-found)).
- **Bad rows don't stop the file.** A row that breaks the format is skipped and recorded with its row number and reason (the first 10 per chunk); the rest of the file is imported.

Known limits:

- If a worker dies after a chunk commits but before the queue marks the job done, the chunk runs again. The data stays correct thanks to the upserts, but the import's counters count that chunk twice. Recording finished chunks in their own table would close that gap.
- Workers open the file by path, so they need a shared disk, which Sail's single host gives for free. On GCP the file would live in a Cloud Storage bucket and each chunk would read its byte range.
- If the same campaign and day appear in two different chunks, the chunk written last wins, which is not necessarily the later row in the file.

## Try it with a million rows

`spend:generate` writes a fake but plausible export: campaigns with their own budgets, costs per conversion and basket sizes, busier weekends and a Black Friday week. The default is a year of 3,000 campaigns, 1,095,000 rows in 79 MB.

```bash
make demo                                 # write storage/app/demo.csv and queue its import
./vendor/bin/sail up -d --scale queue=4   # optional: four workers instead of one
curl http://localhost/api/imports/1       # rows.imported climbs as chunks finish
```

### What the load test found

Measured outside Docker on an Apple M4 laptop (PHP 8.6, MySQL 8.4, database queue), importing the 1,095,000-row demo file:

| Version | 1 worker | 4 workers |
| --- | --- | --- |
| Auto-increment ids with unique keys beside them | not measured | 38 s, 124 attempts failed on deadlocks, 29 chunks still waiting to retry |
| `(campaign_id, date)` primary key, campaigns written only when new | 44 s | 14 s, no deadlocks |
| `(date, campaign_id)` primary key | 35 s | 14 s, no deadlocks |

The first version deadlocked because of how InnoDB runs an upsert on a table with an auto-increment id and a separate unique key. It first inserts the row at the end of the id index, finds the duplicate, rolls the insert back and keeps a gap lock at the end of that index, which every parallel upsert then waits on. `SHOW ENGINE INNODB STATUS` showed two workers each holding that gap and waiting for the other's. Natural primary keys, campaigns written only when they change, and updating the import's counters before recording rejected rows fixed it.

Re-importing the same file (every row already there) also takes 14 s with four workers and leaves exactly 1,095,000 rows. A copy with a rejected row every 37 lines imports in 14 s too, with 29,594 rows rejected and counted. Worker memory stays around 60 MB throughout.

Putting `date` first in the key then roughly halved the report times, because a date range became one contiguous read (response times through `php artisan serve`):

| Report, on the full demo data | `(campaign_id, date)` | `(date, campaign_id)` |
| --- | --- | --- |
| One month, by channel | 0.30 s | 0.15 s |
| One month, one channel, by day | 0.11 s | 0.06 s |
| One month, top 5 campaigns by ROAS | 0.47 s | 0.28 s |
| A whole year, by channel | 0.92 s | 1.72 s |

The whole-year report got slower: it now looks up a campaign for each of the 1.1 million rows. If year-long ranges mattered, a monthly rollup table would be the next step.

## API

All endpoints return JSON. There is no authentication: this would run as an internal service behind the company's gateway.

### `POST /api/imports`

Upload an export as multipart form data (field `file`, a CSV of up to 100 MB). The import is queued, so the answer is `202 Accepted` with a `Location` to poll:

```bash
curl -i -F file=@november.csv http://localhost/api/imports
```

```http
HTTP/1.1 202 Accepted
Location: http://localhost/api/imports/1
```

```json
{
  "data": {
    "id": 1,
    "file": "november.csv",
    "status": "pending",
    "rows": { "total": null, "imported": 0, "rejected": 0 },
    "failure_reason": null,
    "started_at": null,
    "finished_at": null,
    "links": { "self": "http://localhost/api/imports/1" }
  }
}
```

### `GET /api/imports/{id}`

The import's status (`pending`, `processing`, `completed` or `failed`), its row counts and the first 20 rejected rows:

```json
{
  "data": {
    "id": 1,
    "file": "november.csv",
    "status": "completed",
    "rows": { "total": 3, "imported": 2, "rejected": 1 },
    "rejected_rows": [
      { "row": 4, "message": "channel \"bing\" is not one of google, meta, tiktok" }
    ],
    "failure_reason": null,
    "started_at": "2026-12-20T17:34:00.000000Z",
    "finished_at": "2026-12-20T17:34:00.000000Z",
    "links": { "self": "http://localhost/api/imports/1" }
  }
}
```

### Reports

All three report endpoints take `from` and `to` (inclusive, `YYYY-MM-DD`) and an optional `channel` (`google`, `meta` or `tiktok`). Amounts are in euros.

- **CPA** (cost per acquisition) = spend ÷ conversions.
- **ROAS** (return on ad spend) = revenue ÷ spend.

Both are ratios of the period's totals, computed by the database with the sums. Averaging daily ratios instead would give a €5 day the same weight as a €5,000 one. A ratio that is undefined (no conversions, no spend) is `null`. Invalid parameters get a `422` with Laravel's usual `errors` object.

#### `GET /api/reports/channels`

```bash
curl 'http://localhost/api/reports/channels?from=2026-11-01&to=2026-11-02'
```

```json
{
  "data": [
    { "channel": "google", "spend": 400, "conversions": 6, "revenue": 800, "cpa": 66.67, "roas": 2 },
    { "channel": "meta", "spend": 50, "conversions": 5, "revenue": 400, "cpa": 10, "roas": 8 },
    { "channel": "tiktok", "spend": 80, "conversions": 0, "revenue": 0, "cpa": null, "roas": 0 }
  ],
  "meta": {
    "from": "2026-11-01",
    "to": "2026-11-02",
    "channel": null,
    "currency": "EUR",
    "totals": { "spend": 530, "conversions": 11, "revenue": 1200, "cpa": 48.18, "roas": 2.26 }
  }
}
```

#### `GET /api/reports/daily`

One row per day with data, oldest first, e.g. `{ "date": "2026-11-01", "spend": 150, "conversions": 9, "revenue": 900, "cpa": 16.67, "roas": 6 }`. Add `channel` to follow a single channel.

#### `GET /api/reports/campaigns`

Campaigns ranked by `sort`: `spend`, `conversions`, `revenue`, `cpa` or `roas`, prefixed with `-` for descending (default `-spend`). Campaigns without a CPA or ROAS come last in either direction. Paginated with `page` and `per_page` (1 to 100, default 25).

```bash
curl 'http://localhost/api/reports/campaigns?from=2026-11-01&to=2026-11-02&sort=-roas&per_page=1'
```

```json
{
  "data": [
    { "id": 2, "channel": "meta", "external_id": "m-1", "name": "Retargeting DE", "spend": 50, "conversions": 5, "revenue": 400, "cpa": 10, "roas": 8 }
  ],
  "meta": {
    "from": "2026-11-01",
    "to": "2026-11-02",
    "channel": null,
    "currency": "EUR",
    "sort": "-roas",
    "page": 1,
    "per_page": 1,
    "total": 3,
    "last_page": 3
  }
}
```

## Assumptions and next steps

- **One currency.** Every amount is in euros: the export is assumed to be in the ad accounts' currency. Several currencies would need exchange rates and a conversion at import time.
- **Whole conversions.** Google Ads can report fractional conversions under data-driven attribution; here they are whole numbers.
- **No authentication.** An internal service like this would sit behind the company's gateway or identity-aware proxy. Otherwise, Laravel Sanctum tokens would be the next step.
- **Local file storage.** Import files live on a disk the workers share. On GCP they would go to a Cloud Storage bucket, and each chunk would read its byte range from there.
- **Empty days are left out** of the daily report rather than filled with zeros.
- **Next:** a monthly rollup table for year-long reports, a record of finished chunks so a crashed worker can't double-count, and a cleanup of old import files.

## How I built this with Claude Code

I built this with [Claude Code](https://claude.com/claude-code), Anthropic's coding agent, in the workflow the job posting describes: small pull requests, each with its tests, checked by CI and merged once green.

- **I wrote the brief:** the domain (marketing spend across Google, Meta and TikTok), the must-haves (REST endpoints, indexed migrations, totals in SQL, a queued chunked import that is safe to re-run, Pest, Sail, Make, GitHub Actions) and a time box of a day or two.
- **Claude Code planned it as pull requests:** tooling and CI first, so every later change is checked, then one feature per PR, each with its tests and its part of this README.
- **[`CLAUDE.md`](CLAUDE.md) is the agent's project memory:** the conventions the code doesn't spell out (money in cents, ratios from totals, imports that are safe to run in parallel), grown PR by PR.
- **Real infrastructure, not just green tests.** Besides the suite on SQLite and MySQL, imports ran through real queue workers against MySQL. That surfaced two problems no test had caught: Laravel's worker mistaking a missing file for a lost database connection, and parallel workers deadlocking. Each was diagnosed from the evidence (InnoDB's deadlock report, EXPLAIN), fixed in its own commit, and measured.
- Commits made this way carry a `Co-Authored-By: Claude` trailer.

## The history, pull request by pull request

1. [CI: Pint, Larastan and Pest on every pull request](https://github.com/vtrbrb/campaign-spend-api/pull/1)
2. [Trim the skeleton to an API-only app](https://github.com/vtrbrb/campaign-spend-api/pull/2)
3. [Schema: campaigns and their daily stats](https://github.com/vtrbrb/campaign-spend-api/pull/3)
4. [Stream and validate CSV exports](https://github.com/vtrbrb/campaign-spend-api/pull/4)
5. [A queued, chunked import you can safely re-run](https://github.com/vtrbrb/campaign-spend-api/pull/5)
6. [API: upload an export and follow its import](https://github.com/vtrbrb/campaign-spend-api/pull/6)
7. [Reports: spend, CPA and ROAS by channel, day and campaign](https://github.com/vtrbrb/campaign-spend-api/pull/7)
8. [Generate a million-row demo export](https://github.com/vtrbrb/campaign-spend-api/pull/8)
9. [Fix deadlocks between parallel import workers](https://github.com/vtrbrb/campaign-spend-api/pull/9)
10. [CI: run the Docker quick start end to end](https://github.com/vtrbrb/campaign-spend-api/pull/10)
