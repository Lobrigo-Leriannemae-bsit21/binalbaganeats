<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Creates the FIRST administrator from ADMIN_* values in .env.
 *
 * Run it once from the command line:   php artisan db:seed --class=AdminSeeder
 * Then DELETE the ADMIN_PASSWORD line from .env.
 *
 * Safety rules:
 *  - there is no web page that can create an administrator;
 *  - a weak password is refused;
 *  - an existing account is never overwritten (to change a password use: php artisan admin:set-password);
 *  - the password is never printed.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $name = trim((string) config('admin.name')) ?: 'System Administrator';
        $email = Str::lower(trim((string) config('admin.email')));
        $phone = trim((string) config('admin.phone')) ?: null;
        $password = (string) config('admin.password');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'phone' => $phone, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email:rfc', 'max:255'],
                'phone' => ['nullable', 'regex:/^(09|\+639)\d{9}$/'],
                'password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()],
            ],
            [
                'email.required' => 'ADMIN_EMAIL is not set in .env.',
                'email.email' => 'ADMIN_EMAIL is not a valid email address.',
                'phone.regex' => 'ADMIN_PHONE must be a Philippine mobile number such as 09171234567 (or leave it out).',
                'password.required' => 'ADMIN_PASSWORD is not set in .env.',
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->command?->error($message);
            }

            $this->command?->line('Nothing was created. Fix .env, run "php artisan config:clear", then run the seeder again.');

            return;
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing) {
            if ($existing->role === UserRole::Admin) {
                $this->command?->info("An administrator with the email {$email} already exists. Nothing was changed.");
                $this->command?->line('To change its password use: php artisan admin:set-password '.$email);
            } else {
                $this->command?->error("The email {$email} belongs to a {$existing->role->label()} account. Choose a different ADMIN_EMAIL.");
            }

            return;
        }

        $admin = new User([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'password' => $password, // hashed by the model cast
        ]);

        // role and status are not mass-assignable, so they are set explicitly here.
        $admin->role = UserRole::Admin;
        $admin->status = UserStatus::Approved;
        $admin->save();

        $this->command?->info("Administrator created: {$email}");
        $this->command?->warn('Now DELETE the ADMIN_PASSWORD line from .env, then run: php artisan config:clear');
    }
}