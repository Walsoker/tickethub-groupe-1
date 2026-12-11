<?php

namespace App\Actions;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\NewAccessToken;

class IssueApiToken
{
    public function handle(string $email, string $password, string $deviceName): NewAccessToken
    {
        $user = User::query()->where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            abort(401, 'Identifiants invalides.');
        }

        return $user->createToken($deviceName, $this->abilitiesFor($user));
    }

    /**
     * @return list<string>
     */
    private function abilitiesFor(User $user): array
    {
        if ($user->hasRole(UserRole::Organizer) || $user->hasRole(UserRole::Admin)) {
            return ['events:write'];
        }

        return [];
    }
}
