<?php

use Illuminate\Routing\Route;
use Illuminate\Support\Str;

if (! function_exists('is_assoc_array')) {
    function is_assoc_array(array $var): bool
    {
        return array_filter(array_keys($var), is_string(...)) !== [];
    }
}

if (! function_exists('nsval')) {
    /**
     * Turn a dotted name into a namespace: 'auth.user' => '\Auth\User'.
     */
    function nsval(string $value): string
    {
        return preg_replace_callback(
            '/(?:(?:^|\.|\s|\\\{1,2})([A-z\_]*))/',
            fn (array $match) => '\\'.Str::studly($match[1]),
            $value
        );
    }
}

if (! function_exists('ns_search')) {
    /**
     * Find the counterpart of a class by naming convention, e.g.
     * Http\Controllers\XController => Data\Repositories\XRepository => Data\Models\X.
     *
     * @param  array<string, string>|null  $replaces  Namespace segments to substitute first
     */
    function ns_search(
        string $namespace, string $target, ?array $replaces = [], ?string $namespace_prefix = null
    ): ?string {
        $source = $namespace;
        $target = Str::studly($target);
        $prefixes = array_filter(['App\\', 'Rivet\\', $namespace_prefix]);

        foreach ($replaces ?? [] as $from => $to) {
            $namespace = Str::replace($from, $to, $namespace);
        }

        preg_match('/(?:[A-Z][a-z]*?)$/', $namespace, $matches);
        $origin = $matches[0];

        if (! Str::startsWith(Str::after(Str::remove($prefixes, $namespace), '\\'), Str::plural($origin))) {
            $origin = 'Model';
        }

        $namespace = Str::replace(Str::plural($origin), Str::plural($target), $namespace);
        $namespace = Str::replace($origin, $target, $namespace);

        if (! class_exists($namespace)) {
            $namespace = Str::replaceLast($target, '', $namespace);
        }

        if (! class_exists($namespace)) {
            $namespace .= $target;
        }

        // A class resolving to itself would instantiate itself forever.
        return class_exists($namespace) && $namespace !== $source ? $namespace : null;
    }
}

if (! function_exists('ra_to_uid')) {
    /**
     * Permission uid of a route action, e.g. GET api/auth => 'RA_AUTHUSER_SHOW'.
     * An invokable controller takes the HTTP method as its action: 'APPS_STATS_POST'.
     */
    function ra_to_uid(Route $route, string $ctrl_folder = 'Http\\Controllers'): string
    {
        $action = $route->action['uses'];

        if (! is_string($action)) {
            return '';
        }

        // Keep the first letter of each URI segment, drop the parameters.
        $uri = preg_replace_callback(
            '/(?:^\\/?[A-z]|\\/[A-z]|\\_[A-z]|\\-[A-z])([^\\/\\_$]+)/',
            fn (array $matches) => Str::substr(Str::replace($matches[1], '', $matches[0]), -1),
            $route->uri
        );
        $uri = preg_replace('/\\/?\\{[^\\{\\}]+\\}/', '', $uri);
        $uri = $uri === '/' ? '' : $uri;

        $ctrl_folder = Str::finish(Str::start($ctrl_folder, '\\'), '\\');
        $namespace = Str::before($action, $ctrl_folder);
        $prefix = Str::contains($namespace, 'App')
            ? 'APP'
            : preg_replace('/[a-z\\\]/', '', $namespace);

        $name = Str::replace(
            ['\\', 'Controller', '@__invoke', '@'],
            ['', '', "_{$route->methods[0]}", '_'],
            Str::afterLast($action, $ctrl_folder)
        );

        return Str::upper("{$prefix}{$uri}_{$name}");
    }
}
