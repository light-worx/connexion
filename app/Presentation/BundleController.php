<?php

namespace App\Presentation;

use App\Models\MediaFile;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BundleController
{
    public function show(Request $request, Service $service, SlideBuilder $builder)
    {
        $this->authorise($request);

        return response()->json($builder->build($service));
    }

    /** Streams a media file. Range requests work, so videos can seek. */
    public function media(Request $request, MediaFile $media)
    {
        $this->authorise($request);

        $path = Storage::disk('local')->path($media->file);
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type'  => $media->mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /** Logged-in operators (browser) or the local app (bearer token). */
    private function authorise(Request $request): void
    {
        abort_unless(setting('presentation_module'), 404);

        $token = (string) setting('presentation_token');
        $ok = $request->user()
            || ($token !== '' && hash_equals($token, (string) $request->bearerToken()));
        abort_unless($ok, 401);
    }
}