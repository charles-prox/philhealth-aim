<?php

namespace App\Services;

use App\Models\ProcurementFolder;

class BarcodeService
{
    /**
     * Standard ISO/IEC 15417 Code 128 bar/space width patterns (indices 0..106).
     * Each entry alternates 3 bar / 3 space widths summing to 11 modules; index 106 is Stop (7 elements).
     */
    private const CODE128_PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    public static function securityCodeFor(ProcurementFolder $folder): string
    {
        return 'TRK-' . strtoupper(substr(md5((string) $folder->id), 0, 12));
    }

    /**
     * Render a clean inline Code 128B SVG barcode for PDF & screen headers/footers.
     */
    public static function renderCode128Svg(string $value, int $barWidth = 1, int $height = 24): string
    {
        $sanitized = preg_replace('/[^\x20-\x7E]/', '', $value) ?? '';
        if ($sanitized === '') {
            $sanitized = 'TRK-000000000000';
        }

        $barWidth = max(1, $barWidth);
        $height = max(12, $height);

        // Code 128 Start Code B (index 104)
        $codes = [104];
        $checksum = 104;

        $length = strlen($sanitized);
        for ($i = 0; $i < $length; $i++) {
            $code = ord($sanitized[$i]) - 32;
            $codes[] = $code;
            $checksum += ($i + 1) * $code;
        }

        $codes[] = $checksum % 103;
        $codes[] = 106; // Stop character

        $quietModules = 6;
        $x = $quietModules * $barWidth;
        $rects = '';

        foreach ($codes as $code) {
            $pattern = self::CODE128_PATTERNS[$code] ?? self::CODE128_PATTERNS[0];
            $pLen = strlen($pattern);
            for ($j = 0; $j < $pLen; $j++) {
                $modules = (int) $pattern[$j];
                $w = $modules * $barWidth;
                if ($j % 2 === 0) {
                    $rects .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="' . $height . '" fill="#111827"/>';
                }
                $x += $w;
            }
        }

        $totalWidth = $x + ($quietModules * $barWidth);

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $totalWidth . ' ' . $height . '" width="' . $totalWidth . '" height="' . $height . '" role="img" aria-label="' . htmlspecialchars($sanitized, ENT_QUOTES, 'UTF-8') . '" style="display:block;max-width:100%;height:' . $height . 'px;width:auto;">'
            . '<rect x="0" y="0" width="' . $totalWidth . '" height="' . $height . '" fill="#ffffff"/>'
            . $rects
            . '</svg>';
    }
}
