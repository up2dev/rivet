<?php

namespace Rivet\Http\Controllers\Storage;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Rivet\Data\Models\Storage\File;
use Rivet\Http\Controllers\BaseController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FileController extends BaseController
{
    /**
     * Receive a chunk of a file ('meta', 'order', 'chunk'), and create the
     * file with the last one.
     */
    public function upload(Request $request): JsonResponse
    {
        $meta = $request->input('meta');
        $received = File::chunk(
            $meta['name'], (int) $request->input('order'), $request->file('chunk')
        );

        if ($received < (int) $meta['length']) {
            return $this->respond(trans('rivet::storage.up_progress'));
        }

        return $this->respond($this->repo()->create([
            ...File::build($meta['name'], (int) $meta['length']),
            'media_uid' => $meta['media_uid'],
            'extension' => $meta['extension'],
        ]), 201);
    }

    /**
     * Show or download a file. Images accept 'width', 'height', 'croped' and
     * 'quality'.
     *
     * @param  string  $action  'show' or 'down'
     */
    public function stream(
        string $token, string $action, Request $request
    ): BinaryFileResponse|JsonResponse {
        $file = File::firstWhere('token', $token);

        if (is_null($file)) {
            return $this->respond(null);
        }

        foreach (['width', 'height'] as $dimension) {
            if (! $request->filled($dimension)) {
                continue;
            }

            $value = $request->integer($dimension);
            $min = $file->media->{"min_{$dimension}"} ?? 1;
            $max = $file->media->{"max_{$dimension}"} ?? $value;

            if ($value < $min || $value > $max) {
                return $this->respond(trans("rivet::storage.wrong_{$dimension}"), 400);
            }

            $file->{'set'.ucfirst($dimension)}($value);
        }

        $file->setIsCroped($request->boolean('croped', true));
        $file->setQuality(min(100, max(1, $request->integer('quality', 95))));

        $path = $file->variation_absolute_path;

        return $action === 'down'
            ? response()->download($path, "{$file->name}.{$file->extension}")
            : response()->file($path);
    }
}
