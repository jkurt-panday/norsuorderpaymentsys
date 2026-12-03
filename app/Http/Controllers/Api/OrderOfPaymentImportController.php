<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderOfPaymentImportRequest;
use App\Services\OrderOfPaymentImportService;
use Illuminate\Http\JsonResponse;
use Throwable;

final class OrderOfPaymentImportController extends Controller
{
    public function __invoke(OrderOfPaymentImportRequest $request, OrderOfPaymentImportService $service): JsonResponse
    {
        // This synchronous import can process thousands of rows and must outlive
        // the application's default 30-second PHP execution limit.
        @ini_set('max_execution_time', (string) config('imports.op_timeout', 600));
        @set_time_limit((int) config('imports.op_timeout', 600));

        try {
            $result = $service->import(
                $request->file('clean_data_file'),
                $request->file('responses_file'),
                $request->boolean('dry_run'),
                $request->input('selected_references'),
            );
            return response()->json(['message' => 'Order-of-payment import completed.', 'data' => $result->toArray()]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['message' => 'The order-of-payment import could not be completed.'], 422);
        }
    }
}
