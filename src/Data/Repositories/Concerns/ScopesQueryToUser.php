<?php

namespace Rivet\Data\Repositories\Concerns;

use Illuminate\Support\Facades\Schema;

/**
 * Limits a repository to the current user's own rows when the table has
 * a user column (config/crud.php).
 */
trait ScopesQueryToUser
{
    /**
     * Controller actions exempted from the scoping.
     *
     * @var string[]
     */
    protected array $auth_unlimited = [];

    /**
     * @param  string[]  $methods  The controller's $AUTH_UNLIMITED
     */
    public function setAuthUnlimited(array $methods): void
    {
        $this->auth_unlimited = $methods;
    }

    /**
     * Without fields, restrict the query to the user's rows (and to rows
     * without owner). With fields, make the user the owner of the new row.
     */
    protected function setQueryLimiters(?array &$fields = null): void
    {
        if (! $this->isScopedToUser()) {
            return;
        }

        $user_fk = config('crud.user_fk');

        if (is_null($fields)) {
            $column = "{$this->table}.{$user_fk}";

            $this->query->where(
                fn ($query) => $query->where($column, auth()->id())->orWhereNull($column)
            );

            return;
        }

        $this->model->{config('crud.user_relation')}()->associate(auth()->user());
        unset($fields[$user_fk]);
    }

    protected function isScopedToUser(): bool
    {
        return auth()->check()
            && ! in_array(request()->route()?->getActionMethod(), $this->auth_unlimited)
            && Schema::hasColumn($this->table, config('crud.user_fk'));
    }
}
