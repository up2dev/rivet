<?php

namespace Rivet\Console\Commands;

use Illuminate\Console\Command;
use Rivet\Data\Models\Auth\Permission;
use Rivet\Data\Models\Auth\Role;

class CreateRoleCommand extends Command
{
    protected $signature = 'rivet:role:create
        {uid : The role uid, e.g. ADMIN}
        {name : The role name}
        {--all-permissions : Grant every registered permission, except the two-factor bypass}';

    protected $description = 'Create a role';

    public function handle(): int
    {
        $uid = $this->argument('uid');

        if (Role::where('uid', $uid)->exists()) {
            $this->components->error("Role {$uid} already exists.");

            return self::FAILURE;
        }

        $role = Role::create(['uid' => $uid, 'name' => $this->argument('name')]);
        $this->components->info("Role {$uid} created.");

        if ($this->option('all-permissions')) {
            $permissions = Permission::where(
                'uid', '!=', (string) config('two_factor.bypass_permission')
            )->pluck('id');

            $role->permissions()->sync($permissions);
            $this->components->info("{$permissions->count()} permission(s) granted.");
        }

        return self::SUCCESS;
    }
}
