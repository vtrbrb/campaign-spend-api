<?php

use App\Jobs\SplitImportIntoChunks;
use App\Models\Import;
use Illuminate\Bus\PendingBatch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('imports');
});

/**
 * An uploaded export with the standard header and the given rows.
 */
function uploadedExport(string ...$rows): UploadedFile
{
    return UploadedFile::fake()->createWithContent('november.csv', implode("\n", [
        'date,channel,campaign_id,campaign_name,spend,conversions,revenue',
        ...$rows,
    ]));
}

it('stores an upload and queues its import', function () {
    Bus::fake();

    $response = $this->postJson('/api/imports', [
        'file' => uploadedExport('2026-11-01,google,g-1,Brand DE,100.00,4,450.00'),
    ]);

    $import = Import::sole();
    $response->assertAccepted()
        ->assertHeader('Location', route('imports.show', $import))
        ->assertJsonPath('data.file', 'november.csv')
        ->assertJsonPath('data.status', 'pending');

    Storage::disk('imports')->assertExists($import->path);
    Bus::assertBatched(fn (PendingBatch $batch) => $batch->jobs->sole() instanceof SplitImportIntoChunks);
});

it('only accepts a CSV file', function (array $payload) {
    $this->postJson('/api/imports', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(Import::count())->toBe(0);
})->with([
    'no file' => [[]],
    'a PDF' => fn () => [['file' => UploadedFile::fake()->create('report.pdf', 20, 'application/pdf')]],
]);

it('reports progress and the rows it rejected', function () {
    $location = $this->postJson('/api/imports', ['file' => uploadedExport(
        '2026-11-01,google,g-1,Brand DE,100.00,4,450.00',
        '2026-11-01,bing,b-1,Brand DE,90.00,3,300.00',
    )])->headers->get('Location');

    $this->getJson($location)
        ->assertOk()
        ->assertJson(['data' => [
            'status' => 'completed',
            'rows' => ['total' => 2, 'imported' => 1, 'rejected' => 1],
            'rejected_rows' => [
                ['row' => 3, 'message' => 'channel "bing" is not one of google, meta, tiktok'],
            ],
            'failure_reason' => null,
        ]]);
});
