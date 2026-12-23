<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdminUser extends Command
{
    protected $signature = 'zoi:create-admin
                            {--name= : Full name of the administrator}
                            {--email= : Unique email address}
                            {--password= : Password (minimum 8 characters)}
                            {--phone= : Optional contact phone number}';

    protected $description = 'Create an active Administrator / Owner account safely for production or local setup.';

    public function handle(ActivityLogService $activityLog): int
    {
        $adminRole = Role::where('slug', 'admin')->first();
        if (! $adminRole) {
            $this->error('The "admin" role does not exist yet. Run: php artisan db:seed --class=ProductionSeeder');

            return self::FAILURE;
        }

        $nonInteractive = $this->option('name') && $this->option('email') && $this->option('password');

        $name = trim((string) ($this->option('name') ?: $this->ask('Administrator full name')));
        $email = Str::lower(trim((string) ($this->option('email') ?: $this->ask('Administrator email address'))));
        $phone = $this->option('phone') !== null
            ? trim((string) $this->option('phone'))
            : ($nonInteractive ? '' : trim((string) $this->ask('Contact phone (optional)', '')));
        $password = (string) ($this->option('password') ?: $this->secret('Password (minimum 8 characters)'));

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'phone' => $phone ?: null,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'phone' => $phone ?: null,
            'password' => $password,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $user->roles()->sync([$adminRole->id]);

        $activityLog->log(
            action: 'staff.created',
            subject: $user,
            description: "Provisioned administrator account for {$user->name} via CLI.",
            newValues: ['email' => $user->email, 'roles' => ['admin']],
            actor: $user,
        );

        $this->info("Administrator account created successfully for {$user->email}.");

        return self::SUCCESS;
    }
}
