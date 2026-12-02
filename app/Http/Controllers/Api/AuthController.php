<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    /**
     * Return the authenticated user for the SPA bootstrap call.
     * GET /api/v1/auth/user
     */
    public function user(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => [
                'id'    => $user->id,
                'name'  => $user->name,
                'code_name' => $user->code_name,
                'email' => $user->email,
                'role'  => $user->role,
            ],
        ]);
    }
}
