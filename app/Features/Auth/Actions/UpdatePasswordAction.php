<?php

namespace App\Features\Auth\Actions;

use App\Features\Auth\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class UpdatePasswordAction
{
    public function execute(User $user, string $currentPassword, string $newPassword): void
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Kata sandi saat ini tidak sesuai.'],
            ]);
        }

        $user->update([
            'password' => Hash::make($newPassword),
        ]);

        // Revoke other active sessions/tokens after password change while keeping the caller's current session intact
        if (Schema::hasTable('sessions')) {
            $currentSessionId = request()?->hasSession() ? request()->session()->getId() : null;
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->when($currentSessionId, fn ($query) => $query->where('id', '!=', $currentSessionId))
                ->delete();
        }

        if (method_exists($user, 'tokens')) {
            $currentToken = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
            $currentTokenId = is_object($currentToken) && property_exists($currentToken, 'id') ? $currentToken->id : null;
            $user->tokens()
                ->when($currentTokenId, fn ($query) => $query->where('id', '!=', $currentTokenId))
                ->delete();
        }
    }
}