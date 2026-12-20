<?php

namespace App\Console\Commands;

use App\Imports\SpendImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\File;

#[Signature('spend:import {file : Path to the CSV export}')]
#[Description('Queue an ad-spend CSV import. Running it again, with the same file or restated numbers, updates rows in place.')]
class ImportSpendCsv extends Command
{
    public function handle(SpendImporter $importer): int
    {
        $path = (string) $this->argument('file');

        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Cannot read {$path}.");

            return self::FAILURE;
        }

        $import = $importer->queue(new File($path), basename($path));

        $this->info("Import #{$import->id} queued, status: {$import->status->value}.");

        return self::SUCCESS;
    }
}
