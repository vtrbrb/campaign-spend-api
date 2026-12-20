<?php

use App\Enums\ImportStatus;
use App\Models\Import;
use Illuminate\Support\Facades\Storage;

it('writes a reproducible export that imports without a single rejected row', function () {
    Storage::fake('imports');
    $this->travelTo('2026-12-20 09:00');
    [$first, $second] = [tempnam(sys_get_temp_dir(), 'demo'), tempnam(sys_get_temp_dir(), 'demo')];

    $this->artisan('spend:generate', ['file' => $first, '--days' => 3, '--campaigns' => 4])->assertSuccessful();
    $this->artisan('spend:generate', ['file' => $second, '--days' => 3, '--campaigns' => 4])->assertSuccessful();
    $this->artisan('spend:import', ['file' => $first])->assertSuccessful();

    expect(file_get_contents($first))->toBe(file_get_contents($second))
        ->and(Import::sole())
        ->status->toBe(ImportStatus::Completed)
        ->rows_imported->toBe(12)
        ->rows_rejected->toBe(0);
});
