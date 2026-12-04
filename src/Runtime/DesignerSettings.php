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

    public const THRESHOLD_MIN = 0;

    public const THRESHOLD_MAX = 24;

    public const TRASH_RETENTION_MIN = 0;

    public const TRASH_RETENTION_MAX = 365;

    public const THUMBNAIL_WIDTH_MIN = 180;

    public const THUMBNAIL_WIDTH_MAX = 480;

    public const THUMBNAIL_HEIGHT_MIN = 120;

    public const THUMBNAIL_HEIGHT_MAX = 320;

    public function __construct(private readonly ?string $file = null)
    {
        $defaults = self::defaults();
        $this->snapToGrid = $defaults['snapToGrid'];
        $this->guides = $defaults['guides'];
        $this->windowWidth = $defaults['windowWidth'];
        $this->windowHeight = $defaults['windowHeight'];
        $this->gridSize = $defaults['gridSize'];
        $this->margin = $defaults['margin'];
        $this->snapThreshold = $defaults['snapThreshold'];
        $this->distanceMargins = $defaults['distanceMargins'];
        $this->distanceNearest = $defaults['distanceNearest'];
        $this->distanceSpacing = $defaults['distanceSpacing'];
        $this->guideCenters = $defaults['guideCenters'];
        $this->guideAlignments = $defaults['guideAlignments'];
        $this->trashSearch = $defaults['trashSearch'];
        $this->trashSort = $defaults['trashSort'];
        $this->trashDirection = $defaults['trashDirection'];
        $this->trashRetentionDays = $defaults['trashRetentionDays'];
        $this->formSearch = $defaults['formSearch'];
        $this->thumbnailWidth = $defaults['thumbnailWidth'];
        $this->thumbnailHeight = $defaults['thumbnailHeight'];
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
     *     margin: int,
     *     snapThreshold: int,
     *     distanceMargins: bool,
     *     distanceNearest: bool,
     *     distanceSpacing: bool,
     *     guideCenters: bool,
     *     guideAlignments: bool,
     *     trashSearch: string,
     *     trashSort: string,
     *     trashDirection: string,
     *     trashRetentionDays: int,
     *     formSearch: string,
     *     thumbnailWidth: int,
     *     thumbnailHeight: int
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
            'snapThreshold' => 6,
            'distanceMargins' => true,
            'distanceNearest' => true,
            'distanceSpacing' => true,
            'guideCenters' => true,
            'guideAlignments' => true,
            'trashSearch' => '',
            'trashSort' => FormTrash::SORT_DATE,
            'trashDirection' => FormTrash::SORT_DESC,
            'trashRetentionDays' => FormTrash::RETENTION_DAYS,
            'formSearch' => '',
            'thumbnailWidth' => 240,
            'thumbnailHeight' => 160,
        ];
    }

    private bool $snapToGrid;

    private bool $guides;

    private int $windowWidth;

    private int $windowHeight;

    private int $gridSize;

    private int $margin;

    private int $snapThreshold;

    private bool $distanceMargins;

    private bool $distanceNearest;

    private bool $distanceSpacing;

    private bool $guideCenters;

    private bool $guideAlignments;

    private string $trashSearch;

    private string $trashSort;

    private string $trashDirection;

    private int $trashRetentionDays;

    private string $formSearch;

    private int $thumbnailWidth;

    private int $thumbnailHeight;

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

    public function snapThreshold(): int
    {
        return $this->snapThreshold;
    }

    public function setSnapThreshold(int $threshold): void
    {
        $this->snapThreshold = max(self::THRESHOLD_MIN, min(self::THRESHOLD_MAX, $threshold));
        $this->save();
    }

    /**
     * @return array{
     *     margins: bool, nearest: bool, spacing: bool, centers: bool, alignments: bool
     * }
     */
    public function guideFilters(): array
    {
        return [
            'margins' => $this->distanceMargins,
            'nearest' => $this->distanceNearest,
            'spacing' => $this->distanceSpacing,
            'centers' => $this->guideCenters,
            'alignments' => $this->guideAlignments,
        ];
    }

    public function setGuideFilters(
        bool $margins,
        bool $nearest,
        bool $spacing,
        bool $centers,
        bool $alignments,
    ): void {
        $this->distanceMargins = $margins;
        $this->distanceNearest = $nearest;
        $this->distanceSpacing = $spacing;
        $this->guideCenters = $centers;
        $this->guideAlignments = $alignments;
        $this->save();
    }

    /** @return array{search: string, sort: string, direction: string} */
    public function trashState(): array
    {
        return [
            'search' => $this->trashSearch,
            'sort' => $this->trashSort,
            'direction' => $this->trashDirection,
        ];
    }

    public function setTrashState(string $search, string $sort, string $direction): void
    {
        $this->trashSearch = trim($search);
        $this->trashSort = $sort === FormTrash::SORT_NAME
            ? FormTrash::SORT_NAME
            : FormTrash::SORT_DATE;
        $this->trashDirection = $direction === FormTrash::SORT_ASC
            ? FormTrash::SORT_ASC
            : FormTrash::SORT_DESC;
        $this->save();
    }

    public function trashRetentionDays(): int
    {
        return $this->trashRetentionDays;
    }

    public function setTrashRetentionDays(int $days): void
    {
        $this->trashRetentionDays = max(
            self::TRASH_RETENTION_MIN,
            min(self::TRASH_RETENTION_MAX, $days),
        );
        $this->save();
    }

    public function formSearch(): string
    {
        return $this->formSearch;
    }

    public function setFormSearch(string $query): void
    {
        $this->formSearch = trim($query);
        $this->save();
    }

    /** @return array{width: int, height: int} */
    public function thumbnailSize(): array
    {
        return ['width' => $this->thumbnailWidth, 'height' => $this->thumbnailHeight];
    }

    public function setThumbnailSize(int $width, int $height): void
    {
        $this->thumbnailWidth = max(
            self::THUMBNAIL_WIDTH_MIN,
            min(self::THUMBNAIL_WIDTH_MAX, $width),
        );
        $this->thumbnailHeight = max(
            self::THUMBNAIL_HEIGHT_MIN,
            min(self::THUMBNAIL_HEIGHT_MAX, $height),
        );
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
        $this->snapThreshold = $defaults['snapThreshold'];
        $this->distanceMargins = $defaults['distanceMargins'];
        $this->distanceNearest = $defaults['distanceNearest'];
        $this->distanceSpacing = $defaults['distanceSpacing'];
        $this->guideCenters = $defaults['guideCenters'];
        $this->guideAlignments = $defaults['guideAlignments'];
        $this->trashSearch = $defaults['trashSearch'];
        $this->trashSort = $defaults['trashSort'];
        $this->trashDirection = $defaults['trashDirection'];
        $this->trashRetentionDays = $defaults['trashRetentionDays'];
        $this->formSearch = $defaults['formSearch'];
        $this->thumbnailWidth = $defaults['thumbnailWidth'];
        $this->thumbnailHeight = $defaults['thumbnailHeight'];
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
            'snapThreshold' => $this->snapThreshold,
            'distanceMargins' => $this->distanceMargins,
            'distanceNearest' => $this->distanceNearest,
            'distanceSpacing' => $this->distanceSpacing,
            'guideCenters' => $this->guideCenters,
            'guideAlignments' => $this->guideAlignments,
            'trashSearch' => $this->trashSearch,
            'trashSort' => $this->trashSort,
            'trashDirection' => $this->trashDirection,
            'trashRetentionDays' => $this->trashRetentionDays,
            'formSearch' => $this->formSearch,
            'thumbnailWidth' => $this->thumbnailWidth,
            'thumbnailHeight' => $this->thumbnailHeight,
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
        if (is_int($data['snapThreshold'] ?? null)) {
            $this->snapThreshold = max(
                self::THRESHOLD_MIN,
                min(self::THRESHOLD_MAX, $data['snapThreshold']),
            );
        }
        if (is_bool($data['distanceMargins'] ?? null)) {
            $this->distanceMargins = $data['distanceMargins'];
        }
        if (is_bool($data['distanceNearest'] ?? null)) {
            $this->distanceNearest = $data['distanceNearest'];
        }
        if (is_bool($data['distanceSpacing'] ?? null)) {
            $this->distanceSpacing = $data['distanceSpacing'];
        }
        if (is_bool($data['guideCenters'] ?? null)) {
            $this->guideCenters = $data['guideCenters'];
        }
        if (is_bool($data['guideAlignments'] ?? null)) {
            $this->guideAlignments = $data['guideAlignments'];
        }
        if (is_string($data['trashSearch'] ?? null)) {
            $this->trashSearch = trim($data['trashSearch']);
        }
        if (is_string($data['trashSort'] ?? null)) {
            $this->trashSort = $data['trashSort'] === FormTrash::SORT_NAME
                ? FormTrash::SORT_NAME
                : FormTrash::SORT_DATE;
        }
        if (is_string($data['trashDirection'] ?? null)) {
            $this->trashDirection = $data['trashDirection'] === FormTrash::SORT_ASC
                ? FormTrash::SORT_ASC
                : FormTrash::SORT_DESC;
        }
        if (is_int($data['trashRetentionDays'] ?? null)) {
            $this->trashRetentionDays = max(
                self::TRASH_RETENTION_MIN,
                min(self::TRASH_RETENTION_MAX, $data['trashRetentionDays']),
            );
        }
        if (is_string($data['formSearch'] ?? null)) {
            $this->formSearch = trim($data['formSearch']);
        }
        if (is_int($data['thumbnailWidth'] ?? null)) {
            $this->thumbnailWidth = max(
                self::THUMBNAIL_WIDTH_MIN,
                min(self::THUMBNAIL_WIDTH_MAX, $data['thumbnailWidth']),
            );
        }
        if (is_int($data['thumbnailHeight'] ?? null)) {
            $this->thumbnailHeight = max(
                self::THUMBNAIL_HEIGHT_MIN,
                min(self::THUMBNAIL_HEIGHT_MAX, $data['thumbnailHeight']),
            );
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
