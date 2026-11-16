<?php

namespace App\Http\Controllers;

use App\Models\Upload;
use App\Services\PortalFiles;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UploadController extends Controller
{
    public function show(Upload $upload, PortalFiles $files): StreamedResponse
    {
        Gate::authorize('view', $upload);

        return $files->download($upload);
    }
}
