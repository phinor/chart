<?php

declare(strict_types=1);

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\Palette;
use Phinor\Chart\ReferenceLine;
use Phinor\Chart\Series\BarBracket;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\LineSeries;
use Phinor\Chart\Series\VariableBar;
use Phinor\Chart\Series\VariableBarSeries;
use Phinor\Chart\Size;
use Phinor\Chart\Tooltip;

function drawBars (int $categories, Phinor\Chart\Series\Series ...$series): Drawing
{
    return ChartLayout::draw (new Chart ('T')->categories (array_map (strval (...), range (1, $categories)))->add (...$series), new Size (700, 350));
}

function groupedChart (): Chart
{
    return new Chart ('Symbol distribution', new ValueAxis (title: 'Number of pupils', whole: true))
        ->categories (['0-9', '10-19', '20-29', '30-39', '40-49', '50-59', '60-69', '70-79', '80-89', '90-100'], 'Percentage range')
        ->add (new BarSeries ('10 A', [0, 0, 1, 2, 4, 7, 9, 5, 2, 1]), new BarSeries ('10 B', [0, 1, 0, 3, 6, 8, 6, 4, 1, 0]), new BarSeries ('10 C', [0, 0, 2, 2, 5, 6, 8, 6, 3, 2]));
}

it ('groups bars without overlap', function (): void
{
    $bars = shapesOf (drawBars (4, new BarSeries ('a', [1, 2, 3, 4]), new BarSeries ('b', [1, 2, 3, 4]), new BarSeries ('c', [1, 2, 3, 4])), Rect::class, 'bar');
    usort ($bars, static fn (Rect $a, Rect $b): int => $a->x <=> $b->x);

    expect ($bars)->toHaveCount (12);
    for ($i = 1; $i < 12; $i++)
    {
        expect ($bars [$i]->x)->toBeGreaterThanOrEqual ($bars [$i - 1]->x + $bars [$i - 1]->width + 1.999);
    }
});

it ('still draws bars that have almost no room', function (): void
{
    $bars = shapesOf (drawBars (300, new BarSeries ('a', array_fill (0, 300, 5)), new BarSeries ('b', array_fill (0, 300, 5))), Rect::class, 'bar');

    expect (min (array_map (static fn (Rect $bar): float => $bar->width, $bars)))->toBeGreaterThan (0.0);
});

it ('keeps bars to a sensible width', function (): void
{
    expect (shapesOf (drawBars (1, new BarSeries ('a', [5])), Rect::class, 'bar') [0]->width)->toBe (48.0);
});

it ('stacks bars to their total', function (): void
{
    $drawing = drawBars (1, new BarSeries ('a', [30], stacked: true), new BarSeries ('b', [20], stacked: true));
    [$lower, $upper] = shapesOf ($drawing, Rect::class, 'bar');

    expect ($upper->y)->toEqualWithDelta ($drawing->plot->top, 0.001)
        ->and ($upper->x)->toBe ($lower->x)
        ->and ($upper->radiusTop)->toBeGreaterThan (0.0)
        ->and ($lower->radiusTop)->toBe (0.0)
        ->and ($lower->y)->toBeGreaterThan ($upper->y + $upper->height);
});

it ('draws negative bars below zero', function (): void
{
    $drawing = drawBars (2, new BarSeries ('a', [10, -10]));
    [$up, $down] = shapesOf ($drawing, Rect::class, 'bar');

    expect ($down->y)->toEqualWithDelta ($up->y + $up->height, 0.001)
        ->and ($down->radiusBottom)->toBe (4.0)
        ->and ($down->radiusTop)->toBe (0.0);
});

it ('stands bars on the axis when zero is out of the picture', function (): void
{
    $drawing = ChartLayout::draw (new Chart ('T', new ValueAxis (min: 100, max: 200))->categories (['A'])->add (new BarSeries ('a', [150])), new Size (700, 350));
    $bar     = shapesOf ($drawing, Rect::class, 'bar') [0];

    expect ($bar->y + $bar->height)->toEqualWithDelta ($drawing->plot->bottom, 0.001);
});

it ('draws bars before lines', function (): void
{
    $drawing = drawBars (2, new LineSeries ('l', [1, 2]), new BarSeries ('a', [1, 2]));
    $places  = static fn (string $type): array => array_keys (array_filter ($drawing->shapes, static fn (object $shape): bool => $shape instanceof $type && in_array ($shape->class, ['bar', 'line'], true)));

    expect (max ($places (Rect::class)))->toBeLessThan (min ($places (Polyline::class)));
});

it ('gives each bar its own colour', function (): void
{
    $drawing = drawBars (2, new BarSeries ('a', [1, 2], colours: ['#111111', '#222222']));

    expect (array_map (static fn (Rect $bar): ?string => $bar->fill, shapesOf ($drawing, Rect::class, 'bar')))->toBe (['#111111', '#222222'])
        ->and (shapesOf ($drawing, Rect::class, 'bar') [1]->hover?->rows [0]->colour)->toBe ('#222222');
});

it ('prints values on a few single bars', function (): void
{
    expect (array_map (static fn (Text $text): string => $text->text, shapesOf (drawBars (2, new BarSeries ('a', [1, 2.5])), Text::class, 'value')))->toBe (['1', '2.5'])
        ->and (shapesOf (drawBars (13, new BarSeries ('a', range (1, 13))), Text::class, 'value'))->toBe ([])
        ->and (shapesOf (drawBars (1, new BarSeries ('a', [1]), new BarSeries ('b', [1])), Text::class, 'value'))->toBe ([]);
});

it ('moves a value clear of the reference line', function (): void
{
    $draw = static fn (float $line, string $colour): Drawing => ChartLayout::draw (
        new Chart ('T', ValueAxis::percentage ())->categories (['A'])->add (new BarSeries ('a', [69], $colour))->reference (new ReferenceLine ($line, 'Final')),
        new Size (700, 350),
    );
    $top    = shapesOf ($draw (71.7, '#257de0'), Rect::class, 'bar') [0]->y;
    $inside = shapesOf ($draw (71.7, '#257de0'), Text::class, 'value-inside') [0];

    expect ($inside->at->y)->toBeGreaterThan ($top)
        ->and ($inside->fill)->toBe (Palette::SURFACE)
        ->and (shapesOf ($draw (71.7, '#faedab'), Text::class, 'value-inside') [0]->fill)->toBe (Palette::INK)
        ->and (shapesOf ($draw (30, '#257de0'), Text::class, 'value') [0]->at->y)->toBeLessThan ($top);
});

it ('keeps the value of the highest bar off the edge of the picture', function (Chart $chart): void
{
    foreach ([false, true] as $compact)
    {
        $drawing = ChartLayout::draw ($chart, new Size (640, 340), $compact);
        $values  = shapesOf ($drawing, Text::class, 'value');

        expect ($values)->not->toBeEmpty ()
            ->and (shapesOf ($drawing, Rect::class, 'bar') [0]->y)->toEqualWithDelta ($drawing->plot->top, 0.001)
            ->and (min (array_map (static fn (Text $text): float => $text->at->y - $text->size, $values)))->toBeGreaterThanOrEqual (8.0);
    }
})->with ([
    'bars'          => [fn () => new Chart ('T', new ValueAxis (title: 'Days', whole: true))->categories (['Absent'])->add (new BarSeries ('Days', [4]))],
    'variable bars' => [fn () => new Chart ('T', ValueAxis::percentage ())->add (new VariableBarSeries ([new BarBracket ('', [new VariableBar ('Test', 100, 1, '100')])]))],
]);

it ('can point at a zero bar', function (): void
{
    $drawing = drawBars (2, new BarSeries ('a', [0, 5]));
    $hit     = shapesOf ($drawing, Rect::class, 'hit') [0];

    expect ($hit->height)->toBe (8.0)
        ->and ($hit->hover?->heading)->toBe ('1')
        ->and ($hit->hover?->rows [0]->value)->toBe ('0')
        ->and ($hit->hover?->guide)->toBeNull ();
});

it ('covers whole categories when asked', function (): void
{
    $chart = groupedChart ();
    $areas = shapesOf (ChartLayout::draw ($chart->tooltip (Tooltip::WholeCategory), new Size (700, 350)), Rect::class, 'hit');
    $rows  = $areas [4]->hover->rows ?? [];

    expect ($areas)->toHaveCount (10)
        ->and ($rows)->toHaveCount (3)
        ->and ($rows [0]->at->x)->not->toBe ($rows [1]->at->x)
        ->and (array_filter (shapesOf (ChartLayout::draw ($chart->tooltip (Tooltip::WholeCategory), new Size (700, 350)), Rect::class, 'bar'), static fn (Rect $bar): bool => $bar->hover !== null))->toBe ([]);
});

it ('matches saved pictures', function (): void
{
    expectSample ('grouped', groupedChart ()->toSvg (new Size (700, 390)));

    $combined = new Chart ('Averages', ValueAxis::percentage ())
        ->categories (['English', 'Afrikaans', 'Mathematics', 'Physical Sciences'])
        ->add (new BarSeries ('Pupil', [71, 60, 54, 66]), new LineSeries ('Grade average', [62, 58, 60, 59]));
    expectSample ('combination', $combined->toSvg (new Size (700, 350)));
});
