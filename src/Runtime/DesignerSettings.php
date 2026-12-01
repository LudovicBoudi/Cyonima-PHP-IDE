<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Préférences du concepteur d'interface, stockées dans le profil utilisateur.
 *
 * Le fichier reste tolérant : des valeurs invalides sont remplacées par les
 * valeurs par défaut plutôt que de bloquer l'ouverture du concepteur.
 */
final class DesignerSettings
{
    public const MARGIN_MIN = 0;

    public const MARGIN_MAX = 96;

    public function __construct(private readonly ?string $file = null)
    {
        $defaults = self::defaults();
        $this->snapToGrid = $defaults['snapToGrid'];
        $this->guides = $defaults['guides'];
        $this->windowWidth = $defaults['windowWidth'];
        $this->windowHeight = $defaults['windowHeight'];
        $this->gridSize = $defaults['gridSize'];
        $this->margin = $defaults['margin'];
        $this->load();
    }

    public static function default(): self
    {
        return new self(Config::file('designer-settings.json'));
    }

    /**
     * @return array{
     *     snapToGrid: bool,
     *     guides: bool,
     *     windowWidth: int,
     *     windowHeight: int,
     *     gridSize: int,
     *     margin: int
     * }
     */
    public static function defaults(): array
    {
        return [
            'snapToGrid' => true,
            'guides' => true,
            'windowWidth' => 1240,
            'windowHeight' => 800,
            'gridSize' => 8,
            'margin' => 16,
        ];
    }

    private bool $snapToGrid;

    private bool $guides;

    private int $windowWidth;

    private int $windowHeight;

    private int $gridSize;

    private int $margin;

    public function file(): ?string
    {
        return $this->file;
    }

    public function snapToGrid(): bool
    {
        return $this->snapToGrid;
    }

    public function guides(): bool
    {
        return $this->guides;
    }

    /** @return array{width: int, height: int} */
    public function windowSize(): array
    {
        return ['width' => $this->windowWidth, 'height' => $this->windowHeight];
    }

    public function setSnapToGrid(bool $enabled): void
    {
        $this->snapToGrid = $enabled;
        $this->save();
    }

    public function setGuides(bool $enabled): void
    {
        $this->guides = $enabled;
        $this->save();
    }

    public function gridSize(): int
    {
        return $this->gridSize;
    }

    public function setGridSize(int $size): void
    {
        $this->gridSize = max(4, min(32, $size));
        $this->save();
    }

    public function margin(): int
    {
        return $this->margin;
    }

    public function setMargin(int $margin): void
    {
        $this->margin = max(self::MARGIN_MIN, min(self::MARGIN_MAX, $margin));
        $this->save();
    }

    public function setWindowSize(int $width, int $height): void
    {
        $this->windowWidth = max(800, min(3840, $width));
        $this->windowHeight = max(600, min(2160, $height));
        $this->save();
    }

    public function reset(): void
    {
        $defaults = self::defaults();
        $this->snapToGrid = $defaults['snapToGrid'];
        $this->guides = $defaults['guides'];
        $this->windowWidth = $defaults['windowWidth'];
        $this->windowHeight = $defaults['windowHeight'];
        $this->gridSize = $defaults['gridSize'];
        $this->margin = $defaults['margin'];
        $this->save();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'snapToGrid' => $this->snapToGrid,
            'guides' => $this->guides,
            'windowWidth' => $this->windowWidth,
            'windowHeight' => $this->windowHeight,
            'gridSize' => $this->gridSize,
            'margin' => $this->margin,
        ];
    }

    private function load(): void
    {
        if ($this->file === null || !is_file($this->file)) {
            return;
        }

        $data = json_decode((string) file_get_contents($this->file), true);
        if (!is_array($data)) {
            return;
        }

        if (is_bool($data['snapToGrid'] ?? null)) {
            $this->snapToGrid = $data['snapToGrid'];
        }
        if (is_bool($data['guides'] ?? null)) {
            $this->guides = $data['guides'];
        }
        if (is_int($data['windowWidth'] ?? null)) {
            $this->windowWidth = max(800, min(3840, $data['windowWidth']));
        }
        if (is_int($data['windowHeight'] ?? null)) {
            $this->windowHeight = max(600, min(2160, $data['windowHeight']));
        }
        if (is_int($data['gridSize'] ?? null)) {
            $this->gridSize = max(4, min(32, $data['gridSize']));
        }
        if (is_int($data['margin'] ?? null)) {
            $this->margin = max(self::MARGIN_MIN, min(self::MARGIN_MAX, $data['margin']));
        }
    }

    private function save(): void
    {
        if ($this->file === null) {
            return;
        }

        $directory = dirname($this->file);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            return;
        }

        $json = json_encode(
            $this->toArray(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
        );
        if ($json !== false) {
            @file_put_contents($this->file, $json . "\n");
        }
    }
}
