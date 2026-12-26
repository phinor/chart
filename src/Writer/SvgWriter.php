<?php

declare(strict_types=1);

namespace Phinor\Chart\Writer;

use LogicException;
use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Hover;
use Phinor\Chart\Drawing\HoverRow;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Polygon;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Stroke;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Palette;
use Phinor\Chart\Tooltip;

/**
 * Writes a drawing as SVG. Every colour is an attribute, because PDF makers may ignore CSS. The classes let a page's
 * stylesheet replace the colours, because CSS overrides attributes.
 *
 * @internal
 */
final class SvgWriter
{
    public static function write (Drawing $drawing, string $font = 'Arial', string $class = ''): string
    {
        $width  = self::number ($drawing->size->width);
        $height = self::number ($drawing->size->height);
        $plot   = $drawing->plot;

        return '<svg' . self::attributes ([
            'xmlns'              => 'http://www.w3.org/2000/svg',
            'class'              => trim ("chart $class"),
            'width'              => $width,
            'height'             => $height,
            'viewBox'            => "0 0 $width $height",
            'role'               => 'img',
            'aria-label'         => $drawing->title,
            'data-chart-tooltip' => $drawing->tooltip === Tooltip::WholeCategory ? 'whole' : 'nearest',
            'data-chart-plot'    => implode (' ', array_map (self::number (...), [$plot->left, $plot->top, $plot->right, $plot->bottom])),
        ]) . '>'
            . '<rect class="chart__surface" x="0" y="0" width="' . $width . '" height="' . $height . '" fill="' . Palette::SURFACE . '"/>'
            . implode ('', array_map (static fn (Shape $shape): string => self::shape ($shape, $font), $drawing->shapes))
            . '</svg>';
    }

    private static function shape (Shape $shape, string $font): string
    {
        return match (true)
        {
            $shape instanceof Line     => self::element ('line', $shape, [
                'x1' => self::number ($shape->from->x),
                'y1' => self::number ($shape->from->y),
                'x2' => self::number ($shape->to->x),
                'y2' => self::number ($shape->to->y),
            ], stroke: $shape->stroke),
            $shape instanceof Polyline => self::element ('polyline', $shape, [
                'points'          => self::points ($shape->points),
                'fill'            => 'none',
                'stroke-linejoin' => 'round',
                'stroke-linecap'  => 'round',
            ], stroke: $shape->stroke),
            $shape instanceof Polygon  => self::element ('polygon', $shape, ['points' => self::points ($shape->points)], $shape->fill),
            $shape instanceof Rect     => self::rect ($shape),
            $shape instanceof Circle   => self::element ('circle', $shape, [
                'cx' => self::number ($shape->centre->x),
                'cy' => self::number ($shape->centre->y),
                'r'  => self::number ($shape->radius),
                ...self::unseen ($shape->fill),
            ], $shape->fill, $shape->ring),
            $shape instanceof Text     => self::element ('text', $shape, [
                'x'           => self::number ($shape->at->x),
                'y'           => self::number ($shape->at->y),
                // mPDF reads the font here, but not on the svg element.
                'font-family' => $font,
                'font-size'   => self::number ($shape->size),
                'text-anchor' => $shape->anchor->value,
                'font-weight' => $shape->bold ? 'bold' : null,
                'font-style'  => $shape->italic ? 'italic' : null,
                'transform'   => $shape->upright ? 'rotate(-90 ' . self::number ($shape->at->x) . ' ' . self::number ($shape->at->y) . ')' : null,
            ], $shape->fill, content: self::escape ($shape->text)),
            default                    => throw new LogicException ('Unknown shape ' . $shape::class),
        };
    }

    private static function rect (Rect $rect): string
    {
        if (max ($rect->radiusTop, $rect->radiusBottom, $rect->radiusLeft, $rect->radiusRight) <= 0)
        {
            return self::element ('rect', $rect, [
                'x'      => self::number ($rect->x),
                'y'      => self::number ($rect->y),
                'width'  => self::number ($rect->width),
                'height' => self::number ($rect->height),
                ...self::unseen ($rect->fill),
            ], $rect->fill);
        }

        [$left, $right, $top, $bottom] = [$rect->x, $rect->x + $rect->width, $rect->y, $rect->y + $rect->height];
        $topLeft     = max ($rect->radiusTop, $rect->radiusLeft);
        $topRight    = max ($rect->radiusTop, $rect->radiusRight);
        $bottomRight = max ($rect->radiusBottom, $rect->radiusRight);
        $bottomLeft  = max ($rect->radiusBottom, $rect->radiusLeft);

        // Clockwise from the bottom of the left side.
        $n     = self::number (...);
        $path  = "M{$n ($left)} {$n ($bottom - $bottomLeft)} V{$n ($top + $topLeft)}";
        $path .= $topLeft > 0 ? " Q{$n ($left)} {$n ($top)} {$n ($left + $topLeft)} {$n ($top)}" : '';
        $path .= " H{$n ($right - $topRight)}";
        $path .= $topRight > 0 ? " Q{$n ($right)} {$n ($top)} {$n ($right)} {$n ($top + $topRight)}" : '';
        $path .= " V{$n ($bottom - $bottomRight)}";
        $path .= $bottomRight > 0 ? " Q{$n ($right)} {$n ($bottom)} {$n ($right - $bottomRight)} {$n ($bottom)}" : '';
        $path .= $bottomLeft > 0 ? " H{$n ($left + $bottomLeft)} Q{$n ($left)} {$n ($bottom)} {$n ($left)} {$n ($bottom - $bottomLeft)}" : '';

        return self::element ('path', $rect, ['d' => "$path Z", ...self::unseen ($rect->fill)], $rect->fill);
    }

    /**
     * @param array<string, string|null> $attributes
     */
    private static function element (string $name, Shape $shape, array $attributes, ?string $fill = null, ?Stroke $stroke = null, string $content = ''): string
    {
        $classes = [$shape->class === '' ? null : "chart__$shape->class"];
        if ($fill !== null)
        {
            $classes []          = self::paletteClass ('fill', $fill);
            $attributes ['fill'] = $fill;
        }
        if ($stroke !== null)
        {
            $classes []                      = self::paletteClass ('stroke', $stroke->colour);
            $attributes ['stroke']           = $stroke->colour;
            $attributes ['stroke-width']     = self::number ($stroke->width);
            $attributes ['stroke-dasharray'] = $stroke->dash === null ? null : implode (' ', array_map (self::number (...), $stroke->dash));
        }
        if ($shape->hover !== null)
        {
            $attributes ['data-chart-hover'] = self::hover ($shape->hover);
            $content                         = '<title>' . self::escape ($shape->hover->text ()) . '</title>' . $content;
        }

        $open = "<$name" . self::attributes (['class' => implode (' ', array_filter ($classes)) ?: null, ...$attributes]);

        return $content === ''
               ? "$open/>"
               : "$open>$content</$name>";
    }

    private static function paletteClass (string $use, string $colour): ?string
    {
        $name = Palette::className ($colour);

        return $name === null
               ? null
               : "chart__$use--$name";
    }

    /**
     * @return array<string, string>
     */
    private static function unseen (?string $fill): array
    {
        return $fill === null
               ? ['fill' => 'none', 'pointer-events' => 'all']
               : [];
    }

    private static function hover (Hover $hover): string
    {
        return json_encode ([
            'h' => $hover->heading,
            'g' => $hover->guide === null ? null : (float) self::number ($hover->guide),
            'r' => array_map (static fn (HoverRow $row): array => [
                $row->name,
                $row->value,
                $row->colour,
                Palette::className ($row->colour),
                (float) self::number ($row->at->x),
                (float) self::number ($row->at->y),
            ], $hover->rows),
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param list<Point> $points
     */
    private static function points (array $points): string
    {
        return implode (' ', array_map (static fn (Point $point): string => self::number ($point->x) . ',' . self::number ($point->y), $points));
    }

    /**
     * @param array<string, string|null> $attributes
     */
    private static function attributes (array $attributes): string
    {
        $out = '';
        foreach ($attributes as $name => $value)
        {
            if ($value !== null)
            {
                $out .= " $name=\"" . self::escape ($value) . '"';
            }
        }

        return $out;
    }

    /**
     * Text made safe for XML, without the control characters XML forbids.
     */
    private static function escape (string $text): string
    {
        $text = preg_replace ('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text) ?? '';

        return htmlspecialchars ($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED | ENT_XML1, 'UTF-8');
    }

    private static function number (float|int $value): string
    {
        $text = rtrim (rtrim (number_format ($value, 2, '.', ''), '0'), '.');

        return $text === '-0'
               ? '0'
               : $text;
    }
}
