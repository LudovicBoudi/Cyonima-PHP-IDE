<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Image as RawImage;
use Cyonima\Gtk\Raw\RawObject;
use Cyonima\Runtime\GtkIcon;

/** Icône symbolique issue du thème GTK, dimensionnable. */
final class Icon extends Widget
{
    public function __construct(string $iconName, int $size = 18)
    {
        parent::__construct(RawImage::wrap(
            RawObject::adopt(GtkIcon::newImage($iconName)),
            true,
        ));
        $this->raw()->setPixelSize($size);
    }

    public function raw(): RawImage
    {
        /** @var RawImage $raw */
        $raw = $this->raw;
        return $raw;
    }
}
