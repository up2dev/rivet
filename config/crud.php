<?php

use Rivet\Data\Models\Auth\User;

return [
    'user_model' => env('USER_MODEL', User::class),

    // Relation and foreign key by which the other models belong to a user. A
    // table with this key is limited to the current user's own rows.
    'user_relation' => env('USER_RELATION', 'user'),
    'user_fk' => env('USER_FK', 'user_id'),
];
