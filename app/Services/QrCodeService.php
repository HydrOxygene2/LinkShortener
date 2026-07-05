<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Common\Version;
use chillerlan\QRCode\Output\QRCodeOutputException;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Generates QR codes for shortened URLs.
 *
 * Both SVG and PNG support custom colours, size, and an optional centre logo.
 * SVG colours modules via CSS and embeds the logo as an <image>; PNG (which
 * needs the GD extension) colours modules per type and composites the logo with
 * GD. Error correction is raised to H when a logo is present so it stays scannable.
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
            return $this->png($options, $data, $size, $color, $background, $hasLogo ? $logoPath : null);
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
     * Render a PNG with custom colours; composite the logo via GD if present.
     *
     * @throws QRCodeOutputException when GD is unavailable
     */
    private function png(QROptions $options, string $data, int $size, string $color, string $background, ?string $logoPath): string
    {
        $options->outputInterface = QRGdImagePNG::class;
        $options->scale = max(2, (int) round($size / 40));
        $options->bgColor = $this->rgb($background);
        // Colour every dark module type with the foreground, light types with bg.
        $options->moduleValues = $this->moduleValues($color, $background);

        $png = (new QRCode($options))->render($data);

        return $logoPath !== null ? $this->overlayLogo($png, $logoPath) : $png;
    }

    /**
     * Map each chillerlan module type to an [r,g,b] colour (dark => fg, light => bg).
     *
     * @return array<int, array{0:int,1:int,2:int}>
     */
    private function moduleValues(string $color, string $background): array
    {
        $fg = $this->rgb($color);
        $bg = $this->rgb($background);

        $values = [];
        foreach (QROutputInterface::DEFAULT_MODULE_VALUES as $type => $isDark) {
            $values[$type] = $isDark ? $fg : $bg;
        }

        return $values;
    }

    /**
     * Composite a centre logo (~20%) onto a PNG using GD, preserving aspect ratio.
     */
    private function overlayLogo(string $png, string $logoPath): string
    {
        $base = @imagecreatefromstring($png);
        $logo = @imagecreatefromstring((string) file_get_contents($logoPath));

        if ($base === false || $logo === false) {
            return $png; // fall back to the plain code if either image is unreadable
        }

        $baseW = imagesx($base);
        $baseH = imagesy($base);
        $logoW = imagesx($logo);
        $logoH = imagesy($logo);

        // Target box ~20% of the QR, keeping the logo's aspect ratio.
        $box = (int) round(min($baseW, $baseH) * 0.20);
        $ratio = $logoW / $logoH;
        $targetW = $ratio >= 1 ? $box : (int) round($box * $ratio);
        $targetH = $ratio >= 1 ? (int) round($box / $ratio) : $box;

        imagecopyresampled(
            $base, $logo,
            (int) round(($baseW - $targetW) / 2), (int) round(($baseH - $targetH) / 2),
            0, 0, $targetW, $targetH, $logoW, $logoH,
        );

        ob_start();
        imagepng($base);
        $out = (string) ob_get_clean();

        imagedestroy($base);
        imagedestroy($logo);

        return $out;
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    private function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }
}
