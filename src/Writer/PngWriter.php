<?php

declare(strict_types=1);

namespace Phinor\Chart\Writer;

use GdImage;
use LogicException;
use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Polygon;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Stroke;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Palette;
use RuntimeException;

/**
 * Writes a drawing as PNG, for programs that cannot show SVG. GD draws hard edges, so the picture is drawn larger and
 * then made smaller.
 *
 * @internal
 */
final readonly class PngWriter
{
    private const float POINTS_PER_PIXEL = 0.75;

    /**
     * The points on each rounded corner.
     */
    private const int CORNER_STEPS = 8;

    private function __construct (private GdImage $image, private string $font, private string $boldFont, private string $italicFont, private int $scale) {}

    /**
     * @param string      $font       The path of a TrueType font.
     * @param string|null $boldFont   The path of its bold version. Without it, bold text is drawn in the first font.
     * @param int         $scale      How many times larger the picture is drawn before it is made smaller.
     * @param string|null $italicFont The path of its italic version. Without it, italic text is drawn in the first font.
     */
    public static function write (Drawing $drawing, string $font, ?string $boldFont = null, int $scale = 3, ?string $italicFont = null): string
    {
        if (!function_exists ('imagettftext'))
        {
            throw new RuntimeException ('PNG charts need the GD extension with FreeType.');
        }
        foreach ([$font, $boldFont ?? $font, $italicFont ?? $font] as $file)
        {
            if (!is_file ($file) || !is_readable ($file) || @imagettfbbox (10, 0, $file, 'A') === false)
            {
                throw new RuntimeException ("Cannot read the font $file.");
            }
        }

        $width  = max (1, (int) round ($drawing->size->width));
        $height = max (1, (int) round ($drawing->size->height));
        $large  = self::canvas ($width * $scale, $height * $scale);
        $writer = new self ($large, $font, $boldFont ?? $font, $italicFont ?? $font, $scale);
        foreach ($drawing->shapes as $shape)
        {
            $writer->shape ($shape);
        }

        $image = self::canvas ($width, $height);
        imagecopyresampled ($image, $large, 0, 0, 0, 0, $width, $height, $width * $scale, $height * $scale);

        ob_start ();
        try
        {
            imagepng ($image);
        }
        finally
        {
            $png = (string) ob_get_clean ();
        }

        return $png;
    }

    private static function canvas (int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor (max (1, $width), max (1, $height));
        if ($image === false)
        {
            throw new RuntimeException ('GD could not make the picture.');
        }
        imagefill ($image, 0, 0, self::colour ($image, Palette::SURFACE));

        return $image;
    }

    private static function colour (GdImage $image, string $hex): int
    {
        [$red, $green, $blue] = Palette::parts ($hex);

        return (int) imagecolorallocate ($image, max (0, min (255, $red)), max (0, min (255, $green)), max (0, min (255, $blue)));
    }

    private function shape (Shape $shape): void
    {
        match (true)
        {
            $shape instanceof Line     => $this->stroke ([$shape->from, $shape->to], $shape->stroke),
            $shape instanceof Polyline => $this->stroke ($shape->points, $shape->stroke),
            $shape instanceof Polygon  => $this->polygon ($shape->points, $shape->fill),
            $shape instanceof Rect     => $this->rect ($shape),
            $shape instanceof Circle   => $this->circle ($shape),
            $shape instanceof Text     => $this->text ($shape),
            default                    => throw new LogicException ('Unknown shape ' . $shape::class),
        };
    }

    private function rect (Rect $rect): void
    {
        if ($rect->fill === null)
        {
            return;
        }

        [$left, $top, $right, $bottom] = [$rect->x, $rect->y, $rect->x + $rect->width, $rect->y + $rect->height];
        $this->polygon ([
            ...self::corner ($left, $top, max ($rect->radiusTop, $rect->radiusLeft), 180),
            ...self::corner ($right, $top, max ($rect->radiusTop, $rect->radiusRight), 270),
            ...self::corner ($right, $bottom, max ($rect->radiusBottom, $rect->radiusRight), 0),
            ...self::corner ($left, $bottom, max ($rect->radiusBottom, $rect->radiusLeft), 90),
        ], $rect->fill);
    }

    /**
     * A quarter circle inside a corner, or the corner itself when it is not rounded.
     *
     * @param int $start The angle where the quarter starts, clockwise from the right.
     *
     * @return non-empty-list<Point>
     */
    private static function corner (float $x, float $y, float $radius, int $start): array
    {
        if ($radius <= 0)
        {
            return [new Point ($x, $y)];
        }

        $centreX = $x + ($start === 90 || $start === 180 ? $radius : -$radius);
        $centreY = $y + ($start === 180 || $start === 270 ? $radius : -$radius);

        return array_map (static function (int $step) use ($centreX, $centreY, $radius, $start): Point
        {
            $angle = deg2rad ($start + 90 * $step / self::CORNER_STEPS);

            return new Point ($centreX + $radius * cos ($angle), $centreY + $radius * sin ($angle));
        }, range (0, self::CORNER_STEPS));
    }

    private function circle (Circle $circle): void
    {
        if ($circle->fill === null)
        {
            return;
        }

        // A ring lies half inside the edge and half outside it.
        $half = $circle->ring === null ? 0 : $circle->ring->width / 2;
        if ($circle->ring !== null)
        {
            $this->disc ($circle->centre, $circle->radius + $half, $circle->ring->colour);
        }
        $this->disc ($circle->centre, $circle->radius - $half, $circle->fill);
    }

    private function disc (Point $centre, float $radius, string $colour): void
    {
        $across = max (1, (int) round (2 * $radius * $this->scale));
        imagefilledellipse ($this->image, $this->place ($centre->x), $this->place ($centre->y), $across, $across, self::colour ($this->image, $colour));
    }

    /**
     * @param list<Point> $points
     */
    private function polygon (array $points, string $colour): void
    {
        $flat = [];
        foreach ($points as $point)
        {
            array_push ($flat, $this->place ($point->x), $this->place ($point->y));
        }
        if (count ($points) > 2)
        {
            imagefilledpolygon ($this->image, $flat, self::colour ($this->image, $colour));
        }
    }

    /**
     * Draws each piece of the line as a thin rectangle, because GD's own thick lines change width with their slope.
     *
     * @param list<Point> $points
     */
    private function stroke (array $points, Stroke $stroke): void
    {
        foreach (self::pieces ($points, $stroke->dash) as [$from, $to])
        {
            $length = hypot ($to->x - $from->x, $to->y - $from->y);
            if ($length > 0)
            {
                $acrossX = ($to->y - $from->y) / $length * $stroke->width / 2;
                $acrossY = ($from->x - $to->x) / $length * $stroke->width / 2;
                $this->polygon ([
                    new Point ($from->x + $acrossX, $from->y + $acrossY),
                    new Point ($to->x + $acrossX, $to->y + $acrossY),
                    new Point ($to->x - $acrossX, $to->y - $acrossY),
                    new Point ($from->x - $acrossX, $from->y - $acrossY),
                ], $stroke->colour);
            }
        }

        if ($stroke->dash === null)
        {
            foreach (array_slice ($points, 1, -1) as $bend)
            {
                $this->disc ($bend, $stroke->width / 2, $stroke->colour);
            }
        }
    }

    /**
     * The straight pieces to draw. Dashes carry on round a bend.
     *
     * @param list<Point>       $points
     * @param list<float|int>|null $dash
     *
     * @return list<array{Point, Point}>
     */
    private static function pieces (array $points, ?array $dash): array
    {
        $pieces = [];
        $part   = 0;
        $left   = $dash === null ? INF : (float) $dash [0];
        for ($i = 1; $i < count ($points); $i++)
        {
            [$from, $to] = [$points [$i - 1], $points [$i]];
            $length      = hypot ($to->x - $from->x, $to->y - $from->y);
            $along       = static fn (float $at): Point => new Point ($from->x + ($to->x - $from->x) * $at / $length, $from->y + ($to->y - $from->y) * $at / $length);
            $at          = 0.0;
            while ($at < $length)
            {
                $next = min ($length, $at + $left);
                if ($part % 2 === 0)
                {
                    $pieces [] = [$along ($at), $along ($next)];
                }
                $left -= $next - $at;
                $at    = $next;
                if ($dash !== null && $left <= 1e-9)
                {
                    $part++;
                    $left = max (0.01, (float) $dash [$part % count ($dash)]);
                }
            }
        }

        return $pieces;
    }

    private function text (Text $text): void
    {
        $font   = match (true)
        {
            $text->bold   => $this->boldFont,
            $text->italic => $this->italicFont,
            default       => $this->font,
        };
        $size   = $text->size * self::POINTS_PER_PIXEL * $this->scale;
        $words  = mb_scrub ($text->text, 'UTF-8');
        $box    = imagettfbbox ($size, 0, $font, $words);
        $before = ($box === false ? 0 : $box [2] - $box [0]) * match ($text->anchor)
        {
            Anchor::Start  => 0,
            Anchor::Middle => 0.5,
            Anchor::End    => 1,
        };

        $x = $text->at->x * $this->scale - ($text->upright ? 0 : $before);
        $y = $text->at->y * $this->scale + ($text->upright ? $before : 0);
        imagettftext ($this->image, $size, $text->upright ? 90 : 0, (int) round ($x), (int) round ($y), self::colour ($this->image, $text->fill), $font, $words);
    }

    private function place (float $value): int
    {
        return (int) round ($value * $this->scale);
    }
}
