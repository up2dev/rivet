<?php

namespace Rivet\Console\Commands;

use Illuminate\Console\Command;

class ImportUsersCommand extends Command
{
    private const COLUMNS = ['email', 'name', 'surname', 'roleuid', 'password'];

    protected $signature = 'rivet:user:import
        {file : CSV file separated by semicolons, with the columns email;name;surname;roleuid;password}';

    protected $description = 'Create users from a CSV file';

    public function handle(): int
    {
        $path = $this->argument('file');

        if (! is_file($path)) {
            $this->components->error("File {$path} does not exist.");

            return self::FAILURE;
        }

        $file = fopen($path, 'r');

        if (fgetcsv($file, null, ';', '"', '') !== self::COLUMNS) {
            $this->components->error('Expected columns: '.implode(';', self::COLUMNS));

            return self::FAILURE;
        }

        $status = self::SUCCESS;

        while (($values = fgetcsv($file, null, ';', '"', '')) !== false) {
            // Blank line.
            if ($values === [null]) {
                continue;
            }

            [$email, $name, $surname, $role, $password] = array_pad($values, 5, '');

            // One failure does not stop the others.
            $status = max($status, $this->call(CreateUserCommand::class, [
                'email' => $email,
                'role' => $role,
                '--password' => $password,
                '--name' => $name,
                '--surname' => $surname,
            ]));
        }

        fclose($file);

        return $status;
    }
}
