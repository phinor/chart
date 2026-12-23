<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

/**
 * Estimates the width of text from a table of character widths, because the server cannot ask the browser.
 * The estimate errs on the wide side, so that text judged to fit fits.
 *
 * @internal
 */
final class TextMeasure
{
    private const float MARGIN = 1.03;

    private const float BOLD_MARGIN = 1.12;

    /**
     * @var array<string|int, float>|null
     */
    private static ?array $widths = null;

    public static function width (string $text, float $size, bool $bold = false): float
    {
        self::$widths ??= require dirname (__DIR__, 2) . '/data/widths.php';

        $width = 0.0;
        foreach (mb_str_split (mb_scrub ($text, 'UTF-8'), 1, 'UTF-8') as $character)
        {
            $width += self::$widths [$character] ?? 1.0;
        }

        return $width * $size * ($bold ? self::BOLD_MARGIN : self::MARGIN);
    }

    /**
     * The text, or as much of it as fits with an ellipsis after it, or nothing when not even one character fits.
     */
    public static function fit (string $text, float $size, float $room, bool $bold = false): string
    {
        $text = mb_scrub ($text, 'UTF-8');
        if (self::width ($text, $size, $bold) <= $room)
        {
            return $text;
        }

        for ($length = mb_strlen ($text, 'UTF-8') - 1; $length > 0; $length--)
        {
            $short = rtrim (mb_substr ($text, 0, $length, 'UTF-8')) . '…';
            if ($short !== '…' && self::width ($short, $size, $bold) <= $room)
            {
                return $short;
            }
        }

        return '';
    }

    /**
     * The text broken at spaces into lines that fit, or null when it needs more lines or a word is too wide.
     *
     * @return non-empty-list<string>|null
     */
    public static function wrap (string $text, float $size, float $room, int $lines): ?array
    {
        $out = [''];
        foreach (explode (' ', $text) as $word)
        {
            $last = array_key_last ($out);
            $long = $out [$last] === ''
                    ? $word
                    : $out [$last] . ' ' . $word;
            if (self::width ($long, $size) <= $room)
            {
                $out [$last] = $long;
                continue;
            }
            if ($out [$last] === '' || self::width ($word, $size) > $room)
            {
                return null;
            }
            $out [] = $word;
        }

        return count ($out) > $lines
               ? null
               : $out;
    }
}
