<?php

namespace App\Presentation;

use App\Models\BibleVersion;
use App\Models\MediaFile;
use App\Models\MediaGroup;
use App\Models\Prayer;
use App\Models\Service;
use App\Models\Song;
use App\Models\SongVersion;
use App\Presentation\Bible\BibleText;

class SlideBuilder
{
    public function __construct(
        protected int $songLines = 4,      // max lines per song slide
        protected int $prayerChars = 250,  // soft max characters per prayer slide
        protected int $verseChars = 350,   // soft max characters per Bible slide
        protected ?string $congregationStyle = null, // 'bold' or 'caps'; null reads the setting
    ) {}

    public function build(Service $service): array
    {
        $service->load(['series', 'setitems' => fn ($q) => $q->orderBy('sort_order')]);
        $setitems = $service->setitems;

        $songs = Song::whereIn('id', $setitems->where('content_type', 'song')->pluck('content_id'))
            ->get()->keyBy('id');
        $songVersions = SongVersion::whereIn('id', $setitems->pluck('song_version_id')->filter())
            ->get()->keyBy('id');
        $prayers = Prayer::whereIn('id', $setitems->where('content_type', 'prayer')->pluck('content_id'))
            ->get()->keyBy('id');
        $media = MediaFile::whereIn('id', $setitems->where('content_type', 'media')->pluck('content_id'))
            ->get()->keyBy('id');

        $groups = MediaGroup::with('items.file')
            ->whereIn('id', $setitems->where('content_type', 'mediagroup')->pluck('content_id'))
            ->get()->keyBy('id');

        $versions = BibleVersion::where('verse_count', '>', 0)->get()->keyBy('id');
        $default  = $versions->firstWhere('is_default', true) ?? $versions->first();

        $items = [];
        foreach ($setitems as $si) {
            $title     = $si->title ?: ucfirst((string) $si->content_type);
            $slides    = null;
            $slideshow = null;

            switch ($si->content_type) {
                case 'song':
                    if ($song = $songs->get($si->content_id)) {
                        $version = $songVersions->get($si->song_version_id);
                        if ($version && $version->song_id == $song->id) {
                            $song = $version->applyTo($song);
                        }
                        $title  = $song->title;
                        $slides = $this->songSlides($song);
                    }
                    break;

                case 'prayer':
                    if ($prayer = $prayers->get($si->content_id)) {
                        $title  = $prayer->title;
                        $slides = $this->prayerSlides($prayer);
                    }
                    break;

                case 'media':
                    $file = $media->get($si->content_id);
                    if ($file && ! $file->hash) {
                        $file->save();      // recalculates type, size and checksum from the stored file
                        $file->refresh();
                    }
                    if ($file && $file->hash) {
                        $title  = $file->title;
                        $slides = $this->mediaSlides($file);
                    }
                    break;

                case 'mediagroup': // several images; optionally a timed slideshow
                    if ($group = $groups->get($si->content_id)) {
                        $title  = $group->title;
                        $slides = $this->groupSlides($group);
                        if ($slides && $group->slideshow) {
                            $slideshow = [
                                'interval' => max(1, (int) $group->interval_seconds),
                                'loop'     => (bool) $group->loop,
                            ];
                        }
                    }
                    break;

                case 'bible':   // title holds the reference, content_id the version
                    $title  = trim((string) $si->title);
                    $slides = $this->bibleSlides($title, $versions->get($si->content_id) ?? $default);
                    break;
            }

            // Anything we can't turn into slides becomes a simple title slide.
            $slides ??= [[
                'kind'  => 'title',
                'label' => $title,
                'lines' => array_values(array_filter([$title, $si->subtitle])),
            ]];

            foreach ($slides as $n => &$slide) {
                $slide['id'] = "{$si->id}-{$n}";
            }
            unset($slide);

            $item = [
                'id'       => $si->id,
                'type'     => $si->content_type ?: 'other',
                'title'    => $title,
                'subtitle' => $si->subtitle,
                'source' => ['type' => $si->content_type, 'id' => $si->content_id, 'version' => $si->song_version_id],
                'slides'   => $slides,
            ];
            if ($slideshow) {
                $item['slideshow'] = $slideshow;
            }
            $items[] = $item;
        }

        return [
            'version'      => 1,
            'generated_at' => now()->toIso8601String(),
            'hash'         => sha1(json_encode($items)),
            'service'      => [
                'id'      => $service->id,
                'date'    => substr((string) $service->servicedate, 0, 10),
                'time'    => $service->servicetime,
                'series'  => $service->series?->series,
                'reading' => $service->reading,
            ],
            'items' => $items,
        ];
    }

    // ── Editor previews ──────────────────────────────────────────────────

    public function previewSong(?string $title, ?string $lyrics, ?string $verseorder): array
    {
        $song = (new Song)->forceFill([
            'title'      => (string) $title,
            'lyrics'     => (string) $lyrics,
            'verseorder' => (string) $verseorder,
        ]);

        $sections = array_map('strval', array_keys($this->songSections((string) $lyrics)));
        $order = preg_split('/\s+/', trim((string) $verseorder), -1, PREG_SPLIT_NO_EMPTY);

        return [
            'slides'  => $this->songSlides($song),
            'unknown' => array_values(array_unique(array_diff($order, $sections))),
            'unused'  => array_intersect($order, $sections)
                ? array_values(array_diff($sections, $order))
                : [],
        ];
    }

    public function previewPrayer(?string $title, ?string $html): array
    {
        $prayer = (new Prayer)->forceFill(['title' => (string) $title, 'words' => (string) $html]);

        return ['slides' => $this->prayerSlides($prayer)];
    }

    // ── Media ────────────────────────────────────────────────────────────

    protected function mediaSlides(MediaFile $file): array
    {
        return [[
            'kind'  => 'media',
            'label' => $file->title,
            'lines' => [],
            'media' => [
                'id'   => $file->id,
                'type' => $file->type,
                'mime' => $file->mime,
                'ext'  => $file->ext,
                'hash' => $file->hash,
                'size' => $file->size,
                // relative, so the local app joins it to whatever address it uses for Connexion
                'path' => route('presentation.media', $file->id, false),
                'loop' => (bool) $file->loop,
            ],
        ]];
    }

    /** One slide per image, in the group's order. Null if the group has no usable images. */
    protected function groupSlides(MediaGroup $group): ?array
    {
        $slides = [];
        foreach ($group->items as $row) {
            $file = $row->file;
            if (! $file) {
                continue;
            }
            if (! $file->hash) {
                $file->save();      // recalculates the checksum from the stored file
                $file->refresh();
            }
            if ($file->hash) {
                array_push($slides, ...$this->mediaSlides($file));
            }
        }

        return $slides ?: null;
    }

    // ── Bible ────────────────────────────────────────────────────────────

    protected function bibleSlides(string $reference, ?BibleVersion $version): ?array
    {
        if ($reference === '' || ! $version) {
            return null;
        }

        return BibleText::slidesFor($reference, $version, $this->verseChars);
    }

    // ── Songs ────────────────────────────────────────────────────────────

    protected function songSlides(Song $song): array
    {
        $sections = $this->songSections((string) $song->lyrics);

        $order = preg_split('/\s+/', trim((string) $song->verseorder), -1, PREG_SPLIT_NO_EMPTY);
        $order = array_values(array_filter($order, fn ($k) => isset($sections[$k])));
        if (! $order) {
            $order = array_keys($sections);
        }

        $slides = [];
        foreach ($order as $key) {
            foreach ($this->chunkSection($sections[$key]) as $lines) {
                $parts = array_map(fn ($line) => explode("\x04", $line), $lines);
                $original = array_column($parts, 0);
                $translations = array_map(
                    fn ($p) => implode("\n", array_map(fn ($t) => $this->stripChords($t), array_slice($p, 1))),
                    $parts
                );

                $slide = [
                    'kind'   => 'text',
                    'flow'   => 'lines',
                    'label'  => $this->label($key),
                    'lines'  => array_map(fn ($line) => $this->stripChords($line), $original),
                    'chords' => array_map('trim', $original), // [chords] left in, for the musicians' screen
                ];
                if (implode('', $translations) !== '') {
                    $slide['translations'] = $translations; // one per line, '' if none
                }
                $slides[] = $slide;
            }
        }

        return $slides ?: [['kind' => 'title', 'label' => $song->title, 'lines' => [$song->title]]];
    }

    /** Parses "{V1}" section markers. Chords are kept; see stripChords(). */
    protected function songSections(string $lyrics): array
    {
        $sections = [];
        $key = null;

        foreach (preg_split('/\R/', $lyrics) as $line) {
            if (preg_match('/^\s*\{([^}]+)\}(.*)$/', $line, $m)) {
                $key = trim($m[1]);
                $sections[$key] ??= [];
                $line = $m[2];           // text after the marker, if any
                if (trim($line) === '') {
                    continue;
                }
            }
            $key ??= 'V1';
            $sections[$key] ??= [];
            $line = trim($line);

            // "> text" translates the line above. It travels with that line, so it
            // never counts towards the line limit or lands on a different slide.
            if (str_starts_with($line, '>')) {
                $line = trim(substr($line, 1));
                $last = array_key_last($sections[$key]);
                $above = $last === null ? '' : $sections[$key][$last];
                if (trim(str_replace('||', '', $above)) !== '') {
                    // A "||" at the end of the line above belongs after the translation.
                    $break = str_ends_with($above, '||') ? '||' : '';
                    $above = $break ? rtrim(substr($above, 0, -2)) : $above;
                    $sections[$key][$last] = $above . "\x04" . $line . $break;
                    continue;
                }
            }
            $sections[$key][] = $line;
        }

        return $sections;
    }

    protected function stripChords(string $line): string
    {
        return trim(preg_replace('/\[[^\]]*\]/', '', $line));
    }

    /**
     * Blank lines and "||" force a new slide ("||" is never shown). If a section
     * uses "||", the author has chosen the breaks, so no automatic splitting is
     * done there: the presenter simply shrinks the text to fit. Sections without
     * it are split automatically into balanced chunks.
     */
    protected function chunkSection(array $lines): array
    {
        $manual = false;
        $groups = [[]];
        foreach ($lines as $line) {
            if (str_contains($line, '||')) {
                $manual = true;
                foreach (explode('||', $line) as $i => $part) {
                    if ($i > 0) {
                        $groups[] = [];                      // the slide break
                    }
                    $part = trim($part);
                    if ($this->stripChords($part) !== '') {
                        $groups[array_key_last($groups)][] = $part;
                    }
                }
            } elseif ($this->stripChords($line) === '') {
                $groups[] = [];
            } else {
                $groups[array_key_last($groups)][] = $line;
            }
        }

        $groups = array_values(array_filter($groups));
        if ($manual) {
            return $groups;
        }

        $chunks = [];
        foreach ($groups as $group) {
            $n     = count($group);
            $parts = (int) ceil($n / $this->songLines);
            $base  = intdiv($n, $parts);
            $extra = $n % $parts;
            $offset = 0;
            for ($i = 0; $i < $parts; $i++) {
                $len = $base + ($i < $extra ? 1 : 0);
                $chunks[] = array_slice($group, $offset, $len);
                $offset += $len;
            }
        }

        return $chunks;
    }

    protected function label(string $key): string
    {
        $names = ['V' => 'Verse', 'C' => 'Chorus', 'P' => 'Pre-chorus', 'B' => 'Bridge', 'T' => 'Tag'];
        $type  = $names[strtoupper($key[0] ?? '')] ?? null;

        return $type ? trim($type . ' ' . substr($key, 1)) : $key;
    }

    // ── Prayers ──────────────────────────────────────────────────────────

    protected function prayerSlides(Prayer $prayer): array
    {
        $html = preg_replace(['#</p>#i', '#<br\s*/?>#i'], ["\n\n", "\n"], (string) $prayer->words);
        // Remember bold (the whole congregation reads it) as \x02 ... \x03 while the tags are stripped.
        $html = preg_replace(['#<(strong|b)(\s[^>]*)?>#i', '#</(strong|b)>#i'], ["\x02", "\x03"], $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);

        // Close and reopen bold around any break inside it, so every paragraph is complete.
        $text = preg_replace_callback(
            '/\x02([^\x03]*)\x03/u',
            fn ($m) => "\x02" . preg_replace('/\|\||\n\s*\n/u', "\x03$0\x02", $m[1]) . "\x03",
            $text
        );

        // Keep spaces and line ends outside the markers, so they can be trimmed.
        $text = preg_replace(['/(\s+)\x03/u', '/\x02(\s+)/u'], ["\x03$1", "$1\x02"], $text);

        $paragraphs = fn (string $block) => array_values(array_filter(
            array_map(
                fn ($p) => trim(preg_replace('/[ \t]+/', ' ', $p)),
                preg_split('/\n\s*\n/u', $block)
            ),
            fn ($p) => trim(str_replace(["\x02", "\x03"], '', $p)) !== ''
        ));

        if (str_contains($text, '||')) {
            // The author has chosen the breaks, so only those apply (as in songs).
            $slides = array_values(array_filter(array_map($paragraphs, explode('||', $text))));
        } else {
            // group paragraphs into slides up to the character limit
            $slides = [];
            $current = [];
            $len = 0;
            foreach ($paragraphs($text) as $p) {
                if ($current && $len + strlen(str_replace(["\x02", "\x03"], '', $p)) > $this->prayerChars) {
                    $slides[] = $current;
                    $current = [];
                    $len = 0;
                }
                $current[] = $p;
                $len += strlen(str_replace(["\x02", "\x03"], '', $p));
            }
            if ($current) {
                $slides[] = $current;
            }
        }

        $style = $this->congregationStyle ?? setting('presentation_congregation_style', 'bold');
        $caps = strtolower(trim((string) $style)) === 'caps';

        $out = array_map(function ($paragraphs) use ($prayer, $caps) {
            $runs = array_map(fn ($p) => $this->runs($p, $caps), $paragraphs);
            $slide = [
                'kind'  => 'text',
                'flow'  => 'paragraphs',   // each entry is a paragraph, not a line
                'label' => $prayer->title,
                'lines' => array_map(fn ($r) => implode('', array_column($r, 'text')), $runs),
            ];
            if (! $caps) {
                $slide['runs'] = $runs; // which parts of each paragraph are bold
            }

            return $slide;
        }, $slides);

        return $out ?: [['kind' => 'title', 'label' => $prayer->title, 'lines' => [$prayer->title]]];
    }

    /** Splits a marked paragraph into plain and bold pieces, upper-casing bold ones if asked. */
    protected function runs(string $paragraph, bool $caps): array
    {
        $runs = [];
        $bold = false;
        foreach (preg_split('/([\x02\x03])/', $paragraph, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $piece) {
            if ($piece === "\x02" || $piece === "\x03") {
                $bold = $piece === "\x02";
                continue;
            }
            $runs[] = ['text' => $bold && $caps ? mb_strtoupper($piece) : $piece, 'bold' => $bold];
        }

        return $runs;
    }
}