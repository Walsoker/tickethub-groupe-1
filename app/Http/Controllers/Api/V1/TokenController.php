<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\IssueApiToken;
use App\Http\Controllers\Controller;
use App\Http\Request\Api\V1\CreateTokenRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

class TokenController extends Controller
{
    /**
     * Émet un jeton d'accès Sanctum à partir des identifiants de l'utilisateur.
     */
    public function store(CreateTokenRequest $request, IssueApiToken $action): JsonResponse
    {
        $newToken = $action->handle(
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),
            deviceName: $request->string('device_name')->toString(),
        );

        return response()->json([
            'token' => $newToken->plainTextToken,
            'token_type' => 'Bearer',
            'abilities' => $newToken->accessToken->abilities ?? [],
        ], 201);
    }

    /**
     * Révoque uniquement le jeton d'accès utilisé pour la requête courante.
     */
    public function destroy(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        /** @var PersonalAccessToken $token */
        $token = $user->currentAccessToken();
        $token->delete();

        return response()->noContent();
    }
}
