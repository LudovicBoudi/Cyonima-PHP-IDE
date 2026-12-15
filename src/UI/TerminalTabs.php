<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;

/**
 * Groupe de terminaux VTE avec onglets : création, fermeture, renommage,
 * navigation et redirection des écritures vers le terminal actif.
 */
final class TerminalTabs extends Widget
{
    private int $scrollbackLines;
    private ?string $cwd;

    /** @var null|list<string> */
    private ?array $shellCommand;

    /** @var (\Closure(string): void)|null */
    private ?\Closure $onMessage;

    private Box $tabBar;
    private Box $tabsBox;
    private Box $newButton;
    private Box $contentBox;

    /**
     * @var list<array{
     *     id: int,
     *     name: string,
     *     terminal: Terminal,
     *     tabScreen: Box,
     *     button: Button
     * }>
     */
    private array $entries = [];

    private RenamePopover $renamePopover;

    private int $activeId = 0;
    private int $nextId = 1;
    private int $nextNumber = 2;
    private ?int $spawnPid = null;

    /** @var (\Closure(Terminal, int): void)|null */
    private ?\Closure $exitHandler = null;

    /**
     * @param null|list<string> $shellCommand commande des nouveaux onglets
     */
    public function __construct(
        int $scrollbackLines = 5000,
        ?string $cwd = null,
        ?array $shellCommand = ['/bin/bash'],
        ?callable $onMessage = null,
    ) {
        $this->scrollbackLines = $scrollbackLines;
        $this->cwd = $cwd;
        $this->shellCommand = $shellCommand;
        $this->onMessage = $onMessage === null ? null : $onMessage(...);

        parent::__construct(
            \Cyonima\Gtk\Raw\Box::new(Orientation::VERTICAL, 0),
        );

        $this->tabBar = (new Box(Orientation::HORIZONTAL, 2))
            ->cssClass('terminal-tab-bar');
        $this->tabsBox = (new Box(Orientation::HORIZONTAL, 2))->expand(true, false);
        $this->newButton = (new Box(Orientation::HORIZONTAL, 0))->append(
            (new IconButton('list-add-symbolic', 'Nouveau terminal'))
                ->cssClass('terminal-new')
                ->onClicked(fn () => $this->newTab()),
        );
        $this->tabBar->append($this->tabsBox, $this->newButton);

        $this->contentBox = (new Box(Orientation::VERTICAL, 0))->expand(true, true);

        $this->raw()->append($this->tabBar->raw());
        $this->raw()->append($this->contentBox->raw());

        $this->renamePopover = new RenamePopover(
            $this,
            function (string $newName): void {
                $this->renameTab($this->activeId, $newName);
            },
            'Nom du terminal…',
            'Renommer',
            'Renommer le terminal',
        );

        $this->createTab('Terminal 1');
    }

    private function createTab(string $name): int
    {
        $id = $this->nextId++;
        $terminal = new Terminal($this->scrollbackLines);
        $button = (new Button($name))->cssClass('terminal-tab');
        $button->onClicked(fn () => $this->selectTab($id));
        $button->onDoubleClick(function () use ($id): void {
            $this->selectTab($id);
            $this->renameActivePrompt();
        });
        $close = (new Button('×'))->cssClass('terminal-tab-close');
        $close->onClicked(function () use ($id): void {
            if (!$this->closeTab($id) && $this->onMessage !== null) {
                ($this->onMessage)('Au moins un terminal doit rester ouvert');
            }
        });
        $tabScreen = (new Box(Orientation::HORIZONTAL, 0))->append($button, $close);
        $tabScreen->cssClass('terminal-tab-item');

        $this->entries[] = [
            'id' => $id,
            'name' => $name,
            'terminal' => $terminal,
            'tabScreen' => $tabScreen,
            'button' => $button,
        ];
        $this->tabsBox->append($tabScreen);
        $this->contentBox->append($terminal);

        if ($this->exitHandler !== null) {
            $handler = $this->exitHandler;
            $terminal->onChildExited(function (Terminal $term, int $status) use ($handler): void {
                $handler($term, $status);
            });
        }

        $this->selectTab($id);

        return $id;
    }

    public function newTab(?string $name = null): int
    {
        if ($name === null) {
            $label = 'Terminal ' . $this->nextNumber;
            $this->nextNumber++;
        } else {
            $label = $name;
        }

        $id = $this->createTab($label);

        if ($this->shellCommand !== null) {
            $this->active()->spawn($this->shellCommand, $this->cwd, function (int $pid, ?string $error): void {
                if ($error === null) {
                    $this->spawnPid = $pid;
                }
            });
        }

        $this->active()->grabFocus();

        return $id;
    }

    public function closeTab(int $id): bool
    {
        if (count($this->entries) <= 1) {
            return false;
        }

        $index = null;

        foreach ($this->entries as $position => $entry) {
            if ($entry['id'] === $id) {
                $index = $position;
                break;
            }
        }

        if ($index === null) {
            return false;
        }

        $entry = $this->entries[$index];
        $this->tabsBox->raw()->remove($entry['tabScreen']->raw());
        $this->contentBox->raw()->remove($entry['terminal']->raw());
        array_splice($this->entries, $index, 1);

        if ($this->activeId === $id) {
            $next = $this->entries[min($index, count($this->entries) - 1)];
            $this->selectTab($next['id']);
        }

        return true;
    }

    public function closeActive(): bool
    {
        return $this->closeTab($this->activeId);
    }

    public function selectTab(int $id): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry['id'] !== $id) {
                continue;
            }

            $this->activeId = $id;

            foreach ($this->entries as $candidate) {
                $active = $candidate['id'] === $id;
                $candidate['terminal']->visible($active);

                if ($active) {
                    $candidate['button']->cssClass('active');
                } else {
                    $candidate['button']->removeCssClass('active');
                }
            }

            $entry['terminal']->grabFocus();

            return true;
        }

        return false;
    }

    public function selectIndex(int $index): bool
    {
        $entry = $this->entries[$index] ?? null;

        return $entry !== null && $this->selectTab($entry['id']);
    }

    public function nextTab(): bool
    {
        if (count($this->entries) < 2) {
            return false;
        }

        $index = $this->activeIndex();

        return $this->selectIndex(($index + 1) % count($this->entries));
    }

    public function previousTab(): bool
    {
        if (count($this->entries) < 2) {
            return false;
        }

        $index = $this->activeIndex();
        $count = count($this->entries);

        return $this->selectIndex(($index - 1 + $count) % $count);
    }

    public function renameTab(int $id, string $name): bool
    {
        $name = trim($name);

        if ($name === '') {
            return false;
        }

        foreach ($this->entries as $index => $entry) {
            if ($entry['id'] === $id) {
                $this->entries[$index]['name'] = $name;
                $entry['button']->label($name);

                return true;
            }
        }

        return false;
    }

    public function renameActivePrompt(): bool
    {
        $name = $this->activeName();

        if ($name === '') {
            return false;
        }

        $this->renamePopover->open($name);

        return true;
    }

    public function count(): int
    {
        return count($this->entries);
    }

    public function activeId(): int
    {
        return $this->activeId;
    }

    public function activeIndex(): int
    {
        foreach ($this->entries as $index => $entry) {
            if ($entry['id'] === $this->activeId) {
                return $index;
            }
        }

        return 0;
    }

    public function activeName(): string
    {
        return $this->nameOf($this->activeId);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_map(
            static fn (array $entry): string => $entry['name'],
            $this->entries,
        );
    }

    public function active(): Terminal
    {
        foreach ($this->entries as $entry) {
            if ($entry['id'] === $this->activeId) {
                return $entry['terminal'];
            }
        }

        return $this->entries[0]['terminal'];
    }

    /** @return list<Terminal> */
    public function terminals(): array
    {
        return array_map(
            static fn (array $entry): Terminal => $entry['terminal'],
            $this->entries,
        );
    }

    public function lastSpawnPid(): ?int
    {
        return $this->spawnPid;
    }

    private function nameOf(int $id): string
    {
        foreach ($this->entries as $entry) {
            if ($entry['id'] === $id) {
                return $entry['name'];
            }
        }

        return '';
    }

    public function raw(): \Cyonima\Gtk\Raw\Box
    {
        /** @var \Cyonima\Gtk\Raw\Box $raw */
        $raw = $this->raw;
        return $raw;
    }

    /**
     * @param list<string> $command
     * @param null|callable(int $pid, ?string $error): void $onSpawn
     */
    public function spawn(array $command, ?string $cwd = null, ?callable $onSpawn = null): static
    {
        $this->active()->spawn($command, $cwd, $onSpawn);
        return $this;
    }

    public function write(string $data): static
    {
        $this->active()->write($data);
        return $this;
    }

    public function onChildExited(callable $handler): static
    {
        $this->exitHandler = $handler(...);

        foreach ($this->terminals() as $terminal) {
            $terminal->onChildExited(function (Terminal $term, int $status) use ($handler): void {
                $handler($term, $status);
            });
        }

        return $this;
    }
}
