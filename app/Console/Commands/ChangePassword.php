<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/** For whoever can reach the server but forgot the password, also when emails are not set up. */
class ChangePassword extends Command
{
    protected $signature = 'proxex:password';

    protected $description = 'Set a new password for the shop\'s account';

    public function handle(AuditLogger $audit): int
    {
        $user = User::query()->first();

        if ($user === null || ! $this->input->isInteractive()) {
            $this->error($user === null ? 'There is no account yet. Run proxex:setup first.' : 'Run this command in a terminal.');

            return self::FAILURE;
        }

        $input = [
            'password' => $this->secret("New password for {$user->email} (at least 12 characters)"),
            'password_confirmation' => $this->secret('Password again'),
        ];
        $validator = Validator::make($input, ['password' => ['required', 'confirmed', Password::defaults()]]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        // A changed password ends every session.
        $user->forceFill(['password' => $input['password'], 'remember_token' => Str::random(60)])->save();
        $audit->record('auth.password_changed', $user, subject: $user);
        $this->info('Password changed. Other devices are signed out.');

        return self::SUCCESS;
    }
}
