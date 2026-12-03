<?php

namespace App\Presentation\Bible;

use App\Models\BibleVersion;
use Illuminate\Support\Facades\DB;

/** Looks up a reference in a Bible version and returns projection slides. */
class BibleText
{
    /** @return list<array>|null  null when the reference can't be read or no verses are stored */
    public static function slidesFor(string $reference, BibleVersion $version, int $maxChars = 350): ?array
    {
        $segments = ReferenceParser::parse($reference);
        if (! $segments) {
            return null;
        }

        $slides = [];
        foreach ($segments as $s) {
            $rows = DB::table('bible_verses')
                ->where('bible_version_id', $version->id)
                ->where('book', $s['book'])
                ->where(fn ($q) => $q->where('chapter', '>', $s['c1'])
                    ->orWhere(fn ($q2) => $q2->where('chapter', $s['c1'])->where('verse', '>=', $s['v1'])))
                ->where(fn ($q) => $q->where('chapter', '<', $s['c2'])
                    ->orWhere(fn ($q2) => $q2->where('chapter', $s['c2'])->where('verse', '<=', $s['v2'])))
                ->orderBy('chapter')->orderBy('verse')
                ->get(['chapter', 'verse', 'text'])
                ->map(fn ($r) => (array) $r)
                ->all();

            foreach (self::chunk($rows, $maxChars) as $group) {
                $slides[] = self::slide($s['book'], $group, $version->abbreviation);
            }
        }

        return $slides ?: null;
    }

    /** Groups whole verses into slides of roughly $maxChars. A long verse gets a slide to itself. */
    public static function chunk(array $verses, int $maxChars): array
    {
        $groups = [];
        $cur = [];
        $len = 0;
        foreach ($verses as $v) {
            $l = mb_strlen($v['text']);
            if ($cur && $len + $l > $maxChars) {
                $groups[] = $cur;
                $cur = [];
                $len = 0;
            }
            $cur[] = $v;
            $len += $l;
        }
        if ($cur) {
            $groups[] = $cur;
        }

        return $groups;
    }

    public static function slide(int $book, array $group, string $abbreviation): array
    {
        $first = $group[0];
        $last = $group[array_key_last($group)];
        $label = self::formatRef($book, $first['chapter'], $first['verse'], $last['chapter'], $last['verse']);

        return [
            'kind' => 'text',
            'flow' => 'verses',
            'label' => $label,
            'ref' => $label . ' (' . $abbreviation . ')',
            'lines' => array_column($group, 'text'),
            'verses' => array_map(fn ($v) => [
                'n' => (int) $v['verse'], 'chapter' => (int) $v['chapter'], 'text' => $v['text'],
            ], $group),
        ];
    }

    public static function formatRef(int $book, int $c1, int $v1, int $c2, int $v2): string
    {
        $name = ReferenceParser::bookName($book);
        if ($c1 === $c2) {
            return $v1 === $v2 ? "{$name} {$c1}:{$v1}" : "{$name} {$c1}:{$v1}–{$v2}";
        }

        return "{$name} {$c1}:{$v1}–{$c2}:{$v2}";
    }
}