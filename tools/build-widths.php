<?php

declare(strict_types=1);

/*
 * Writes data/widths.php: the width of each character as a share of the font size, the widest of the fonts given.
 * Usage: php tools/build-widths.php opensans.ttf arial.ttf
 */
$fonts = array_slice ($argv, 1);
if ($fonts === [])
{
    fwrite (STDERR, "Name at least one TrueType font.\n");
    exit (1);
}

$characters = array_map (mb_chr (...), [...range (0x20, 0x7E), ...range (0xA0, 0x17F)]);
$characters = [...$characters, ...mb_str_split ('–—‘’“”•…')];

// Advance widths are measured between two bars, because imagettfbbox () leaves out the space round a character.
$advance = static function (string $font, string $text): float
{
    $width = static function (string $text) use ($font): int
    {
        $box = imagettfbbox (750, 0, $font, $text) ?: throw new RuntimeException ("Cannot read $font");

        return $box [2] - $box [0];
    };

    return ($width ("|$text|") - $width ('||')) / 1000;
};

$lines = [];
foreach ($characters as $character)
{
    $widths   = array_map (static fn (string $font): float => $advance ($font, $character), $fonts);
    $lines [] = sprintf ('    %s => %.3f,', var_export ($character, true), max ($widths));
}

file_put_contents (dirname (__DIR__) . '/data/widths.php', "<?php\n\n// Written by tools/build-widths.php. Do not edit.\nreturn [\n" . implode ("\n", $lines) . "\n];\n");
