<?php

declare(strict_types=1);

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Polygon;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\AreaSeries;
use Phinor\Chart\Series\BandSeries;
use Phinor\Chart\Series\LineSeries;
use Phinor\Chart\Series\LineStyle;
use Phinor\Chart\SeriesLabels;
use Phinor\Chart\Size;

const QUARTILES = [
    'Lowest'         => [28, 25, 22, 20, 24, 26, 27, 29],
    'Lower quartile' => [48, 46, 44, 43, 45, 47, 46, 49],
    'Median'         => [59, 58, 57, 55, 57, 58, 60, 61],
    'Upper quartile' => [70, 71, 69, 68, 70, 69, 72, 73],
    'Highest'        => [94, 95, 92, 93, 95, 94, 96, 97],
];

function subjectChart (int $terms = 8): Chart
{
    $names = array_keys (QUARTILES);
    $cut   = static fn (array $values): array => array_slice ($values, 0, $terms);
    $chart = new Chart ('Mathematics', ValueAxis::percentage ())->categories ($cut (TERMS))->labels (SeriesLabels::AtLineEnds);
    foreach (Palette::BANDS as $index => $colour)
    {
        $chart = $chart->add (new BandSeries ($cut (QUARTILES [$names [$index]]), $cut (QUARTILES [$names [$index + 1]]), $colour));
    }
    foreach (QUARTILES as $name => $values)
    {
        $chart = $chart->add (new LineSeries ($name, $cut ($values), '#8a6d1d', $name === 'Median' ? LineStyle::Dashed : LineStyle::Hidden, false));
    }

    return $chart->add (new LineSeries ('Pupil', $cut ([71, 68, 63, 60, 62, 66, 70, 75]), Palette::INK, emphasis: true));
}

it ('draws a band between its limits', function (): void
{
    $drawing = ChartLayout::draw (new Chart ('T', ValueAxis::percentage ())->categories (['A', 'B'])->add (new BandSeries ([20, 40], [60, 80], '#bfe2c1')), new Size (700, 350));
    $y       = static fn (float $value): float => $drawing->plot->bottom - $value / 100 * $drawing->plot->height ();
    $heights = array_map (static fn (Point $point): float => $point->y, shapesOf ($drawing, Polygon::class, 'band') [0]->points);

    foreach ([60, 80, 40, 20] as $index => $value)
    {
        expect ($heights [$index])->toEqualWithDelta ($y ($value), 0.001);
    }
});

it ('leaves a gap in a band', function (): void
{
    $drawing = ChartLayout::draw (new Chart ('T')->categories (['A', 'B', 'C', 'D', 'E'])->add (new BandSeries ([1, 1, null, 1, 1], [2, 2, 2, 2, 2], '#bfe2c1')), new Size (700, 350));

    expect (shapesOf ($drawing, Polygon::class, 'band'))->toHaveCount (2);
});

it ('draws one term as a short column', function (): void
{
    $drawing = ChartLayout::draw (subjectChart (1), new Size (860, 350));
    $x       = array_map (static fn (Point $point): float => $point->x, shapesOf ($drawing, Polygon::class, 'band') [0]->points);

    expectTextInside ($drawing);
    expect (max ($x) - min ($x))->toEqualWithDelta (40.0, 0.001);
});

it ('draws a band below the grid and the grid below the line', function (): void
{
    $drawing = ChartLayout::draw (subjectChart (), new Size (860, 350));
    $first   = static fn (string $type, string $class): int => array_search (shapesOf ($drawing, $type, $class) [0], $drawing->shapes, true);

    expect ($first (Polygon::class, 'band'))->toBeLessThan ($first (Line::class, 'grid'))
        ->and ($first (Line::class, 'grid'))->toBeLessThan ($first (Polyline::class, 'line'));
});

it ('names quartiles in the tooltip but not the bands', function (): void
{
    $rows = shapesOf (ChartLayout::draw (subjectChart (), new Size (860, 350)), Rect::class, 'hit') [0]->hover->rows ?? [];

    expect (array_map (static fn ($row): string => $row->name, $rows))->toBe (['Highest', 'Pupil', 'Upper quartile', 'Median', 'Lower quartile', 'Lowest']);
});

it ('stacks areas', function (): void
{
    $drawing = ChartLayout::draw (new Chart ('T')->categories (['A', 'B'])->add (new AreaSeries ('a', [30, 30], stacked: true), new AreaSeries ('b', [20, null], stacked: true)), new Size (700, 350));
    $areas   = shapesOf ($drawing, Polygon::class, 'area');

    expect ($areas)->toHaveCount (2)
        ->and ($areas [1]->points [0]->y)->toEqualWithDelta ($drawing->plot->top, 0.001)
        ->and ($areas [0]->fill)->toBe (Palette::series (0));
});

it ('draws a plain area softly with a line on top', function (): void
{
    $drawing = ChartLayout::draw (new Chart ('T')->categories (['A', 'B'])->add (new AreaSeries ('a', [30, 40], '#000000')), new Size (700, 350));

    expect (shapesOf ($drawing, Polygon::class, 'area') [0]->fill)->toBe ('#bfbfbf')
        ->and (shapesOf ($drawing, Polyline::class, 'line') [0]->stroke->colour)->toBe ('#000000')
        ->and (Palette::className (Palette::soft (Palette::series (1))))->toBe ('series-2-soft');
});

it ('matches the saved subject picture', function (): void
{
    expectSample ('subject', subjectChart ()->toSvg (new Size (860, 350)));
});
