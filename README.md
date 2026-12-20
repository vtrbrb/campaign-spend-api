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
