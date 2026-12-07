<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;

/** En-tête de section discret : icône symbolique + libellé. */
final class SectionLabel extends Widget
{
    public function __construct(string $text, string $icon = '')
    {
        $content = (new Box(Orientation::HORIZONTAL, 6))->cssClass('section-label');

        if ($icon !== '') {
            $content->append((new Icon($icon, 14))->cssClass('section-icon'));
        }

        $content->append(
            (new Label($text))->cssClass('section-text')->xalign(0.0),
        );

        parent::__construct($content->raw());
    }
}
