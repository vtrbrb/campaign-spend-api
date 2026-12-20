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
