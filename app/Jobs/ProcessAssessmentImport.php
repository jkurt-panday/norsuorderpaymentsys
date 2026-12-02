<?php

namespace App\Jobs;

use App\Models\ActivityLog;
use App\Models\AssessmentForm;
use App\Models\ImportBatch;
use App\Services\AssessmentImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Throwable;

class ProcessAssessmentImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 900;
    public array $backoff = [30, 120, 300];

    public function __construct(public int $batchId) {}

    public function handle(?AssessmentImportService $service = null): void
    {
        $service ??= app(AssessmentImportService::class);
        $batch = ImportBatch::find($this->batchId);
        if (! $batch || $batch->status === 'cancelled' || $batch->status === 'completed') {
            return;
        }

        $batch->update(['status' => 'processing', 'started_at' => now()]);
        $disk = Storage::disk('local');
        $cleanPath = $disk->path($batch->clean_data_path);
        $clean = new UploadedFile($cleanPath, basename($cleanPath), 'text/csv', null, true);

        $actor = $batch->actor;
        if ($actor) {
            Auth::guard('web')->setUser($actor);
        }

        try {
            $result = $service->import($clean, $batch->operation === 'preview', $batch->selected_references);
            $data = $result->toArray();

            if ($data['imported'] > 0) {
                ActivityLog::recordImport(AssessmentForm::class, $data['imported'], 'Assessment');
            }

            $batch->update([
                'status' => 'completed',
                'completed_at' => now(),
                'result' => $data,
                'processed' => $data['imported'] + $data['updated'] + $data['skipped'] + $data['duplicates'] + $data['unmatched'],
                'imported' => $data['imported'],
                'updated' => $data['updated'],
                'skipped' => $data['skipped'],
                'duplicates' => $data['duplicates'],
                'unmatched' => $data['unmatched'],
            ]);
        } catch (Throwable $e) {
            $batch->update([
                'status' => 'failed',
                'completed_at' => now(),
                'error_message' => 'The import service failed.',
                'failure_metadata' => ['exception' => get_class($e), 'message' => $e->getMessage()],
            ]);
            report($e);
            throw $e;
        } finally {
            if ($batch->clean_data_path) {
                $disk->delete($batch->clean_data_path);
            }
            Auth::guard('web')->forgetUser();
        }
    }

    public function failed(Throwable $exception): void
    {
        ImportBatch::whereKey($this->batchId)->whereNotIn('status', ['completed', 'cancelled'])->update([
            'status' => 'failed',
            'completed_at' => now(),
            'error_message' => 'The import failed after multiple attempts: '.$exception->getMessage(),
            'failure_metadata' => ['exception' => get_class($exception), 'message' => $exception->getMessage()],
        ]);
    }
}
