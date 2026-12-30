<?php

namespace App\Support;

/**
 * Converts SongSelect ChordPro into the site's lyrics format:
 * {V1} for sections, [C] for chords and || for a new slide.
 */
class ChordPro
{
    private const SECTIONS = [
        'verse' => 'V',
        'chorus' => 'C',
        'prechorus' => 'P',
        'bridge' => 'B',
        'intro' => 'I',
        'interlude' => 'L',
        'tag' => 'T',
        'ending' => 'E',
        'outro' => 'E',
        'misc' => 'O',
    ];

    /**
     * @return array{meta: array<string, string>, lyrics: string, verseorder: string, firstline: string}
     */
    public static function parse(string $text): array
    {
        $meta = [];
        $sections = [];   // ['V1' => ['a' => [lines], 'b' => [lines]]]
        $order = [];
        $code = null;
        $part = '';
        $skip = false;    // true while reading a repeat of an earlier section

        $start = function (string $name) use (&$sections, &$order, &$code, &$part, &$skip): bool {
            $pattern = '/^(verse|pre[- ]?chorus|chorus|bridge|intro|interlude|tag|ending|outro|misc)\s*(\d*)\s*([a-z]?)\b/i';

            if (! preg_match($pattern, trim($name), $match)) {
                return false;
            }

            $type = str_replace(['-', ' '], '', strtolower($match[1]));
            $code = self::SECTIONS[$type] . ($match[2] ?: '1');
            $part = strtolower($match[3]);
            $skip = isset($sections[$code][$part]);
            $sections[$code][$part] ??= [];

            if (end($order) !== $code) {
                $order[] = $code;
            }

            return true;
        };

        foreach (preg_split('/\R/u', str_replace("\u{A0}", ' ', $text)) as $line) {
            $line = trim($line);

            // Everything from here down is SongSelect's licence footer
            if (preg_match('/^CCLI Song\s*#/i', $line)) {
                break;
            }

            // A {directive: value} line
            if (preg_match('/^\{\s*([a-z_]+)\s*(?::\s*(.*?))?\s*\}$/i', $line, $match)) {
                $directive = strtolower($match[1]);
                $value = $match[2] ?? '';

                if (in_array($directive, ['comment', 'c'])) {
                    $start($value);
                } elseif (preg_match('/^(?:start_of_|so)(verse|chorus|bridge|v|c|b)$/', $directive, $section)) {
                    $type = ['v' => 'verse', 'c' => 'chorus', 'b' => 'bridge'][$section[1]] ?? $section[1];
                    $start($value ?: $type);
                } elseif ($value !== '') {
                    $meta[$directive] = $value;
                }

                continue;
            }

            if ($line === '') {
                continue;
            }

            if ($code === null) {
                $start('Verse 1'); // lyrics with no section heading
            }

            if (! $skip) {
                $sections[$code][$part][] = self::tidy($line);
            }
        }

        $blocks = [];

        foreach ($sections as $label => $parts) {
            $slides = array_map(fn (array $lines) => implode("\n", $lines), array_filter($parts));
            $blocks[] = '{' . $label . "}\n" . implode("\n||\n", $slides);
        }

        return [
            'meta' => $meta,
            'lyrics' => implode("\n\n", $blocks),
            'verseorder' => implode(' ', $order),
            'firstline' => self::firstLine($sections),
        ];
    }

    // The first line that has words, without its chords
    private static function firstLine(array $sections): string
    {
        foreach ($sections as $parts) {
            foreach ($parts as $lines) {
                foreach ($lines as $line) {
                    $words = preg_replace(['/\[[^\]]*\]/', '/\s{2,}/'], ['', ' '], $line);

                    if (preg_match('/\p{L}/u', $words)) {
                        return trim($words);
                    }
                }
            }
        }

        return '';
    }

    private static function tidy(string $line): string
    {
        $line = preg_replace('/ {2,}/', ' ', $line);

        // Rejoin split syllables: "on - [F]ly" becomes "on[F]ly"
        $line = preg_replace('/(?<=\p{L}) - (?=(?:\[[^\]]*\])*\p{Ll})/u', '', $line);

        // No space between an opening chord and its word
        return preg_replace('/^(\[[^\]]*\]) /', '$1', $line);
    }
}