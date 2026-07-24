<?php

declare(strict_types=1);

namespace Manatee\BitcoinPayments\Model;

use chillerlan\QRCode\QRCode as QrCodeGenerator;
use chillerlan\QRCode\QROptions;

final class QrCode
{
    public function svgDataUri(string $payload): string
    {
        if ($payload === '' || !class_exists(QrCodeGenerator::class)) {
            return '';
        }

        try {
            return (new QrCodeGenerator(new QROptions([
                'addQuietzone' => true,
                'drawLightModules' => false,
                'outputBase64' => true,
            ])))->render($payload);
        } catch (\Throwable) {
            return '';
        }
    }
}
