<?php

namespace App\Reports\Concerns;

use App\Models\Chord;

trait DrawsChords
{
    /**
     * Draw a four-fret chord diagram. $x is the low E string and $y is the top
     * of the chord name. Pass a name instead of a Chord to draw an empty grey
     * grid for a chord that has no fingering yet.
     */
    public function drawChord(
        Chord|string $chord,
        float $x = 10,
        float $y = 10,
        float $stringGap = 6,
        float $fretGap = 6,
        float $dot = 4,
    ): void {
        $known = $chord instanceof Chord;
        $name = $known ? $chord->chord : $chord;
        $fret = $known ? (int) $chord->fret : 0;
        $top = $y + 5;
        $width = 5 * $stringGap;
        $ink = $known ? 0 : 125;

        $this->SetLineWidth(0.2);
        $this->SetFillColor(0, 0, 0);
        $this->SetTextColor($ink, $ink, $ink);
        $this->SetFont('Courier', 'B', 10);
        $this->SetXY($x + $width / 2 - 15, $y);
        $this->Cell(30, 5, mb_convert_encoding($name, 'Windows-1252', 'UTF-8'), 0, 0, 'C');

        if ($known && $fret === 0) {
            $this->Rect($x, $top, $width, $fretGap / 6, 'F'); // nut
        } elseif ($fret > 0) {
            $this->Text($x + $width + 2, $top + $fretGap, (string) $fret);
        }

        $this->SetDrawColor($ink, $ink, $ink);

        for ($i = 0; $i <= 4; $i++) {
            $this->Line($x, $top + $i * $fretGap, $x + $width, $top + $i * $fretGap);
        }

        // Low E to high E
        foreach (['s6', 's5', 's4', 's3', 's2', 's1'] as $index => $field) {
            $value = $known ? (string) $chord->{$field} : '';
            $stringX = $x + $index * $stringGap;
            $shade = $value === 'x' ? 175 : $ink;

            $this->SetDrawColor($shade, $shade, $shade);
            $this->Line($stringX, $top, $stringX, $top + 4 * $fretGap);

            if (! is_numeric($value)) {
                continue;
            }

            $position = $fret === 0 ? (int) $value : (int) $value - $fret + 1;

            if ($position >= 1 && $position <= 4) {
                // A square with a corner radius of half its width is a circle
                $this->RoundedRect(
                    $stringX - $dot / 2,
                    $top + ($position - 0.5) * $fretGap - $dot / 2,
                    $dot, $dot, $dot / 2, '1234', 'F'
                );
            }
        }

        $this->SetDrawColor(0, 0, 0);
        $this->SetTextColor(0, 0, 0);
    }
}