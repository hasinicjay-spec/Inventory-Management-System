<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CreateAdminCommand extends Command
{
    protected $signature = 'inventory:create-admin
        {--name= : Full name}
        {--email= : Email address}
        {--password= : Password. Leave this out and type it at the prompt so it is not stored in shell history.}
        {--force : Update the password when this email already exists}';

    protected $description = 'Create the first Sarathee IMS admin. There is no default password.';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Name');
        $email = $this->option('email') ?: $this->ask('Email');
        $password = $this->option('password') ?: $this->secret('Password');
        $confirm = $this->option('password') ?: $this->secret('Confirm password');

        if (! is_string($name) || trim($name) === '' || ! is_string($email) || trim($email) === '') {
            $this->error('Name and email are required.');

            return self::FAILURE;
        }

        if (! is_string($password) || strlen($password) < 12) {
            $this->error('Use a password of at least 12 characters.');

            return self::FAILURE;
        }

        if ($password !== $confirm) {
            $this->error('The passwords did not match.');

            return self::FAILURE;
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing && ! $this->option('force')) {
            $this->error('That email already exists. Re-run with --force to replace the password.');

            return self::FAILURE;
        }

        $user = $existing ?? new User;
        $user->name = trim($name);
        $user->email = trim($email);
        $user->password = $password;
        $user->role = User::Admin;
        $user->can_adjust = true;
        $user->is_active = true;
        $user->save();

        $this->info('Admin '.$user->email.' is ready. No password was written to the repository.');

        return self::SUCCESS;
    }
}
