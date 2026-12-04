<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Adw\Raw\ActionRow as RawActionRow;

/** Ligne libadwaita avec titre, sous-titre et widget suffixe. */
final class ActionRow extends Widget
{
    public function __construct(string $title = '', string $subtitle = '')
    {
        parent::__construct(RawActionRow::new());

        if ($title !== '') {
            $this->raw()->setTitle($title);
        }

        if ($subtitle !== '') {
            $this->raw()->setSubtitle($subtitle);
        }
    }

    public function raw(): RawActionRow
    {
        /** @var RawActionRow $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function suffix(Widget $widget): static
    {
        $this->raw()->addSuffix($widget->raw());
        return $this;
    }
}
