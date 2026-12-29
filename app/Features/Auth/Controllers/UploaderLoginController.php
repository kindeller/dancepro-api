<?php

namespace App\Features\Auth\Controllers;

use App\Features\Auth\Actions\IssueUploaderToken;
use App\Features\Auth\Requests\UploaderLoginRequest;
use App\Http\Controllers\Controller;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

class UploaderLoginController extends Controller
{
    public function __invoke(UploaderLoginRequest $request, IssueUploaderToken $issue): JsonResponse
    {
        $token = $issue->execute($request->validated('email'), $request->validated('password'));

        return ApiResponse::success('Logged in.', [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at->toIso8601String(),
            'user' => ['name' => $token->accessToken->tokenable->name],
        ]);
    }
}
