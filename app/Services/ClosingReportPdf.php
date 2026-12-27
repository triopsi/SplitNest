<?php

namespace App\Services;

use App\Models\MonthlyClosing;
use App\Models\Participant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Validator;

/** Render recipient-specific frozen statements and clearly marked, read-only administrator previews. */
final class ClosingReportPdf
{
    /** Build only the permitted statement for the participant, or the full administrator report. */
    public function render(MonthlyClosing $closing, ?Participant $participant = null, bool $preview = false): string
    {
        $previewData = $preview ? ['preview' => true] : [];
        if ($participant?->only_own_report) {
            return Pdf::loadView('pdf.participant-closing', [
                'statement' => app(ParticipantStatement::class)->forParticipant($closing, $participant),
            ] + $previewData)->setPaper('a4')->setOption('isRemoteEnabled', false)->output();
        }

        return Pdf::loadView('pdf.closing', ['closing' => $closing, 'report' => $closing->snapshot] + $previewData)
            ->setPaper('a4')->setOption('isRemoteEnabled', false)->output();
    }

    /** Calculate an unsaved draft or reuse a frozen report, without closing a month or sending mail. */
    public function preview(string $month, ?Participant $participant = null): string
    {
        Validator::make(['month' => $month], [
            'month' => ['required', 'date_format:Y-m', 'after_or_equal:2000-01', 'before_or_equal:2100-12'],
        ])->validate();
        $closing = MonthlyClosing::where('month', $month)->whereNotNull('closed_at')->first()
            ?? new MonthlyClosing(['month' => $month, 'snapshot' => app(SettlementCalculator::class)->calculate($month)]);
        abort_unless($closing->snapshot, 404);
        if ($participant !== null) {
            abort_unless(collect($closing->snapshot['participants'] ?? [])->contains(fn (array $person): bool => (int) $person['id'] === $participant->id), 404);
        }

        return $this->render($closing, $participant, preview: true);
    }
}
