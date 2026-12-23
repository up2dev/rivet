<?php

namespace Rivet\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Rivet\Data\Models\Auth\Role;

class CreateUserCommand extends Command
{
    protected $signature = 'rivet:user:create
        {email : The email, also used as login}
        {role : The uid of the role}
        {--password= : Asked when omitted}
        {--name= : The name, if the user model has one}
        {--surname= : The surname, if the user model has one}';

    protected $description = 'Create a verified user and give it a role';

    public function handle(): int
    {
        $email = $this->argument('email');
        $role = Role::firstWhere('uid', $this->argument('role'));

        if (is_null($role)) {
            $this->components->error("Role {$this->argument('role')} does not exist.");

            return self::FAILURE;
        }

        $password = $this->option('password') ?? $this->secret('Password');

        if (empty($password)) {
            $this->components->error('A password is required.');

            return self::FAILURE;
        }

        try {
            $user = config('crud.user_model')::create(array_filter([
                'login' => $email,
                'email' => $email,
                'email_verified_at' => now(),
                'password' => $password,
                'name' => $this->option('name'),
                'surname' => $this->option('surname'),
            ]));
        } catch (UniqueConstraintViolationException) {
            $this->components->error("User {$email} already exists.");

            return self::FAILURE;
        }

        $user->roles()->attach($role);
        $this->components->info("User {$email} created.");

        return self::SUCCESS;
    }
}
