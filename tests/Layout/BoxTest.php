<?php

declare(strict_types=1);

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\Layout\TextMeasure;
use Phinor\Chart\Palette;
use Phinor\Chart\ReferenceLine;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\Box;
use Phinor\Chart\Series\BoxSeries;
use Phinor\Chart\SeriesLabels;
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

/** The place on the axis, from 0 to 100. */
function placeOf (Drawing $drawing, float $x): float
{
    return round (100 * ($x - $drawing->plot->left) / $drawing->plot->width (), 2);
}

/** @return array{float, float} Where a text starts and ends. */
function spanOf (Text $text): array
{
    $width = TextMeasure::width ($text->text, $text->size, $text->bold);
    $from  = $text->at->x - $width * match ($text->anchor) { Anchor::Start => 0, Anchor::Middle => 0.5, Anchor::End => 1 };

    return [$from, $from + $width];
}

test ('the bar runs from the lowest value to the highest, in four colours', function (): void
{
    $drawing = boxDrawing (boxes (new Box (20, 40, 50, 60, 90)));
    $bars    = shapesOf ($drawing, Rect::class, 'bar');

    expect (array_column ($bars, 'fill'))->toBe (Palette::BANDS)
        ->and (placeOf ($drawing, $bars [0]->x))->toBe (20.0)
        ->and (placeOf ($drawing, $bars [3]->x + $bars [3]->width))->toBe (90.0)
        ->and (array_map (static fn (Rect $bar): array => [$bar->radiusLeft > 0, $bar->radiusRight > 0], $bars))->toBe ([[true, false], [false, false], [false, false], [false, true]]);
    foreach ([40.0, 50.0, 60.0] as $index => $value)
    {
        expect ($bars [$index + 1]->x - $bars [$index]->x - $bars [$index]->width)->toEqualWithDelta (2, 0.01)
            ->and (placeOf ($drawing, $bars [$index + 1]->x - 1))->toBe ($value);
    }
});

test ('the lowest and highest values stand beside the bar and the others inside it', function (): void
{
    $drawing = boxDrawing (boxes (new Box (20, 40, 50, 60, 90)));

    expect (textsOf ($drawing, 'value'))->toBe (['20', '90'])
        ->and (textsOf ($drawing, 'box-value'))->toBe (['50', '40', '60'])
        ->and (textsOf ($drawing, 'category'))->toBe (['0', '20', '40', '60', '80', '100%']);
});

test ('the mean is a line with a key, and only where it is given', function (): void
{
    $drawing = boxDrawing (boxes (new Box (20, 40, 50, 60, 90, mean: 55.5), new Box (20, 40, 50, 60, 90)));
    $lines   = shapesOf ($drawing, Line::class, 'mean');

    expect ($lines)->toHaveCount (1)
        ->and (placeOf ($drawing, $lines [0]->from->x))->toBe (55.5)
        ->and (textsOf ($drawing, 'mean-value'))->toBe (['55.5'])
        ->and (textsOf ($drawing, 'key'))->toBe (['Mean']);

    $without = boxDrawing (boxes (new Box (20, 40, 50, 60, 90)));
    expect (shapesOf ($without, Line::class, 'mean'))->toBe ([])->and (textsOf ($without, 'key'))->toBe ([]);
});

test ('the key can be turned off', function (): void
{
    expect (textsOf (boxDrawing (boxes (new Box (1, 2, 3, 4, 5, mean: 3))->labels (SeriesLabels::None)), 'key'))->toBe ([]);
});

test ('numbers inside a bar touch neither each other nor the lines', function (int $width): void
{
    $data = [
        new Box (29, 64, 78, 87, 100, mean: 74.2),
        new Box (76, 86, 96, 98, 100, mean: 92.1),
        new Box (31, 57, 68, 69, 87, mean: 65),
        new Box (0, 0, 50, 100, 100, mean: 50),
        new Box (69, 78, 81, 87, 96, mean: 81.6),
        new Box (10, 40, 50, 60, 90, mean: 50.4),
        new Box (10, 40, 50, 60, 90, mean: 49.6),
        new Box (30, 45, 50, 60, 80, mean: 52, outliers: [2, 25, 29, 81, 99]),
        new Box (50, 50, 50, 50, 50, mean: 44, outliers: [10, 49]),
    ];
    foreach ($data as $box)
    {
        $drawing = boxDrawing (boxes ($box), $width);
        $spans   = array_map (spanOf (...), [...shapesOf ($drawing, Text::class, 'box-value'), ...shapesOf ($drawing, Text::class, 'mean-value'), ...shapesOf ($drawing, Text::class, 'value')]);
        $lines   = [
            ...array_map (static fn (Rect $bar): float => $bar->x, shapesOf ($drawing, Rect::class, 'bar')),
            ...array_map (static fn (Line $line): float => $line->from->x, shapesOf ($drawing, Line::class, 'mean')),
        ];
        usort ($spans, static fn (array $a, array $b): int => $a [0] <=> $b [0]);
        foreach ($spans as $index => [$from, $to])
        {
            expect ($from)->toBeGreaterThan ($spans [$index - 1] [1] ?? 0);
            foreach ($lines as $x)
            {
                expect ($x <= $from - 1 || $x >= $to + 1)->toBeTrue ();
            }
        }
        expectTextInside ($drawing);
    }
})->with ([360, 760, 1100]);

test ('a median just after the mean still shows its number', function (): void
{
    expect (textsOf (boxDrawing (boxes (new Box (10, 40, 50, 70, 90, mean: 49.5))), 'box-value'))->toContain ('50');
});

test ('a bar at the start of the axis leaves room for its number', function (): void
{
    $drawing = boxDrawing (boxes (new Box (0, 40, 50, 60, 90)));
    $name    = shapesOf ($drawing, Text::class, 'row-name') [0];

    expect (spanOf (shapesOf ($drawing, Text::class, 'value') [0]) [0])->toBeGreaterThan (spanOf ($name) [1] + 4);
});

test ('quarters without width are left out, and the ends stay round', function (): void
{
    $bars = shapesOf (boxDrawing (boxes (new Box (40, 40, 50, 60, 60))), Rect::class, 'bar');

    expect ($bars)->toHaveCount (2)->and ($bars [0]->radiusLeft)->toBeGreaterThan (0.0)->and ($bars [1]->radiusRight)->toBeGreaterThan (0.0);
});

test ('a bar whose values are all the same can be seen', function (): void
{
    $drawing = boxDrawing (boxes (new Box (50, 50, 50, 50, 50, mean: 50)));

    expect (shapesOf ($drawing, Rect::class, 'bar') [0]->width)->toBe (3.0)
        ->and (textsOf ($drawing, 'value'))->toBe (['50', '50'])
        ->and (textsOf ($drawing, 'box-value'))->toBe ([]);
});

test ('the tooltip has every value, and the mean last', function (): void
{
    $rows = shapesOf (boxDrawing (boxes (new Box (0, 68, 68, 69, 87, mean: 66.4))), Rect::class, 'hit') [0]->hover->rows ?? [];

    expect (array_column ($rows, 'name'))->toBe (['Highest', 'Upper quartile', 'Median', 'Lower quartile', 'Lowest', 'Mean'])
        ->and (array_column ($rows, 'value'))->toBe (['87%', '69%', '68%', '68%', '0%', '66.4%']);
});

test ('the tooltip and the key can use other names', function (): void
{
    $chart = new Chart ('Punte')->categories (['Klas'])->add (new BoxSeries (
        [new Box (1, 2, 3, 4, 5, mean: 3)],
        ['Laagste', 'Onderste kwartiel', 'Mediaan', 'Boonste kwartiel', 'Hoogste'],
        'Gemiddeld',
    ));

    expect (shapesOf (boxDrawing ($chart), Rect::class, 'hit') [0]->hover?->text ())->toBe ("Klas\nHoogste: 5\nBoonste kwartiel: 4\nMediaan: 3\nOnderste kwartiel: 2\nLaagste: 1\nGemiddeld: 3")
        ->and (textsOf (boxDrawing ($chart), 'key'))->toBe (['Gemiddeld']);
});

test ('outliers are red dots below the bar and green dots above it, and the rest are ignored', function (): void
{
    $drawing = boxDrawing (boxes (new Box (20, 40, 50, 60, 80, outliers: [95, 50, 5, 20, 80, 10])));
    $dots    = shapesOf ($drawing, Circle::class, 'outlier');

    expect (array_map (static fn (Circle $dot): float => placeOf ($drawing, $dot->centre->x), $dots))->toBe ([5.0, 10.0, 95.0])
        ->and (array_column ($dots, 'fill'))->toBe ([Palette::BANDS [0], Palette::BANDS [0], Palette::BANDS [3]])
        ->and (textsOf ($drawing, 'value'))->toBe (['20', '80'])
        ->and (textsOf ($drawing, 'key'))->toBe (['Outliers'])
        ->and (shapesOf ($drawing, Circle::class, 'key-mark'))->toHaveCount (2);
});

test ('without values outside the bar there are no dots and no key', function (): void
{
    $drawing = boxDrawing (boxes (new Box (20, 40, 50, 60, 80, outliers: [20, 50, 80])));

    expect (shapesOf ($drawing, Circle::class))->toBe ([])->and (textsOf ($drawing, 'key'))->toBe ([]);
});

test ('an outlier close to the bar moves the number of that end inside', function (): void
{
    $drawing = boxDrawing (boxes (new Box (20, 40, 50, 60, 80, outliers: [18])));

    expect (textsOf ($drawing, 'value'))->toBe (['80'])->and (textsOf ($drawing, 'box-value'))->toBe (['20', '50', '40', '60']);
});

test ('each outlier has its value in grey italics, on the side away from the bar where it fits', function (): void
{
    $drawing = boxDrawing (boxes (new Box (30, 40, 50, 60, 70, outliers: [10, 10, 20.5, 90])));
    $labels  = shapesOf ($drawing, Text::class, 'outlier-value');
    $dots    = shapesOf ($drawing, Circle::class, 'outlier');

    expect (array_column ($labels, 'text'))->toBe (['(10)', '(20.5)', '(90)'])
        ->and (array_unique (array_column ($labels, 'fill')))->toBe ([Palette::MUTED])
        ->and (array_unique (array_column ($labels, 'italic')))->toBe ([true])
        ->and (spanOf ($labels [0]) [1])->toBeLessThan ($dots [0]->centre->x)
        ->and (spanOf ($labels [2]) [0])->toBeGreaterThan ($dots [3]->centre->x);
});

test ('labels of outliers that are close together go to other sides', function (): void
{
    $drawing = boxDrawing (boxes (new Box (40, 45, 50, 55, 60, outliers: [84, 87, 90])));
    $labels  = shapesOf ($drawing, Text::class, 'outlier-value');

    expect (array_column ($labels, 'text'))->toBe (['(90)', '(87)', '(84)'])
        ->and ($labels [1]->at->y)->toBeGreaterThan ($labels [0]->at->y + 8);
});

test ('labels of outliers touch nothing and stay inside the picture', function (int $width): void
{
    foreach ([[0, 1, 2, 3, 97, 98, 99, 100], [5, 9, 14, 26, 29, 71, 80, 85], [27, 28, 29, 71, 72, 73]] as $outliers)
    {
        $drawing = boxDrawing (boxes (new Box (30, 45, 50, 60, 70, mean: 52, outliers: $outliers)), $width);
        $dots    = shapesOf ($drawing, Circle::class, 'outlier');
        $labels  = shapesOf ($drawing, Text::class, 'outlier-value');
        $others  = [...shapesOf ($drawing, Text::class, 'value'), ...shapesOf ($drawing, Text::class, 'row-name')];
        foreach ($labels as $index => $label)
        {
            [$from, $to] = spanOf ($label);
            foreach ($dots as $dot)
            {
                $level = abs ($label->at->y - 4 - $dot->centre->y) < 1;
                expect (!$level || $to <= $dot->centre->x - $dot->radius || $from >= $dot->centre->x + $dot->radius)->toBeTrue ();
            }
            foreach ([...$others, ...array_slice ($labels, $index + 1)] as $other)
            {
                [$start, $end] = spanOf ($other);
                expect (abs ($label->at->y - $other->at->y) >= 8 || $to <= $start || $from >= $end)->toBeTrue ();
            }
        }
        expectTextInside ($drawing);
    }
})->with ([360, 760]);

test ('no outlier touches a number', function (int $width): void
{
    foreach (range (0, 29) as $outlier)
    {
        $drawing = boxDrawing (boxes (new Box (30, 45, 50, 60, 70, outliers: [$outlier, 100 - $outlier])), $width);
        foreach (shapesOf ($drawing, Circle::class, 'outlier') as $dot)
        {
            foreach ([...shapesOf ($drawing, Text::class, 'value'), ...shapesOf ($drawing, Text::class, 'box-value'), ...shapesOf ($drawing, Text::class, 'row-name')] as $text)
            {
                [$from, $to] = spanOf ($text);
                expect ($dot->centre->x + $dot->radius <= $from || $dot->centre->x - $dot->radius >= $to)->toBeTrue ();
            }
        }
    }
})->with ([360, 760]);

test ('the axis reaches the outliers, and the mean may lie among them', function (): void
{
    $chart   = new Chart ('Pay')->categories (['a'])->add (new BoxSeries ([new Box (1, 2, 3, 4, 5, mean: 9, outliers: [58])]));
    $drawing = boxDrawing ($chart);

    expect (shapesOf ($drawing, Circle::class, 'outlier') [0]->centre->x)->toBeLessThanOrEqual ($drawing->plot->right)
        ->and (shapesOf ($drawing, Line::class, 'mean'))->toHaveCount (1);
});

test ('the tooltip lists the outliers in order', function (): void
{
    $rows = shapesOf (boxDrawing (boxes (new Box (20, 40, 50, 60, 80, mean: 51, outliers: [95, 10, 5]))), Rect::class, 'hit') [0]->hover->rows ?? [];

    expect (array_column ($rows, 'name'))->toBe (['Outliers', 'Highest', 'Upper quartile', 'Median', 'Lower quartile', 'Lowest', 'Outliers', 'Mean'])
        ->and ($rows [0]->value)->toBe ('95%')
        ->and ($rows [6]->value)->toBe ('5%, 10%');
});

test ('null is a gap', function (): void
{
    $drawing = boxDrawing (boxes (null, new Box (1, 2, 3, 4, 5)));

    expect (textsOf ($drawing, 'row-name'))->toBe (['Class 0', 'Class 1'])
        ->and (shapesOf ($drawing, Rect::class, 'hit'))->toHaveCount (1)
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

    expectTextInside (boxDrawing ($chart, $width));
})->with ([360, 760]);

test ('a chart without categories can be drawn', function (): void
{
    expect (shapesOf (boxDrawing (boxes ()), Rect::class, 'bar'))->toBe ([]);
});

test ('the rows can be put in another order', function (): void
{
    [$first, $second] = [new Box (1, 2, 3, 4, 5), new Box (2, 3, 4, 5, 6)];
    $sorted           = new BoxSeries ([$first, $second], mean: 'Gemiddeld')->reorder ([1, 0]);

    expect ($sorted->boxes)->toBe ([$second, $first])->and ($sorted->mean)->toBe ('Gemiddeld');
});

test ('wrong boxes are refused', function (Closure $make, string $message): void
{
    expect ($make)->toThrow (InvalidArgumentException::class, $message);
})->with ([
    'the wrong order'  => [static fn (): Box => new Box (1, 3, 2, 4, 5), 'from the lowest to the highest'],
    'not a number'     => [static fn (): Box => new Box (1, 2, NAN, 4, 5), 'finite'],
    'a mean outside'   => [static fn (): Box => new Box (1, 2, 3, 4, 5, mean: 6), 'mean'],
    'a wrong outlier'  => [static fn (): Box => new Box (1, 2, 3, 4, 5, outliers: [INF]), 'finite'],
    'four names'       => [static fn (): BoxSeries => new BoxSeries ([], ['a', 'b', 'c', 'd']), 'five names'],
    'another series'   => [static fn (): Chart => boxes (null)->add (new BarSeries ('n', [1])), 'cannot share'],
    'a reference line' => [static fn (): Chart => boxes (null)->reference (new ReferenceLine (50, 'Pass')), 'reference lines'],
]);

test ('the sample of boxes', function (): void
{
    expectSample ('boxes', boxes (new Box (29, 64, 78, 87, 100, mean: 74.2, emphasis: true), new Box (31, 57, 68, 69, 87, outliers: [9, 27, 98]), null)->toSvg (new Size (760, 340)));
});
