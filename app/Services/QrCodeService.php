<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Common\Version;
use chillerlan\QRCode\Output\QRCodeOutputException;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Generates QR codes for shortened URLs.
 *
 * SVG is the primary, dependency-free format (custom colours, size and an
 * optional centre logo). PNG requires the GD extension; when a logo is present
 * error correction is raised to H so the code stays scannable.
 */
class QrCodeService
{
    /**
     * @return string SVG markup, or PNG binary
     */
    public function generate(
        string $data,
        int $size = 300,
        string $format = 'svg',
        string $color = '000000',
        string $background = 'ffffff',
        ?string $logoPath = null,
    ): string {
        $hasLogo = $logoPath !== null && is_file($logoPath);

        $options = new QROptions([
            'version' => Version::AUTO,
            'eccLevel' => $hasLogo ? EccLevel::H : EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'outputBase64' => false, // return raw markup/binary, not a data: URI
        ]);

        if ($format === 'png') {
            return $this->png($options, $data, $size);
        }

        return $this->svg($options, $data, $size, $color, $background, $hasLogo ? $logoPath : null);
    }

    private function svg(QROptions $options, string $data, int $size, string $color, string $background, ?string $logoPath): string
    {
        $fg = '#'.ltrim($color, '#');
        $bg = '#'.ltrim($background, '#');

        $options->outputInterface = QRMarkupSVG::class;
        $options->svgUseFillAttributes = false; // colour via CSS instead
        $options->drawLightModules = false;     // only dark modules are painted
        // Background rect (behind) + foreground fill via CSS.
        $options->svgDefs = sprintf('<rect width="100%%" height="100%%" fill="%s"/><style>.qrcode path{fill:%s}</style>', $bg, $fg);

        $svg = (new QRCode($options))->render($data);

        // Force an explicit pixel size on the root element.
        $svg = preg_replace('/<svg /', sprintf('<svg width="%d" height="%d" ', $size, $size), $svg, 1);

        if ($logoPath !== null) {
            $svg = $this->injectLogo($svg, $logoPath);
        }

        return $svg;
    }

    /**
     * Overlay a centre logo (~20%). Relies on the H error-correction set above.
     */
    private function injectLogo(string $svg, string $logoPath): string
    {
        $mime = mime_content_type($logoPath) ?: 'image/png';
        $b64 = base64_encode((string) file_get_contents($logoPath));

        $image = sprintf(
            '<image href="data:%s;base64,%s" x="40%%" y="40%%" width="20%%" height="20%%" preserveAspectRatio="xMidYMid meet"/>',
            $mime,
            $b64,
        );

        return str_replace('</svg>', $image.'</svg>', $svg);
    }

    /**
     * @throws QRCodeOutputException when GD is unavailable
     */
    private function png(QROptions $options, string $data, int $size): string
    {
        $options->outputInterface = QRGdImagePNG::class;
        $options->scale = max(1, (int) round($size / 40));

        return (new QRCode($options))->render($data);
    }
}
