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
     * The text broken into lines that fit, at spaces where it can be. What does not fit in the last line is left out,
     * with an ellipsis in its place.
     *
     * @return non-empty-list<string>
     */
    public static function lines (string $text, float $size, float $room, int $most, bool $bold = false): array
    {
        $out = [''];
        foreach (explode (' ', mb_scrub ($text, 'UTF-8')) as $word)
        {
            $last = array_key_last ($out);
            $long = $out [$last] === ''
                    ? $word
                    : $out [$last] . ' ' . $word;
            if (self::width ($long, $size, $bold) <= $room)
            {
                $out [$last] = $long;
                continue;
            }

            foreach (self::pieces ($word, $size, $room, $bold) as $piece)
            {
                $out [] = $piece;
            }
        }
        if ($out [0] === '' && count ($out) > 1)
        {
            array_shift ($out);
        }

        return count ($out) <= $most
               ? $out
               : [...array_slice ($out, 0, $most - 1), self::fit (implode (' ', array_slice ($out, $most - 1)), $size, $room, $bold)];
    }

    /**
     * A word cut into pieces that fit. Each has at least one character.
     *
     * @return non-empty-list<string>
     */
    private static function pieces (string $word, float $size, float $room, bool $bold): array
    {
        $out = [''];
        foreach (mb_str_split ($word, 1, 'UTF-8') as $character)
        {
            $last = array_key_last ($out);
            if ($out [$last] === '' || self::width ($out [$last] . $character, $size, $bold) <= $room)
            {
                $out [$last] .= $character;
            }
            else
            {
                $out [] = $character;
            }
        }

        return $out;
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
