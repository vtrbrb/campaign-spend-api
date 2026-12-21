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

## Development

`make ci` runs the same checks as GitHub Actions:

| Check | Tool | Make target |
| --- | --- | --- |
| Code style | Laravel Pint | `make lint` (`make fix` to apply) |
| Static analysis | Larastan, level 8 | `make analyse` |
| Tests | Pest, on MySQL 8.4 | `make test` |

## Data model

| Table | One row per | Columns |
| --- | --- | --- |
| `campaigns` | campaign on a channel | `channel` (google, meta, tiktok), `external_id` (the platform's campaign id), `name` |
| `campaign_daily_stats` | campaign per day | `campaign_id`, `date`, `spend_cents`, `conversions`, `revenue_cents` |

Each index exists for a specific write or query:

- **`campaigns (channel, external_id)`, unique.** A platform's campaign id is only unique within that platform. The import upserts campaigns on this key, and filters by channel use its leading column.
- **`campaign_daily_stats (campaign_id, date)`, unique.** One row per campaign per day, so importing a day again overwrites the row instead of duplicating it. It also serves one campaign's date range.
- **`campaign_daily_stats (date)`.** Date-range reports across all campaigns.

Money is stored as integer cents, so sums are exact on every database.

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
