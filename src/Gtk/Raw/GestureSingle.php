<?php

declare(strict_types=1);

/**
 * Fichier généré depuis Gtk-4.0.typelib — ne pas éditer.
 * Régénération : php bin/cyonima-gen generate
 */

namespace Cyonima\Gtk\Raw;

class GestureSingle extends \Cyonima\Gtk\Raw\EventController
{
    public const TYPE_NAME = 'GtkGestureSingle';

    public function setButton(int $button): void
    {
        Symbols::get()->gtk_gesture_single_set_button($this->handle, $button);
    }
}
