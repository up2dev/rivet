<?php

namespace Rivet\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Rivet\Data\Repositories\CRUD;
use Rivet\Exceptions\ClassResolutionException;
use Rivet\Services\ResponseService;

/**
 * Provides the CRUD actions on the repository found by naming convention
 * (Http\Controllers\XController => Data\Repositories\XRepository).
 */
abstract class BaseController extends Controller
{
    /**
     * Actions not limited to the current user's own rows.
     *
     * @var string[]
     */
    public static $AUTH_UNLIMITED = [];

    protected ResponseService $response;

    protected ?CRUD $repo = null;

    public function __construct(?CRUD $repo = null)
    {
        if (is_null($repo)) {
            $class = ns_search(static::class, 'repository', ['Http' => 'Data']);
            $repo = $class ? new $class : null;
        }

        $repo?->setAuthUnlimited(static::$AUTH_UNLIMITED);

        $this->repo = $repo;
    }

    public function list(Request $request): JsonResponse
    {
        return $this->respond($this->repo()->all());
    }

    public function show(int $uid, Request $request): JsonResponse
    {
        return $this->respond($this->repo()->read($uid));
    }

    public function add(Request $request): JsonResponse
    {
        return $this->respond($this->repo()->create($request->post()), 201);
    }

    public function massAdd(Request $request): JsonResponse
    {
        return $this->respond($this->repo()->massCreate($request->post()), 201);
    }

    public function edit(int $uid, Request $request): JsonResponse
    {
        return $this->respond($this->repo()->update($request->post(), $uid));
    }

    public function massEdit(Request $request): JsonResponse
    {
        return $this->respond($this->repo()->massUpdate($request->post()));
    }

    public function remove(int $uid, Request $request): JsonResponse
    {
        return $this->respond($this->repo()->delete($request->post(), $uid));
    }

    public function massRemove(Request $request): JsonResponse
    {
        return $this->respond($this->repo()->massDelete($request->post()));
    }

    /**
     * @throws ClassResolutionException If no repository matches the controller's name
     */
    protected function repo(): CRUD
    {
        return $this->repo
            ?? throw ClassResolutionException::forTarget(static::class, 'repository');
    }

    protected function respond(mixed $body, int $status = 200): JsonResponse
    {
        $this->setResponse($body, $status);

        return $this->response->format();
    }

    /**
     * Prepare the response: true stands for the repository's model, false
     * and null for a 404.
     */
    protected function setResponse(mixed $body, int $status = 200): void
    {
        if (is_bool($body)) {
            $body = $body ? $this->repo()->getModel() : null;
        }

        $this->response = new ResponseService($body, is_null($body) ? 404 : $status);

        if (is_null($body)) {
            $this->response->setMetaData('details', "{$this->getModelName()} not found");
        }
    }

    protected function getModelName(): string
    {
        return is_null($this->repo)
            ? 'Targeted data'
            : ucfirst(strtolower($this->repo->getModelClassName()));
    }
}
