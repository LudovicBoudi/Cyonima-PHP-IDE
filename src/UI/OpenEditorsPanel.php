<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\Orientation;

/** Liste des fichiers ouverts dans l’IDE (sélection, état modifié, fermeture). */
final class OpenEditorsPanel extends Widget
{
    private Box $list;

    /** @var list<Box> */
    private array $rows = [];

    /** @var array<string, Button> */
    private array $buttons = [];

    /** @var array<string, Button> */
    private array $closes = [];

    /** @var list<string> */
    private array $paths = [];

    /** @var \Closure(string): void */
    private \Closure $onSelect;

    /** @var \Closure(string): void */
    private \Closure $onClose;

    public function __construct(callable $onSelect, callable $onClose)
    {
        $this->onSelect = $onSelect(...);
        $this->onClose = $onClose(...);

        parent::__construct(RawBox::new(Orientation::VERTICAL, 0));
        $this->cssClass('open-editors');
        $this->list = new Box(Orientation::VERTICAL, 0);
        $this->raw()->append($this->list->raw());
    }

    public function raw(): RawBox
    {
        /** @var RawBox $raw */
        $raw = $this->raw;
        return $raw;
    }

    /**
     * @param list<array{path: string, name: string, detail?: string, dirty?: bool}> $entries
     */
    public function update(array $entries, ?string $currentPath): void
    {
        foreach ($this->rows as $row) {
            $this->list->raw()->remove($row->raw());
        }

        $this->rows = [];
        $this->buttons = [];
        $this->closes = [];
        $this->paths = [];

        foreach ($entries as $entry) {
            $path = $entry['path'];
            $row = (new Box(Orientation::HORIZONTAL, 4))->cssClass('open-editor-row');
            $row->tooltip($path);

            if ($path === $currentPath) {
                $row->cssClass('active');
            }

            $button = (new Button($entry['name']))
                ->cssClass('open-editor-name')
                ->expand(true, false)
                ->onClicked(fn () => ($this->onSelect)($path));
            $row->append($button);

            $detail = (string) ($entry['detail'] ?? '');

            if ($detail !== '') {
                $row->append((new Label($detail))->cssClass('open-editor-detail'));
            }

            if (($entry['dirty'] ?? false) === true) {
                $row->append((new Label('●'))->cssClass('open-editor-dirty'));
            }

            $close = (new Button('×'))
                ->cssClass('open-editor-close')
                ->tooltip('Fermer')
                ->onClicked(fn () => ($this->onClose)($path));
            $row->append($close);

            $this->list->append($row);
            $this->rows[] = $row;
            $this->buttons[$path] = $button;
            $this->closes[$path] = $close;
            $this->paths[] = $path;
        }
    }

    public function count(): int
    {
        return count($this->paths);
    }

    /** @return list<string> */
    public function paths(): array
    {
        return $this->paths;
    }

    public function activate(string $path): bool
    {
        if (!isset($this->buttons[$path])) {
            return false;
        }

        $this->buttons[$path]->click();

        return true;
    }

    public function close(string $path): bool
    {
        if (!isset($this->closes[$path])) {
            return false;
        }

        $this->closes[$path]->click();

        return true;
    }
}
