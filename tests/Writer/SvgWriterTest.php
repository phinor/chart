<?php

declare(strict_types=1);

use Phinor\Chart\Drawing\Anchor;
use Phinor\Chart\Drawing\Circle;
use Phinor\Chart\Drawing\Drawing;
use Phinor\Chart\Drawing\Hover;
use Phinor\Chart\Drawing\HoverRow;
use Phinor\Chart\Drawing\Line;
use Phinor\Chart\Drawing\PlotArea;
use Phinor\Chart\Drawing\Point;
use Phinor\Chart\Drawing\Polygon;
use Phinor\Chart\Drawing\Polyline;
use Phinor\Chart\Drawing\Rect;
use Phinor\Chart\Drawing\Shape;
use Phinor\Chart\Drawing\Stroke;
use Phinor\Chart\Drawing\Text;
use Phinor\Chart\Size;
use Phinor\Chart\Tooltip;
use Phinor\Chart\Writer\SvgWriter;

function svgText (Shape ...$shapes): string
{
    return SvgWriter::write (new Drawing (new Size (100, 50), new PlotArea (10, 5, 90, 45), array_values ($shapes), 'A & B', Tooltip::Nearest));
}

/** The first element of a name, from a drawing that must be valid XML. The background is not counted. */
function svgElement (string $name, Shape ...$shapes): DOMElement
{
    $document = new DOMDocument ();
    $document->loadXML (svgText (...$shapes), LIBXML_NONET);
    foreach ($document->getElementsByTagName ($name) as $element)
    {
        if ($element->getAttribute ('class') !== 'chart__surface')
        {
            return $element;
        }
    }

    throw new RuntimeException ("No $name in the drawing");
}

it ('describes the picture on its root', function (): void
{
    $svg = svgElement ('svg');

    expect ($svg->getAttribute ('width'))->toBe ('100')
        ->and ($svg->getAttribute ('height'))->toBe ('50')
        ->and ($svg->getAttribute ('viewBox'))->toBe ('0 0 100 50')
        ->and ($svg->getAttribute ('role'))->toBe ('img')
        ->and ($svg->getAttribute ('aria-label'))->toBe ('A & B')
        ->and ($svg->getAttribute ('data-chart-tooltip'))->toBe ('nearest')
        ->and ($svg->getAttribute ('data-chart-plot'))->toBe ('10 5 90 45')
        ->and (svgText ())->toContain ('<rect class="chart__surface" x="0" y="0" width="100" height="50" fill="#ffffff"/>');
});

it ('puts every colour on the shape', function (): void
{
    $rect = svgElement ('rect', new Rect (0, 0, 9.126, 9, '#257de0', class: 'bar'));
    $line = svgElement ('line', new Line (new Point (0, 1), new Point (2, 3), new Stroke ('#f47230', 1.5, [6, 4]), 'line'));

    expect ($rect->getAttribute ('fill'))->toBe ('#257de0')
        ->and ($rect->getAttribute ('width'))->toBe ('9.13')
        ->and ($rect->getAttribute ('class'))->toBe ('chart__bar chart__fill--series-1')
        ->and ($line->getAttribute ('stroke'))->toBe ('#f47230')
        ->and ($line->getAttribute ('stroke-width'))->toBe ('1.5')
        ->and ($line->getAttribute ('stroke-dasharray'))->toBe ('6 4')
        ->and ($line->getAttribute ('class'))->toBe ('chart__line chart__stroke--series-2');
});

it ('gives a custom colour no palette class', function (): void
{
    expect (svgElement ('rect', new Rect (0, 0, 9, 9, '#123456', class: 'bar'))->getAttribute ('class'))->toBe ('chart__bar');
});

it ('writes text', function (): void
{
    $text = svgElement ('text', new Text (new Point (5, 6), 'Zoë', 11, '#191919', Anchor::End, bold: true, upright: true, italic: true));

    expect ($text->textContent)->toBe ('Zoë')
        ->and ($text->getAttribute ('text-anchor'))->toBe ('end')
        ->and ($text->getAttribute ('font-weight'))->toBe ('bold')
        ->and ($text->getAttribute ('font-style'))->toBe ('italic')
        ->and ($text->getAttribute ('font-size'))->toBe ('11')
        ->and ($text->getAttribute ('transform'))->toBe ('rotate(-90 5 6)');
});

it ('rounds the chosen ends of a bar', function (): void
{
    $top = svgElement ('path', new Rect (0, 0, 20, 30, '#257de0', 4));

    expect ($top->getAttribute ('d'))->toBe ('M0 30 V4 Q0 0 4 0 H16 Q20 0 20 4 V30 Z');
});

it ('joins points', function (): void
{
    $points = [new Point (0, 0), new Point (5, 5), new Point (10, 0)];
    $line   = svgElement ('polyline', new Polyline ($points, new Stroke ('#257de0', 2)));

    expect ($line->getAttribute ('points'))->toBe ('0,0 5,5 10,0')
        ->and ($line->getAttribute ('fill'))->toBe ('none')
        ->and (svgElement ('polygon', new Polygon ($points, '#bfe2c1', 'band'))->getAttribute ('class'))->toBe ('chart__band chart__fill--band-4');
});

it ('writes hover text and data', function (): void
{
    $hover = new Hover ('Term 1', [new HoverRow ('English', '72%', '#257de0', new Point (20, 30))], 20);
    $area  = svgElement ('rect', new Rect (0, 0, 9, 9, null, hover: $hover));

    expect ($area->getAttribute ('fill'))->toBe ('none')
        ->and ($area->getAttribute ('pointer-events'))->toBe ('all')
        ->and ($area->textContent)->toBe ("Term 1\nEnglish: 72%")
        ->and (json_decode ($area->getAttribute ('data-chart-hover'), true))->toBe (['h' => 'Term 1', 'g' => 20, 'r' => [['English', '72%', '#257de0', 'series-1', 20, 30]]]);
});

it ('keeps hostile and broken text inert', function (string $text): void
{
    $hover = new Hover ($text, [new HoverRow ($text, $text, '#191919', new Point (1, 1))]);
    $svg   = svgElement ('svg', new Text (new Point (1, 1), $text, 12, '#191919', hover: $hover));

    expect ($svg->getElementsByTagName ('script')->length)->toBe (0)
        ->and ($svg->getElementsByTagName ('text')->item (0)?->hasAttribute ('onload'))->toBeFalse ()
        ->and (json_decode ($svg->getElementsByTagName ('text')->item (0)?->getAttribute ('data-chart-hover') ?? ''))->not->toBeNull ();
})->with (['</title><script>alert(1)</script>', '" onload="x', "bad\xB1byte", "null\x00byte \x0B", 'Zoë & Søren']);

it ('has no style, script or id', function (): void
{
    $hover = new Hover ('a', [], null);
    $out   = svgText (
        new Rect (0, 0, 9, 9, '#257de0', 2, 2, hover: $hover),
        new Circle (new Point (1, 1), 4, '#257de0', new Stroke ('#ffffff', 1.5)),
        new Circle (new Point (1, 1), 10, null),
        new Text (new Point (1, 1), 'x', 12, '#191919'),
    );

    expect ($out)->not->toMatch ('/\s(style|id)=|<script/');
});

it ('names the font on every text, because mPDF does not read it from the picture', function (): void
{
    $svg = groupedChart ()->toSvg (new Size (700, 390), 'Open Sans');

    expect (substr_count ($svg, '<text '))->toBeGreaterThan (10)
        ->and (substr_count ($svg, ' font-family="Open Sans"'))->toBe (substr_count ($svg, '<text '));
});
