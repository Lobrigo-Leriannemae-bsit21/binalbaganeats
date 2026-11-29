<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AdminSetPassword extends Command
{
    protected $signature = 'admin:set-password {email : The administrator\'s email address}';

    protected $description = 'Set a new password for an administrator (typed text is hidden) and sign that administrator out everywhere';

    public function handle(): int
    {
        $admin = User::query()
            ->where('email', Str::lower(trim((string) $this->argument('email'))))
            ->where('role', UserRole::Admin->value)
            ->first();

        if (! $admin) {
            $this->error('No administrator account was found with that email.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('New password (12+ characters, upper and lower case letters and numbers)');
        $again = (string) $this->secret('Type it again');

        if ($password !== $again) {
            $this->error('The two passwords do not match. Nothing was changed.');

            return self::FAILURE;
        }

        $validator = Validator::make(
            ['password' => $password],
            ['password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()]]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $admin->forceFill([
            'password' => $password, // hashed by the model cast
            'remember_token' => Str::random(60),
        ])->save();

        // Sign the administrator out of every device.
        DB::table('sessions')->where('user_id', $admin->id)->delete();

        $this->info("The password for {$admin->email} was changed and every session was ended.");

        return self::SUCCESS;
    }
}