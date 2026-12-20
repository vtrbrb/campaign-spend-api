<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreImportRequest;
use App\Http\Resources\ImportResource;
use App\Imports\SpendImporter;
use App\Models\Import;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ImportController extends Controller
{
    /**
     * Stores an uploaded export and queues its import. The response is 202:
     * the work happens on the queue, so poll the Location header for progress.
     */
    public function store(StoreImportRequest $request, SpendImporter $importer): JsonResponse
    {
        $file = $request->export();
        $import = $importer->queue($file, $file->getClientOriginalName());

        return ImportResource::make($import)
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED)
            ->header('Location', route('imports.show', $import));
    }

    public function show(Import $import): ImportResource
    {
        $import->load([
            'rowErrors' => fn (HasMany $rows) => $rows->limit(ImportResource::REJECTED_ROWS_LISTED),
        ]);

        return ImportResource::make($import);
    }
}
