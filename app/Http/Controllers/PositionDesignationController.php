<?php

namespace App\Http\Controllers;

use App\Models\PositionDesignation;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PositionDesignationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'name' => [
                    'required',
                    'string',
                    'max:255',
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        if (PositionDesignation::whereRaw('LOWER(name) = ?', [strtolower(trim((string) $value))])->exists()) {
                            $fail('The '.$attribute.' has already been taken.');
                        }
                    },
                ],
            ]);

            $positionDesignation = PositionDesignation::create([
                'name' => trim($validated['name']),
            ]);

            return response()->json(['data' => $positionDesignation], 201);
        } catch (QueryException $exception) {
            Log::error('Failed to create position or designation.', [
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => 'Unable to create the position or designation at this time.',
            ], 500);
        }
    }
}
