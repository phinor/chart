<?php

declare(strict_types=1);

namespace Phinor\Chart\Layout;

use Phinor\Chart\Drawing\Hover;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Palette;

/**
 * The label of a row, on as many lines as it needs up to a limit.
 *
 * @internal
 */
final readonly class RowLabel
{
    public const float SIZE = 12;

    private const float LINE = 15;

    private const int MOST_LINES = 5;

    public float $height;

    /**
     * @param non-empty-list<string> $lines
     */
    private function __construct (private string $full, private array $lines, private bool $bold)
    {
        $this->height = $lines === [''] ? 0 : count ($lines) * self::LINE;
    }

    public static function fit (string $label, float $room, bool $bold = false): self
    {
        return new self ($label, TextMeasure::lines ($label, self::SIZE, $room, self::MOST_LINES, $bold), $bold);
    }

    /**
     * @return list<Shape>
     */
    public function shapes (float $left, float $top): array
    {
        if ($this->height <= 0)
        {
            return [];
        }

        $out = [];
        foreach ($this->lines as $index => $line)
        {
            $out [] = new Text (new Point ($left, $top + 11.5 + $index * self::LINE), $line, self::SIZE, Palette::INK, bold: $this->bold, class: 'row-name');
        }
        if (str_ends_with ($this->lines [count ($this->lines) - 1], '…') && !str_ends_with ($this->full, '…'))
        {
            $width  = max (array_map (fn (string $line): float => TextMeasure::width ($line, self::SIZE, $this->bold), $this->lines));
            $out [] = new Rect ($left, $top, $width, $this->height, null, class: 'full-text', hover: new Hover ($this->full, []));
        }

        return $out;
    }
}
