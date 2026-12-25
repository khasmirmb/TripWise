<?php

namespace App\Support;

/** Code 128, the barcode of tickets and parcel labels. Any USB scanner and phone camera reads it. */
class Barcode
{
    /** Widths of bar, gap, bar, gap, bar, gap for the values 0 to 105, then the stop sign with its extra bar. */
    private const PATTERNS = '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 '
        . '223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 '
        . '112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 '
        . '311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 '
        . '122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 '
        . '214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112';

    private const START_B = 104;

    private const STOP = 106;

    /** The empty edge a scanner needs on both sides, in bar widths. */
    private const QUIET = 10;

    /** An SVG that stretches to the size it is given. $text: letters, digits and signs of a plain keyboard. */
    public static function svg(string $text): string
    {
        $values = array_map(fn ($letter) => ord($letter) - 32, str_split($text));
        $check = self::START_B;

        foreach ($values as $place => $value) {
            $check += ($place + 1) * $value;
        }

        $patterns = explode(' ', self::PATTERNS);
        $x = self::QUIET;
        $bars = '';

        foreach ([self::START_B, ...$values, $check % 103, self::STOP] as $value) {
            foreach (str_split($patterns[$value]) as $i => $width) {
                $bars .= $i % 2 ? '' : "M{$x} 0h{$width}v50h-{$width}z";
                $x += $width;
            }
        }

        $total = $x + self::QUIET;

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $total 50\" preserveAspectRatio=\"none\"><path fill=\"#000000\" d=\"$bars\"/></svg>";
    }
}
