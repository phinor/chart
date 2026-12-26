<?php

declare(strict_types=1);

use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\Palette;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\ProportionSeries;
use Phinor\Chart\SeriesLabels;
use Phinor\Chart\Size;
use Phinor\Chart\Tooltip;

/** @param list<list<float|int>> $values */
function proportions (array $values): Chart
{
    return (new Chart ('Answers'))
        ->categories (array_map (static fn (int $index): string => "Question $index", array_keys ($values)))
        ->add (new ProportionSeries (['Low', 'Middle', 'High'], $values));
}

function proportionDrawing (Chart $chart, int $width = 760): Drawing
{
    return ChartLayout::draw ($chart, new Size ($width, 340), false);
}

test ('every bar has the full width, whatever its total', function (): void
{
    $bars = shapesOf (proportionDrawing (proportions ([[1, 1, 2], [30, 30, 60]])), Rect::class, 'bar');

    expect ($bars)->toHaveCount (6)
        ->and ($bars [0]->width)->toEqualWithDelta ($bars [3]->width, 0.01)
        ->and ($bars [2]->x + $bars [2]->width)->toEqualWithDelta ($bars [5]->x + $bars [5]->width, 0.01)
        ->and ($bars [2]->width)->toEqualWithDelta (372, 0.01);
});

test ('a share shows in its part only where it fits', function (): void
{
    expect (textsOf (proportionDrawing (proportions ([[1, 39, 60]])), 'step-value'))->toBe (['39%', '60%']);
});

test ('the ends are round, also when the first or last part is empty', function (): void
{
    $bars = shapesOf (proportionDrawing (proportions ([[0, 5, 5], [5, 5, 0]])), Rect::class, 'bar');

    expect (array_map (static fn (Rect $bar): array => [$bar->radiusLeft > 0, $bar->radiusRight > 0], $bars))
        ->toBe ([[true, false], [false, true], [true, false], [false, true]]);
});

test ('the tooltip gives the share and the count', function (): void
{
    $chart  = proportions ([[1, 0, 299]]);
    $one    = shapesOf (proportionDrawing ($chart), Rect::class, 'bar') [0]->hover;
    $whole  = shapesOf (proportionDrawing ($chart->tooltip (Tooltip::WholeCategory)), Rect::class, 'hit') [0]->hover;

    expect ($one?->heading)->toBe ('Question 0')
        ->and (array_column ($one->rows ?? [], 'value'))->toBe (['<1% (1)'])
        ->and (array_column ($whole->rows ?? [], 'value'))->toBe (['<1% (1)', '0% (0)', '>99% (299)']);
});

test ('a category with no answers has an empty bar', function (): void
{
    $drawing = proportionDrawing (proportions ([[0, 0, 0]]));

    expect (shapesOf ($drawing, Rect::class, 'bar'))->toBe ([])->and (shapesOf ($drawing, Rect::class, 'bar-empty'))->toHaveCount (1);
});

test ('the key names the parts, in rows that fit, unless names are turned off', function (): void
{
    $chart = proportions ([[1, 2, 3]]);

    expect (textsOf (proportionDrawing ($chart), 'key'))->toBe (['Low', 'Middle', 'High'])
        ->and (textsOf (proportionDrawing ($chart->labels (SeriesLabels::None)), 'key'))->toBe ([]);

    $parts   = array_map (static fn (int $index): string => "Quite a long name $index", range (1, 11));
    $drawing = proportionDrawing ((new Chart ('n'))->categories (['a'])->add (new ProportionSeries ($parts, [range (1, 11)])), 320);
    expect (textsOf ($drawing, 'key'))->toBe ($parts);
    expectTextInside ($drawing);
});

test ('the colours run from light to dark', function (): void
{
    expect (Palette::steps (1))->toHaveCount (1)
        ->and (Palette::steps (2))->toBe ([Palette::STEPS [0], Palette::STEPS [10]])
        ->and (Palette::steps (11))->toBe (Palette::STEPS)
        ->and (array_unique (Palette::steps (7)))->toHaveCount (7);
});

test ('dates can be sorted with their values', function (): void
{
    expect ((new ProportionSeries (['a', 'b'], [[1, 2], [3, 4]]))->reorder ([1, 0])->values)->toBe ([[3, 4], [1, 2]]);
});

test ('wrong values are refused', function (Closure $make, string $message): void
{
    expect ($make)->toThrow (InvalidArgumentException::class, $message);
})->with ([
    'no parts'       => [static fn (): ProportionSeries => new ProportionSeries ([], []), 'between 1 and 11'],
    'twelve parts'   => [static fn (): ProportionSeries => new ProportionSeries (array_map (strval (...), range (1, 12)), []), 'between 1 and 11'],
    'a missing part' => [static fn (): ProportionSeries => new ProportionSeries (['a', 'b'], [[1]]), 'one value for each part'],
    'below 0'        => [static fn (): ProportionSeries => new ProportionSeries (['a', 'b'], [[1, -1]]), 'below 0'],
    'another series' => [static fn (): Chart => proportions ([[1, 2, 3]])->add (new BarSeries ('n', [1])), 'cannot share'],
]);

test ('the sample of proportion bars', function (): void
{
    expectSample ('proportion', proportions ([[4, 9, 20], [12, 2, 1], [0, 0, 0]])->toSvg (new Size (760, 340)));
});
