<?php

namespace App\Reports;

use App\Models\Chord;
use App\Models\Song;
use App\Reports\Concerns\DrawsChords;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Lightworx\FilamentReports\Reports\BaseReport;

class SongReport extends BaseReport
{
    use DrawsChords;

    private const LINE_HEIGHT = 3.5;
    private const TOP = 30;      // first lyric line
    private const BOTTOM = 287;  // lowest point to print on A4 portrait

    protected Song $song;

    public static function routes(): void
    {
        Route::middleware(['web', 'auth'])
            ->get('/admin/worship/reports/songs/{song}', function (string $song) {
                $report = (new static())->setSong(Song::findOrFail($song));
                $report->generate();

                return response($report->Output('S'), 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="' . $report->getFilename() . '"',
                ]);
            })
            ->name('reports.song');
    }

    public function setSong(Song $song): static
    {
        $this->song = $song;

        return $this;
    }

    public function generate(): void
    {
        $this->setReportTitle($this->song->title);
        $this->SetAutoPageBreak(false);
        $this->AddPage('P');

        // Chords first, so that they are on page 1 even if the lyrics run over
        $this->renderChords();
        $this->renderLyrics();
    }

    // Repeated on every page
    public function Header(): void
    {
        $this->SetTextColor(0, 0, 0);
        $this->SetFont('Courier', 'B', 14);
        $this->Text(15, 16, $this->encode($this->reportTitle));
        $this->SetFont('Courier', 'I', 10);
        $this->Text(15, 20, $this->encode($this->song->author));
        $this->SetFont('Courier', '', 10);
        $this->SetXY(171, 14);
        $this->Cell(30, 0, $this->encode('Key: ' . $this->song->key), 0, 0, 'R');
        $this->SetXY(171, 19);
        $this->Cell(30, 0, $this->encode($this->song->tempo), 0, 0, 'R');
        $this->SetDrawColor(0, 0, 0);
        $this->Line(15, 22, $this->GetPageWidth() - 10, 22);
    }

    public function Footer(): void {}

    protected function getFilename(): string
    {
        return (Str::slug($this->song->title) ?: 'song') . '.pdf';
    }

    private function renderLyrics(): void
    {
        $order = preg_split('/\s+/', (string) $this->song->verseorder, -1, PREG_SPLIT_NO_EMPTY);
        $y = self::TOP;

        foreach (preg_split('/\R/', (string) $this->song->lyrics) as $line) {
            if (trim($line) === '||') {
                continue;
            }

            $line = str_replace('||', '', $line);
            if (str_starts_with(ltrim($line), '>')) {
                $translation = trim(preg_replace('/\[[^\]]*\]/', '', substr(ltrim($line), 1)));
                $this->SetFont('Courier', 'I', 10);
                $this->SetTextColor(100, 100, 100);
                $this->text(20, $y, $translation);
                $this->SetTextColor(0, 0, 0);
                $y = $y + 3.5;
                continue;
            }
            $isMarker = str_contains($line, '}');
            $hasChords = ! $isMarker && preg_match('/\[[^\]]*\]/', $line);

            // Keep a verse marker together with the lines that follow it
            $needed = $isMarker ? 4 * self::LINE_HEIGHT : ($hasChords ? self::LINE_HEIGHT : 0);

            if ($y + $needed > self::BOTTOM) {
                $this->AddPage('P');
                $y = self::TOP;
            }

            if ($isMarker) {
                $this->renderMarker($line, $order, $y);
            } else {
                if ($hasChords) {
                    $y += self::LINE_HEIGHT;
                }

                $this->renderLine($line, $y);
            }

            $y += self::LINE_HEIGHT;
        }
    }

    // A verse label, with its position(s) in the verse order on the right
    private function renderMarker(string $line, array $order, float $y): void
    {
        $label = trim(substr(str_replace(['{', '}'], '', $line), 0, 2));
        $positions = array_map(fn (int $key) => $key + 1, array_keys($order, $label));

        $this->SetFont('Courier', 'B', 12);
        $this->SetTextColor(160, 160, 160);
        $this->Text(13, $y + self::LINE_HEIGHT, $this->encode($label));

        if ($positions) {
            foreach (explode("\n", wordwrap(implode(' ', $positions), 7)) as $row => $text) {
                $this->Text(170, $y + 7 + 5 * $row, $text);
            }
        }

        $this->SetTextColor(0, 0, 0);
    }

    // Courier is monospaced, so chords are lined up by counting characters
    private function renderLine(string $line, float $y): void
    {
        $lyrics = '';
        $chords = '';

        foreach (preg_split('/(\[[^\]]*\])/', $line, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
            if (preg_match('/^\[([^\]]*)\]$/', $part, $match)) {
                $column = max(strlen($lyrics), $chords === '' ? 0 : strlen($chords) + 1);
                $chords = str_pad($chords, $column) . $this->encode($match[1]);
            } else {
                $lyrics .= $this->encode($part);
            }
        }

        $this->SetFont('Courier', '', 12);
        $this->Text(20, $y, $lyrics);

        if ($chords !== '') {
            $this->SetFont('Courier', 'B', 12);
            $this->Text(20, $y - self::LINE_HEIGHT, $chords);
        }
    }

    private function renderChords(): void
    {
        preg_match_all('/\[([^\]]+)\]/', (string) $this->song->lyrics, $matches);
        $names = array_unique($matches[1]);
        sort($names);

        if (! $names) {
            return;
        }

        // One query for all the chords; the first fingering of each name wins
        $chords = Chord::whereIn('chord', $names)->orderBy('id')->get()->unique('chord')->keyBy('chord');

        // Shrink the diagrams if there are too many to fit down the page
        $slot = min(18, (self::BOTTOM - 26) / count($names));
        $fretGap = ($slot - 6) / 4;

        foreach ($names as $index => $name) {
            $this->drawChord($chords->get($name) ?? $name, 190, 26 + $index * $slot, 2, $fretGap, min(2, $fretGap * 0.8));
        }
    }

    // The built-in Courier font expects Windows-1252, not UTF-8
    private function encode(?string $text): string
    {
        return mb_convert_encoding($this->convert_smart_quotes((string) $text), 'Windows-1252', 'UTF-8');
    }
}