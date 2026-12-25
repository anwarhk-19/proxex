<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** The only way to create a Master Admin. No web page can grant this role. */
class CreateAdmin extends Command
{
    protected $signature = 'proxex:create-admin';

    protected $description = 'Create a Master Admin account';

    public function handle(AuditLogger $audit): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Run this command in a terminal. The password is typed in, so it never lands in shell history.');

            return self::FAILURE;
        }

        $input = [
            'name' => $this->ask('Name'),
            'email' => mb_strtolower((string) $this->ask('Email')),
            'password' => $this->secret('Password (at least 12 characters)'),
            'password_confirmation' => $this->secret('Password again'),
        ];

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $admin = new User(['name' => $input['name'], 'email' => $input['email']]);
        $admin->forceFill([
            'password' => $input['password'],
            'role' => UserRole::MasterAdmin,
            'status' => UserStatus::Active,
            'email_verified_at' => now(),
        ])->save();

        $audit->record('admin.created', subject: $admin);
        $this->info('Master Admin created. Sign in at '.route('login'));

        return self::SUCCESS;
    }
}
