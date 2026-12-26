<?php

/*
 * Writes a page with every kind of chart, and each chart as SVG and PNG, to a folder:
 *
 *     php examples/gallery.php build/gallery
 *
 * Browsers load the tooltip script only from a web server:
 *
 *     php -S localhost:8000 -t build/gallery
 */

declare(strict_types=1);

use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Palette;
use Phinor\Chart\ReferenceLine;
use Phinor\Chart\Series\AreaSeries;
use Phinor\Chart\Series\BandSeries;
use Phinor\Chart\Series\BarBracket;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\Box;
use Phinor\Chart\Series\BoxSeries;
use Phinor\Chart\Series\HoverDetail;
use Phinor\Chart\Series\LineSeries;
use Phinor\Chart\Series\LineStyle;
use Phinor\Chart\Series\ProportionSeries;
use Phinor\Chart\Series\ScatterPoint;
use Phinor\Chart\Series\ScatterSeries;
use Phinor\Chart\Series\VariableBar;
use Phinor\Chart\Series\VariableBarSeries;
use Phinor\Chart\SeriesLabels;
use Phinor\Chart\Size;
use Phinor\Chart\Tooltip;

require dirname (__DIR__) . '/vendor/autoload.php';

$folder = $argv [1] ?? exit ("Name a folder to write to.\n");
if (!is_dir ($folder) && !mkdir ($folder, 0o777, true))
{
    exit ("Cannot make the folder $folder.\n");
}

$terms    = ['T1 2025', 'T2 2025', 'T3 2025', 'T4 2025', 'T1 2026', 'T2 2026', 'T3 2026', 'T4 2026'];
$subjects = [
    'English'           => [64, 66, 65, 69, 68, 70, 71, 73],
    'Afrikaans'         => [58, 55, 60, 61, 57, 59, 62, 63],
    'Mathematics'       => [71, 68, 63, 60, 62, 66, 70, 75],
    'Physical Sciences' => [null, null, 52, 55, 58, 54, 61, 64],
    'Life Sciences'     => [74, 77, 76, 80, 79, 82, 81, 84],
    'History'           => [69, 72, 70, 67, null, 74, 76, 78],
    'Life Orientation'  => [82, 80, 85, 83, 86, 88, 87, 90],
    'Information Tech.' => [49, 53, 51, 47, 50, 46, 52, 56],
];

$lines = new Chart ('Longitudinal progress', ValueAxis::percentage ())->categories ($terms);
foreach ($subjects as $name => $marks)
{
    $lines = $lines->add (new LineSeries ($name, $marks));
}

$subject = static function (int $count) use ($terms): Chart
{
    $limits = [
        'Lowest'         => [28, 25, 22, 20, 24, 26, 27, 29],
        'Lower quartile' => [48, 46, 44, 43, 45, 47, 46, 49],
        'Median'         => [59, 58, 57, 55, 57, 58, 60, 61],
        'Upper quartile' => [70, 71, 69, 68, 70, 69, 72, 73],
        'Highest'        => [94, 95, 92, 93, 95, 94, 96, 97],
    ];
    $first = static fn (array $values): array => array_slice ($values, 0, $count);
    $rows  = array_values ($limits);
    $chart = new Chart ('Mathematics', ValueAxis::percentage ())->categories ($first ($terms))->labels (SeriesLabels::AtLineEnds);
    foreach (Palette::BANDS as $index => $colour)
    {
        $chart = $chart->add (new BandSeries ($first ($rows [$index]), $first ($rows [$index + 1]), $colour));
    }
    foreach ($limits as $name => $values)
    {
        $chart = $chart->add (new LineSeries ($name, $first ($values), Palette::MUTED, $name === 'Median' ? LineStyle::Dashed : LineStyle::Hidden, false));
    }

    return $chart->add (new LineSeries ('Pupil', $first ([71, 68, 63, 60, 62, 66, 70, 75]), Palette::INK, emphasis: true));
};

$mark = static fn (string $name, float $mark, float $percent, bool $warning = false): VariableBar => new VariableBar (
    $name,
    $mark,
    $percent / 100,
    (string) $mark,
    "$percent%",
    [new HoverDetail ('Mark', "$mark%"), new HoverDetail ('Share of the final mark', "$percent%")],
    $warning,
);

$many = new Chart ('Sixteen series', ValueAxis::percentage ())->categories ($terms);
for ($i = 0; $i < 16; $i++)
{
    $many = $many->add (new LineSeries ("Subject $i", array_map (static fn (int $term): float => 20 + $i * 4.5 + 5 * sin ($term + $i), range (1, 8))));
}

$grades = ['10 A' => [0, 0, 1, 2, 4, 7, 9, 5, 2, 1], '10 B' => [0, 1, 0, 3, 6, 8, 6, 4, 1, 0], '10 C' => [0, 0, 2, 2, 5, 6, 8, 6, 3, 2]];
$ranges = ['0-9', '10-19', '20-29', '30-39', '40-49', '50-59', '60-69', '70-79', '80-89', '90-100'];
$pupils = new ValueAxis (title: 'Number of pupils', whole: true);
$bars   = static fn (bool $stacked): Chart => new Chart ('Marks in each class', $pupils)
    ->categories ($ranges, 'Percentage range')
    ->add (...array_map (static fn (string $name, array $counts): BarSeries => new BarSeries ($name, $counts, stacked: $stacked), array_keys ($grades), $grades));

$days  = ['2025-01-20', '2025-02-24', '2025-06-02', '2025-10-13', '2026-01-19', '2026-01-19', '2026-07-06'];
$pairs = static fn (string $name, int $from): ScatterSeries => new ScatterSeries (
    $name,
    array_map (static fn (int $i): ScatterPoint => new ScatterPoint (35 + $i * 2, $from + $i * 1.8 + $i * 7 % 13, "$name, pupil " . ($i + 1)), range (0, 28)),
    trendLine: true,
);

$charts = [
    'lines-at-ends'  => ['Lines, with names at their ends', $lines->labels (SeriesLabels::AtLineEnds)],
    'lines-key'      => ['Lines with a key. The tooltip shows only the nearest', $lines->tooltip (Tooltip::Nearest)],
    'bands'          => ['Bands behind a line', $subject (8)],
    'bands-one-term' => ['Bands with one term', $subject (1)],
    'area'           => ['Area', new Chart ('Absent', $pupils)->categories ($terms)->add (new AreaSeries ('Absent', [12, 15, 31, 22, 14, 18, 35, 20]))],
    'stacked-area'   => ['Stacked areas', new Chart ('Enrolment', $pupils)->categories ($terms)->add (
        new AreaSeries ('Boarders', [80, 82, 85, 85, 90, 91, 91, 95], stacked: true),
        new AreaSeries ('Day pupils', [120, 124, 123, 130, 141, 140, 144, 150], stacked: true),
    )],
    'bars'           => ['Bars', new Chart ('Symbols', $pupils)->categories (['7', '6', '5', '4', '3', '2', '1'], 'Symbol')->add (new BarSeries ('Pupils', [4, 11, 23, 31, 18, 7, 0]))],
    'grouped-bars'   => ['Grouped bars', $bars (false)],
    'stacked-bars'   => ['Stacked bars. The tooltip shows the whole range', $bars (true)->tooltip (Tooltip::WholeCategory)],
    'horizontal'     => ['Horizontal bars, with room for long labels', new Chart ('Homework', new ValueAxis (title: 'Responses', whole: true))
        ->categories (['I completed all the homework that was set', 'I completed most of the homework', 'I struggled to find the time because of sport', 'I did not understand the work well enough', 'No homework was set'])
        ->add (new BarSeries ('Responses', [12, 30, 22, 5, 0]))
        ->horizontal ()],
    'horizontal-group' => ['Horizontal bars, grouped', new Chart ('Marks', ValueAxis::percentage ())->categories (array_keys ($subjects))->add (
        new BarSeries ('June', array_map (static fn (array $marks): ?int => $marks [5], array_values ($subjects))),
        new BarSeries ('November', array_map (static fn (array $marks): int => $marks [7], array_values ($subjects))),
    )->horizontal ()],
    'horizontal-stack' => ['Horizontal bars, stacked, above and below 0', new Chart ('Change', new ValueAxis (title: 'Pupils'))->categories (['Grade 8', 'Grade 9', 'Grade 10'])->add (
        new BarSeries ('Joined', [14, 6, 3], stacked: true),
        new BarSeries ('Returned', [2, 1, 0], stacked: true),
        new BarSeries ('Left', [-4, -9, -2], stacked: true),
    )->horizontal ()],
    'proportion'     => ['Proportion bars', new Chart ('How the term went')
        ->categories (['My workload was manageable', 'I felt supported by my department', 'Meetings were a good use of time', 'I knew what was expected of me', 'Nobody answered this'])
        ->add (new ProportionSeries (['1', '2', '3', '4', '5'], [[4, 9, 20, 38, 29], [2, 6, 14, 41, 37], [24, 33, 22, 14, 7], [3, 8, 19, 43, 27], [0, 0, 0, 0, 0]]))],
    'proportion-many' => ['Proportion bars with eleven parts', new Chart ('Would you recommend us?')
        ->categories (['Parents', 'Pupils'])
        ->add (new ProportionSeries (array_map (strval (...), range (0, 10)), [[1, 0, 2, 3, 4, 9, 12, 20, 31, 28, 25], [4, 3, 2, 6, 9, 14, 11, 13, 9, 5, 200]]))],
    'boxes'          => ['Box-and-whisker bars, with means and outliers', new Chart ('Marks in each class', ValueAxis::percentage ())
        ->categories (['Overall', 'Grade 11 BK', 'Grade 11 FL', 'Grade 11 HK', 'Grade 11 LV', 'Grade 11 M', 'Grade 11 RR', 'Grade 11 SH', 'Grade 11 TY', 'Grade 11 WR', 'Grade 11 XY'])
        ->add (new BoxSeries ([
            new Box (29, 64, 78, 87, 100, mean: 74.2, emphasis: true),
            new Box (76, 86, 96, 98, 100, mean: 92.1, outliers: [48, 61, 72]),
            new Box (33, 56, 60, 73, 78, mean: 62.5, outliers: [12, 95, 98]),
            new Box (51, 71, 78, 87, 91, mean: 76.8),
            new Box (67, 78, 82, 89, 96, mean: 82.9),
            new Box (51, 65, 71, 80, 93, mean: 71.4, outliers: [46, 60, 97]),
            new Box (69, 78, 81, 87, 96, mean: 81.6),
            new Box (29, 51, 60, 76, 80, mean: 62.3),
            new Box (31, 57, 68, 69, 87, mean: 65),
            new Box (29, 40, 50, 66, 73, mean: 52.7, outliers: [88]),
            null,
        ]))],
    'combination'    => ['Bars and a line', new Chart ('Against the grade', ValueAxis::percentage ())->categories (array_keys ($subjects))->add (
        new BarSeries ('Pupil', array_map (static fn (array $marks): int => $marks [7], array_values ($subjects))),
        new LineSeries ('Grade average', [62, 58, 60, 59, 66, 64, 78, 57]),
    )],
    'variable-bars'  => ['Bars of different widths', new Chart ('How the mark was calculated', ValueAxis::percentage ())
        ->add (new VariableBarSeries ([
            new BarBracket ('Class work', [$mark ('Test 1', 58, 7.5), $mark ('Project', 81, 5), $mark ('Test 2', 64, 12.5)], '65.6 · 25%'),
            new BarBracket ('Examinations', [$mark ('June examination', 69, 25), $mark ('November examination', 76, 50)], '73.67 · 75%'),
        ]))
        ->reference (new ReferenceLine (71.7, 'Final 71.7'))],
    'variable-warn'  => ['Narrow bars, a warning and unused width', new Chart ('Marks so far', ValueAxis::percentage ())
        ->add (new VariableBarSeries ([
            new BarBracket ('Practical assessment tasks', [$mark ('Task 1', 45, 2), $mark ('Task 2', 72, 5), $mark ('Task 3', 0, 8)], '30 · 15%'),
            new BarBracket ('Formal tests', [$mark ('Test 1', 61, 6), $mark ('Test 2', 38, 9, true)], '47.2 · 15%', true),
            new BarBracket ('Examinations', [$mark ('June examination', 66, 30)], '66 · 30%'),
        ]))],
    'dates'          => ['Dates, spaced by time', new Chart ('Height', new ValueAxis (min: 120, max: 180, title: 'Height', unit: ' cm'))
        ->dates (array_map (static fn (string $day): DateTimeImmutable => new DateTimeImmutable ($day), $days), static fn (DateTimeInterface $day): string => $day->format ('j M Y'))
        ->add (new LineSeries ('Height', [151, 152, 154.5, 158, 160, 160.5, 164]))],
    'scatter'        => ['Scatter with trend lines', new Chart ('Two subjects', ValueAxis::percentage ('Physical Sciences'), ValueAxis::percentage ('Mathematics'))->add ($pairs ('Grade 10', 15), $pairs ('Grade 11', 35))],
    'many-terms'     => ['Forty categories', new Chart ('Forty categories', ValueAxis::percentage ())->categories (array_map (static fn (int $i): string => 'T' . ($i % 4 + 1) . ' ' . (2016 + intdiv ($i, 4)), range (0, 39)))->add (new LineSeries ('Average', array_map (static fn (int $i): float => 60 + 10 * sin ($i / 3), range (0, 39))))],
    'many-series'    => ['Sixteen series', $many],
    'empty'          => ['Nothing to show', new Chart ('Nothing', ValueAxis::percentage ())->categories ([])],
];

$fonts = dirname (__DIR__) . '/tests/fixtures/';
$page  = '';
foreach ($charts as $name => [$heading, $chart])
{
    file_put_contents ("$folder/$name.svg", $chart->toSvg (new Size (860, 400)));
    file_put_contents ("$folder/$name.png", $chart->toPng (new Size (860, 400), $fonts . 'opensans.ttf', $fonts . 'opensansb.ttf'));
    $page .= "<section><h2>$heading</h2>" . $chart->toHtml (new Size (860, 400)) . "</section>\n";
}
foreach (['assets/chart-tooltip.js', 'assets/charts.css', 'tests/fixtures/opensans.ttf', 'tests/fixtures/opensansb.ttf'] as $file)
{
    copy (dirname (__DIR__) . "/$file", "$folder/" . basename ($file));
}

file_put_contents ("$folder/index.html", <<<HTML
    <!DOCTYPE html>
    <html lang="en">
    <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Charts</title>
    <link rel="stylesheet" href="charts.css">
    <style>
    @font-face { font-family: "Open Sans"; src: url("opensans.ttf"); }
    @font-face { font-family: "Open Sans"; font-weight: 700; src: url("opensansb.ttf"); }
    :root { --chart-font: "Open Sans", Arial, sans-serif; }
    body { max-width: 900px; margin: 0 auto; padding: 16px; font-family: "Open Sans", Arial, sans-serif; background: #ffffff; color: #191919; }
    body.chart-dark { background: #191919; color: #efefef; }
    h2 { margin: 32px 0 8px; font-size: 16px; }
    </style>
    </head>
    <body>
    <label><input type="checkbox" id="dark"> Dark</label>
    $page<script type="module">
    import { installChartTooltips } from './chart-tooltip.js';

    installChartTooltips();
    document.getElementById('dark').addEventListener('change', event => document.body.classList.toggle('chart-dark', event.target.checked));
    </script>
    </body>
    </html>
    HTML);

echo count ($charts), " charts written to $folder\n";
