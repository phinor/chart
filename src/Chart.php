<?php

declare(strict_types=1);

namespace Phinor\Chart;

use Closure;
use DateTimeInterface;
use InvalidArgumentException;
use Phinor\Chart\Axis\CategoryAxis;
use Phinor\Chart\Axis\DateAxis;
use Phinor\Chart\Axis\ValueAxis;
use Phinor\Chart\Layout\ChartLayout;
use Phinor\Chart\Series\BandSeries;
use Phinor\Chart\Series\BarSeries;
use Phinor\Chart\Series\BoxSeries;
use Phinor\Chart\Series\CategorySeries;
use Phinor\Chart\Series\NamedSeries;
use Phinor\Chart\Series\ProportionSeries;
use Phinor\Chart\Series\ScatterSeries;
use Phinor\Chart\Series\Series;
use Phinor\Chart\Series\VariableBarSeries;
use Phinor\Chart\Writer\PngWriter;
use Phinor\Chart\Writer\SvgWriter;

/**
 * What a chart shows. Each method returns a changed copy.
 */
final readonly class Chart
{
    public SeriesLabels $labels;

    public Tooltip $tooltip;

    /**
     * @param list<Series>        $series
     * @param list<ReferenceLine> $references
     * @param SeriesLabels|null   $chosenLabels  Null lets the chart choose: a key for two names or more, or for the mean or outliers of boxes.
     * @param Tooltip|null        $chosenTooltip Null lets the chart choose: the whole category for lines and areas.
     * @param bool                $horizontal    Whether the bars lie on their side.
     */
    public function __construct (
        public string                                $title,
        public ValueAxis                             $y = new ValueAxis (),
        public CategoryAxis|DateAxis|ValueAxis|null $x = null,
        public array                                 $series = [],
        public array                                 $references = [],
        private ?SeriesLabels                        $chosenLabels = null,
        private ?Tooltip                             $chosenTooltip = null,
        public bool                                  $horizontal = false,
    )
    {
        $this->check ();

        $lines  = array_filter ($series, static fn (Series $one): bool => $one instanceof BandSeries || ($one instanceof NamedSeries && !$one instanceof BarSeries));
        $names  = array_filter ($series, static fn (Series $one): bool => $one instanceof NamedSeries || $one instanceof ScatterSeries);
        $shares = array_any ($series, static fn (Series $one): bool => $one instanceof ProportionSeries);
        $boxKey = array_any ($series, static fn (Series $one): bool => $one instanceof BoxSeries && $one->hasKey ());

        $this->labels  = $chosenLabels ?? ($shares || $boxKey || count ($names) > 1 ? SeriesLabels::Key : SeriesLabels::None);
        $this->tooltip = $chosenTooltip ?? ($lines === [] ? Tooltip::Nearest : Tooltip::WholeCategory);
    }

    /**
     * @param list<string> $labels
     */
    public function categories (array $labels, string $title = ''): self
    {
        return $this->with (x: new CategoryAxis ($labels, $title));
    }

    /**
     * @param list<DateTimeInterface>                    $dates
     * @param (Closure (DateTimeInterface): string)|null $label
     */
    public function dates (array $dates, ?Closure $label = null, string $title = ''): self
    {
        return $this->with (x: new DateAxis ($dates, $label, $title));
    }

    public function add (Series ...$series): self
    {
        return $this->with (series: [...$this->series, ...array_values ($series)]);
    }

    public function reference (ReferenceLine ...$lines): self
    {
        return $this->with (references: [...$this->references, ...array_values ($lines)]);
    }

    public function labels (SeriesLabels $labels): self
    {
        return $this->with (labels: $labels);
    }

    public function tooltip (Tooltip $tooltip): self
    {
        return $this->with (tooltip: $tooltip);
    }

    /**
     * Lays the bars on their side, which leaves room for long labels. The picture is as high as its rows need, whatever
     * height is asked for.
     */
    public function horizontal (): self
    {
        return $this->with (horizontal: true);
    }

    public function isEmpty (): bool
    {
        return array_all ($this->series, static fn (Series $series): bool => $series->isEmpty ());
    }

    /**
     * The chart as an SVG file, for print or for an <img>. Name one font that the PDF maker has.
     */
    public function toSvg (Size $size, string $font = 'Arial'): string
    {
        return SvgWriter::write (ChartLayout::draw ($this, $size), $font);
    }

    /**
     * The chart as a PNG file, for a program that cannot show SVG.
     *
     * @param string      $font       The path of a TrueType font.
     * @param string|null $boldFont   The path of its bold version.
     * @param string|null $italicFont The path of its italic version, which only the labels of outliers use.
     */
    public function toPng (Size $size, string $font, ?string $boldFont = null, ?string $italicFont = null): string
    {
        return PngWriter::write (ChartLayout::draw ($this, $size), $font, $boldFont, italicFont: $italicFont);
    }

    /**
     * The chart for a page: a wide drawing and a narrow one, of which `assets/charts.css` shows the one that fits.
     */
    public function toHtml (Size $wide = new Size (860, 350), Size $narrow = new Size (360, 320)): string
    {
        return '<div class="chart-figure">'
            . SvgWriter::write (ChartLayout::draw ($this, $wide), class: 'chart--wide')
            . SvgWriter::write (ChartLayout::draw ($this, $narrow, true), class: 'chart--narrow')
            . '</div>';
    }

    /**
     * The chart with its dates, and the values that belong to them, in order of time.
     *
     * @internal
     */
    public function sorted (): self
    {
        if (!$this->x instanceof DateAxis)
        {
            return $this;
        }

        $dates = $this->x->dates;
        $order = array_keys ($dates);
        usort ($order, static fn (int $a, int $b): int => $dates [$a] <=> $dates [$b]);

        return $this->with (
            new DateAxis (array_map (static fn (int $from): DateTimeInterface => $dates [$from], $order), $this->x->label, $this->x->title),
            array_map (static fn (Series $one): Series => $one instanceof CategorySeries ? $one->reorder ($order) : $one, $this->series),
        );
    }

    /**
     * @param list<Series>|null        $series
     * @param list<ReferenceLine>|null $references
     */
    private function with (
        CategoryAxis|DateAxis|null $x = null,
        ?array                     $series = null,
        ?array                     $references = null,
        ?SeriesLabels              $labels = null,
        ?Tooltip                   $tooltip = null,
        ?bool                      $horizontal = null,
    ): self
    {
        return new self (
            $this->title,
            $this->y,
            $x ?? $this->x,
            $series ?? $this->series,
            $references ?? $this->references,
            $labels ?? $this->chosenLabels,
            $tooltip ?? $this->chosenTooltip,
            $horizontal ?? $this->horizontal,
        );
    }

    private function check (): void
    {
        $alone = array_filter ($this->series, static fn (Series $one): bool => $one instanceof VariableBarSeries);
        if ($alone !== [] && count ($this->series) > 1)
        {
            throw new InvalidArgumentException ('Variable-width bars cannot share a chart with another series.');
        }

        $scatter = array_filter ($this->series, static fn (Series $one): bool => $one instanceof ScatterSeries);
        if ($scatter !== [] && count ($scatter) !== count ($this->series))
        {
            throw new InvalidArgumentException ('Scatter points cannot share a chart with another type of series.');
        }

        $shares = array_filter ($this->series, static fn (Series $one): bool => $one instanceof ProportionSeries);
        if ($shares !== [] && count ($this->series) > 1)
        {
            throw new InvalidArgumentException ('Proportion bars cannot share a chart with another series.');
        }
        $boxes = array_filter ($this->series, static fn (Series $one): bool => $one instanceof BoxSeries);
        if ($boxes !== [] && count ($this->series) > 1)
        {
            throw new InvalidArgumentException ('Boxes cannot share a chart with another series.');
        }
        if ($shares !== [] || $boxes !== [] || $this->horizontal)
        {
            if (!array_all ($this->series, static fn (Series $one): bool => $one instanceof BarSeries || $one instanceof ProportionSeries || $one instanceof BoxSeries))
            {
                throw new InvalidArgumentException ('A horizontal chart can have only bars.');
            }
            if ($this->x !== null && !$this->x instanceof CategoryAxis)
            {
                throw new InvalidArgumentException ('Horizontal bars need categories, not dates or values.');
            }
            if ($this->references !== [])
            {
                throw new InvalidArgumentException ('A horizontal chart cannot have reference lines.');
            }
        }

        $count = match (true)
        {
            $this->x instanceof CategoryAxis => count ($this->x->labels),
            $this->x instanceof DateAxis     => count ($this->x->dates),
            default                          => null,
        };
        foreach ($this->series as $series)
        {
            $fits = match (true)
            {
                $series instanceof VariableBarSeries => $this->x === null,
                $series instanceof ScatterSeries     => $this->x === null || $this->x instanceof ValueAxis,
                default                              => !$this->x instanceof ValueAxis,
            };
            if (!$fits)
            {
                throw new InvalidArgumentException ('Scatter points need an x axis of values, variable-width bars need none, and other series need categories or dates.');
            }
            if ($series instanceof CategorySeries)
            {
                $count ??= $series->length ();
                if ($series->length () !== $count)
                {
                    throw new InvalidArgumentException ("A series has {$series->length ()} values where $count are needed.");
                }
            }
        }
    }
}
