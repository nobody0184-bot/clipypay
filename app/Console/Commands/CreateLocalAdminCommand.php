<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateLocalAdminCommand extends Command
{
    protected $signature = 'clipypay:admin:create';

    protected $description = 'Create a local ClipyPay admin account';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Admin provisioning is restricted to the local environment.');

            return self::FAILURE;
        }

        $configured = config('clipypay.local_admin', []);
        $name = trim((string) ($configured['name'] ?: $this->ask('Admin name')));
        $email = strtolower(trim((string) ($configured['email'] ?: $this->ask('Admin email'))));

        if ($name === '' || strlen($name) > 255 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Enter a valid name and email address.');

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error('That email already has an account. No account was changed.');

            return self::FAILURE;
        }

        $password = $configured['password'] ?? null;
        if (! is_string($password) || $password === '') {
            $password = (string) $this->secret('Choose an admin password (minimum 12 characters)');
            $confirmation = (string) $this->secret('Confirm the admin password');
        } else {
            $confirmation = $password;
        }

        if (strlen($password) < 12 || ! hash_equals($password, $confirmation)) {
            $this->error('Passwords must match and contain at least 12 characters.');

            return self::FAILURE;
        }

        User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'is_admin' => true,
        ]);

        $this->info('Local admin account created. The password was not stored in plain text.');

        return self::SUCCESS;
    }
}
