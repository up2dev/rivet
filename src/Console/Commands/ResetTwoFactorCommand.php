<?php

namespace Rivet\Console\Commands;

use Illuminate\Console\Command;
use Rivet\Data\Models\Auth\User;
use Rivet\Services\TwoFactorService;

/**
 * Last resort of a user who lost both their methods and recovery codes. Their
 * identity must be checked first.
 */
class ResetTwoFactorCommand extends Command
{
    protected $signature = 'rivet:2fa:reset
        {login : The user\'s login}
        {--force : Skip the confirmation}';

    protected $description = 'Remove the two-factor methods and recovery codes of a user, and close their sessions';

    public function handle(TwoFactorService $service): int
    {
        $user = User::findByLogin($this->argument('login'));

        if (is_null($user)) {
            $this->components->error('User not found.');

            return self::FAILURE;
        }

        if (
            ! $this->option('force') &&
            ! $this->confirm("Reset two-factor authentication for {$user->login}?")
        ) {
            return self::FAILURE;
        }

        $service->reset($user);
        $this->components->info("Two-factor authentication reset for {$user->login}.");

        return self::SUCCESS;
    }
}
