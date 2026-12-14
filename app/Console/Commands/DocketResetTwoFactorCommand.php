<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Command\Command as SymfonyCommand;

#[Signature('docket:reset-two-factor {--force : Skip the confirmation prompt}')]
#[Description('Disable authenticator-app two-factor authentication for the owner account')]
class DocketResetTwoFactorCommand extends Command
{
    public function handle(): int
    {
        $user = User::query()->first();

        if (! $user || ! $user->two_factor_secret) {
            $this->components->error('No authenticator-app two-factor setup was found.');

            return SymfonyCommand::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Disable two-factor authentication for the owner account?')) {
            return SymfonyCommand::SUCCESS;
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->components->info('Authenticator-app two-factor authentication has been disabled. Sign in with the owner password, then set it up again in Settings → Security.');

        return SymfonyCommand::SUCCESS;
    }
}
