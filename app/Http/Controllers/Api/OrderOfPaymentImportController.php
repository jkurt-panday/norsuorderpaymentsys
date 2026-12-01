<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderOfPaymentImportRequest;
use App\Jobs\ProcessOrderOfPaymentImport;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class OrderOfPaymentImportController extends Controller
{
    public function store(OrderOfPaymentImportRequest $request): JsonResponse
    {
        $cleanPath = $request->file('clean_data_file')->store('imports/order-of-payment', 'local');
        $responsesPath = $request->file('responses_file')?->store('imports/order-of-payment', 'local');

        $batch = ImportBatch::create([
            'public_id' => (string) Str::uuid(),
            'actor_id' => $request->user()->id,
            'type' => 'order_of_payment',
            'operation' => $request->boolean('dry_run') ? 'preview' : 'commit',
            'status' => 'queued',
            'clean_data_path' => $cleanPath,
            'responses_path' => $responsesPath,
            'selected_references' => $request->input('selected_references'),
        ]);

        ProcessOrderOfPaymentImport::dispatch($batch->id);

        return response()->json(['message' => 'Order-of-payment import queued.', 'data' => $this->payload($batch)], 202);
    }

    public function show(Request $request, ImportBatch $batch): JsonResponse
    {
        abort_unless($request->user()->role === 'admin' || $batch->actor_id === $request->user()->id, 403);
        return response()->json(['data' => $this->payload($batch)] , $batch->status === 'completed' ? 200 : 202);
    }

    public function cancel(Request $request, ImportBatch $batch): JsonResponse
    {
        abort_unless($request->user()->role === 'admin' || $batch->actor_id === $request->user()->id, 403);
        if (in_array($batch->status, ['queued', 'processing'], true)) {
            $batch->update(['status' => 'cancelled', 'completed_at' => now()]);
        }
        return response()->json(['data' => $this->payload($batch->refresh())]);
    }

    /** @return array<string,mixed> */
    private function payload(ImportBatch $batch): array
    {
        return [
            'id' => $batch->public_id, 'type' => $batch->type, 'operation' => $batch->operation,
            'status' => $batch->status,
            'progress' => ['total' => $batch->total, 'processed' => $batch->processed],
            'total' => $batch->total, 'processed' => $batch->processed,
            'imported' => $batch->imported, 'updated' => $batch->updated,
            'skipped' => $batch->skipped, 'duplicates' => $batch->duplicates, 'unmatched' => $batch->unmatched,
            'counts' => ['imported' => $batch->imported, 'updated' => $batch->updated, 'skipped' => $batch->skipped, 'duplicates' => $batch->duplicates, 'unmatched' => $batch->unmatched],
            'result' => $batch->result,
            'error' => $batch->error_message,
            'started_at' => $batch->started_at, 'completed_at' => $batch->completed_at,
        ];
    }
}
