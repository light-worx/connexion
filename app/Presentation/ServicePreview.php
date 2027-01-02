<?php

namespace App\Presentation;

use App\Filament\Clusters\Worship\Resources\Prayers\PrayerResource;
use App\Filament\Clusters\Worship\Resources\Songs\SongResource;
use App\Models\Service;
use App\Models\Song;
use App\Models\SongVersion;

/** The presenter's slides for a whole service, with anything worth checking. */
class ServicePreview
{
    public function __construct(private SlideBuilder $builder) {}

    /** @return list<array{id:int,title:string,editUrl:?string,problems:list<string>,preview:array}> */
    public function build(Service $service): array
    {
        $bundle = $this->builder->build($service->fresh());
        $items = collect($bundle['items']);

        $songs = Song::whereIn('id', $items->where('type', 'song')->pluck('source.id'))
            ->get()->keyBy('id');

        return $items->map(function (array $item) use ($songs) {
            $type = $item['type'];
            $id = $item['source']['id'];
            $problems = [];
            $unknown = $unused = [];
            $editUrl = null;
            $title = $item['title'];

            // SlideBuilder falls back to a single title slide when it has no content to show.
            $fellBack = $item['slides'][0]['kind'] === 'title'
                && in_array($type, ['song', 'prayer', 'bible', 'reading', 'media', 'mediagroup']);

            if ($fellBack) {
                $problems[] = 'Only a title slide will show. Check that content is chosen and not empty.';
            }

            if ($type === 'song' && $song = $songs->get($id)) {
                if ($version = SongVersion::where('song_id', $id)->find($item['source']['version'])) {
                    $song = $version->applyTo($song);
                    $title .= " ({$version->name})";
                }

                $check = $this->builder->previewSong($song->title, $song->lyrics, $song->verseorder);
                ['unknown' => $unknown, 'unused' => $unused] = $check;
                $editUrl = SongResource::getUrl('edit', ['record' => $id]);

                if ($unknown || $unused) {
                    $problems[] = 'Check the verse order.';
                }
            }

            if ($type === 'prayer' && $id && ! $fellBack) {
                $editUrl = PrayerResource::getUrl('edit', ['record' => $id]);
            }

            // Absolute media links, so they also work when the site is in a subfolder.
            $slides = array_map(function (array $slide) {
                if (isset($slide['media'])) {
                    $slide['media']['path'] = route('presentation.media', $slide['media']['id']);
                }

                return $slide;
            }, $item['slides']);

            return [
                'id' => $item['id'],
                'title' => $title,
                'editUrl' => $editUrl,
                'problems' => $problems,
                'preview' => ['slides' => $slides, 'unknown' => array_values($unknown), 'unused' => array_values($unused)],
            ];
        })->all();
    }
}