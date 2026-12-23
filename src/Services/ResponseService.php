<?php

namespace Rivet\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Builds the {meta, data} envelope shared by every endpoint.
 */
class ResponseService
{
    protected int $status;

    protected array $headers = [];

    protected mixed $body;

    protected array $metadata;

    /**
     * @param  mixed  $body  The data or, for an error, a message or an array of field errors
     */
    public function __construct(mixed $body, int $status = 200)
    {
        $is_success = $status >= 200 && $status < 300;

        $this->status = $status;
        $this->metadata = [
            'success' => $is_success,
            'status' => $status,
            'message' => trans("rivet::status.{$status}"),
        ];

        if ($body instanceof Paginator) {
            $this->metadata['pagination'] = $this->describePagination($body);
            $body = Collection::make($body->items());
        } elseif ($body instanceof Collection) {
            $this->metadata['count'] = $body->count();
        }

        $this->body = $is_success ? $body : [
            'error' => is_string($body) ? $body : '',
            'fields' => is_array($body) ? $body : [],
        ];
    }

    public function setMetaData(string $key, mixed $value): static
    {
        $this->metadata[$key] = $value;

        return $this;
    }

    public function setHeader(string $key, string $value): static
    {
        $this->headers[$key] = $value;

        return $this;
    }

    /**
     * Build the response expected by the Accept header: JSON, or the file
     * whose path is the body for 'application/octet-stream'.
     *
     * @param  array<string, string>  $headers
     */
    public function format(array $headers = []): JsonResponse|BinaryFileResponse
    {
        $this->headers = array_merge($this->headers, $headers);
        $this->metadata = array_merge($this->metadata, [
            'date' => now('UTC')->format('Y-m-d H:i:s.u'),
            'duration' => microtime(true) - $_SERVER['REQUEST_TIME_FLOAT'],
            'sql_duration' => array_sum(array_column(DB::getQueryLog(), 'time')) / 1000,
        ]);

        if (! $this->metadata['success']) {
            return $this->toJson();
        }

        return match (Request::prefers(['application/json', 'application/octet-stream'])) {
            'application/json' => $this->toJson(),
            'application/octet-stream' => new BinaryFileResponse(
                $this->body, $this->status, $this->headers
            ),
            default => new self('Accept header required', 400)->format(),
        };
    }

    private function toJson(): JsonResponse
    {
        return response()->json(
            ['meta' => $this->metadata, 'data' => $this->body], $this->status, $this->headers
        );
    }

    private function describePagination(Paginator $paginator): array
    {
        return [
            'page' => $paginator->currentPage(),
            'last' => $paginator->lastPage(),
            'url' => $paginator->url($paginator->currentPage()),
            'first_url' => $paginator->url(1),
            'last_url' => $paginator->url($paginator->lastPage()),
            'previous_url' => $paginator->previousPageUrl(),
            'next_url' => $paginator->nextPageUrl(),
            'count_over' => $paginator->total(),
            'count' => $paginator->count(),
            'limit' => $paginator->perPage(),
        ];
    }
}
