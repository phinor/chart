<?php

declare(strict_types=1);

use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\HoverRow;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\Series\BandSeries;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\LineSeries;
use Phinor\Chart\Size;

/** @param list<string> $dates */
function drawDates (array $dates, Phinor\Chart\Series\Series ...$series): Drawing
{
    return ChartLayout::draw (new Chart ('T')->dates (array_map (static fn (string $date): DateTimeImmutable => new DateTimeImmutable ($date), $dates))->add (...$series), new Size (700, 350));
}

/** @return list<float> */
function markerPositions (Drawing $drawing): array
{
    return array_map (static fn (Circle $circle): float => $circle->centre->x, shapesOf ($drawing, Circle::class, 'marker'));
}

it ('spaces dates by time', function (): void
{
    [$a, $b, $c] = markerPositions (drawDates (['2026-01-01', '2026-01-11', '2026-01-31'], new LineSeries ('x', [1, 2, 3])));

    expect ($c - $b)->toEqualWithDelta (2 * ($b - $a), 0.01);
});

it ('sorts dates and their values', function (): void
{
    $drawing = drawDates (['2026-03-01', '2026-01-01', '2026-02-01'], new LineSeries ('x', [30, 10, 20]), new BandSeries ([3, 1, 2], [6, 4, 5], '#bfe2c1'));
    $markers = shapesOf ($drawing, Circle::class, 'marker');
    $areas   = shapesOf ($drawing, Rect::class, 'hit');

    expect ($markers [0]->centre->x)->toBeLessThan ($markers [1]->centre->x)
        ->and ($markers [0]->centre->y)->toBeGreaterThan ($markers [1]->centre->y)
        ->and ($markers [1]->centre->y)->toBeGreaterThan ($markers [2]->centre->y)
        ->and (array_map (static fn (Rect $area): string => $area->hover->heading ?? '', $areas))->toBe (['2026-01-01', '2026-02-01', '2026-03-01']);
});

it ('accepts two readings on one day', function (): void
{
    $drawing = drawDates (['2026-01-01', '2026-02-01', '2026-02-01', '2026-03-01'], new LineSeries ('x', [1, 2, 3, 4]));
    $areas   = shapesOf ($drawing, Rect::class, 'hit');

    expect ($areas)->toHaveCount (3)
        ->and (array_map (static fn (HoverRow $row): string => $row->value, $areas [1]->hover->rows ?? []))->toBe (['3', '2'])
        ->and (array_map (static fn (Text $text): string => $text->text, shapesOf ($drawing, Text::class, 'category')))->toBe (['2026-01-01', '2026-02-01', '2026-03-01']);
});

it ('accepts one date, or one date repeated', function (array $dates): void
{
    $drawing = drawDates ($dates, new LineSeries ('x', array_fill (0, count ($dates), 5)));

    expect (markerPositions ($drawing) [0])->toEqualWithDelta (($drawing->plot->left + $drawing->plot->right) / 2, 0.001)
        ->and (shapesOf ($drawing, Rect::class, 'hit'))->toHaveCount (1);
})->with ([[['2026-01-01']], [['2026-01-01', '2026-01-01']]]);

it ('leaves out dates that would overlap, but keeps the last', function (): void
{
    $dates   = array_map (static fn (int $day): string => sprintf ('2026-01-%02d', $day), range (1, 30));
    $drawing = drawDates ($dates, new LineSeries ('x', range (1, 30)));
    $texts   = shapesOf ($drawing, Text::class, 'category');

    expectTextInside ($drawing);
    expect (count ($texts))->toBeGreaterThan (4)->toBeLessThan (12)
        ->and ($texts [count ($texts) - 1]->text)->toBe ('2026-01-30')
        ->and (shapesOf ($drawing, Rect::class, 'hit'))->toHaveCount (30);
    for ($i = 1; $i < count ($texts); $i++)
    {
        expect ($texts [$i]->at->x - $texts [$i - 1]->at->x)->toBeGreaterThan (60.0);
    }
});

it ('writes dates the way it is told', function (): void
{
    $chart = new Chart ('T')->dates ([new DateTimeImmutable ('2026-01-05')], static fn (DateTimeInterface $date): string => $date->format ('j M'))->add (new LineSeries ('x', [1]));

    expect (shapesOf (ChartLayout::draw ($chart, new Size (700, 350)), Text::class, 'category') [0]->text)->toBe ('5 Jan');
});

it ('moves a date at the edge inwards rather than shortening it', function (): void
{
    $drawing = drawDates (['2026-01-01', '2026-01-02', '2026-12-31'], new BarSeries ('x', [1, 2, 3]));

    expectTextInside ($drawing);
    expect (array_map (static fn (Text $text): string => $text->text, shapesOf ($drawing, Text::class, 'category')))->toBe (['2026-01-01', '2026-12-31']);
});
