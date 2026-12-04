<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateAssessmentExport;
use App\Models\ExportBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AssessmentExportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $filters = $request->only(['search', 'date_from', 'date_to', 'course_id', 'enrolled_under', 'status', 'sy_last_attended', 'semester', 'sort', 'direction']);
        $batch = ExportBatch::create([
            'public_id' => (string) Str::uuid(),
            'actor_id' => $request->user()->id,
            'type' => 'assessments',
            'status' => 'queued',
            'filters' => $filters,
        ]);

        GenerateAssessmentExport::dispatchSync($batch->id);
        $batch->refresh();

        return response()->json(['message' => 'Assessment export completed.', 'data' => $this->payload($batch)]);
    }

    public function show(Request $request, ExportBatch $export): JsonResponse
    {
        $this->authorizeExport($request, $export);
        return response()->json(['data' => $this->payload($export)], $export->status === 'completed' ? 200 : 202);
    }

    public function download(Request $request, ExportBatch $export): StreamedResponse
    {
        $this->authorizeExport($request, $export);
        abort_unless($export->status === 'completed' && $export->file_path && (! $export->expires_at || $export->expires_at->isFuture()), 404);
        return Storage::disk('local')->download($export->file_path, $export->file_name ?? 'assessments.xlsx');
    }

    private function authorizeExport(Request $request, ExportBatch $export): void
    {
        abort_unless($request->user()->role === 'admin' || $export->actor_id === $request->user()->id, 403);
    }

    /** @return array<string, mixed> */
    private function payload(ExportBatch $export): array
    {
        return [
            'id' => $export->public_id,
            'type' => $export->type,
            'status' => $export->status,
            'error' => $export->error_message,
            'file_name' => $export->file_name,
            'started_at' => $export->started_at,
            'completed_at' => $export->completed_at,
        ];
    }
}
