<?php

namespace App\Imports;

use App\Jobs\SplitImportIntoChunks;
use App\Models\Import;
use Illuminate\Bus\Batch;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Starts a spend import: stores the file, records the import, and queues the
 * job batch that runs it. Used by the upload endpoint and the artisan command.
 */
class SpendImporter
{
    public function queue(File|UploadedFile $file, string $originalName): Import
    {
        $path = Storage::disk(config()->string('imports.disk'))->putFile('', $file)
            ?: throw new RuntimeException("Could not store {$originalName}.");

        $import = Import::create(['original_name' => $originalName, 'path' => $path]);

        Bus::batch([new SplitImportIntoChunks($import)])
            ->name("Spend import #{$import->id}")
            ->then(fn () => $import->markCompleted())
            ->catch(fn (Batch $batch, Throwable $e) => $import->markFailed(
                'A job failed after all its attempts: '.Str::limit($e->getMessage(), 200),
            ))
            ->dispatch();

        return $import->refresh();
    }
}
