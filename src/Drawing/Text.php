<?php

declare(strict_types=1);

namespace Phinor\Chart\Drawing;

/**
 * One line of text on its baseline. Upright text reads upwards from its point.
 */
final readonly class Text extends Shape
{
    public function __construct (
        public Point  $at,
        public string $text,
        public float  $size,
        public string $fill,
        public Anchor $anchor = Anchor::Start,
        public bool   $bold = false,
        public bool   $upright = false,
        string        $class = '',
        ?Hover        $hover = null,
        public bool   $italic = false,
    )
    {
        parent::__construct ($class, $hover);
    }
}
