<?php

namespace App\Reports;

use App\Models\Chord;
use App\Reports\Concerns\DrawsChords;
use Illuminate\Support\Facades\Route;
use Lightworx\FilamentReports\Reports\BaseReport;

class ChordReport extends BaseReport
{
    use DrawsChords;

    protected Chord $chord;

    public static function routes(): void
    {
        Route::middleware(['web', 'auth'])
            ->get('/admin/reports/chord/{chord}', function (string $chord) {
                $report = (new static())->setRecord(Chord::findOrFail($chord));
                $report->generate();

                return response($report->Output('S'), 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="chord.pdf"',
                ]);
            })
            ->name('reports.chord');
    }

    public function setRecord(Chord $chord): static
    {
        $this->chord = $chord;

        return $this;
    }

    public function generate(): void
    {
        $this->setReportTitle($this->chord->chord);
        $this->SetAutoPageBreak(false);
        $this->AddPage('P');
        $this->drawChord($this->chord);
    }

    // A chord sheet has no page header or footer
    public function Header(): void {}

    public function Footer(): void {}
}