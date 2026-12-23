<?php

namespace Rivet\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Rivet\Data\Models\Auth\Permission;
use Rivet\Data\Models\Dictionaries\Types\PermissionType;
use Rivet\Support\ApiRoutes;

class SyncPermissionsCommand extends Command
{
    protected $signature = 'rivet:permission:sync';

    protected $description = 'Register the missing permissions of the API routes (config/permissions.php)';

    public function handle(): int
    {
        $uids = collect(ApiRoutes::all())
            ->reject(fn (array $route) => $this->isExcluded($route))
            ->pluck('uid')
            ->merge(config('permissions.additional'))
            ->filter()
            ->unique()
            ->diff(Permission::pluck('uid'));

        if ($uids->isEmpty()) {
            $this->components->info('No missing permission.');

            return self::SUCCESS;
        }

        $type = PermissionType::firstOrCreate(['uid' => 'ENDPOINT'], ['name' => 'Endpoint']);

        foreach ($uids as $uid) {
            Permission::create([
                'uid' => $uid, 'name' => $uid, 'permission_type_id' => $type->id,
            ]);
            $this->components->twoColumnDetail($uid, 'created');
        }

        return self::SUCCESS;
    }

    /**
     * Exceptions look like 'auth/login:*' or 'auth/2fa/*:GET'.
     *
     * @param  array{uri: string, methods: string[]}  $route
     */
    private function isExcluded(array $route): bool
    {
        $uri = Str::after($route['uri'], 'api/');

        return array_any(config('permissions.route_exceptions'), function (string $exception) use ($route, $uri) {
            $path = Str::after(Str::beforeLast($exception, ':'), 'api/');
            $method = Str::contains($exception, ':') ? Str::afterLast($exception, ':') : '*';

            return Str::is($path, $uri, true)
                && ($method === '*' || in_array(Str::upper($method), $route['methods']));
        });
    }
}
