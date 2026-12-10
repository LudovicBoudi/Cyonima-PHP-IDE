<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\Label as RawLabel;
use Cyonima\Gtk\Raw\ListBox as RawListBox;
use Cyonima\Gtk\Raw\ListBoxRow as RawListBoxRow;
use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;
use Cyonima\Runtime\GitRepository;

/**
 * Panneau Git : branche, fichiers modifiés, indexation globale et commit.
 */
final class GitPanel extends Widget
{
    private ?GitRepository $repository;
    private string $base;

    private RawLabel $summaryLabel;
    private Label $remoteLabel;
    private Button $branchButton;
    private RawPopover $branchPopover;
    private RawListBox $branchList;
    private Entry $branchEntry;
    private Button $branchCreateButton;
    private Entry $mergeEntry;
    private Button $mergeButton;
    private Entry $messageEntry;
    private IconButton $refreshButton;
    private Button $stageButton;
    private Button $abortButton;
    private Button $commitButton;
    private Button $fetchButton;
    private Button $pullButton;
    private Button $pushButton;
    private RawListBox $list;

    /** @var list<RawListBoxRow> */
    private array $rows = [];

    /** @var list<RawListBoxRow> */
    private array $branchRows = [];

    /** @var list<array{path: string, index: string, worktree: string, staged: bool, conflict: bool}> */
    private array $entries = [];

    /** @var \Closure(string): void */
    private \Closure $onOpen;

    /** @var (\Closure(string, int): void)|null */
    private ?\Closure $onStatus;

    /** @var (\Closure(string, bool): void)|null */
    private ?\Closure $onMessage;

    /** @var (\Closure(string, string): void)|null */
    private ?\Closure $onDiff;

    /** @var (\Closure(string): void)|null */
    private ?\Closure $onBranchChanged;

    /** @var (\Closure(int): void)|null */
    private ?\Closure $onHunks;

    /** @var (\Closure(int): void)|null */
    private ?\Closure $onBlame;

    /** @var (\Closure(string): void)|null */
    private ?\Closure $onConflict;

    public function __construct(
        string $root,
        callable $onOpen,
        ?callable $onStatus = null,
        ?callable $onMessage = null,
        ?callable $onDiff = null,
        ?callable $onBranchChanged = null,
        ?callable $onHunks = null,
        ?callable $onBlame = null,
        ?callable $onConflict = null,
    ) {
        parent::__construct(RawBox::new(Orientation::VERTICAL, 6));

        $this->repository = GitRepository::discover($root);
        $this->base = $this->repository?->root() ?? (realpath($root) ?: $root);
        $this->onOpen = $onOpen(...);
        $this->onStatus = $onStatus === null ? null : $onStatus(...);
        $this->onMessage = $onMessage === null ? null : $onMessage(...);
        $this->onDiff = $onDiff === null ? null : $onDiff(...);
        $this->onBranchChanged = $onBranchChanged === null ? null : $onBranchChanged(...);
        $this->onHunks = $onHunks === null ? null : $onHunks(...);
        $this->onBlame = $onBlame === null ? null : $onBlame(...);
        $this->onConflict = $onConflict === null ? null : $onConflict(...);

        $this->summaryLabel = RawLabel::new('');
        $this->summaryLabel->setXalign(0.0);
        $this->summaryLabel->addCssClass('git-summary');

        $this->branchButton = (new Button('—'))
            ->cssClass('git-branch')
            ->tooltip('Changer de branche')
            ->onClicked(fn (): bool => $this->openBranches());

        $this->branchList = RawListBox::new();
        $this->branchList->setSelectionMode(1);
        $this->branchList->setActivateOnSingleClick(true);
        $this->branchList->setSizeRequest(220, -1);
        $this->branchList->onRowActivated(function ($listBox, $row): void {
            $wrapped = RawListBoxRow::wrap($row, false);
            $branches = $this->branches();
            $branch = $branches[$wrapped->getIndex()] ?? null;

            if ($branch !== null) {
                $this->switchBranch($branch);
            }
        });

        $branchContent = RawBox::new(Orientation::VERTICAL, 0);
        $branchContent->append($this->branchList);

        $this->branchPopover = RawPopover::new();
        $this->branchPopover->setHasArrow(true);
        $this->branchPopover->setAutohide(true);
        $this->branchPopover->setChild($branchContent);
        $this->branchPopover->setParent($this->branchButton->raw());
        $this->branchPopover->onClosed(function (): void {
            $this->clearBranchRows();
        });

        $this->refreshButton = (new IconButton('view-refresh-symbolic', 'Actualiser Git'))
            ->onClicked(fn (): int => $this->refresh());
        $this->stageButton = (new Button('Indexer tout'))
            ->cssClass('git-action')
            ->onClicked(fn (): bool => $this->stageAll());
        $this->abortButton = (new Button('Abandonner'))
            ->cssClass('git-action')
            ->tooltip('Abandonner le merge en cours')
            ->onClicked(fn (): array => $this->abortMerge())
            ->visible(false);

        $toolbar = (new Box(Orientation::HORIZONTAL, 4))
            ->cssClass('git-toolbar')
            ->append($this->refreshButton, $this->stageButton, $this->abortButton);

        $this->branchEntry = new Entry('Nouvelle branche');
        $this->branchCreateButton = (new Button('Créer'))
            ->cssClass('git-action')
            ->onClicked(fn (): array => $this->createBranch($this->branchEntry->text()));
        $this->branchEntry->onActivate(fn (): array => $this->createBranch($this->branchEntry->text()));

        $branchRow = (new Box(Orientation::HORIZONTAL, 4))
            ->append($this->branchEntry->expand(), $this->branchCreateButton);

        $this->mergeEntry = new Entry('Fusionner une branche');
        $this->mergeButton = (new Button('Fusionner'))
            ->cssClass('git-action')
            ->onClicked(fn (): array => $this->mergeBranch($this->mergeEntry->text()));
        $this->mergeEntry->onActivate(fn (): array => $this->mergeBranch($this->mergeEntry->text()));

        $mergeRow = (new Box(Orientation::HORIZONTAL, 4))
            ->append($this->mergeEntry->expand(), $this->mergeButton);

        $this->remoteLabel = (new Label('Aucun distant suivi'))
            ->xalign(0.0)
            ->cssClass('git-remote')
            ->expand(true, false);

        $this->fetchButton = (new Button('Fetch'))
            ->cssClass('git-action')
            ->tooltip('Récupérer les références distantes')
            ->onClicked(fn (): array => $this->fetch());
        $this->pullButton = (new Button('Pull'))
            ->cssClass('git-action')
            ->tooltip('Récupérer et intégrer le distant')
            ->onClicked(fn (): array => $this->pull());
        $this->pushButton = (new Button('Push'))
            ->cssClass('git-action')
            ->tooltip('Envoyer les commits locaux')
            ->onClicked(fn (): array => $this->push());

        $syncRow = (new Box(Orientation::HORIZONTAL, 4))
            ->cssClass('git-sync')
            ->append(
                $this->fetchButton,
                $this->pullButton,
                $this->pushButton,
                $this->remoteLabel,
            );

        $this->messageEntry = new Entry('Message de commit');
        $this->commitButton = (new Button('Commit'))
            ->cssClass('git-action')
            ->onClicked(fn (): array => $this->commit());
        $this->messageEntry->onActivate(fn (): array => $this->commit());

        $this->list = RawListBox::new();
        $this->list->setSelectionMode(1);
        $this->list->setActivateOnSingleClick(true);
        $this->list->onRowActivated(function ($listBox, $row): void {
            $wrapped = RawListBoxRow::wrap($row, false);
            $this->openIndex($wrapped->getIndex());
        });

        $this->raw()->append($this->summaryLabel);
        $this->raw()->append($this->branchButton->raw());
        $this->raw()->append($branchRow->raw());
        $this->raw()->append($mergeRow->raw());
        $this->raw()->append($syncRow->raw());
        $this->raw()->append($toolbar->raw());
        $this->raw()->append($this->messageEntry->raw());
        $this->raw()->append($this->commitButton->raw());
        $this->raw()->append($this->list);

        $this->refresh();
    }

    public function __destruct()
    {
        if ($this->branchPopover->getVisible()) {
            $this->branchPopover->popdown();
        }

        $this->branchPopover->unparent();
    }

    public function raw(): RawBox
    {
        /** @var RawBox $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function refresh(): int
    {
        $this->entries = $this->repository?->status() ?? [];
        $branch = $this->repository?->branch() ?? '—';
        $staged = 0;
        $conflicts = 0;

        foreach ($this->entries as $entry) {
            if ($entry['staged']) {
                $staged++;
            }

            if ($entry['conflict']) {
                $conflicts++;
            }
        }

        if ($this->repository === null) {
            $this->summaryLabel->setText('Dépôt Git introuvable');
        } else {
            $summary = sprintf(
                '%s · %d modification%s · %d indexée%s',
                $branch,
                count($this->entries),
                count($this->entries) > 1 ? 's' : '',
                $staged,
                $staged > 1 ? 's' : '',
            );

            if ($conflicts > 0) {
                $summary .= sprintf(' · %d conflit%s', $conflicts, $conflicts > 1 ? 's' : '');
            }

            $this->summaryLabel->setText($summary);
        }

        $this->stageButton->sensitive($this->repository !== null);
        $this->commitButton->sensitive($this->repository !== null);
        $this->branchButton->label($branch)->sensitive($this->repository !== null);
        $this->branchEntry->sensitive($this->repository !== null);
        $this->branchCreateButton->sensitive($this->repository !== null);
        $this->mergeEntry->sensitive($this->repository !== null);
        $this->mergeButton->sensitive($this->repository !== null);
        $this->abortButton->visible(
            $this->repository !== null
            && ($conflicts > 0 || $this->repository->mergeInProgress()),
        );

        $hasRemote = $this->repository !== null && $this->repository->remotes() !== [];
        $upstream = $this->repository?->upstream();
        $tracking = $hasRemote ? $this->repository?->aheadBehind() : null;
        $this->remoteLabel->text(
            $upstream === null
                ? 'Aucun distant suivi'
                : sprintf(
                    '%s · ↑%d ↓%d',
                    $upstream,
                    $tracking['ahead'] ?? 0,
                    $tracking['behind'] ?? 0,
                ),
        );
        $this->fetchButton->sensitive($hasRemote);
        $this->pullButton->sensitive($hasRemote);
        $this->pushButton->sensitive($hasRemote);

        $this->buildRows();

        if ($this->onStatus !== null) {
            ($this->onStatus)($branch, count($this->entries));
        }

        return count($this->entries);
    }

    public function count(): int
    {
        return count($this->entries);
    }

    /** @return list<array{path: string, index: string, worktree: string, staged: bool, conflict: bool}> */
    public function entries(): array
    {
        return $this->entries;
    }

    public function branch(): string
    {
        return $this->repository?->branch() ?? '—';
    }

    /** @return list<string> */
    public function branches(): array
    {
        return $this->repository?->branches() ?? [];
    }

    public function openBranches(): bool
    {
        if ($this->repository === null) {
            return false;
        }

        $this->populateBranches();
        $this->branchPopover->popup();

        return true;
    }

    /** @return array{ok: bool, output: string} */
    public function switchBranch(string $branch): array
    {
        if ($this->repository === null) {
            return ['ok' => false, 'output' => 'Dépôt Git introuvable'];
        }

        $result = $this->repository->switchBranch(trim($branch));
        $this->notify(
            $result['ok'] ? 'Git : branche → ' . $branch : 'Git : ' . $result['output'],
            !$result['ok'],
        );

        if ($result['ok']) {
            $this->branchPopover->popdown();
            $this->refresh();

            if ($this->onBranchChanged !== null) {
                ($this->onBranchChanged)($branch);
            }
        }

        return $result;
    }

    /** @return array{ok: bool, output: string} */
    public function createBranch(string $name): array
    {
        if ($this->repository === null) {
            return ['ok' => false, 'output' => 'Dépôt Git introuvable'];
        }

        $name = trim($name);
        $result = $this->repository->createBranch($name);
        $this->notify(
            $result['ok'] ? 'Git : branche créée → ' . $name : 'Git : ' . $result['output'],
            !$result['ok'],
        );

        if ($result['ok']) {
            $this->branchEntry->setText('');
            $this->branchPopover->popdown();
            $this->refresh();

            if ($this->onBranchChanged !== null) {
                ($this->onBranchChanged)($name);
            }
        }

        return $result;
    }

    public function repository(): ?GitRepository
    {
        return $this->repository;
    }

    public function message(): string
    {
        return $this->messageEntry->text();
    }

    public function setMessage(string $message): static
    {
        $this->messageEntry->setText($message);
        return $this;
    }

    public function focusBranchEntry(): static
    {
        $this->branchEntry->raw()->grabFocus();
        return $this;
    }

    public function setMergeBranch(string $branch): static
    {
        $this->mergeEntry->setText($branch);
        return $this;
    }

    public function focusMergeEntry(): static
    {
        $this->mergeEntry->raw()->grabFocus();
        return $this;
    }

    /** @return array{ok: bool, output: string} */
    public function mergeBranch(string $branch): array
    {
        if ($this->repository === null) {
            return ['ok' => false, 'output' => 'Dépôt Git introuvable'];
        }

        $branch = trim($branch);
        $result = $this->repository->merge($branch);
        $this->notify(
            $result['ok'] ? 'Git : fusion de ' . $branch . ' terminée' : 'Git : ' . $result['output'],
            !$result['ok'],
        );

        // Même en cas de conflit, la liste doit refléter l'état du dépôt.
        $this->refresh();

        if ($result['ok']) {
            $this->mergeEntry->setText('');

            if ($this->onBranchChanged !== null) {
                ($this->onBranchChanged)($this->branch());
            }
        }

        return $result;
    }

    /** @return array{ok: bool, output: string} */
    public function fetch(): array
    {
        if ($this->repository === null) {
            return ['ok' => false, 'output' => 'Dépôt Git introuvable'];
        }

        $result = $this->repository->fetch();
        $this->notify(
            $result['ok'] ? 'Git : fetch terminé' : 'Git : ' . $result['output'],
            !$result['ok'],
        );
        $this->refresh();

        return $result;
    }

    /** @return array{ok: bool, output: string} */
    public function pull(): array
    {
        if ($this->repository === null) {
            return ['ok' => false, 'output' => 'Dépôt Git introuvable'];
        }

        $result = $this->repository->pull();
        $this->notify(
            $result['ok'] ? 'Git : pull terminé' : 'Git : ' . $result['output'],
            !$result['ok'],
        );
        $this->refresh();

        if ($result['ok'] && $this->onBranchChanged !== null) {
            ($this->onBranchChanged)($this->branch());
        }

        return $result;
    }

    /** @return array{ok: bool, output: string} */
    public function push(): array
    {
        if ($this->repository === null) {
            return ['ok' => false, 'output' => 'Dépôt Git introuvable'];
        }

        $result = $this->repository->push();
        $this->notify(
            $result['ok'] ? 'Git : push terminé' : 'Git : ' . $result['output'],
            !$result['ok'],
        );
        $this->refresh();

        return $result;
    }

    public function remoteSummary(): string
    {
        return (string) $this->remoteLabel->getText();
    }

    /** @return list<string> */
    public function remotes(): array
    {
        return $this->repository?->remotes() ?? [];
    }

    public function conflictCount(): int
    {
        return count($this->conflicts());
    }

    /** @return list<array{path: string, index: string, worktree: string, staged: bool, conflict: bool}> */
    public function conflicts(): array
    {
        return array_values(array_filter(
            $this->entries,
            static fn (array $entry): bool => $entry['conflict'],
        ));
    }

    public function mergeInProgress(): bool
    {
        return $this->repository?->mergeInProgress() ?? false;
    }

    public function resolve(string $path): bool
    {
        if ($this->repository === null) {
            return false;
        }

        $ok = $this->repository->resolve($path);
        $this->refresh();

        $message = $ok ? 'Git : conflit résolu → ' . $path : 'Git : résolution impossible → ' . $path;

        if ($ok && $this->conflictCount() === 0 && $this->mergeInProgress()) {
            $message .= ' · committez pour terminer le merge';
        }

        $this->notify($message, !$ok);

        if ($ok && $this->onBranchChanged !== null) {
            ($this->onBranchChanged)($this->branch());
        }

        return $ok;
    }

    public function resolveOurs(string $path): bool
    {
        return $this->resolveChoice($path, 'ours');
    }

    public function resolveTheirs(string $path): bool
    {
        return $this->resolveChoice($path, 'theirs');
    }

    private function resolveChoice(string $path, string $choice): bool
    {
        if ($this->repository === null) {
            return false;
        }

        $ok = $this->repository->resolveWith($path, $choice);
        $this->refresh();

        $label = $choice === 'ours' ? 'version locale' : 'version distante';
        $message = $ok
            ? 'Git : conflit résolu (' . $label . ') → ' . $path
            : 'Git : résolution impossible → ' . $path;

        $this->notify($message, !$ok);

        if ($ok && $this->onBranchChanged !== null) {
            ($this->onBranchChanged)($this->branch());
        }

        return $ok;
    }

    /** @return array{ok: bool, output: string} */
    public function abortMerge(): array
    {
        if ($this->repository === null) {
            return ['ok' => false, 'output' => 'Dépôt Git introuvable'];
        }

        $result = $this->repository->abortMerge();
        $this->notify(
            $result['ok'] ? 'Git : merge abandonné' : 'Git : ' . $result['output'],
            !$result['ok'],
        );
        $this->refresh();

        if ($result['ok'] && $this->onBranchChanged !== null) {
            ($this->onBranchChanged)($this->branch());
        }

        return $result;
    }

    public function stageAll(): bool
    {
        if ($this->repository === null) {
            return false;
        }

        $ok = $this->repository->stageAll();
        $this->notify(
            $ok ? 'Git : fichiers indexés' : 'Git : indexation impossible',
            !$ok,
        );
        $this->refresh();

        return $ok;
    }

    public function stage(string $path): bool
    {
        if ($this->repository === null) {
            return false;
        }

        $ok = $this->repository->stage([$path]);
        $this->notify(
            $ok ? 'Git : indexé → ' . $path : 'Git : indexation impossible → ' . $path,
            !$ok,
        );
        $this->refresh();

        return $ok;
    }

    public function unstage(string $path): bool
    {
        if ($this->repository === null) {
            return false;
        }

        $ok = $this->repository->unstage([$path]);
        $this->notify(
            $ok ? 'Git : désindexé → ' . $path : 'Git : désindexation impossible → ' . $path,
            !$ok,
        );
        $this->refresh();

        return $ok;
    }

    /**
     * Indexe le fichier, ou le désindexe s'il est déjà entièrement indexé.
     */
    public function stageRow(int $index): bool
    {
        $entry = $this->entries[$index] ?? null;

        if ($entry === null) {
            return false;
        }

        if ($entry['conflict']) {
            return $this->resolve($entry['path']);
        }

        if ($entry['staged'] && $entry['worktree'] === ' ') {
            return $this->unstage($entry['path']);
        }

        return $this->stage($entry['path']);
    }

    /** @return array{ok: bool, output: string} */
    public function commit(): array
    {
        if ($this->repository === null) {
            return ['ok' => false, 'output' => 'Dépôt Git introuvable'];
        }

        $result = $this->repository->commit($this->message());

        $this->notify(
            $result['ok'] ? 'Git : commit créé' : 'Git : ' . $result['output'],
            !$result['ok'],
        );

        if ($result['ok']) {
            $this->messageEntry->setText('');
            $this->refresh();
        }

        return $result;
    }

    /** Diff non indexé suivi du diff indexé. */
    public function diff(): string
    {
        if ($this->repository === null) {
            return '';
        }

        $parts = array_filter([
            $this->repository->diff(),
            $this->repository->stagedDiff(),
        ], static fn (string $diff): bool => trim($diff) !== '');

        return implode("\n", $parts);
    }

    public function diffAt(int $index): ?string
    {
        $entry = $this->entries[$index] ?? null;

        return $entry === null ? null : $this->repository?->fileDiff($entry['path']);
    }

    /** Ouvre le diff d'un fichier via le callback fourni. */
    public function showDiff(int $index): bool
    {
        $entry = $this->entries[$index] ?? null;

        if ($entry === null) {
            return false;
        }

        $diff = $this->repository?->fileDiff($entry['path']) ?? '';

        if ($this->onDiff !== null) {
            ($this->onDiff)($entry['path'], $diff);
        }

        return true;
    }

    /**
     * @return null|array{
     *     path: string,
     *     staged: bool,
     *     hunks: list<array{header: string, lines: list<string>}>
     * }
     */
    public function hunksAt(int $index): ?array
    {
        $entry = $this->entries[$index] ?? null;

        if ($entry === null || $this->repository === null) {
            return null;
        }

        $staged = $entry['staged'] && $entry['worktree'] === ' ';
        $data = $this->repository->diffHunks($entry['path'], $staged);

        return [
            'path' => $entry['path'],
            'staged' => $staged,
            'hunks' => $data['hunks'],
        ];
    }

    public function stageHunkAt(int $index, int $hunk): bool
    {
        $entry = $this->entries[$index] ?? null;

        if ($entry === null || $this->repository === null) {
            return false;
        }

        $staged = $entry['staged'] && $entry['worktree'] === ' ';
        $ok = $staged
            ? $this->repository->unstageHunk($entry['path'], $hunk)
            : $this->repository->stageHunk($entry['path'], $hunk);

        $this->notify(
            $ok
                ? 'Git : hunk ' . ($staged ? 'désindexé' : 'indexé') . ' → ' . $entry['path']
                : 'Git : opération sur le hunk impossible',
            !$ok,
        );
        $this->refresh();

        return $ok;
    }

    public function blameAt(int $index): ?string
    {
        $entry = $this->entries[$index] ?? null;

        return $entry === null ? null : $this->repository?->blameText($entry['path']);
    }

    public function requestHunks(int $index): bool
    {
        return $this->onHunks !== null && $this->hunksAt($index) !== null
            ? (($this->onHunks)($index) ?? true) !== false
            : false;
    }

    public function requestBlame(int $index): bool
    {
        return $this->onBlame !== null && $this->blameAt($index) !== null
            ? (($this->onBlame)($index) ?? true) !== false
            : false;
    }

    public function requestConflict(int $index): bool
    {
        $entry = $this->entries[$index] ?? null;

        if ($entry === null || !$entry['conflict'] || $this->onConflict === null) {
            return false;
        }

        ($this->onConflict)(rtrim($this->base, '/') . '/' . $entry['path']);

        return true;
    }

    /** Simule l'activation d'un fichier. */
    public function activateRow(int $index): void
    {
        $this->openIndex($index);
    }

    private function populateBranches(): void
    {
        $this->clearBranchRows();
        $current = $this->branch();

        foreach ($this->branches() as $branch) {
            $label = (new Label(($branch === $current ? '● ' : '') . $branch))
                ->cssClass('git-branch-row');

            $row = RawListBoxRow::new();
            $row->setChild($label->raw());
            $row->setActivatable(true);
            $this->branchList->append($row);
            $this->branchRows[] = $row;

            if ($branch === $current) {
                $this->branchList->selectRow($row);
            }
        }
    }

    private function clearBranchRows(): void
    {
        foreach ($this->branchRows as $row) {
            $this->branchList->remove($row);
        }

        $this->branchRows = [];
    }

    private function buildRows(): void
    {
        foreach ($this->rows as $row) {
            $this->list->remove($row);
        }

        $this->rows = [];

        foreach ($this->entries as $position => $entry) {
            $label = (new Label(sprintf(
                '%s%s  %s',
                $entry['index'],
                $entry['worktree'],
                $entry['path'],
            )))
                ->cssClass('git-row')
                ->expand(true, false);

            $label->cssClass(match (true) {
                $entry['conflict'] => 'git-conflict',
                $entry['index'] === '?' => 'git-untracked',
                $entry['staged'] => 'git-staged',
                default => 'git-modified',
            });

            $open = (new IconButton('document-open-symbolic', 'Ouvrir'))
                ->cssClass('git-row-action')
                ->onClicked(fn (): int => $this->openIndex($position));

            $hunksButton = (new IconButton('view-list-symbolic', 'Hunks'))
                ->cssClass('git-row-action')
                ->onClicked(fn (): bool => $this->requestHunks($position));

            $blameButton = (new IconButton('document-properties-symbolic', 'Blame'))
                ->cssClass('git-row-action')
                ->onClicked(fn (): bool => $this->requestBlame($position));

            $diffButton = (new IconButton('view-reveal-symbolic', 'Diff'))
                ->cssClass('git-row-action')
                ->onClicked(fn (): bool => $this->showDiff($position));

            $fullyStaged = $entry['staged'] && $entry['worktree'] === ' ';
            $toggle = $entry['conflict']
                ? (new IconButton('emblem-ok-symbolic', 'Marquer résolu'))
                    ->cssClass('git-row-action')
                    ->onClicked(fn (): bool => $this->resolve($entry['path']))
                : ($fullyStaged
                    ? (new IconButton('list-remove-symbolic', 'Désindexer'))
                        ->cssClass('git-row-action')
                        ->onClicked(fn (): bool => $this->unstage($entry['path']))
                    : (new IconButton('list-add-symbolic', 'Indexer'))
                        ->cssClass('git-row-action')
                        ->onClicked(fn (): bool => $this->stage($entry['path'])));

            $conflictActions = $entry['conflict']
                ? [
                    (new Button('Mien'))
                        ->cssClass('git-row-action')
                        ->tooltip('Garder la version locale')
                        ->onClicked(fn (): bool => $this->resolveOurs($entry['path'])),
                    (new Button('Leur'))
                        ->cssClass('git-row-action')
                        ->tooltip('Garder la version distante')
                        ->onClicked(fn (): bool => $this->resolveTheirs($entry['path'])),
                    (new Button('Conflits'))
                        ->cssClass('git-row-action')
                        ->tooltip('Ouvrir l’éditeur à trois volets')
                        ->onClicked(fn (): bool => $this->requestConflict($position)),
                ]
                : [];

            $content = (new Box(Orientation::HORIZONTAL, 4))
                ->append(...array_merge(
                    [$label],
                    $conflictActions,
                    [$hunksButton, $blameButton, $open, $diffButton, $toggle],
                ));

            $row = RawListBoxRow::new();
            $row->setChild($content->raw());
            $row->setActivatable(false);
            $this->list->append($row);
            $this->rows[] = $row;
        }
    }

    private function openIndex(int $index): int
    {
        $entry = $this->entries[$index] ?? null;

        if ($entry === null) {
            return 0;
        }

        ($this->onOpen)($this->base . '/' . $entry['path']);

        return 1;
    }

    private function notify(string $message, bool $error): void
    {
        if ($this->onMessage !== null) {
            ($this->onMessage)($message, $error);
        }
    }
}
