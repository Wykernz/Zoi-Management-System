<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdminUser extends Command
{
    protected $signature = 'zoi:create-admin
                            {--name= : Full name}
                            {--email= : Email address}
                            {--password= : Password (min 8 chars)}
                            {--phone= : Optional contact number}';

    protected $description = 'Create or update the Patisserie de Zoi owner account';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Full name', 'Zoi Owner');
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Email address'))));
        $password = $this->option('password') ?: $this->secret('Password (minimum 8 characters)');
        $phone = $this->option('phone');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Please provide a valid email address.');

            return self::FAILURE;
        }

        if (strlen((string) $password) < 8) {
            $this->error('Password must be at least 8 characters long.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'phone' => $phone ?: null,
                'password' => Hash::make((string) $password),
                'is_active' => true,
            ]
        );

        $this->info("Administrator account ready for {$user->email}.");

        return self::SUCCESS;
    }
}
