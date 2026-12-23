<?php

declare(strict_types=1);

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\HoverRow;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\Layout\ScatterPlotter;
use Phinor\Chart\Series\ScatterPoint;
use Phinor\Chart\Series\ScatterSeries;
use Phinor\Chart\Size;

/**
 * @param list<array{float|int, float|int}> $pairs
 *
 * @return list<ScatterPoint>
 */
function pointsOf (array $pairs): array
{
    return array_map (static fn (array $pair): ScatterPoint => new ScatterPoint ($pair [0], $pair [1], "Pupil $pair[0]"), $pairs);
}

function pairsChart (ScatterSeries ...$series): Chart
{
    return new Chart ('Pairs analysis', ValueAxis::percentage ('Physical Sciences'), ValueAxis::percentage ('Mathematics'))->add (...$series);
}

function drawPairs (ScatterSeries ...$series): Drawing
{
    return ChartLayout::draw (pairsChart (...$series), new Size (700, 500));
}

it ('fits a trend line', function (): void
{
    expect (ScatterPlotter::trend (pointsOf ([[0, 1], [1, 3], [2, 5]])))->toEqual ([2.0, 1.0])
        ->and (ScatterPlotter::trend (pointsOf ([[5, 1], [5, 3]])))->toBeNull ()
        ->and (ScatterPlotter::trend (pointsOf ([[5, 1]])))->toBeNull ();
});

it ('places points on both axes', function (): void
{
    $drawing = drawPairs (new ScatterSeries ('s', pointsOf ([[50, 25]])));
    $point   = shapesOf ($drawing, Circle::class, 'point') [0];

    expectTextInside ($drawing);
    expect ($point->centre->x)->toEqualWithDelta (($drawing->plot->left + $drawing->plot->right) / 2, 0.001)
        ->and ($point->centre->y)->toEqualWithDelta ($drawing->plot->bottom - $drawing->plot->height () / 4, 0.001);
});

it ('clips the trend line to the plot', function (): void
{
    $line = shapesOf ($drawing = drawPairs (new ScatterSeries ('s', pointsOf ([[0, 0], [10, 100], [20, 100], [100, 100]]), trendLine: true)), Line::class, 'trend') [0];

    foreach ([$line->from, $line->to] as $end)
    {
        expect ($end->y)->toBeGreaterThanOrEqual ($drawing->plot->top - 0.001)->toBeLessThanOrEqual ($drawing->plot->bottom + 0.001)
            ->and ($end->x)->toBeGreaterThanOrEqual ($drawing->plot->left - 0.001)->toBeLessThanOrEqual ($drawing->plot->right + 0.001);
    }
});

it ('names the point in its tooltip', function (): void
{
    $hits = shapesOf (drawPairs (new ScatterSeries ('Grade 10', [new ScatterPoint (55, 61.5, 'Mokoena, Thandi'), new ScatterPoint (1, 2)])), Circle::class, 'hit');

    expect ($hits [0]->radius)->toBe (10.0)
        ->and ($hits [0]->hover?->heading)->toBe ('Mokoena, Thandi')
        ->and (array_map (static fn (HoverRow $row): string => "$row->name $row->value", $hits [0]->hover->rows ?? []))->toBe (['Mathematics 55%', 'Physical Sciences 61.5%'])
        ->and ($hits [1]->hover?->heading)->toBe ('Grade 10');
});

it ('draws an empty scatter chart', function (): void
{
    expect (shapesOf (drawPairs (new ScatterSeries ('s', [], trendLine: true)), Line::class))->toHaveCount (12)
        ->and (ChartLayout::draw (new Chart ('T')->add (new ScatterSeries ('s', pointsOf ([[1, 1]]))), new Size (300, 200))->plot->width ())->toBeGreaterThan (100.0);
});

it ('matches the saved scatter picture', function (): void
{
    $pairs = array_map (static fn (int $i): array => [35 + $i * 2, 30 + $i * 1.8 + ($i * 7 % 13)], range (0, 28));
    expectSample ('scatter', pairsChart (new ScatterSeries ('Grade 10', pointsOf ($pairs), trendLine: true))->toSvg (new Size (700, 500)));
});
