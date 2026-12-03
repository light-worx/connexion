<?php

namespace App\Presentation\Bible;

/**
 * Turns "John 1:1-10", "1 Cor 13", "Ps 23:1-3, 5; Rom 8:28-39" or "Matthew 5-7"
 * into ranges of verses. Pure PHP: no database, easy to test.
 *
 * A range is ['book' => 1..66, 'c1' => int, 'v1' => int, 'c2' => int, 'v2' => int].
 * Whole chapters use v1 = 1 and v2 = 999.
 */
class ReferenceParser
{
    public const END = 999;

    /** book number => [display name, aliases]. Numbered books list aliases without the number. */
    private const BOOKS = [
        1 => ['Genesis', 'gen ge gn'],
        2 => ['Exodus', 'exod exo ex'],
        3 => ['Leviticus', 'lev le lv'],
        4 => ['Numbers', 'num nu nm nb'],
        5 => ['Deuteronomy', 'deut dt de'],
        6 => ['Joshua', 'josh jos jsh'],
        7 => ['Judges', 'judg jdg jg jdgs'],
        8 => ['Ruth', 'rut ru rth'],
        9 => ['1 Samuel', 'sam sa sm s'],
        10 => ['2 Samuel', 'sam sa sm s'],
        11 => ['1 Kings', 'kgs ki k kin'],
        12 => ['2 Kings', 'kgs ki k kin'],
        13 => ['1 Chronicles', 'chron chr ch'],
        14 => ['2 Chronicles', 'chron chr ch'],
        15 => ['Ezra', 'ezr'],
        16 => ['Nehemiah', 'neh ne'],
        17 => ['Esther', 'esth est'],
        18 => ['Job', 'jb'],
        19 => ['Psalms', 'ps psa psalm pss psm pslm'],
        20 => ['Proverbs', 'prov pro prv pr'],
        21 => ['Ecclesiastes', 'eccles eccl ecc ec qoh'],
        22 => ['Song of Solomon', 'song sos sng songofsongs canticles cant sol'],
        23 => ['Isaiah', 'isa is'],
        24 => ['Jeremiah', 'jer je jr'],
        25 => ['Lamentations', 'lam la'],
        26 => ['Ezekiel', 'ezek eze ezk'],
        27 => ['Daniel', 'dan da dn'],
        28 => ['Hosea', 'hos ho'],
        29 => ['Joel', 'joe jl'],
        30 => ['Amos', 'am amo'],
        31 => ['Obadiah', 'obad ob oba'],
        32 => ['Jonah', 'jon jnh'],
        33 => ['Micah', 'mic mc'],
        34 => ['Nahum', 'nah na'],
        35 => ['Habakkuk', 'hab hb'],
        36 => ['Zephaniah', 'zeph zep zp'],
        37 => ['Haggai', 'hag hg'],
        38 => ['Zechariah', 'zech zec zc'],
        39 => ['Malachi', 'mal ml'],
        40 => ['Matthew', 'matt mt mat'],
        41 => ['Mark', 'mrk mk mr'],
        42 => ['Luke', 'luk lk'],
        43 => ['John', 'jhn jn joh'],
        44 => ['Acts', 'act ac'],
        45 => ['Romans', 'rom ro rm'],
        46 => ['1 Corinthians', 'cor co'],
        47 => ['2 Corinthians', 'cor co'],
        48 => ['Galatians', 'gal ga'],
        49 => ['Ephesians', 'eph ephes'],
        50 => ['Philippians', 'phil php pp'],
        51 => ['Colossians', 'col'],
        52 => ['1 Thessalonians', 'thess thes th'],
        53 => ['2 Thessalonians', 'thess thes th'],
        54 => ['1 Timothy', 'tim ti tm'],
        55 => ['2 Timothy', 'tim ti tm'],
        56 => ['Titus', 'tit'],
        57 => ['Philemon', 'philem phm pm'],
        58 => ['Hebrews', 'heb'],
        59 => ['James', 'jas jm'],
        60 => ['1 Peter', 'pet pe pt p'],
        61 => ['2 Peter', 'pet pe pt p'],
        62 => ['1 John', 'jn jo jhn j'],
        63 => ['2 John', 'jn jo jhn j'],
        64 => ['3 John', 'jn jo jhn j'],
        65 => ['Jude', 'jud jd'],
        66 => ['Revelation', 'rev re rv revelations apocalypse'],
    ];

    /** Books with a single chapter, where "Jude 3" means verse 3. */
    private const SINGLE_CHAPTER = [31, 57, 63, 64, 65];

    public static function bookName(int $book): string
    {
        return self::BOOKS[$book][0] ?? "Book $book";
    }

    /** "Gen", "1 Cor", "psalm", "John" to a book number (or null). */
    public static function lookupBook(string $name): ?int
    {
        return self::index()[self::key($name)] ?? null;
    }

    /** @return list<array{book:int,c1:int,v1:int,c2:int,v2:int}>|null  null if unreadable */
    public static function parse(string $reference): ?array
    {
        $ref = trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $reference)));
        if ($ref === '') {
            return null;
        }

        $segments = [];
        $lastBook = null;

        foreach (preg_split('/\s*;\s*/', $ref) as $part) {
            if ($part === '') {
                continue;
            }
            [$book, $rest] = self::splitBook($part);
            if ($book === null) {            // "John 3:16; 5:1": later parts may omit the book
                if ($lastBook === null) {
                    return null;
                }
                $book = $lastBook;
                $rest = $part;
            }
            $lastBook = $book;

            $parsed = self::parseVerses($book, $rest);
            if ($parsed === null) {
                return null;
            }
            array_push($segments, ...$parsed);
        }

        return $segments ?: null;
    }

    // ── internals ────────────────────────────────────────────────────────

    /** @return array{0:?int,1:string} */
    private static function splitBook(string $part): array
    {
        // "I John", "First John", "1John", "John3:16", "Ps.23"
        $part = preg_replace('/^(?:iii|3rd|third)\b\.?\s*(?=[a-z])/i', '3 ', $part);
        $part = preg_replace('/^(?:ii|2nd|second)\b\.?\s*(?=[a-z])/i', '2 ', $part);
        $part = preg_replace('/^(?:i|1st|first)\b\.?\s*(?=[a-z])/i', '1 ', $part);
        $part = preg_replace('/^([1-3])(?=[a-z])/i', '$1 ', $part);
        $part = preg_replace('/(?<=[A-Za-z.])(?=\d)/', ' ', $part);

        $tokens = explode(' ', $part);
        for ($k = min(4, count($tokens)); $k >= 1; $k--) {
            $book = self::index()[self::key(implode('', array_slice($tokens, 0, $k)))] ?? null;
            if ($book !== null) {
                return [$book, implode(' ', array_slice($tokens, $k))];
            }
        }

        return [null, $part];
    }

    private static function parseVerses(int $book, string $rest): ?array
    {
        $rest = trim($rest, " ,.");
        if ($rest === '') {                  // whole book, e.g. "Jude"
            return [['book' => $book, 'c1' => 1, 'v1' => 1, 'c2' => self::END, 'v2' => self::END]];
        }

        $chapter = in_array($book, self::SINGLE_CHAPTER, true) ? 1 : null;
        $out = [];

        foreach (explode(',', $rest) as $tok) {
            $tok = trim($tok);

            if (preg_match('/^(\d+):(\d+)(?:\s*(?:-|–|—)\s*(?:(\d+):)?(\d+))?$/', $tok, $m)) {
                $c1 = (int) $m[1];
                $v1 = (int) $m[2];
                $c2 = $c1;
                $v2 = $v1;
                if (isset($m[4]) && $m[4] !== '') {
                    $v2 = (int) $m[4];
                    if (isset($m[3]) && $m[3] !== '') {
                        $c2 = (int) $m[3];
                    }
                }
                $chapter = $c2;
                $out[] = ['book' => $book, 'c1' => $c1, 'v1' => $v1, 'c2' => $c2, 'v2' => $v2];
            } elseif (preg_match('/^(\d+)\s*(?:-|–|—)\s*(\d+)$/', $tok, $m)) {
                $a = (int) $m[1];
                $b = (int) $m[2];
                if ($chapter !== null) {     // verse range inside the current chapter
                    $out[] = ['book' => $book, 'c1' => $chapter, 'v1' => $a, 'c2' => $chapter, 'v2' => $b];
                } else {                     // chapter range
                    $out[] = ['book' => $book, 'c1' => $a, 'v1' => 1, 'c2' => $b, 'v2' => self::END];
                }
            } elseif (preg_match('/^(\d+)$/', $tok, $m)) {
                $n = (int) $m[1];
                if ($chapter !== null) {
                    $out[] = ['book' => $book, 'c1' => $chapter, 'v1' => $n, 'c2' => $chapter, 'v2' => $n];
                } else {                     // whole chapter
                    $out[] = ['book' => $book, 'c1' => $n, 'v1' => 1, 'c2' => $n, 'v2' => self::END];
                }
            } else {
                return null;
            }
        }

        foreach ($out as $r) {
            if ($r['c1'] < 1 || $r['v1'] < 1 || $r['c2'] < $r['c1']
                || ($r['c2'] === $r['c1'] && $r['v2'] < $r['v1'])) {
                return null;
            }
        }

        return $out;
    }

    private static function key(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($s));
    }

    /** @return array<string,int> */
    private static function index(): array
    {
        static $idx = null;
        if ($idx !== null) {
            return $idx;
        }
        $idx = [];
        foreach (self::BOOKS as $num => [$name, $aliases]) {
            $aliases = array_filter(explode(' ', $aliases));
            if (ctype_digit($name[0])) {
                $n = $name[0];
                $keys = [$n . self::key(substr($name, 2))];
                foreach ($aliases as $a) {
                    $keys[] = $n . $a;
                }
            } else {
                $keys = [self::key($name), ...$aliases];
            }
            foreach ($keys as $k) {
                $idx[$k] ??= $num;
            }
        }

        return $idx;
    }
}