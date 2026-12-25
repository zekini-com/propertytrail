<?php

declare(strict_types=1);

namespace App\Services;

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use Zekini\AppChrome\EnvironmentLabel;

final class PdfRenderer
{
    private const FONT = 'DejaVu Sans';

    public function render(string $html): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', self::FONT);

        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4');
        $dompdf->loadHtml($html);
        $dompdf->render();
        $this->label($dompdf);

        return $dompdf->output();
    }

    /** Outside production every page carries the environment label, along the top edge and as a watermark. */
    private function label(Dompdf $dompdf): void
    {
        if (!EnvironmentLabel::active()) {
            return;
        }

        $label = EnvironmentLabel::text();

        $dompdf
            ->getCanvas()
            ->page_script(static function (int $page, int $pages, Canvas $canvas, FontMetrics $metrics) use (
                $label,
            ): void {
                $font = $metrics->getFont(self::FONT, 'bold') ?? self::FONT;
                $red = [0.725, 0.11, 0.11];
                $centred = static fn(float $size): float => (
                    ($canvas->get_width() - $metrics->getTextWidth($label, $font, $size)) / 2
                );

                $canvas->text($centred(8), 3, $label, $font, 8, $red);
                $canvas->set_opacity(0.15);
                $canvas->text($centred(28), $canvas->get_height() / 2, $label, $font, 28, $red);
                $canvas->set_opacity(1.0);
            });
    }
}
