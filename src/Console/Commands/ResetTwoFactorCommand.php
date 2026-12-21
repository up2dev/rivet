<?php
/**
 * ResetTwoFactorCommand class file
 *
 * PHP Version 8.1
 *
 * @category Command
 * @package  Rivet\Console\Commands
 * @license  https://opensource.org/licenses/MIT MIT License
 */
namespace Rivet\Console\Commands;

use Illuminate\Console\Command;
use Rivet\Services\TwoFactorService;

/**
 * Last-resort two-factor recovery, run by an administrator once the
 * user's identity has been checked: removes every method and recovery
 * code, and closes the user's sessions.
 *
 * @category Command
 * @package  Rivet\Console\Commands
 * @license  https://opensource.org/licenses/MIT MIT License
 */
class ResetTwoFactorCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rivet:2fa:reset {login : The user\'s login} {--force : Skip the confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Remove a user\'s two-factor methods and recovery codes, and close their sessions';

    /**
     * Execute the console command.
     *
     * @param TwoFactorService $service The two-factor service
     *
     * @return int
     */
    public function handle(TwoFactorService $service): int
    {
        $user_model = config('crud.user_model');
        $user = $user_model::where('login', $this->argument('login'))->first();

        if (is_null($user)) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        if (
            !$this->option('force') &&
            !$this->confirm("Reset two-factor authentication for {$user->login}?")
        ) {
            return self::FAILURE;
        }

        $service->reset($user);

        $this->info("Two-factor authentication reset for {$user->login}.");

        return self::SUCCESS;
    }
}
