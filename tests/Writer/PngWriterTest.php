<?php

declare(strict_types=1);

use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Drawing\PlotArea;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Polygon;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Stroke;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Size;
use Phinor\Chart\Tooltip;
use Phinor\Chart\Writer\PngWriter;

function pngOf (Shape ...$shapes): GdImage
{
    $drawing = new Drawing (new Size (100, 60), new PlotArea (0, 0, 100, 60), array_values ($shapes), 'T', Tooltip::Nearest);

    return imagecreatefromstring (PngWriter::write ($drawing, OPEN_SANS, OPEN_SANS_BOLD)) ?: throw new RuntimeException ('Not a picture');
}

/** @return array{int, int, int} */
function pixel (GdImage $image, int $x, int $y): array
{
    $colour = imagecolorsforindex ($image, (int) imagecolorat ($image, $x, $y));

    return [$colour ['red'], $colour ['green'], $colour ['blue']];
}

/** The part of the picture that holds anything but white. @return array{int, int, int, int} Left, top, right, bottom. */
function inkBox (GdImage $image): array
{
    $box = [PHP_INT_MAX, PHP_INT_MAX, -1, -1];
    for ($x = 0; $x < imagesx ($image); $x++)
    {
        for ($y = 0; $y < imagesy ($image); $y++)
        {
            if (array_sum (pixel ($image, $x, $y)) < 600)
            {
                $box = [min ($box [0], $x), min ($box [1], $y), max ($box [2], $x), max ($box [3], $y)];
            }
        }
    }

    return $box;
}

it ('makes a PNG of the exact size', function (): void
{
    $info = getimagesizefromstring (groupedChart ()->toPng (new Size (700, 390), OPEN_SANS)) ?: [];

    expect ([$info [0] ?? 0, $info [1] ?? 0, $info ['mime'] ?? ''])->toBe ([700, 390, 'image/png']);
});

it ('draws each shape in its place and colour', function (): void
{
    $blue  = [37, 125, 224];
    $image = pngOf (
        new Rect (10, 10, 20, 20, '#257de0', 4),
        new Circle (new Point (50, 20), 8, '#257de0'),
        new Polygon ([new Point (70, 10), new Point (90, 10), new Point (90, 30), new Point (70, 30)], '#257de0'),
        new Line (new Point (10, 50), new Point (90, 50), new Stroke ('#257de0', 4)),
    );

    foreach ([[20, 20], [50, 20], [80, 20], [50, 50]] as [$x, $y])
    {
        expect (pixel ($image, $x, $y))->toBe ($blue);
    }
    foreach ([[5, 5], [40, 20], [60, 20], [50, 40], [50, 56]] as [$x, $y])
    {
        expect (pixel ($image, $x, $y))->toBe ([255, 255, 255]);
    }
    expect (array_sum (pixel ($image, 10, 10)))->toBeGreaterThan (array_sum ($blue) + 100);
});

it ('draws a sloping line with its bends', function (): void
{
    $image = pngOf (new Polyline ([new Point (10, 50), new Point (50, 10), new Point (90, 50)], new Stroke ('#000000', 3)));

    expect (array_sum (pixel ($image, 30, 30)))->toBeLessThan (120)
        ->and (array_sum (pixel ($image, 50, 10)))->toBeLessThan (120)
        ->and (pixel ($image, 50, 30))->toBe ([255, 255, 255]);
});

it ('leaves gaps in a dashed line, also across bends', function (): void
{
    $image = pngOf (new Polyline ([new Point (10, 30), new Point (13, 30), new Point (90, 30)], new Stroke ('#000000', 2, [6, 4])));

    expect (pixel ($image, 12, 30))->toBe ([0, 0, 0])
        ->and (pixel ($image, 18, 30))->toBe ([255, 255, 255])
        ->and (pixel ($image, 23, 30))->toBe ([0, 0, 0])
        ->and (pixel ($image, 28, 30))->toBe ([255, 255, 255]);
});

it ('draws a ring round a marker', function (): void
{
    $image = pngOf (new Rect (0, 0, 100, 60, '#000000'), new Circle (new Point (50, 30), 8, '#257de0', new Stroke ('#ffffff', 3)));

    expect (pixel ($image, 50, 30))->toBe ([37, 125, 224])
        ->and (pixel ($image, 58, 30))->toBe ([255, 255, 255])
        ->and (pixel ($image, 62, 30))->toBe ([0, 0, 0]);
});

it ('does not draw shapes without a fill', function (): void
{
    expect (inkBox (pngOf (new Rect (10, 10, 50, 40, null), new Circle (new Point (50, 30), 10, null)))) ->toBe ([PHP_INT_MAX, PHP_INT_MAX, -1, -1]);
});

it ('places text by its anchor', function (Anchor $anchor, int $left, int $right): void
{
    $box = inkBox (pngOf (new Text (new Point (50, 30), 'HHHH', 12, '#000000', $anchor)));

    expect ($box [0])->toBeGreaterThanOrEqual ($left)
        ->and ($box [2])->toBeLessThanOrEqual ($right)
        ->and ($box [3])->toBeGreaterThanOrEqual (28)->toBeLessThanOrEqual (30);
})->with ([
    [Anchor::Start, 49, 90],
    [Anchor::Middle, 25, 75],
    [Anchor::End, 10, 51],
]);

it ('turns upright text to read from the bottom', function (): void
{
    [$left, $top, $right, $bottom] = inkBox (pngOf (new Text (new Point (50, 55), 'HHHH', 12, '#000000', upright: true)));

    expect ($bottom - $top)->toBeGreaterThan (2 * ($right - $left))
        ->and ($bottom)->toBeLessThanOrEqual (55)
        ->and ($right)->toBeLessThanOrEqual (51);
});

it ('draws every kind of chart', function (Chart $chart): void
{
    [$left, $top, $right, $bottom] = inkBox (imagecreatefromstring ($chart->toPng (new Size (700, 390), OPEN_SANS, OPEN_SANS_BOLD)) ?: throw new RuntimeException ());

    expect ($right - $left)->toBeGreaterThan (500)->and ($bottom - $top)->toBeGreaterThan (250);
})->with ([
    'lines'         => [fn () => longitudinalChart ()],
    'bands'         => [fn () => subjectChart ()],
    'bars'          => [fn () => groupedChart ()],
    'variable bars' => [fn () => calculationChart ()],
    'scatter'       => [fn () => pairsChart (new Phinor\Chart\Series\ScatterSeries ('s', pointsOf ([[10, 20], [60, 70], [100, 100]]), trendLine: true))],
]);

it ('says when a font is missing or is not a font', function (string $font, ?string $bold): void
{
    $chart = new Chart ('T')->categories (['A'])->add (new BarSeries ('a', [1]));

    expect (static fn (): string => $chart->toPng (new Size (100, 100), $font, $bold))->toThrow (RuntimeException::class, 'font');
})->with ([
    ['/nowhere/font.ttf', null],
    [OPEN_SANS, '/nowhere/bold.ttf'],
    [__FILE__, null],
]);

it ('draws italic text in the italic font, or in the first font without one', function (): void
{
    $drawing = new Drawing (new Size (60, 30), new PlotArea (0, 0, 60, 30), [new Text (new Point (5, 20), '(48)', 14, '#191919', italic: true)], 'T', Tooltip::Nearest);

    expect (PngWriter::write ($drawing, OPEN_SANS, italicFont: OPEN_SANS_BOLD))->toBe (PngWriter::write ($drawing, OPEN_SANS_BOLD))
        ->and (PngWriter::write ($drawing, OPEN_SANS))->not->toBe (PngWriter::write ($drawing, OPEN_SANS_BOLD));
});
