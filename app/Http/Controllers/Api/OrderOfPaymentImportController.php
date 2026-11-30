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
        try {
            $result = $service->import(
                $request->file('clean_data_file'),
                $request->file('responses_file'),
                $request->boolean('dry_run'),
                $request->input('selected_references'),
            );
            return response()->json(['message' => 'Order-of-payment import completed.', 'data' => $result->toArray()]);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
