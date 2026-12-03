<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AssessmentImportRequest;
use App\Jobs\ProcessAssessmentImport;
use App\Models\ImportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class AssessmentImportController extends Controller
{
    public function store(AssessmentImportRequest $request): JsonResponse
    {
        $file = $request->file('clean_data_file') ?? $request->file('file');
        $cleanPath = $file->store('imports/assessments', 'local');
        $batch = ImportBatch::create([
            'public_id' => (string) Str::uuid(),
            'actor_id' => $request->user()->id,
            'type' => 'assessments',
            'operation' => $request->boolean('dry_run') ? 'preview' : 'commit',
            'status' => 'queued',
            'clean_data_path' => $cleanPath,
            'selected_references' => $request->input('selected_references'),
        ]);

        // Assessment imports are intentionally processed in-request in this deployment.
        // This keeps the import usable without requiring a queue worker process.
        try {
            app(ProcessAssessmentImport::class, ['batchId' => $batch->id])->handle();
            $batch->refresh();
        } catch (\Throwable $exception) {
            $batch->refresh();
            report($exception);
            return response()->json(['message' => $batch->error_message ?? 'Assessment import failed.', 'data' => $this->payload($batch)], 422);
        }

        // Keep 202 for client compatibility; the returned batch is already terminal
        // when no queue worker is configured.
        return response()->json(['message' => 'Assessment import completed.', 'data' => $this->payload($batch)], 202);
    }

    public function show(Request $request, ImportBatch $batch): JsonResponse
    {
        abort_unless($request->user()->role === 'admin' || $batch->actor_id === $request->user()->id, 403);
        return response()->json(['data' => $this->payload($batch)], $batch->status === 'completed' ? 200 : 202);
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
            'result' => $batch->result,
            'error' => $batch->error_message,
            'started_at' => $batch->started_at, 'completed_at' => $batch->completed_at,
        ];
    }
}
