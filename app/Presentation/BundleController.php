<?php

namespace App\Presentation;

use App\Models\MediaFile;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BundleController
{
    public function show(Request $request, Service $service, SlideBuilder $builder)
    {
        $this->authorise($request);

        return response()->json($builder->build($service));
    }

    /**
     * Services between two dates (default: just today), for the local app to find
     * what to load by itself. With hashes=1 each entry carries its bundle hash, so
     * the app can tell cheaply whether a service has changed since it last synced.
     * The app sends its own date: the server's clock may be in another time zone.
     */
    public function index(Request $request, SlideBuilder $builder)
    {
        $this->authorise($request);

        $from = $this->day($request->query('from')) ?? now()->toDateString();
        $to   = $this->day($request->query('to')) ?? $from;
        abort_if($to < $from || Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 92, 422);

        $withHash = $request->boolean('hashes');

        $services = Service::with('series')->withCount('setitems')
            ->whereDate('servicedate', '>=', $from)
            ->whereDate('servicedate', '<=', $to)
            ->orderBy('servicedate')->orderBy('servicetime')
            ->get();

        return response()->json([
            'version'  => 1,
            'services' => $services->map(function (Service $s) use ($builder, $withHash) {
                $hash = null;
                if ($withHash) {
                    try {
                        $hash = $builder->build($s)['hash'];
                    } catch (\Throwable $e) {
                        report($e); // the app will try the full bundle and show the problem
                    }
                }

                return [
                    'id'      => $s->id,
                    'date'    => substr((string) $s->servicedate, 0, 10),
                    'time'    => $s->servicetime,
                    'series'  => $s->series?->series,
                    'reading' => $s->reading,
                    'items'   => $s->setitems_count,
                    'hash'    => $hash,
                ];
            })->values(),
        ]);
    }

    private function day(?string $value): ?string
    {
        if (! $value || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $value;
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