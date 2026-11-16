<?php

namespace App\Services;

use App\Models\Upload;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PortalFiles
{
    /** @param array<int, UploadedFile> $files
     * @return array<int, Upload> */
    public function store(Model $parent, array $files): array
    {
        $uploads = [];
        try {
            foreach ($files as $file) {
                $path = $file->store('owner-portal/'.class_basename($parent).'/'.$parent->getKey(), 'local');
                try {
                    $uploads[] = $parent->uploads()->create(['file_name' => basename($file->getClientOriginalName()), 'file_extension' => $file->getMimeType(), 'url' => $path, 'title' => basename($file->getClientOriginalName())]);
                } catch (Throwable $exception) {
                    Storage::disk('local')->delete($path);
                    throw $exception;
                }
            }
        } catch (Throwable $exception) {
            $this->discard($uploads);
            throw $exception;
        }

        return $uploads;
    }

    /** @param iterable<Upload> $uploads */
    public function discard(iterable $uploads): void
    {
        foreach ($uploads as $upload) {
            Storage::disk('local')->delete($upload->url);
        }
    }

    public function download(Upload $upload): StreamedResponse
    {
        $path = $upload->url;
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            $admin = parse_url((string) config('owner-portal.admin_url'), PHP_URL_HOST);
            abort_unless(parse_url($path, PHP_URL_HOST) === $admin, 404);
            $urlPath = parse_url($path, PHP_URL_PATH);
            abort_unless(is_string($urlPath) && str_starts_with($urlPath, '/storage/'), 404);
            $path = 'public/'.substr($urlPath, 9);
        }
        abort_unless(is_string($path) && ! str_contains($path, '..') && ! str_contains($path, '\\') && ! str_starts_with($path, '/') && (str_starts_with($path, 'owner-portal/') || str_starts_with($path, 'public/')), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $upload->file_name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
