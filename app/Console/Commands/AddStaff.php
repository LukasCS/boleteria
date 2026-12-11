<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class AddStaff extends Command
{
    protected $signature = 'boleteria:staff {email} {name} {--admin : may create events and cancel tickets}';

    protected $description = 'Create or update a staff account (asks for the password)';

    public function handle(): int
    {
        $password = $this->secret('Password (at least 10 characters)');
        if (strlen((string) $password) < 10) {
            $this->error('Password too short.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(['email' => $this->argument('email')], [
            'name' => $this->argument('name'),
            'password' => $password,
            'is_admin' => (bool) $this->option('admin'),
        ]);
        $this->info("Saved {$user->email}".($user->is_admin ? ' (admin)' : ' (door staff)'));

        return self::SUCCESS;
    }
}
