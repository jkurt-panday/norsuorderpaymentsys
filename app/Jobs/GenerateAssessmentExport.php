<?php

namespace App\Jobs;

use App\Exports\AssessmentExport;
use App\Models\ExportBatch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class GenerateAssessmentExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 900;
    public array $backoff = [30, 120, 300];

    public function __construct(public int $exportBatchId) {}

    public function handle(): void
    {
        $batch = ExportBatch::find($this->exportBatchId);
        if (! $batch || $batch->status === 'completed') return;

        $batch->update(['status' => 'processing', 'started_at' => now()]);
        $path = 'exports/assessments/'.$batch->public_id.'.xlsx';

        try {
            Excel::store(new AssessmentExport($batch->filters ?? []), $path, 'local');
            $batch->update([
                'status' => 'completed',
                'file_path' => $path,
                'file_name' => 'assessments.xlsx',
                'completed_at' => now(),
                'expires_at' => now()->addHours(24),
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            $batch->update([
                'status' => 'failed',
                'completed_at' => now(),
                'error_message' => 'The export could not be completed.',
            ]);
            report($exception);
            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        ExportBatch::whereKey($this->exportBatchId)
            ->whereNotIn('status', ['completed'])
            ->update([
                'status' => 'failed',
                'completed_at' => now(),
                'error_message' => 'The export failed after multiple attempts.',
            ]);
    }
}
