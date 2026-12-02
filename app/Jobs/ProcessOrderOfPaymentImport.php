<?php

namespace App\Jobs;

use App\Models\ImportBatch;
use App\Services\OrderOfPaymentImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Throwable;

class ProcessOrderOfPaymentImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 900;
    public array $backoff = [30, 120, 300];

    public function __construct(public int $batchId)
    {
        // Use the application's configured/default queue so existing workers process imports.
    }

    public function handle(OrderOfPaymentImportService $service): void
    {
        $batch = ImportBatch::find($this->batchId);
        if (! $batch || $batch->status === 'cancelled') return;

        $batch->update(['status' => 'processing', 'started_at' => now()]);
        try {
            $disk = Storage::disk('local');
            $cleanPath = $disk->path($batch->clean_data_path);
            $responsesPath = $batch->responses_path ? $disk->path($batch->responses_path) : null;
            $clean = new UploadedFile($cleanPath, basename($cleanPath), 'text/csv', null, true);
            $responses = $responsesPath ? new UploadedFile($responsesPath, basename($responsesPath), 'text/csv', null, true) : null;
            $result = $service->import($clean, $responses, $batch->operation === 'preview', $batch->selected_references);
            $data = $result->toArray();
            $batch->update([
                'status' => 'completed', 'completed_at' => now(), 'result' => $data,
                'processed' => $data['imported'] + $data['updated'] + $data['skipped'] + $data['duplicates'] + $data['unmatched'],
                'imported' => $data['imported'], 'updated' => $data['updated'], 'skipped' => $data['skipped'],
                'duplicates' => $data['duplicates'], 'unmatched' => $data['unmatched'],
            ]);
        } catch (Throwable $e) {
            $batch->update(['status' => 'failed', 'completed_at' => now(), 'error_message' => 'The import could not be completed.', 'failure_metadata' => ['exception' => get_class($e)]]);
            report($e);
            throw $e;
        } finally {
            if (isset($disk)) {
                foreach ([$batch->clean_data_path, $batch->responses_path] as $path) if ($path) $disk->delete($path);
            }
        }
    }

    public function failed(Throwable $exception): void
    {
        ImportBatch::whereKey($this->batchId)->whereNotIn('status', ['completed', 'cancelled'])->update([
            'status' => 'failed', 'completed_at' => now(), 'error_message' => 'The import failed after multiple attempts.',
            'failure_metadata' => ['exception' => get_class($exception)],
        ]);
    }
}
