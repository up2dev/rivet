<?php

namespace Rivet\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Rivet\Exceptions\ClassResolutionException;
use Rivet\Services\ResponseService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validates the body of POST, PUT and PATCH requests:
 * 'dataValidation:auth.user,rivet' uses Rivet\Data\Validators\Auth\UserValidator.
 */
class DataValidate
{
    public function handle(
        Request $request, Closure $next, string $validator, string $namespace = 'app'
    ): Response {
        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH'])) {
            return $next($request);
        }

        $class = ltrim(nsval($namespace).'\\Data\\Validators'.nsval($validator).'Validator', '\\');

        if (! class_exists($class)) {
            throw ClassResolutionException::forTarget($class, 'validator');
        }

        $validation = new $class($request->all(), (int) $request->route('uid'));

        return $validation->isValidated()
            ? $next($request)
            : new ResponseService($validation->getErrors(), 400)->format();
    }
}
