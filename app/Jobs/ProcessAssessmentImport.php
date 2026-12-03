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
use RuntimeException;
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
        if (! $batch || in_array($batch->status, ['cancelled', 'completed', 'failed'], true)) {
            return;
        }

        // Only one worker may claim a batch. This also protects against a queue
        // retry becoming visible while the original worker is still running.
        $claimed = ImportBatch::query()
            ->whereKey($this->batchId)
            ->where('status', 'queued')
            ->update(['status' => 'processing', 'started_at' => now()]);
        if ($claimed !== 1) {
            return;
        }
        $batch->refresh();

        $disk = Storage::disk('local');
        $cleanPath = $disk->path($batch->clean_data_path);
        if (! is_file($cleanPath)) {
            throw new RuntimeException('Assessment import source file is missing.');
        }
        $clean = new UploadedFile($cleanPath, basename($cleanPath), 'text/csv', null, true);

        $actor = $batch->actor;
        if ($actor) {
            Auth::guard('web')->setUser($actor);
        }

        $completed = false;
        try {
            $progress = function (array $state) use ($batch): bool {
                $current = ImportBatch::find($batch->id);
                if (! $current || $current->status === 'cancelled') {
                    return false;
                }
                $current->update([
                    'total' => $state['total'] ?? $current->total,
                    'processed' => $state['processed'] ?? $current->processed,
                    'imported' => $state['imported'] ?? $current->imported,
                    'updated' => $state['updated'] ?? $current->updated,
                    'skipped' => $state['skipped'] ?? $current->skipped,
                    'duplicates' => $state['duplicates'] ?? $current->duplicates,
                    'unmatched' => $state['unmatched'] ?? $current->unmatched,
                ]);
                return true;
            };

            $result = $service->import(
                $clean,
                $batch->operation === 'preview',
                $batch->selected_references,
                $progress,
            );
            $data = $result->toArray();
            $batch->refresh();
            if ($batch->status === 'cancelled') {
                $batch->update(['result' => $data, 'processed' => $data['imported'] + $data['updated'] + $data['skipped'] + $data['duplicates'] + $data['unmatched']]);
                return;
            }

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
            $completed = true;
            $disk->delete($batch->clean_data_path);
        } catch (Throwable $e) {
            $batch->refresh();
            if ($batch->status !== 'cancelled') {
                $batch->update([
                    'status' => 'failed',
                    'completed_at' => now(),
                    'error_message' => 'The import service failed.',
                    'failure_metadata' => ['exception' => get_class($e), 'message' => $e->getMessage()],
                ]);
            }
            report($e);
            throw $e;
        } finally {
            Auth::guard('web')->forgetUser();
        }
    }

    public function failed(Throwable $exception): void
    {
        $batch = ImportBatch::find($this->batchId);
        if (! $batch || in_array($batch->status, ['completed', 'cancelled'], true)) {
            return;
        }
        $batch->update([
            'status' => 'failed',
            'completed_at' => now(),
            'error_message' => 'The import failed after multiple attempts: '.$exception->getMessage(),
            'failure_metadata' => ['exception' => get_class($exception), 'message' => $exception->getMessage()],
        ]);
        if ($batch->clean_data_path) {
            Storage::disk('local')->delete($batch->clean_data_path);
        }
    }
}
