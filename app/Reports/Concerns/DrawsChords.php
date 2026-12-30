<?php

namespace App\Reports\Concerns;

use App\Models\Chord;

trait DrawsChords
{
    /**
     * Draw one chord diagram. $x is the low E string and the nut sits at $y + 5.
     * The diagram shows four frets and is about 36mm x 32mm.
     */
    public function drawChord(Chord $chord, float $x = 10, float $y = 10): void
    {
        $fret = (int) $chord->fret;
        $offset = $fret === 0 ? 0 : 1;

        $this->SetDrawColor(0, 0, 0);
        $this->SetFillColor(0, 0, 0);
        $this->SetTextColor(0, 0, 0);
        $this->SetLineWidth(0.2);

        $this->SetFont('Courier', 'B', 10);
        $this->SetXY($x, $y - 2);
        $this->Cell(30, 5, $chord->chord, 0, 0, 'C');

        if ($fret === 0) {
            $this->Rect($x, $y + 5, 30, 1, 'F'); // nut
        } else {
            $this->Text($x + 33, $y + 10, (string) $fret);
        }

        for ($i = 1; $i <= 5; $i++) {
            $this->Line($x, $y + $i * 6, $x + 30, $y + $i * 6);
        }

        // Low E to high E
        foreach (['s6', 's5', 's4', 's3', 's2', 's1'] as $index => $field) {
            $value = (string) $chord->{$field};
            $stringX = $x + $index * 6;
            $grey = $value === 'x' ? 175 : 0;

            $this->SetDrawColor($grey, $grey, $grey);
            $this->Line($stringX, $y + 5 + $offset, $stringX, $y + 30);

            if ($value === 'x') {
                continue;
            }

            $position = (int) $value - $fret + $offset;

            if ($position > 0) {
                // A 4mm square with a 2mm corner radius is a circle
                $this->RoundedRect($stringX - 2, $y + 1 + 6 * $position, 4, 4, 2, '1234', 'F');
            }
        }

        $this->SetDrawColor(0, 0, 0);
    }
}