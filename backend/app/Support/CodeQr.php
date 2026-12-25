<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** QR code en data-URI : aucune ressource distante, donc lisible hors connexion et dans un PDF. */
final class CodeQr
{
    public static function dataUri(string $texte, int $taille = 220): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($taille, 1), new SvgImageBackEnd)))->writeString($texte);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
