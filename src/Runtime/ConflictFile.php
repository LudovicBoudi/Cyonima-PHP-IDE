<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Fichier en conflit Git : parsing des marqueurs et résolution par bloc.
 */
final class ConflictFile
{
    /**
     * @var list<array{
     *     type: 'text'|'conflict',
     *     text?: string,
     *     ours?: string,
     *     base?: string,
     *     theirs?: string,
     *     line?: int
     * }>
     */
    private array $blocks = [];

    private int $conflicts = 0;

    private function __construct()
    {
    }

    public static function parse(string $content): self
    {
        $document = new self();
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $text = [];
        $ours = [];
        $base = [];
        $theirs = [];
        $state = 'text';
        $startLine = 1;

        foreach ($lines as $index => $line) {
            $lineNumber = $index + 1;

            if ($state === 'text' && str_starts_with($line, '<<<<<<< ')) {
                if ($text !== []) {
                    $document->blocks[] = [
                        'type' => 'text',
                        'text' => implode("\n", $text),
                    ];
                    $text = [];
                }

                $state = 'ours';
                $startLine = $lineNumber;
                $ours = [];
                $base = [];
                $theirs = [];
                continue;
            }

            if ($state === 'ours' && str_starts_with($line, '||||||| ')) {
                $state = 'base';
                continue;
            }

            if (($state === 'ours' || $state === 'base')
                && str_starts_with($line, '=======')) {
                $state = 'theirs';
                continue;
            }

            if ($state === 'theirs' && str_starts_with($line, '>>>>>>> ')) {
                $document->blocks[] = [
                    'type' => 'conflict',
                    'ours' => implode("\n", $ours),
                    'base' => implode("\n", $base),
                    'theirs' => implode("\n", $theirs),
                    'line' => $startLine,
                ];
                $document->conflicts++;
                $state = 'text';
                continue;
            }

            if ($state === 'ours') {
                $ours[] = $line;
            } elseif ($state === 'base') {
                $base[] = $line;
            } elseif ($state === 'theirs') {
                $theirs[] = $line;
            } else {
                $text[] = $line;
            }
        }

        // Fichier non terminé : on conserve le reste comme texte.
        if ($state === 'text') {
            if ($text !== []) {
                $document->blocks[] = [
                    'type' => 'text',
                    'text' => implode("\n", $text),
                ];
            }
        } else {
            $document->blocks[] = [
                'type' => 'conflict',
                'ours' => implode("\n", $ours),
                'base' => implode("\n", $base),
                'theirs' => implode("\n", $theirs),
                'line' => $startLine,
            ];
            $document->conflicts++;
        }

        return $document;
    }

    public function conflictCount(): int
    {
        return $this->conflicts;
    }

    /** @return list<array{ours: string, base: string, theirs: string, line: int}> */
    public function conflicts(): array
    {
        $conflicts = [];

        foreach ($this->blocks as $block) {
            if ($block['type'] === 'conflict') {
                $conflicts[] = [
                    'ours' => $block['ours'],
                    'base' => $block['base'],
                    'theirs' => $block['theirs'],
                    'line' => $block['line'],
                ];
            }
        }

        return $conflicts;
    }

    /**
     * @param array<int, string> $choices 'ours', 'theirs', 'both' ou 'base'
     */
    public function resolve(array $choices): string
    {
        $parts = [];
        $conflict = 0;

        foreach ($this->blocks as $block) {
            if ($block['type'] === 'text') {
                $parts[] = $block['text'];
                continue;
            }

            $choice = $choices[$conflict] ?? 'ours';
            $parts[] = match ($choice) {
                'theirs' => $block['theirs'],
                'base' => $block['base'],
                'both' => trim($block['ours'] . "\n" . $block['theirs'], "\n"),
                default => $block['ours'],
            };
            $conflict++;
        }

        return implode("\n", $parts);
    }

    public function resolveAll(string $choice = 'ours'): string
    {
        return $this->resolve(array_fill(0, $this->conflicts, $choice));
    }
}
