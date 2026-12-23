<?php

declare(strict_types=1);

use Phinor\Chart\Layout\LabelSpreader;
use Phinor\Chart\Layout\TextMeasure;

it ('measures narrow and wide letters differently', function (): void
{
    expect (TextMeasure::width ('iiii', 12))->toBeLessThan (TextMeasure::width ('WWWW', 12) / 2)
        ->and (TextMeasure::width ('', 12))->toBe (0.0);
});

it ('never measures less than the real font', function (string $text, bool $bold): void
{
    // Measured large, because GD rounds to whole pixels.
    $box = imagettfbbox (1200 * 0.75, 0, $bold ? OPEN_SANS_BOLD : OPEN_SANS, $text);

    expect (TextMeasure::width ($text, 12, $bold))->toBeGreaterThanOrEqual (($box [2] - $box [0]) / 100);
})->with (['Mathematics', 'Lewensoriëntering', 'Physical Sciences 64', 'WWW iii', 'Ünïted — “Çedille”…'])->with ([false, true]);

it ('shortens to the room', function (): void
{
    $out = TextMeasure::fit ('November examination', 11, 60);

    expect ($out)->toEndWith ('…')
        ->and (TextMeasure::width ($out, 11))->toBeLessThanOrEqual (60.0)
        ->and (TextMeasure::fit ('Test', 11, 100))->toBe ('Test')
        ->and (TextMeasure::fit ('Test', 11, 3))->toBe ('')
        ->and (TextMeasure::fit ('June examination', 11, TextMeasure::width ('June …', 11)))->toBe ('June…');
});

it ('survives text that is not UTF-8', function (): void
{
    expect (TextMeasure::width ("bad\xB1byte", 12))->toBeGreaterThan (0.0)
        ->and (mb_check_encoding (TextMeasure::fit ("bad\xB1byte bad\xB1byte", 12, 60), 'UTF-8'))->toBeTrue ();
});

it ('wraps at spaces', function (): void
{
    $room = TextMeasure::width ('Information', 11) + 1;

    expect (TextMeasure::wrap ('Information Technology', 11, $room, 2))->toBe (['Information', 'Technology'])
        ->and (TextMeasure::wrap ('Short', 11, $room, 2))->toBe (['Short'])
        ->and (TextMeasure::wrap ('Information Technology and Computing', 11, $room, 2))->toBeNull ()
        ->and (TextMeasure::wrap ('Unbreakablewordhere', 11, 20, 2))->toBeNull ();
});

it ('spreads colliding labels and keeps their order', function (): void
{
    expect (LabelSpreader::spread (['a' => 50.0, 'b' => 52.0, 'c' => 200.0], 17, 0, 300))->toBe (['a' => 50.0, 'b' => 67.0, 'c' => 200.0])
        ->and (LabelSpreader::spread (['a' => 98.0, 'b' => 99.0], 17, 0, 100))->toBe (['a' => 83.0, 'b' => 100.0])
        ->and (LabelSpreader::spread (['low' => 90.0, 'high' => 10.0], 17, 0, 100))->toBe (['low' => 90.0, 'high' => 10.0])
        ->and (LabelSpreader::spread ([], 17, 0, 100))->toBe ([]);
});

it ('closes the gap when there are too many labels', function (): void
{
    $out = LabelSpreader::spread (array_fill (0, 30, 50.0), 17, 0, 100);

    expect (max ($out))->toBeLessThanOrEqual (100.001)
        ->and (min ($out))->toBeGreaterThanOrEqual (-0.001)
        ->and (count (array_unique (array_map (static fn (float $y): string => number_format ($y, 3), $out))))->toBe (30);
});
