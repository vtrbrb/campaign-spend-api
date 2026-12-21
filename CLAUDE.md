# Campaign Spend API

Laravel 13 API that imports ad-spend CSV exports (Google, Meta, TikTok) and reports spend, CPA and ROAS. It runs in Docker through Sail; `make help` lists the commands.

## Workflow

- Every behaviour change ships with a Pest test: feature tests in `tests/Feature` drive the HTTP API, the queue or an artisan command; `tests/Unit` holds pure logic.
- A branch is ready for review when `make ci` is green: Pint, Larastan (level 8) and Pest, the same checks GitHub Actions runs.
- One concern per branch and pull request, described with `.github/pull_request_template.md`. The README section for the feature changes in the same PR.

## Conventions

- Money is integer cents in `*_cents` columns; euros appear only in API output.
- `campaign_daily_stats.date` stays an uncast `Y-m-d` string (the model says why).
- Imports stay idempotent: every write is an upsert on a unique key, so a re-run or a retried chunk converges on the file's values.
- Report numbers come from SQL aggregates (`App\Reports\SpendReport`). CPA and ROAS are ratios of totals, never averages of ratios, and NULL when undefined.

## Without Docker

The suite also runs on in-memory SQLite: `DB_CONNECTION=sqlite DB_DATABASE=:memory: vendor/bin/pest`. MySQL 8.4 is what ships and what CI uses, so SQL that passes on SQLite still has to pass there.

Outside Docker, Larastan needs `--memory-limit=1G`: Homebrew's PHP caps the CLI at 128 MB.
