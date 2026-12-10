<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CsvImportRequest;
use App\Http\Resources\Api\ImportBatchResource;
use App\Models\ImportBatch;
use App\Services\Import\CustomerCsvImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImportController extends Controller
{
    public function store(CsvImportRequest $request, CustomerCsvImporter $importer): JsonResponse
    {
        $batch = $importer->import($request->user(), (int) $request->validated('account_id'), $request->file('file'));

        return response()->json(['batch' => $this->resource($batch)], 202);
    }

    public function show(Request $request, int $batch): JsonResponse
    {
        return response()->json(['batch' => $this->resource($request->user()->importBatches()->findOrFail($batch))]);
    }

    private function resource(ImportBatch $batch): ImportBatchResource
    {
        return ImportBatchResource::make($batch->loadCount([
            'transactions as categorized_rows' => fn ($query) => $query
                ->whereHas('suggestions', fn ($suggestions) => $suggestions->whereNotNull('suggested_category_id')),
            'transactions as pending_review_count' => fn ($query) => $query->where('status', 'pending'),
        ]));
    }
}
