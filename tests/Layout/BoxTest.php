<?php

declare(strict_types=1);

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Polygon;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\Layout\TextMeasure;
use Phinor\Chart\Palette;
use Phinor\Chart\ReferenceLine;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\Box;
use Phinor\Chart\Series\BoxSeries;
use Phinor\Chart\Size;

function boxes (?Box ...$boxes): Chart
{
    return new Chart ('Marks', ValueAxis::percentage ())
        ->categories (array_map (static fn (int $index): string => "Class $index", array_keys (array_values ($boxes))))
        ->add (new BoxSeries (array_values ($boxes)));
}

function boxDrawing (Chart $chart, int $width = 760): Drawing
{
    return ChartLayout::draw ($chart, new Size ($width, 340));
}

test ('lines mark the five values on the scale of the axis', function (): void
{
    $drawing = boxDrawing (boxes (new Box (20, 40, 50, 60, 90)));
    $plot    = $drawing->plot;
    $shares  = array_map (static fn (Line $line): float => round (($line->from->x - $plot->left) / $plot->width (), 4), shapesOf ($drawing, Line::class, 'box-line'));

    expect ($shares)->toBe ([0.2, 0.4, 0.5, 0.6, 0.9])
        ->and (textsOf ($drawing, 'box-value'))->toBe (['20', '40', '50', '60', '90'])
        ->and (textsOf ($drawing, 'tick'))->toBe (['0%', '100%']);
});

test ('the quarters run from red to green and touch each other', function (): void
{
    $drawing  = boxDrawing (boxes (new Box (20, 40, 50, 60, 90)));
    $lines    = shapesOf ($drawing, Line::class, 'box-line');
    $quarters = shapesOf ($drawing, Polygon::class, 'box-quarter');

    expect (array_column ($quarters, 'fill'))->toBe (Palette::BANDS);
    foreach ($quarters as $index => $quarter)
    {
        $x = array_column ($quarter->points, 'x');
        expect (min ($x))->toBe ($lines [$index]->from->x)->and (max ($x))->toBe ($lines [$index + 1]->from->x);
    }
});

test ('a quarter at the end of the axis stays inside the round end', function (): void
{
    $drawing = boxDrawing (boxes (new Box (0, 0.5, 50, 99.5, 100)));
    $first   = shapesOf ($drawing, Polygon::class, 'box-quarter') [0];
    $edge    = shapesOf ($drawing, Polyline::class, 'box-outline') [0]->points;
    $lines   = shapesOf ($drawing, Line::class, 'box-line');
    $tall    = max (array_column ($edge, 'y')) - min (array_column ($edge, 'y'));

    expect (max (array_column ($first->points, 'y')) - min (array_column ($first->points, 'y')))->toBeLessThan ($tall - 1)
        ->and ($lines)->toHaveCount (3)
        ->and ($lines [0]->to->y - $lines [0]->from->y)->toBeLessThan ($tall - 1)
        ->and ($lines [1]->to->y - $lines [1]->from->y)->toEqualWithDelta ($tall, 0.01);
});

test ('a value at the end of the axis stays clear of the round end', function (float $highest, float $most): void
{
    $chart   = new Chart ('Marks', new ValueAxis (0, $most))->add (new BoxSeries ([new Box (0, 0, 0, 0, $highest)]));
    $drawing = boxDrawing ($chart);
    $text    = shapesOf ($drawing, Text::class, 'box-value') [0];
    $edge    = array_filter (shapesOf ($drawing, Polyline::class, 'box-outline') [0]->points, static fn (Point $point): bool => $point->x >= $text->at->x);
    $half    = TextMeasure::width ($text->text, $text->size) / 2;

    expect ($text->at->y - $half)->toBeGreaterThan (min (array_column ($edge, 'y')));
})->with ([[100.0, 100.0], [123456.75, 123456.75]]);

test ('a value without room before its line is left out, but the tooltip has all five', function (): void
{
    $drawing = boxDrawing (boxes (new Box (0, 68, 68, 69, 87)));
    $hover   = shapesOf ($drawing, Rect::class, 'hit') [0]->hover;

    expect (textsOf ($drawing, 'box-value'))->toBe (['68', '87'])
        ->and (shapesOf ($drawing, Polygon::class, 'box-quarter'))->toHaveCount (3)
        ->and ($hover?->heading)->toBe ('Class 0')
        ->and (array_column ($hover->rows ?? [], 'name'))->toBe (['Highest', 'Upper quartile', 'Median', 'Lower quartile', 'Lowest'])
        ->and (array_column ($hover->rows ?? [], 'value'))->toBe (['87%', '69%', '68%', '68%', '0%']);
});

test ('the tooltip can use other names', function (): void
{
    $chart = new Chart ('Punte')->categories (['Klas'])->add (new BoxSeries ([new Box (1, 2, 3, 4, 5)], ['Laagste', 'Onderste kwartiel', 'Mediaan', 'Boonste kwartiel', 'Hoogste']));

    expect (shapesOf (boxDrawing ($chart), Rect::class, 'hit') [0]->hover?->text ())->toBe ("Klas\nHoogste: 5\nBoonste kwartiel: 4\nMediaan: 3\nOnderste kwartiel: 2\nLaagste: 1");
});

test ('null has an empty bar', function (): void
{
    $drawing = boxDrawing (boxes (null, new Box (1, 2, 3, 4, 5)));

    expect (shapesOf ($drawing, Polyline::class, 'box-outline'))->toHaveCount (2)
        ->and (shapesOf ($drawing, Line::class, 'box-line'))->toHaveCount (5)
        ->and (boxes (null)->isEmpty ())->toBeTrue ()
        ->and (boxes (null, new Box (1, 2, 3, 4, 5))->isEmpty ())->toBeFalse ();
});

test ('only a row with emphasis has a bold label', function (): void
{
    $labels = shapesOf (boxDrawing (boxes (new Box (1, 2, 3, 4, 5, emphasis: true), new Box (1, 2, 3, 4, 5))), Text::class, 'row-name');

    expect (array_column ($labels, 'bold'))->toBe ([true, false]);
});

test ('long labels, long values and a title stay inside the picture', function (int $width): void
{
    $chart = new Chart ('Pay', new ValueAxis (title: 'Rand each month', unit: ' rand'))
        ->categories (['Everybody who answered the question about their pay', 'Nobody'])
        ->add (new BoxSeries ([new Box (-1234.25, 45000.5, 61234.75, 80000, 123456.75, emphasis: true), null]));
    $drawing = boxDrawing ($chart, $width);
    $edge    = array_column (shapesOf ($drawing, Polyline::class, 'box-outline') [0]->points, 'y');

    expectTextInside ($drawing);
    expect (max ($edge) - min ($edge))->toBeGreaterThan (45);
})->with ([360, 760]);

test ('a chart without categories can be drawn', function (): void
{
    expect (shapesOf (boxDrawing (boxes ()), Polyline::class))->toBe ([]);
});

test ('the rows can be put in another order', function (): void
{
    [$first, $second] = [new Box (1, 2, 3, 4, 5), new Box (2, 3, 4, 5, 6)];

    expect (new BoxSeries ([$first, $second])->reorder ([1, 0])->boxes)->toBe ([$second, $first]);
});

test ('wrong boxes are refused', function (Closure $make, string $message): void
{
    expect ($make)->toThrow (InvalidArgumentException::class, $message);
})->with ([
    'the wrong order'  => [static fn (): Box => new Box (1, 3, 2, 4, 5), 'from the lowest to the highest'],
    'not a number'     => [static fn (): Box => new Box (1, 2, NAN, 4, 5), 'finite'],
    'four names'       => [static fn (): BoxSeries => new BoxSeries ([], ['a', 'b', 'c', 'd']), 'five names'],
    'another series'   => [static fn (): Chart => boxes (null)->add (new BarSeries ('n', [1])), 'cannot share'],
    'a reference line' => [static fn (): Chart => boxes (null)->reference (new ReferenceLine (50, 'Pass')), 'reference lines'],
]);

test ('the sample of boxes', function (): void
{
    expectSample ('boxes', boxes (new Box (29, 64, 78, 87, 100, emphasis: true), new Box (31, 57, 68, 69, 87), null)->toSvg (new Size (760, 340)));
});
