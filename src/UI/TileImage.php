<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Image as RawImage;
use Cyonima\Gtk\Raw\RawObject;
use Cyonima\Runtime\GdkPixbuf;
use Cyonima\Runtime\GtkIcon;

/** Image découpée dans un tileset, sans passer par un fichier temporaire. */
final class TileImage extends Widget
{
    public function __construct(
        string $path,
        int $x,
        int $y,
        int $width,
        int $height,
        int $size = 28,
    ) {
        $pointer = null;
        $source = GdkPixbuf::fromFile($path);

        if ($source !== null) {
            $tile = GdkPixbuf::crop($source, $x, $y, $width, $height);
            GdkPixbuf::unref($source);

            if ($tile !== null) {
                $pointer = GtkIcon::newImageFromPixbuf($tile);
                GdkPixbuf::unref($tile);
            }
        }

        if ($pointer === null) {
            $pointer = GtkIcon::newImage('image-missing-symbolic');
        }

        parent::__construct(RawImage::wrap(RawObject::adopt($pointer), true));
        $this->raw()->setPixelSize($size);
    }

    public function raw(): RawImage
    {
        /** @var RawImage $raw */
        $raw = $this->raw;
        return $raw;
    }
}
