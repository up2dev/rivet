<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * The permissions of the invokable controllers ended with '___INVOKE', or '__'
     * for a GET. Without this renaming, their routes would be open to any user.
     */
    public function up(): void
    {
        foreach ($this->newUids() as $old_uid => $uids) {
            $old = DB::table('permissions')->where('uid', $old_uid)->first();

            if (is_null($old)) {
                continue;
            }

            foreach (array_unique($uids) as $uid) {
                $this->copy($old, $uid);
            }

            DB::table('role_permission')->where('permission_id', $old->id)->delete();
            DB::table('permissions')->where('id', $old->id)->delete();
        }
    }

    /**
     * @return array<string, string[]> The new uids by old uid
     */
    private function newUids(): array
    {
        $uids = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $action = $route->action['uses'];

            if (! is_string($action) || ! Str::endsWith($action, '@__invoke')) {
                continue;
            }

            $uid = ra_to_uid($route);
            $controller = Str::beforeLast($uid, '_');

            if (in_array('GET', $route->methods)) {
                $uids["{$controller}__"][] = $controller;
            } else {
                $uids["{$controller}___INVOKE"][] = $uid;
            }
        }

        return $uids;
    }

    /**
     * Create a permission with the roles of another one. An existing permission
     * keeps its own roles.
     */
    private function copy(object $old, string $uid): void
    {
        if (DB::table('permissions')->where('uid', $uid)->exists()) {
            return;
        }

        $id = DB::table('permissions')->insertGetId([
            'uid' => $uid,
            'name' => $old->name === $old->uid ? $uid : $old->name,
            'permission_type_id' => $old->permission_type_id,
            'created_at' => $old->created_at,
            'updated_at' => now(),
            'deleted_at' => $old->deleted_at,
        ]);

        DB::table('role_permission')->insert(
            DB::table('role_permission')->where('permission_id', $old->id)->pluck('role_id')
                ->map(fn (int $role_id) => ['role_id' => $role_id, 'permission_id' => $id])->all()
        );
    }
};
