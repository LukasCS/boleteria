<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** Renders a QR code as an inline SVG string (no image extension needed). */
class QrSvg
{
    public function render(string $text, int $size = 240): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd));
        $svg = $writer->writeString($text);

        // Drop the XML declaration so the SVG can sit inside HTML.
        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }
}
