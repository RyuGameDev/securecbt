<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;

final class Printable
{
    public function report(string $filename, string $title, array $headers, iterable $rows, array $summary = [], ?string $notes = null, array $signatures = [])
    {
        $options = new Options;
        $options->setChroot(public_path('branding'));
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4', 'landscape');
        $path = public_path(ltrim(config('school.logo'), '/'));
        $logo = null;
        if (is_file($path) && filesize($path) < 500000) {
            $mime = pathinfo($path, PATHINFO_EXTENSION) === 'svg' ? 'image/svg+xml' : mime_content_type($path);
            $logo = 'data:'.$mime.';base64,'.base64_encode(file_get_contents($path));
        }
        $pdf->loadHtml(view('reports.print', compact('logo', 'title', 'summary', 'rows', 'headers', 'notes', 'signatures'))->render(), 'UTF-8');
        $pdf->render();
        $pdf->getCanvas()->page_text(735, 560, '{PAGE_NUM} / {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 8);

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"']);
    }
}
