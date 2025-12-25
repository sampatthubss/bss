<?php
declare(strict_types=1);

use Dompdf\Dompdf;
use Dompdf\Options;

require_once __DIR__ . '/../vendor/autoload.php';

function pdf_new(): Dompdf {
    $opt = new Options();
    $opt->set('isRemoteEnabled', true);          // allow remote images if needed (logos, etc.)
    $opt->set('defaultFont', 'DejaVu Sans');     // good Unicode support (₹)
    $opt->set('isHtml5ParserEnabled', true);
    $opt->set('chroot', realpath(__DIR__ . '/..')); // sandbox to project root
    return new Dompdf($opt);
}

/** Stream HTML as inline PDF (no download prompt) */
function pdf_stream_html(string $html, string $filename = 'receipt.pdf', bool $attachment = false): void {
    $dompdf = pdf_new();
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    $dompdf->stream($filename, ['Attachment' => $attachment]);
}
