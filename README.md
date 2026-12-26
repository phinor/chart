# phinor/chart

Draws line, area, bar, horizontal bar, proportion bar, box-and-whisker, combination, variable-width bar and scatter charts in PHP. One description of a chart gives:

- SVG for a web page, with tooltips and a second drawing for narrow screens
- SVG for print, which mPDF and wkhtmltopdf both draw correctly
- PNG, for programs that cannot show SVG

It needs PHP 8.4 or later with `mbstring`. PNG also needs the GD extension with FreeType. There are no other dependencies.

## Installation

```bash
composer require phinor/chart
```

## A first chart

```php
use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Chart;
use Phinor\Chart\Series\LineSeries;
use Phinor\Chart\Size;

$chart = new Chart ('Progress', ValueAxis::percentage ())
    ->categories (['Term 1', 'Term 2', 'Term 3'])
    ->add (
        new LineSeries ('English', [64, 66, 71]),
        new LineSeries ('Mathematics', [58, null, 63]),
    );

echo $chart->toHtml ();
file_put_contents ('progress.svg', $chart->toSvg (new Size (860, 350)));
file_put_contents ('progress.png', $chart->toPng (new Size (860, 350), 'fonts/arial.ttf', 'fonts/arialbd.ttf'));
```

`toPng ()` also takes the path of an italic font, for the labels of outliers. Without it, they are upright.

A `Chart` never changes. Each method returns a changed copy. `null` is a gap. The title is read out by screen readers; it is not drawn.

`php examples/gallery.php build/gallery` writes a page with every kind of chart.

## Kinds of chart

The examples below leave out the `use` lines. The series classes are in `Phinor\Chart\Series`.

### Areas, stacks and bands

```php
new Chart ('Enrolment')->categories (['2024', '2025', '2026'])->add (
    new AreaSeries ('Boarders', [80, 85, 90], stacked: true),
    new AreaSeries ('Day pupils', [120, 124, 131], stacked: true),
);

// A band fills the space between two values. Palette::BANDS has four soft colours, from red to green.
new Chart ('Against the grade', ValueAxis::percentage ())
    ->categories (['Term 1', 'Term 2'])
    ->labels (SeriesLabels::AtLineEnds)
    ->add (
        new BandSeries ([48, 46], [70, 71], Palette::BANDS [2]),
        new LineSeries ('Median', [59, 58], style: LineStyle::Dashed, markers: false),
        new LineSeries ('Pupil', [71, 68], Palette::INK, emphasis: true),
    );
```

A line with `LineStyle::Hidden` is not drawn, but its name and value still appear at the end of the line and in the tooltip.

### Bars, and bars with lines

```php
new Chart ('Against the average', new ValueAxis (title: 'Pupils', whole: true))
    ->categories (['English', 'Mathematics'], 'Subject')
    ->add (new BarSeries ('Pupil', [71, 54]), new LineSeries ('Average', [62, 60]))
    ->reference (new ReferenceLine (50, 'Pass 50'));
```

Several bar series stand side by side. Add `stacked: true` to each to put them on top of each other.

### Horizontal bars

```php
(new Chart ('Homework', new ValueAxis (title: 'Responses', whole: true)))
    ->categories (['I completed all of it', 'I struggled to find the time because of sport'])
    ->add (new BarSeries ('Responses', [12, 22]))
    ->horizontal ();
```

Lay bars on their side when the labels are long. A long label goes over several lines. Grouped and stacked bars work too.
The picture is as high as its rows need, whatever height is asked for. A horizontal chart has only bars, and no reference
lines.

### Proportion bars

```php
(new Chart ('How the term went'))
    ->categories (['My workload was manageable', 'I felt supported'])
    ->add (new ProportionSeries (['1', '2', '3', '4', '5'], [[4, 9, 20, 38, 29], [2, 6, 14, 41, 37]]));
```

Each category has a bar of the full width, divided by the share of each part. Give the counts; the chart works out the
percentages. The parts are in order, and their colours run from light to dark. There can be up to 11. The chart has one
proportion series and nothing else.

### Box-and-whisker bars

```php
new Chart ('Marks in each class', ValueAxis::percentage ())
    ->categories (['Overall', 'Grade 11 A', 'Grade 11 B'])
    ->add (new BoxSeries ([
        new Box (29, 64, 78, 87, 100, mean: 74.2, emphasis: true),
        new Box (33, 56, 60, 73, 78, mean: 62.5, outliers: [12, 18, 97]),
        null,
    ]));
```

A `Box` holds the lowest value, the lower quartile, the median, the upper quartile and the highest value, in that order.
Its bar runs from the lowest value to the highest, and `Palette::BANDS` colours the quarters. `mean` is optional; it adds a
dark line. `outliers` is an array of values, in any order: those below the lowest value are dots in the colour of
the lowest quarter, those above the highest are dots in the colour of the highest quarter, and the rest are ignored. The
key explains the line and the dots. `emphasis` makes the label bold. `null` is a gap.

Work out the quartiles and outliers yourself, because there is more than one way to do it. A number is left out where it
has no room; the tooltip always has them all. `BoxSeries` takes other names for the tooltip and the key. The chart has one
box series and nothing else.

### Bars of different widths

The height of a bar is its value. Its width is its share of the plot, from 0 to 1. The shares may add up to less than 1.

```php
new Chart ('How the mark was calculated', ValueAxis::percentage ())->add (new VariableBarSeries ([
    new BarBracket ('Class work', [
        new VariableBar ('Test 1', 58, 0.1, '58', '10%', [new HoverDetail ('Mark', '58%')]),
        new VariableBar ('Project', 81, 0.15, '81', '15%', warning: true),
    ], '71.8 · 25%'),
    new BarBracket ('Examination', [new VariableBar ('November', 76, 0.75, '76', '75%')]),
]));
```

### Dates

Dates are placed by the time between them. They may be in any order, and a date may appear twice.

```php
new Chart ('Height', new ValueAxis (min: 120, max: 180, unit: ' cm'))
    ->dates ([new DateTimeImmutable ('2026-01-19'), new DateTimeImmutable ('2026-07-06')], fn (DateTimeInterface $date): string => $date->format ('j M Y'))
    ->add (new LineSeries ('Height', [160, 164]));
```

### Scatter

```php
new Chart ('Two subjects', ValueAxis::percentage ('Physics'), ValueAxis::percentage ('Mathematics'))->add (
    new ScatterSeries ('Grade 10', [new ScatterPoint (55, 61, 'First pupil'), new ScatterPoint (70, 66, 'Second pupil')], trendLine: true),
);
```

## Names of series

`->labels ()` chooses where the names go: `SeriesLabels::AtLineEnds`, `SeriesLabels::Key` or `SeriesLabels::None`. Without it, a chart with two or more names gets a key. A narrow drawing always uses a key in place of names at the line ends.

The first eight series have their own colours. From the ninth, the colours repeat with dashed lines and square markers.

## On a web page

`toHtml ()` writes two drawings, one wide and one narrow. **The page needs `assets/charts.css`, or both drawings show.** Tooltips need `assets/chart-tooltip.js`:

```html
<link rel="stylesheet" href="charts.css">
<script type="module">
import { installChartTooltips } from './chart-tooltip.js';

installChartTooltips();
</script>
```

Call `installChartTooltips()` again after you add charts to the page. It returns a function that removes the tooltips. Without the script, the browser shows the same text from the `<title>` elements.

`->tooltip ()` chooses what a tooltip shows:

- `Tooltip::WholeCategory` lists every series at that place, and marks the nearest to the pointer. This is the default for lines and areas.
- `Tooltip::Nearest` shows only the nearest. This is the default for bars and points.

The left and right arrow keys move through a chart that has the focus. Escape closes the tooltip.

The output has no `style` attributes, ids or inline scripts, so it works under a strict content security policy.

### Colours and fonts

Put the class `chart-dark` on the `<body>` for dark colours. Paper stays light. These custom properties change the rest:

| Property | Use |
|---|---|
| `--chart-font` | The font of the chart and the tooltip |
| `--chart-tooltip-surface` | The tooltip's background |
| `--chart-tooltip-text` | The tooltip's text |
| `--chart-tooltip-border` | The tooltip's border |

Space for text is measured for Arial and Open Sans. A wider font may run into its neighbours.

## In a PDF

Use `toSvg ()`, not `toHtml ()`. Name one font that the PDF program has:

```php
$svg = $chart->toSvg (new Size (860, 350), 'Arial');
```

A list such as `Arial, sans-serif` does not work in mPDF. In wkhtmltopdf, a data URI must give the type: `data:image/svg+xml;base64,…`.

## Tests

```bash
composer test
composer stan
npm ci && npm test
```

`UPDATE_SAMPLES=1 composer test` saves new sample pictures in `tests/samples`. Look at them before you commit them.

## Releases

Each push to `main` that passes the tests gets a tag with the next patch number, and Packagist makes it a version. For a change that breaks existing code, or a new feature, open **Actions → Tests → Run workflow** on GitHub and choose `minor` or `major`. Below 1.0, raise `minor` for a change that breaks existing code.

A push has its patch version within minutes, so `composer update` can bring a breaking change to users before you raise `minor`. To avoid that, push the new tag yourself together with the change: `git tag v0.2.0 && git push --atomic origin main v0.2.0`.

## Licence

MIT. The fonts in `tests/fixtures` are Open Sans, under the Apache License 2.0.
