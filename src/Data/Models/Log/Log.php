<?php

namespace Rivet\Data\Models\Log;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use MongoDB\Laravel\Eloquent\Model as MongoModel;

/**
 * Journal of the model events and outgoing HTTP requests, stored in MongoDB.
 */
class Log extends MongoModel
{
    public const UPDATED_AT = null;

    protected $connection = 'mongodb';

    protected $fillable = ['process', 'source', 'code', 'data', 'created_at'];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes + [
            'process' => config('logs.process'),
            'source' => Str::of(config('app.name'))->ascii()->upper()->replace(' ', '-').'-API',
        ]);
    }

    protected function data(): Attribute
    {
        return Attribute::set(fn (Model|Request|Response|array|string $value) => ['data' => [
            ...$this->describe($value),
            'is_authenticated' => auth()->check(),
            ...(auth()->check() ? ['user_id' => auth()->id()] : []),
        ]]);
    }

    private function describe(Model|Request|Response|array|string $value): array
    {
        return match (true) {
            $value instanceof Model => $this->describeModel($value),
            $value instanceof Request => $this->describeRequest($value),
            $value instanceof Response => $this->describeResponse($value),
            is_string($value) => json_decode($value, true),
            default => $value,
        };
    }

    private function describeModel(Model $model): array
    {
        return [
            'uid' => $model->log_uid,
            'table' => $model->getTable(),
            'model' => $model::class,
            'original' => $model->getRawOriginal(),
            'attributes' => $model->getAttributes(),
        ];
    }

    private function describeRequest(Request $request): array
    {
        $psr_request = $request->toPsrRequest();
        $uri = $psr_request->getUri();

        return [
            'method' => $psr_request->getMethod(),
            'protocol' => "{$uri->getScheme()}:{$psr_request->getProtocolVersion()}",
            'host' => $uri->getHost(),
            'port' => $uri->getPort(),
            'path' => $uri->getPath(),
            'query_string' => $uri->getQuery(),
            'anchor' => $uri->getFragment(),
            'headers' => $psr_request->getHeaders(),
            'body' => $request->data(),
        ];
    }

    private function describeResponse(Response $response): array
    {
        return [
            'status' => $response->status(),
            'reason' => $response->reason(),
            'headers' => $response->headers(),
            'body' => $response->json() ?? e($response->body()),
        ];
    }
}
