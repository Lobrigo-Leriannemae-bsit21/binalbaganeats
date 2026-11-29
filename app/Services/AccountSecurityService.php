<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Password handling shared by the portals. */
class AccountSecurityService
{
    /** Saves a new password and signs the account out of every other device. */
    public function changePassword(User $user, string $newPassword, Request $request): void
    {
        // The "hashed" cast on User hashes the password. A new remember token invalidates "remember me" cookies.
        $user->forceFill([
            'password' => $newPassword,
            'remember_token' => Str::random(60),
        ])->save();

        $request->session()->regenerate();

        DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();
    }
}