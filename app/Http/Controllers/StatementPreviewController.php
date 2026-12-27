<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Settlement;
use App\Models\Participant;
use App\Services\ClosingReportPdf;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/** Open a read-only PDF preview over an administrator-protected native HTTP endpoint. */
class StatementPreviewController extends Controller
{
    /** Show the household or recipient PDF inline, keeping calculation failures readable and all data unchanged. */
    public function __invoke(string $month, ClosingReportPdf $pdf, ?Participant $participant = null): Response
    {
        try {
            $bytes = $pdf->preview($month, $participant);
        } catch (ValidationException $exception) {
            return response()->view('pdf.preview-error', [
                'backUrl' => Settlement::getUrl(['month' => $month >= '2000-01' && $month <= '2100-12' ? $month : null]),
                'problems' => collect($exception->errors())->flatten()->all(),
            ], 422)->header('Cache-Control', 'private, no-store');
        }
        $suffix = $participant !== null ? '-participant-'.$participant->id : '';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="splitnest-preview-'.$month.$suffix.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
