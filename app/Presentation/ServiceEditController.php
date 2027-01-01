<?php

namespace App\Presentation;

use App\Models\BibleVersion;
use App\Models\MediaFile;
use App\Models\MediaGroup;
use App\Models\Prayer;
use App\Models\Service;
use App\Models\Setitem;
use App\Models\Song;
use App\Presentation\Bible\BibleText;
use App\Presentation\Bible\ReferenceParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lets the local presenter app add, move and remove set items in a service.
 * Uses its own token (presentation_write_token), separate from the read-only one.
 */
class ServiceEditController
{
    private const LIMIT = 25;

    /** GET /search?type=song|prayer|media|mediagroup|bibleversion&q= */
    public function search(Request $request)
    {
        $this->authorise($request);

        $q = trim((string) $request->query('q'));
        $like = '%' . addcslashes($q, '%_\\') . '%';

        $rows = match ((string) $request->query('type')) {
            'song' => Song::query()
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                    ->where('title', 'like', $like)->orWhere('author', 'like', $like)->orWhere('firstline', 'like', $like)))
                ->orderBy('title')->limit(self::LIMIT)->get()
                ->map(fn ($s) => ['id' => $s->id, 'title' => $s->title, 'subtitle' => $s->author ?: $s->firstline]),
            'prayer' => Prayer::query()
                ->when($q !== '', fn ($w) => $w->where('title', 'like', $like))
                ->orderBy('title')->limit(self::LIMIT)->get()
                ->map(fn ($p) => ['id' => $p->id, 'title' => $p->title, 'subtitle' => null]),
            'media' => MediaFile::query()
                ->when($q !== '', fn ($w) => $w->where('title', 'like', $like))
                ->orderBy('title')->limit(self::LIMIT)->get()
                ->map(fn ($m) => ['id' => $m->id, 'title' => $m->title, 'subtitle' => $m->type]),
            'mediagroup' => MediaGroup::query()->withCount('items')
                ->when($q !== '', fn ($w) => $w->where('title', 'like', $like))
                ->orderBy('title')->limit(self::LIMIT)->get()
                ->map(fn ($g) => ['id' => $g->id, 'title' => $g->title, 'subtitle' => $g->items_count . ' item(s)']),
            'bibleversion' => BibleVersion::where('verse_count', '>', 0)->orderBy('abbreviation')->get()
                ->map(fn ($v) => ['id' => $v->id, 'title' => $v->abbreviation, 'subtitle' => $v->name, 'default' => (bool) $v->is_default]),
            default => abort(422, 'Unknown type'),
        };

        return response()->json(['results' => $rows->values()]);
    }

    /** GET /bible/check?ref=John 3:16-21&version=ID : is it readable, and what does it start with? */
    public function bibleCheck(Request $request)
    {
        $this->authorise($request);

        $ref = trim((string) $request->query('ref'));
        $version = BibleVersion::where('verse_count', '>', 0)->find((int) $request->query('version'));

        if (! $version) {
            return response()->json(['ok' => false, 'message' => 'Choose a Bible version that has its text imported']);
        }
        if ($ref === '' || ! ReferenceParser::parse($ref)) {
            return response()->json(['ok' => false, 'message' => "Couldn't read that reference. Try something like John 3:16-21"]);
        }
        $slides = BibleText::slidesFor($ref, $version);
        if (! $slides) {
            return response()->json(['ok' => false, 'message' => "That passage isn't in {$version->abbreviation}"]);
        }

        $first = $slides[0];
        $text = ! empty($first['verses'])
            ? collect($first['verses'])->map(fn ($v) => $v['n'] . ' ' . $v['text'])->implode(' ')
            : implode(' ', $first['lines'] ?? []);

        return response()->json([
            'ok'      => true,
            'label'   => $first['label'],
            'slides'  => count($slides),
            'preview' => Str::limit($text, 240),
        ]);
    }

    /** POST /services/{service}/items  {type, content_id, title?, after?}  after: item id, 0 = start, -1 = end */
    public function store(Request $request, Service $service)
    {
        $this->authorise($request);

        $data = $request->validate([
            'type'       => 'required|in:song,prayer,media,mediagroup,bible',
            'content_id' => 'required|integer',
            'title'      => 'nullable|string|max:191',
            'after'      => 'nullable|integer',
        ]);
        $id = (int) $data['content_id'];
        $title = null;
        $subtitle = null;

        switch ($data['type']) {
            case 'song':
                $subtitle = (Song::find($id) ?? abort(422, 'That song no longer exists'))->firstline;
                break;
            case 'prayer':
                Prayer::find($id) ?? abort(422, 'That prayer no longer exists');
                break;
            case 'media':
                MediaFile::find($id) ?? abort(422, 'That media file no longer exists');
                break;
            case 'mediagroup':
                MediaGroup::find($id) ?? abort(422, 'That media group no longer exists');
                break;
            case 'bible':
                $version = BibleVersion::where('verse_count', '>', 0)->find($id) ?? abort(422, 'That Bible version has no text');
                $title = trim((string) ($data['title'] ?? ''));
                abort_unless($title !== '' && ReferenceParser::parse($title) && BibleText::slidesFor($title, $version), 422, "Couldn't read that Bible passage");
                break;
        }

        $item = DB::transaction(function () use ($service, $data, $id, $title, $subtitle) {
            $this->lock($service->id);

            $item = Setitem::create([
                'service_id'   => $service->id,
                'content_type' => $data['type'],
                'content_id'   => $id,
                'title'        => $title,
                'subtitle'     => $subtitle,
                'sort_order'   => Setitem::where('service_id', $service->id)->count(),
            ]);
            $this->place($service->id, $item->id, (int) ($data['after'] ?? -1));

            return $item;
        });

        return response()->json(['ok' => true, 'id' => $item->id]);
    }

    /** POST /services/{service}/items/{item}/move  {after}  after: the item it should follow, 0 = first */
    public function move(Request $request, Service $service, int $item)
    {
        $this->authorise($request);

        $after = (int) $request->validate(['after' => 'required|integer|min:0'])['after'];
        abort_if($after === $item, 422, 'An item cannot follow itself');
        abort_if($after > 0 && ! Setitem::where('service_id', $service->id)->whereKey($after)->exists(), 422, 'That position no longer exists');
        Setitem::where('service_id', $service->id)->findOrFail($item);

        DB::transaction(function () use ($service, $item, $after) {
            $this->lock($service->id);
            $this->place($service->id, $item, $after);
        });

        return response()->json(['ok' => true, 'id' => $item]);
    }

    /** DELETE /services/{service}/items/{item} */
    public function destroy(Request $request, Service $service, int $item)
    {
        $this->authorise($request);

        $setitem = Setitem::where('service_id', $service->id)->findOrFail($item);

        DB::transaction(function () use ($service, $setitem) {
            $this->lock($service->id);
            $setitem->delete();
            $this->renumber($service->id);
        });

        return response()->json(['ok' => true, 'id' => $item]);
    }

    // ── ordering ─────────────────────────────────────────────────────────

    /** Serialises concurrent edits of one service. */
    private function lock(int $serviceId): void
    {
        Setitem::where('service_id', $serviceId)->lockForUpdate()->get(['id']);
    }

    private function ids(int $serviceId, ?int $except = null): array
    {
        return Setitem::where('service_id', $serviceId)
            ->when($except, fn ($q) => $q->where('id', '!=', $except))
            ->orderBy('sort_order')->orderBy('id')->pluck('id')
            ->map(fn ($v) => (int) $v)->all();
    }

    private function save(array $ids): void
    {
        foreach ($ids as $i => $id) {
            Setitem::whereKey($id)->update(['sort_order' => $i]);
        }
    }

    /** Puts an item after another (0 = at the start, -1 = at the end) and renumbers the service. */
    private function place(int $serviceId, int $itemId, int $after): void
    {
        $ids = $this->ids($serviceId, $itemId);

        if ($after === 0) {
            array_unshift($ids, $itemId);
        } elseif ($after > 0 && ($pos = array_search($after, $ids, true)) !== false) {
            array_splice($ids, $pos + 1, 0, [$itemId]);
        } else {
            $ids[] = $itemId;
        }

        $this->save($ids);
    }

    private function renumber(int $serviceId): void
    {
        $this->save($this->ids($serviceId));
    }

    private function authorise(Request $request): void
    {
        abort_unless(setting('presentation_module'), 404);

        $token = (string) setting('presentation_write_token');
        abort_unless($token !== '' && hash_equals($token, (string) $request->bearerToken()), 401);
    }
}
