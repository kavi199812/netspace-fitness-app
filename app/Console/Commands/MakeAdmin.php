<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

#[Signature('app:make-admin {email : Email of the admin account} {--name=Admin : Display name (new accounts only)}')]
#[Description('Create an admin account, or promote an existing user to admin')]
class MakeAdmin extends Command
{
    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $user = User::where('email', $email)->first();

        if ($user) {
            $user->is_admin = true;
            $user->save();
            $this->info("{$email} is now an admin.");

            return self::SUCCESS;
        }

        $password = $this->secret('Password for the new admin (min 8 characters)');

        if (strlen((string) $password) < 8) {
            $this->error('Password must be at least 8 characters.');

            return self::FAILURE;
        }

        $user = new User(['name' => $this->option('name'), 'email' => $email, 'password' => $password]);
        $user->is_admin = true;
        $user->save();

        $this->info("Admin {$email} created.");

        return self::SUCCESS;
    }
}
