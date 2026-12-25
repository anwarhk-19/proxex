<?php

namespace App\Console\Commands;

use App\Actions\IssueQrCode;
use App\Models\Shop;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** Creates the shop, its QR code and the one account that runs it. No web page can do this. */
class SetUpShop extends Command
{
    protected $signature = 'proxex:setup {--check : Only tell whether the shop exists}';

    protected $description = 'Create your shop and the account to sign in with';

    public function handle(AuditLogger $audit, IssueQrCode $issueQrCode): int
    {
        if ($this->option('check')) {
            return Shop::withTrashed()->exists() ? self::SUCCESS : self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->error('Run this command in a terminal. The password is typed in, so it never lands in shell history.');

            return self::FAILURE;
        }

        if (Shop::withTrashed()->exists()) {
            $this->error('The shop already exists. Sign in at '.route('login'));

            return self::FAILURE;
        }

        $input = [
            'shop' => $this->ask('Shop name'),
            'email' => mb_strtolower((string) $this->ask('Email')),
            'password' => $this->secret('Password (at least 12 characters)'),
            'password_confirmation' => $this->secret('Password again'),
        ];

        $validator = Validator::make($input, [
            'shop' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($input, $audit, $issueQrCode): void {
            $user = new User(['name' => $input['shop'], 'email' => $input['email']]);
            $user->forceFill(['password' => $input['password'], 'email_verified_at' => now()])->save();

            $shop = new Shop(['name' => $input['shop']]);
            $shop->forceFill(['owner_id' => $user->id])->save();
            $audit->record('shop.created', $user, $shop, $shop);
            $issueQrCode->handle($user, $shop);
        });

        $this->info('Your shop is ready. Sign in at '.route('login'));

        return self::SUCCESS;
    }
}
