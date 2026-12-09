<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;
use RuntimeException;

/**
 * Export PDF minimal basé sur Cairo.
 *
 * Le document est écrit en points (A4 par défaut) et accepte du texte UTF-8,
 * des titres, des filets et un rendu Markdown simple. Aucune dépendance PHP
 * n’est requise en dehors de libcairo, déjà présent avec GTK.
 */
final class PdfDocument
{
    public const A4_WIDTH = 595.276;
    public const A4_HEIGHT = 841.89;

    private const CDEF = <<<'C'
        typedef struct _cairo_surface cairo_surface_t;
        typedef struct _cairo cairo_t;
        typedef int cairo_status_t;
        cairo_surface_t *cairo_pdf_surface_create(const char *filename, double width, double height);
        cairo_status_t cairo_surface_status(cairo_surface_t *surface);
        cairo_t *cairo_create(cairo_surface_t *surface);
        cairo_status_t cairo_status(cairo_t *context);
        void cairo_destroy(cairo_t *context);
        void cairo_surface_destroy(cairo_surface_t *surface);
        void cairo_set_source_rgb(cairo_t *context, double red, double green, double blue);
        void cairo_select_font_face(cairo_t *context, const char *family, int slant, int weight);
        void cairo_set_font_size(cairo_t *context, double size);
        void cairo_move_to(cairo_t *context, double x, double y);
        void cairo_line_to(cairo_t *context, double x, double y);
        void cairo_rectangle(cairo_t *context, double x, double y, double width, double height);
        void cairo_fill(cairo_t *context);
        void cairo_set_line_width(cairo_t *context, double width);
        void cairo_stroke(cairo_t *context);
        void cairo_show_text(cairo_t *context, const char *text);
        void cairo_show_page(cairo_t *context);
        C;

    private static ?FFI $ffi = null;

    private CData $surface;
    private CData $context;

    private float $cursorY;
    private bool $finished = false;

    public function __construct(
        private readonly string $path,
        private readonly float $width = self::A4_WIDTH,
        private readonly float $height = self::A4_HEIGHT,
        private readonly float $margin = 50.0,
    ) {
        $ffi = self::ffi();
        $surface = $ffi->cairo_pdf_surface_create($path, $width, $height);

        if ($surface === null || $ffi->cairo_surface_status($surface) !== 0) {
            throw new RuntimeException('Création du PDF impossible : ' . $path);
        }

        $context = $ffi->cairo_create($surface);

        if ($context === null || $ffi->cairo_status($context) !== 0) {
            $ffi->cairo_surface_destroy($surface);
            throw new RuntimeException('Contexte Cairo impossible : ' . $path);
        }

        $this->surface = $surface;
        $this->context = $context;
        $this->cursorY = $margin;
        $this->setColor(0.1, 0.1, 0.1);
    }

    private static function ffi(): FFI
    {
        return self::$ffi ??= FFI::cdef(self::CDEF, 'libcairo.so.2');
    }

    public function path(): string
    {
        return $this->path;
    }

    public function setColor(float $red, float $green, float $blue): void
    {
        self::ffi()->cairo_set_source_rgb($this->context, $red, $green, $blue);
    }

    public function text(
        string $text,
        float $size = 11.0,
        bool $bold = false,
        bool $monospace = false,
        float $indent = 0.0,
    ): void {
        $this->assertOpen();
        $ffi = self::ffi();
        $ffi->cairo_select_font_face(
            $this->context,
            $monospace ? 'monospace' : 'sans',
            0,
            $bold ? 1 : 0,
        );
        $ffi->cairo_set_font_size($this->context, $size);

        foreach ($this->wrap($text, $size, $indent) as $line) {
            if ($this->cursorY + $size * 1.4 > $this->height - $this->margin) {
                $this->pageBreak();
            }

            $ffi->cairo_move_to($this->context, $this->margin + $indent, $this->cursorY + $size);
            $ffi->cairo_show_text($this->context, $line);
            $this->cursorY += $size * 1.45;
        }
    }

    public function heading(string $text, int $level = 1): void
    {
        $size = match (true) {
            $level <= 1 => 20.0,
            $level === 2 => 16.0,
            $level === 3 => 13.5,
            default => 12.0,
        };

        if ($this->cursorY > $this->margin + 4) {
            $this->cursorY += $size * 0.35;
        }

        $this->text($text, $size, true);
    }

    public function rule(): void
    {
        $this->assertOpen();
        $ffi = self::ffi();

        if ($this->cursorY + 10 > $this->height - $this->margin) {
            $this->pageBreak();
        }

        $this->setColor(0.65, 0.65, 0.65);
        $ffi->cairo_set_line_width($this->context, 0.6);
        $ffi->cairo_move_to($this->context, $this->margin, $this->cursorY + 4);
        $ffi->cairo_line_to(
            $this->context,
            $this->width - $this->margin,
            $this->cursorY + 4,
        );
        $ffi->cairo_stroke($this->context);
        $this->setColor(0.1, 0.1, 0.1);
        $this->cursorY += 14;
    }

    public function pageBreak(): void
    {
        $this->assertOpen();
        self::ffi()->cairo_show_page($this->context);
        $this->cursorY = $this->margin;
    }

    public function finish(): void
    {
        if ($this->finished) {
            return;
        }

        self::ffi()->cairo_destroy($this->context);
        self::ffi()->cairo_surface_destroy($this->surface);
        $this->finished = true;
    }

    public function __destruct()
    {
        $this->finish();
    }

    /**
     * Rend un Markdown simple : titres, listes, citations, blocs de code et
     * filets. Les liens et emphases sont aplatis en texte.
     */
    public static function fromMarkdown(
        string $path,
        string $markdown,
        float $width = self::A4_WIDTH,
        float $height = self::A4_HEIGHT,
    ): self {
        $document = new self($path, $width, $height);
        $lines = preg_split('/\R/', $markdown) ?: [];
        $inCode = false;

        foreach ($lines as $line) {
            if (preg_match('/^\s*```/', $line) === 1) {
                $inCode = !$inCode;
                $document->cursorY += 4;
                continue;
            }

            if ($inCode) {
                $document->text($line === '' ? ' ' : $line, 9.0, false, true, 10.0);
                continue;
            }

            $line = rtrim($line);

            if ($line === '') {
                $document->cursorY += 7;
                continue;
            }

            if (preg_match('/^(#{1,6})\s+(.*)$/u', $line, $matches) === 1) {
                $document->heading(
                    self::plainText($matches[2]),
                    strlen($matches[1]),
                );
                continue;
            }

            if (preg_match('/^\s*([-*_])\1{2,}\s*$/', $line) === 1) {
                $document->rule();
                continue;
            }

            if (preg_match('/^\s*[-*+]\s+(.*)$/u', $line, $matches) === 1) {
                $document->text('• ' . self::plainText($matches[1]), 11.0, false, false, 8.0);
                continue;
            }

            if (preg_match('/^\s*>\s?(.*)$/u', $line, $matches) === 1) {
                $document->setColor(0.35, 0.35, 0.35);
                $document->text(self::plainText($matches[1]), 10.5, false, false, 14.0);
                $document->setColor(0.1, 0.1, 0.1);
                continue;
            }

            $document->text(self::plainText($line));
        }

        $document->finish();

        return $document;
    }

    private static function plainText(string $line): string
    {
        $line = preg_replace('/!\[([^\]]*)\]\([^)]*\)/u', '$1', $line) ?? $line;
        $line = preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $line) ?? $line;
        $line = str_replace(['**', '__', '`'], '', $line);
        $line = preg_replace('/(?<!\w)[*_]([^*_]+)[*_](?!\w)/u', '$1', $line) ?? $line;

        return trim($line);
    }

    /** @return list<string> */
    private function wrap(string $text, float $size, float $indent): array
    {
        $max = max(
            12,
            (int) floor(
                ($this->width - 2 * $this->margin - $indent) / max(1.0, $size * 0.52),
            ),
        );
        $lines = [];

        foreach (preg_split('/\R/', $text) ?: [] as $paragraph) {
            $words = preg_split('/\s+/u', trim($paragraph)) ?: [];

            if ($words === [] || $words === ['']) {
                $lines[] = '';
                continue;
            }

            $current = '';

            foreach ($words as $word) {
                $candidate = $current === '' ? $word : $current . ' ' . $word;

                if (self::length($candidate) <= $max) {
                    $current = $candidate;
                    continue;
                }

                if ($current !== '') {
                    $lines[] = $current;
                    $current = '';
                }

                while (self::length($word) > $max) {
                    $chunk = self::slice($word, $max);
                    $lines[] = $chunk;
                    $word = self::slice($word, $max, true);
                }

                $current = $word;
            }

            if ($current !== '') {
                $lines[] = $current;
            }
        }

        return $lines === [] ? [''] : $lines;
    }

    private static function length(string $text): int
    {
        $characters = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return $characters === false ? strlen($text) : count($characters);
    }

    private static function slice(string $text, int $length, bool $rest = false): string
    {
        $characters = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);

        if ($characters === false) {
            return $rest ? substr($text, $length) : substr($text, 0, $length);
        }

        return $rest
            ? implode('', array_slice($characters, $length))
            : implode('', array_slice($characters, 0, $length));
    }

    private function assertOpen(): void
    {
        if ($this->finished) {
            throw new RuntimeException('Document PDF déjà fermé');
        }
    }
}
