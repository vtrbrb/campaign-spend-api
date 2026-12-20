<?php

use App\Enums\ImportStatus;
use App\Models\Campaign;
use App\Models\Import;
use App\Models\ImportRowError;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('imports');
});

/**
 * Writes an export with the standard header and the given rows, and returns its path.
 */
function spendExport(string ...$rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'spend');
    file_put_contents($path, implode("\n", [
        'date,channel,campaign_id,campaign_name,spend,conversions,revenue',
        ...$rows,
    ])."\n");

    return $path;
}

it('imports every row of an export', function () {
    $this->artisan('spend:import', ['file' => spendExport(
        '2026-11-01,google,g-1,Brand DE,100.00,4,450.00',
        '2026-11-01,meta,m-1,Retargeting DE,80.5,2,190.00',
        '2026-11-02,google,g-1,Brand DE,120.00,5,610.00',
    )])->assertSuccessful();

    expect(Import::sole())
        ->status->toBe(ImportStatus::Completed)
        ->rows_total->toBe(3)
        ->rows_imported->toBe(3)
        ->rows_rejected->toBe(0);

    $this->assertDatabaseCount('campaigns', 2);
    $this->assertDatabaseCount('campaign_daily_stats', 3);
    $this->assertDatabaseHas('campaign_daily_stats', [
        'campaign_id' => Campaign::where('external_id', 'm-1')->value('id'),
        'date' => '2026-11-01',
        'spend_cents' => 8050,
        'conversions' => 2,
        'revenue_cents' => 19000,
    ]);
});

it('can be re-run: the same rows are updated, never duplicated', function () {
    $export = spendExport('2026-11-01,meta,m-1,Retargeting DE,80.50,2,190.00');
    $this->artisan('spend:import', ['file' => $export]);
    $this->artisan('spend:import', ['file' => $export]);

    // Meta attributes two late conversions to November 1st, and the day is exported again.
    $this->artisan('spend:import', ['file' => spendExport('2026-11-01,meta,m-1,Retargeting DE,80.50,4,390.00')]);

    $this->assertDatabaseCount('campaigns', 1);
    $this->assertDatabaseCount('campaign_daily_stats', 1);
    $this->assertDatabaseHas('campaign_daily_stats', ['date' => '2026-11-01', 'conversions' => 4, 'revenue_cents' => 39000]);
});

it('renames a campaign when a later export uses a new name', function () {
    $this->artisan('spend:import', ['file' => spendExport('2026-11-01,meta,m-1,Retargeting DE,80.50,2,190.00')]);
    $this->artisan('spend:import', ['file' => spendExport('2026-11-02,meta,m-1,Retargeting DACH,60.00,1,95.00')]);

    expect(Campaign::sole()->name)->toBe('Retargeting DACH');
    $this->assertDatabaseCount('campaign_daily_stats', 2);
});

it('rejects invalid rows with their row number and imports the rest', function () {
    $this->artisan('spend:import', ['file' => spendExport(
        '2026-11-01,google,g-1,Brand DE,100.00,4,450.00',
        '2026-11-31,google,g-1,Brand DE,100.00,4,450.00',
        '2026-11-02,bing,b-1,Brand DE,100.00,4,450.00',
    )]);

    expect(Import::sole())
        ->status->toBe(ImportStatus::Completed)
        ->rows_imported->toBe(1)
        ->rows_rejected->toBe(2)
        ->and(ImportRowError::orderBy('row')->get(['row', 'message'])->toArray())->toBe([
            ['row' => 3, 'message' => 'date "2026-11-31" is not a valid YYYY-MM-DD date'],
            ['row' => 4, 'message' => 'channel "bing" is not one of google, meta, tiktok'],
        ]);
});

it('fails the import when required columns are missing', function () {
    $path = tempnam(sys_get_temp_dir(), 'spend');
    file_put_contents($path, "date,channel,spend\n2026-11-01,google,100.00\n");

    $this->artisan('spend:import', ['file' => $path]);

    expect(Import::sole())
        ->status->toBe(ImportStatus::Failed)
        ->failure_reason->toBe('Missing required columns: campaign_id, campaign_name, conversions, revenue');
    $this->assertDatabaseCount('campaign_daily_stats', 0);
});

it('splits a file into queued chunk jobs and keeps row numbers across chunks', function () {
    config(['imports.chunk_size' => 2]);

    $this->artisan('spend:import', ['file' => spendExport(
        '2026-11-01,google,g-1,Brand DE,100.00,4,450.00',
        '2026-11-02,google,g-1,Brand DE,100.00,4,450.00',
        '2026-11-03,google,g-1,Brand DE,100.00,4,450.00',
        '2026-11-04,google,g-1,Brand DE,100.00,4,450.00',
        '2026-11-05,google,g-1,Brand DE,lots,4,450.00',
    )]);

    // One job splits the file, then one job per chunk of two rows.
    expect(DB::table('job_batches')->sole())
        ->total_jobs->toBe(4)
        ->failed_jobs->toBe(0);

    expect(Import::sole())
        ->rows_imported->toBe(4)
        ->rows_rejected->toBe(1)
        ->and(ImportRowError::sole()->row)->toBe(6);
});
