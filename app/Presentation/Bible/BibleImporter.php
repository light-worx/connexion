<?php

namespace App\Presentation\Bible;

use App\Models\BibleVersion;
use Generator;
use Illuminate\Support\Facades\DB;
use XMLReader;

/**
 * Reads Zefania XML, OSIS XML or CSV/TSV (book, chapter, verse, text) into the
 * bible_verses table. rows() is plain PHP so it can be tested without a database.
 */
class BibleImporter
{
    /** OSIS book ids in canonical order (index + 1 = book number). */
    private const OSIS = ['Gen', 'Exod', 'Lev', 'Num', 'Deut', 'Josh', 'Judg', 'Ruth', '1Sam', '2Sam', '1Kgs', '2Kgs',
        '1Chr', '2Chr', 'Ezra', 'Neh', 'Esth', 'Job', 'Ps', 'Prov', 'Eccl', 'Song', 'Isa', 'Jer', 'Lam', 'Ezek',
        'Dan', 'Hos', 'Joel', 'Amos', 'Obad', 'Jonah', 'Mic', 'Nah', 'Hab', 'Zeph', 'Hag', 'Zech', 'Mal',
        'Matt', 'Mark', 'Luke', 'John', 'Acts', 'Rom', '1Cor', '2Cor', 'Gal', 'Eph', 'Phil', 'Col', '1Thess',
        '2Thess', '1Tim', '2Tim', 'Titus', 'Phlm', 'Heb', 'Jas', '1Pet', '2Pet', '1John', '2John', '3John',
        'Jude', 'Rev'];

    /** Replaces any stored text for the version. Returns the number of verses imported. */
    public static function import(BibleVersion $version, string $path): int
    {
        @set_time_limit(300);
        $count = 0;

        DB::transaction(function () use ($version, $path, &$count) {
            DB::table('bible_verses')->where('bible_version_id', $version->id)->delete();

            $batch = [];
            $seen = [];
            foreach (self::rows($path) as [$book, $chapter, $verse, $text]) {
                $key = "$book:$chapter:$verse";
                if (isset($seen[$key])) {          // keep the first if a file repeats a verse
                    continue;
                }
                $seen[$key] = true;
                $batch[] = ['bible_version_id' => $version->id, 'book' => $book,
                    'chapter' => $chapter, 'verse' => $verse, 'text' => $text];
                if (count($batch) >= 500) {
                    DB::table('bible_verses')->insert($batch);
                    $count += count($batch);
                    $batch = [];
                }
            }
            if ($batch) {
                DB::table('bible_verses')->insert($batch);
                $count += count($batch);
            }

            if ($count === 0) {
                throw new \RuntimeException('No verses were found in that file. Check that it is a Zefania, OSIS or CSV Bible.');
            }
            $version->forceFill(['verse_count' => $count])->save();
        });

        return $count;
    }

    /** @return Generator<int, array{0:int,1:int,2:int,3:string}>  [book, chapter, verse, text] */
    public static function rows(string $path): Generator
    {
        $head = (string) file_get_contents($path, false, null, 0, 4096);

        if (stripos($head, '<XMLBIBLE') !== false) {
            yield from self::zefania($path);
        } elseif (stripos($head, '<osis') !== false) {
            yield from self::osis($path);
        } elseif ((ltrim($head)[0] ?? '') === '<') {
            throw new \RuntimeException('That XML file is not Zefania or OSIS. Convert it first, or use CSV.');
        } else {
            yield from self::csv($path);
        }
    }

    private static function zefania(string $path): Generator
    {
        $xml = simplexml_load_file($path, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        if ($xml === false) {
            throw new \RuntimeException('That file is not valid XML.');
        }
        foreach ($xml->BIBLEBOOK as $b) {
            $book = (int) $b['bnumber'];
            if ($book < 1 || $book > 66) {         // skips Apocrypha / extra books
                continue;
            }
            foreach ($b->CHAPTER as $c) {
                foreach ($c->VERS as $v) {
                    $text = self::clean(dom_import_simplexml($v)->textContent);
                    if ($text !== '') {
                        yield [$book, (int) $c['cnumber'], (int) $v['vnumber'], $text];
                    }
                }
            }
        }
    }

    /** Handles both <verse osisID="Gen.1.1">text</verse> and the sID/eID milestone style. */
    private static function osis(string $path): Generator
    {
        $r = new XMLReader();
        if (! $r->open($path, null, LIBXML_NONET)) {
            throw new \RuntimeException('That file could not be opened.');
        }

        $cur = null;
        $buf = '';
        $doc = new \DOMDocument();

        // next() already moves on to the following sibling, so those branches
        // must not call read() again or the next node would be skipped.
        $more = $r->read();
        while ($more) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                $name = $r->localName;

                if ($name === 'note') {
                    $more = $r->next();
                    continue;
                }

                if ($name === 'verse') {
                    $osisID = $r->getAttribute('osisID');

                    if ($r->getAttribute('eID') !== null) {            // milestone end
                        if ($cur && ($t = self::clean($buf)) !== '') {
                            yield [...$cur, $t];
                        }
                        $cur = null;
                        $buf = '';
                    } elseif ($r->getAttribute('sID') !== null) {       // milestone start
                        $cur = self::osisRef($osisID);
                        $buf = '';
                    } elseif ($osisID !== null && ! $r->isEmptyElement) {   // container style
                        $ref = self::osisRef($osisID);
                        $node = $r->expand($doc);
                        foreach (iterator_to_array($node->getElementsByTagName('note')) as $n) {
                            $n->parentNode->removeChild($n);
                        }
                        if ($ref && ($t = self::clean($node->textContent)) !== '') {
                            yield [...$ref, $t];
                        }
                        $more = $r->next();
                        continue;
                    }
                }
            } elseif ($cur && ($r->nodeType === XMLReader::TEXT || $r->nodeType === XMLReader::SIGNIFICANT_WHITESPACE)) {
                $buf .= $r->value;
            }

            $more = $r->read();
        }
        $r->close();
    }

    /** "Gen.1.1" gives [1, 1, 1]. Null for anything else (e.g. Apocrypha). */
    private static function osisRef(?string $id): ?array
    {
        if (! $id) {
            return null;
        }
        $id = explode(' ', trim($id))[0];
        $p = explode('.', $id);
        if (count($p) < 3) {
            return null;
        }
        $book = array_search($p[0], self::OSIS, true);
        if ($book === false) {
            return null;
        }

        return [$book + 1, (int) $p[1], (int) $p[2]];
    }

    private static function csv(string $path): Generator
    {
        $h = fopen($path, 'r');
        $first = fgets($h);
        rewind($h);
        $delim = str_contains((string) $first, "\t") ? "\t" : ',';

        while (($row = fgetcsv($h, 0, $delim)) !== false) {
            if (count($row) < 4) {
                continue;
            }
            [$b, $c, $v] = $row;
            $book = ctype_digit(trim($b)) ? (int) $b : ReferenceParser::lookupBook($b);
            if (! $book || $book > 66 || ! ctype_digit(trim($c)) || ! ctype_digit(trim($v))) {
                continue;                              // header or unreadable line
            }
            $text = self::clean(implode($delim, array_slice($row, 3)));
            if ($text !== '') {
                yield [$book, (int) $c, (int) $v, $text];
            }
        }
        fclose($h);
    }

    private static function clean(string $s): string
    {
        $s = str_replace("\u{00A0}", ' ', $s);

        return trim(preg_replace('/\s+/u', ' ', $s));
    }
}