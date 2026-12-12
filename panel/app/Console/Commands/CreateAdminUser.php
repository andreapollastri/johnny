<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdminUser extends Command
{
    protected $signature = 'johnny:admin {email} {password}';

    protected $description = 'Create a panel admin, or make an account an admin again with a new password.';

    public function handle(): int
    {
        $email = $this->argument('email');
        $password = $this->argument('password');

        $user = User::query()->where('email', $email)->first();
        if ($user) {
            // The way back in from the server: the account is an admin again.
            $user->forceFill([
                'password' => Hash::make($password),
                'name' => $user->name ?? 'Admin',
                'role' => 'admin',
            ])->save();
            $this->info('User updated: an admin, with the new password.');
        } else {
            User::query()->create([
                'name' => 'Admin',
                'email' => $email,
                'password' => Hash::make($password),
                'role' => 'admin',
            ]);
            $this->info('Admin created.');
        }

        return self::SUCCESS;
    }
}
