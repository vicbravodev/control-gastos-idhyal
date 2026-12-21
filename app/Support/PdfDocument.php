<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Facades\File;

/**
 * Arma un PDF con la marca activa y "Página X de Y" al pie de cada hoja.
 */
final class PdfDocument
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function make(string $view, array $data, string $orientation = 'portrait'): DomPdf
    {
        File::ensureDirectoryExists(storage_path('fonts'));

        $pdf = Pdf::loadView($view, [...$data, 'orientation' => $orientation])
            ->setPaper('a4', $orientation);

        $pdf->render();
        $dompdf = $pdf->getDomPDF();

        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('Plex') ?? $metrics->getFont('DejaVu Sans');
        $text = 'Página {PAGE_NUM} de {PAGE_COUNT}';
        $size = 7;
        // Alineado a la derecha del pie (16 mm de margen) y a la altura de su texto.
        $mm = 72 / 25.4;
        $x = $canvas->get_width() - 16 * $mm - $metrics->getTextWidth('Página 00 de 00', $font, $size);
        $y = $canvas->get_height() - 13.4 * $mm;
        $canvas->page_text($x, $y, $text, $font, $size, [0.392, 0.408, 0.451]);

        return $pdf;
    }
}
