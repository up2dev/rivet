<?php

/*
 * Permissions registered by rivet:permission:sync: one per API route, minus the
 * exceptions, plus the additional ones.
 */
return [
    'additional' => [],

    // 'uri:METHOD', without the api/ prefix. * matches anything.
    'route_exceptions' => [
        'auth:*',
        'auth/login:*',
        'auth/refresh:*',
        'auth/logout:*',
        'auth/user/email/{token}:*',
        'auth/user/login:*',
        'auth/pwd/*:*',
        'auth/2fa/*:*',
    ],
];
