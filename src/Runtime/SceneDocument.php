<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use InvalidArgumentException;
use RuntimeException;

/**
 * Modèle d’une scène de jeu 2D.
 *
 * Une scène contient des entités typées (`sprite`, `rect`, `text`, `tilemap`)
 * sérialisées dans `scenes/<slug>.scene.json`. Le modèle reste indépendant de
 * GTK et du compilateur natif : l’éditeur et le runtime de jeu peuvent le lire.
 */
final class SceneDocument
{
    public const TYPES = ['sprite', 'rect', 'text', 'tilemap'];

    public const TWEEN_PROPERTIES = [
        'opacity', 'x', 'y', 'width', 'height', 'color', 'rotation',
        'fontSize', 'radius',
    ];

    public const TWEEN_EASINGS = [
        'linear', 'smooth', 'in', 'out', 'quad', 'cubic', 'quart',
        'back', 'bounce', 'elastic', 'elastic-in', 'elastic-out',
    ];

    public const TWEEN_MODES = ['once', 'loop', 'yoyo'];

    private const BACKGROUND = '#101418';

    private string $name;

    private int $width;

    private int $height;

    private string $background;

    /** @var list<array<string, mixed>> */
    private array $entities = [];

    private int $nextEntity = 1;

    /** @var array{enabled: bool, player: string, speed: float, collide: bool} */
    private array $logic = [
        'enabled' => false,
        'player' => '',
        'speed' => 180.0,
        'collide' => true,
    ];

    public function __construct(
        string $name = 'Main Scene',
        int $width = 800,
        int $height = 600,
        string $background = self::BACKGROUND,
    ) {
        $this->name = trim($name) !== '' ? $name : 'Main Scene';
        $this->width = max(1, $width);
        $this->height = max(1, $height);
        $this->background = self::normalizeColor($background);
    }

    public static function default(string $name = 'Main Scene'): self
    {
        return new self($name);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }

    public function background(): string
    {
        return $this->background;
    }

    public function setName(string $name): void
    {
        $this->name = trim($name) !== '' ? $name : $this->name;
    }

    public function setSize(int $width, int $height): void
    {
        $this->width = max(1, $width);
        $this->height = max(1, $height);
    }

    public function setBackground(string $background): void
    {
        $this->background = self::normalizeColor($background);
    }

    /** @return array{enabled: bool, player: string, speed: float, collide: bool} */
    public function logic(): array
    {
        return $this->logic;
    }

    /** @param array<string, mixed> $changes */
    public function setLogic(array $changes): void
    {
        $this->logic = self::normalizeLogic(
            array_merge($this->logic, $changes),
            $this->entities,
        );
    }

    /** @return list<array<string, mixed>> */
    public function entities(): array
    {
        return $this->entities;
    }

    public function entityCount(): int
    {
        return count($this->entities);
    }

    /** @return null|array<string, mixed> */
    public function entity(string $id): ?array
    {
        foreach ($this->entities as $entity) {
            if (($entity['id'] ?? null) === $id) {
                return $entity;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function add(string $type, int $x = 32, int $y = 32): array
    {
        $defaults = self::defaults($type);
        $count = $this->countOfType($type) + 1;
        $entity = array_merge($defaults, [
            'id' => $this->nextId(),
            'type' => $type,
            'name' => self::defaultName($type) . ' ' . $count,
            'x' => $x,
            'y' => $y,
        ]);

        if ($type === 'tilemap') {
            $entity['width'] = strlen($entity['tiles'][0]) * $entity['tileSize'];
            $entity['height'] = count($entity['tiles']) * $entity['tileSize'];
        }

        $entity = self::normalizeEntity($entity);
        $this->entities[] = $entity;

        return $entity;
    }

    /** @param array<string, mixed> $changes */
    public function update(string $id, array $changes): ?array
    {
        foreach ($this->entities as $index => $entity) {
            if (($entity['id'] ?? null) !== $id) {
                continue;
            }

            if (array_key_exists('tiles', $changes)
                && !array_key_exists('layers', $changes)
                && isset($entity['layers'][0])
            ) {
                $layers = (array) $entity['layers'];
                $layers[0]['rows'] = self::normalizeTiles($changes['tiles'], 'tilemap');
                $changes['layers'] = $layers;
                unset($changes['tiles']);
            }

            if (array_key_exists('tween', $changes)
                && !array_key_exists('tweens', $changes)
            ) {
                $changes['tweens'] = is_array($changes['tween'])
                    ? [$changes['tween']]
                    : [];
                unset($changes['tween']);
            }

            $updated = array_merge($entity, $changes);
            $updated['id'] = $id;
            $updated['type'] = $entity['type'];
            $updated = self::normalizeEntity($updated);
            $this->entities[$index] = $updated;

            return $updated;
        }

        return null;
    }

    /** @return null|array<string, mixed> */
    public function tween(string $id): ?array
    {
        $tweens = $this->tweens($id);

        return $tweens[0] ?? null;
    }

    /** @return list<array<string, mixed>> */
    public function tweens(string $id): array
    {
        $entity = $this->entity($id);

        if ($entity === null) {
            return [];
        }

        $tweens = $entity['tweens'] ?? null;

        if (is_array($tweens)) {
            return array_values(array_filter($tweens, 'is_array'));
        }

        $tween = $entity['tween'] ?? null;

        return is_array($tween) ? [$tween] : [];
    }

    /** @param array<string, mixed> $changes */
    public function setTween(string $id, array $changes): ?array
    {
        $entity = $this->entity($id);

        if ($entity === null) {
            return null;
        }

        $tweens = $this->tweens($id);
        $changes['enabled'] = array_key_exists('enabled', $changes)
            ? (bool) $changes['enabled']
            : true;

        if ($tweens === []) {
            $tweens[] = $changes;
        } else {
            $tweens[0] = array_merge($tweens[0], $changes);
        }

        return $this->update($id, ['tweens' => $tweens]);
    }

    /** @param list<array<string, mixed>> $tweens */
    public function setTweens(string $id, array $tweens): ?array
    {
        return $this->update($id, [
            'tweens' => array_values(array_filter($tweens, 'is_array')),
        ]);
    }

    /** @param array<string, mixed> $changes */
    public function addTween(string $id, array $changes = []): ?array
    {
        if ($this->entity($id) === null) {
            return null;
        }

        $tweens = $this->tweens($id);
        $tweens[] = array_merge(['enabled' => true], $changes);

        return $this->update($id, ['tweens' => $tweens]);
    }

    public function removeTween(string $id, int $index): ?array
    {
        $tweens = $this->tweens($id);

        if (!isset($tweens[$index])) {
            return null;
        }

        array_splice($tweens, $index, 1);

        return $this->update($id, ['tweens' => $tweens]);
    }

    public function moveTween(string $id, int $from, int $to): ?array
    {
        $tweens = $this->tweens($id);

        if (!isset($tweens[$from])) {
            return null;
        }

        $to = max(0, min(count($tweens) - 1, $to));

        if ($to === $from) {
            return $this->entity($id);
        }

        $tween = $tweens[$from];
        array_splice($tweens, $from, 1);
        array_splice($tweens, $to, 0, [$tween]);

        return $this->update($id, ['tweens' => $tweens]);
    }

    public function raiseTween(string $id, int $index): ?array
    {
        return $this->moveTween($id, $index, $index - 1);
    }

    public function lowerTween(string $id, int $index): ?array
    {
        return $this->moveTween($id, $index, $index + 1);
    }

    public function clearTween(string $id): ?array
    {
        return $this->update($id, ['tweens' => []]);
    }

    /** @return null|array<string, mixed> */
    public function animation(string $id): ?array
    {
        $entity = $this->entity($id);
        $animation = $entity['animation'] ?? null;

        return is_array($animation) ? $animation : null;
    }

    /** @param array<string, mixed> $changes */
    public function setAnimation(string $id, array $changes): ?array
    {
        $entity = $this->entity($id);

        if ($entity === null) {
            return null;
        }

        $current = is_array($entity['animation'] ?? null) ? $entity['animation'] : [];
        $changes['enabled'] = array_key_exists('enabled', $changes)
            ? (bool) $changes['enabled']
            : true;

        return $this->update($id, [
            'animation' => array_merge($current, $changes),
        ]);
    }

    /** @return list<array{id: string, name: string, rows: list<string>, visible: bool, locked: bool, opacity: float}> */
    public function layers(string $id): array
    {
        $entity = $this->entity($id);

        return $entity !== null && $entity['type'] === 'tilemap'
            ? (array) $entity['layers']
            : [];
    }

    /** @return null|array{id: string, name: string, rows: list<string>, visible: bool, locked: bool, opacity: float} */
    public function layer(string $id, string $layerId): ?array
    {
        foreach ($this->layers($id) as $layer) {
            if ($layer['id'] === $layerId) {
                return $layer;
            }
        }

        return null;
    }

    public function addLayer(string $id, ?string $name = null): ?array
    {
        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id || $entity['type'] !== 'tilemap') {
                continue;
            }

            $layers = (array) $entity['layers'];
            $columns = $layers === [] ? 10 : strlen((string) ($layers[0]['rows'][0] ?? ''));
            $rows = [];

            foreach ((array) ($layers[0]['rows'] ?? []) as $line) {
                $rows[] = str_repeat('0', strlen((string) $line));
            }

            if ($rows === []) {
                $rows[] = str_repeat('0', max(1, $columns));
            }

            $next = count($layers) + 1;
            $layer = [
                'id' => 'layer-' . $next,
                'name' => $name !== null && trim($name) !== ''
                    ? $name
                    : 'Calque ' . ($next + 1),
                'rows' => $rows,
                'visible' => true,
                'locked' => false,
                'opacity' => 1.0,
            ];
            $this->entities[$index]['layers'][] = $layer;
            $this->entities[$index]['tiles'] = $this->entities[$index]['layers'][0]['rows'];

            return $layer;
        }

        return null;
    }

    public function duplicateLayer(string $id, string $layerId): ?array
    {
        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id || $entity['type'] !== 'tilemap') {
                continue;
            }

            $layers = (array) $entity['layers'];
            $next = count($layers) + 1;

            foreach ($layers as $position => $layer) {
                if ($layer['id'] !== $layerId) {
                    continue;
                }

                $copy = [
                    'id' => 'layer-' . $next,
                    'name' => 'Copie de ' . (string) $layer['name'],
                    'rows' => array_values((array) $layer['rows']),
                    'visible' => true,
                    'locked' => false,
                    'opacity' => (float) ($layer['opacity'] ?? 1.0),
                ];
                array_splice($layers, $position + 1, 0, [$copy]);
                $this->entities[$index]['layers'] = $layers;
                $this->entities[$index]['tiles'] = $layers[0]['rows'];

                return $copy;
            }

            return null;
        }

        return null;
    }

    public function removeLayer(string $id, string $layerId): bool
    {
        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id || $entity['type'] !== 'tilemap') {
                continue;
            }

            $layers = (array) $entity['layers'];

            if (count($layers) <= 1) {
                return false;
            }

            foreach ($layers as $position => $layer) {
                if ($layer['id'] !== $layerId) {
                    continue;
                }

                array_splice($layers, $position, 1);
                $this->entities[$index]['layers'] = $layers;
                $this->entities[$index]['tiles'] = $layers[0]['rows'];

                return true;
            }

            return false;
        }

        return false;
    }

    public function renameLayer(string $id, string $layerId, string $name): bool
    {
        $name = trim($name);

        if ($name === '') {
            return false;
        }

        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id || $entity['type'] !== 'tilemap') {
                continue;
            }

            foreach ((array) $entity['layers'] as $position => $layer) {
                if ($layer['id'] === $layerId) {
                    $this->entities[$index]['layers'][$position]['name'] = $name;
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    public function raiseLayer(string $id, string $layerId): bool
    {
        return $this->shiftLayer($id, $layerId, 1);
    }

    public function lowerLayer(string $id, string $layerId): bool
    {
        return $this->shiftLayer($id, $layerId, -1);
    }

    private function shiftLayer(string $id, string $layerId, int $direction): bool
    {
        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id || $entity['type'] !== 'tilemap') {
                continue;
            }

            $layers = (array) $entity['layers'];

            foreach ($layers as $position => $layer) {
                if ($layer['id'] !== $layerId) {
                    continue;
                }

                $target = $position + $direction;

                if ($target < 0 || $target >= count($layers)) {
                    return false;
                }

                $temporary = $layers[$position];
                $layers[$position] = $layers[$target];
                $layers[$target] = $temporary;
                $this->entities[$index]['layers'] = $layers;
                $this->entities[$index]['tiles'] = $layers[0]['rows'];

                return true;
            }

            return false;
        }

        return false;
    }

    public function setLayerVisible(string $id, string $layerId, bool $visible): bool
    {
        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id || $entity['type'] !== 'tilemap') {
                continue;
            }

            foreach ((array) $entity['layers'] as $position => $layer) {
                if ($layer['id'] === $layerId) {
                    $this->entities[$index]['layers'][$position]['visible'] = $visible;
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    public function setLayerOpacity(string $id, string $layerId, float $opacity): bool
    {
        $opacity = max(0.0, min(1.0, $opacity));

        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id || $entity['type'] !== 'tilemap') {
                continue;
            }

            foreach ((array) $entity['layers'] as $position => $layer) {
                if ($layer['id'] === $layerId) {
                    $this->entities[$index]['layers'][$position]['opacity'] = $opacity;
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    public function setLayerLocked(string $id, string $layerId, bool $locked): bool
    {
        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id || $entity['type'] !== 'tilemap') {
                continue;
            }

            foreach ((array) $entity['layers'] as $position => $layer) {
                if ($layer['id'] === $layerId) {
                    $this->entities[$index]['layers'][$position]['locked'] = $locked;
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    public function tileAt(string $id, int $column, int $row, ?string $layerId = null): ?int
    {
        $entity = $this->entity($id);

        if ($entity === null || $entity['type'] !== 'tilemap') {
            return null;
        }

        $layer = $this->resolveLayer($entity, $layerId);

        if ($layer === null) {
            return null;
        }

        $tiles = (array) $layer['rows'];

        if ($row < 0 || $row >= count($tiles)) {
            return null;
        }

        $line = (string) $tiles[$row];

        if ($column < 0 || $column >= strlen($line)) {
            return null;
        }

        return (int) hexdec(strtolower($line[$column]));
    }

    public function setTile(string $id, int $column, int $row, int $tile, ?string $layerId = null): bool
    {
        if ($tile < 0 || $tile > 15) {
            return false;
        }

        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id || $entity['type'] !== 'tilemap') {
                continue;
            }

            $layers = (array) $entity['layers'];
            $position = $this->layerPosition($layers, $layerId);

            if ($position === null) {
                return false;
            }

            $tiles = (array) $layers[$position]['rows'];

            if ($row < 0 || $row >= count($tiles)) {
                return false;
            }

            $line = (string) $tiles[$row];

            if ($column < 0 || $column >= strlen($line)) {
                return false;
            }

            $tiles[$row] = substr_replace($line, dechex($tile), $column, 1);
            $this->entities[$index]['layers'][$position]['rows'] = $tiles;

            if ($position === 0) {
                $this->entities[$index]['tiles'] = $tiles;
            }

            return true;
        }

        return false;
    }

    public function fillTile(string $id, int $tile, ?string $layerId = null): bool
    {
        if ($tile < 0 || $tile > 15) {
            return false;
        }

        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id || $entity['type'] !== 'tilemap') {
                continue;
            }

            $layers = (array) $entity['layers'];
            $position = $this->layerPosition($layers, $layerId);

            if ($position === null) {
                return false;
            }

            $filled = [];

            foreach ((array) $layers[$position]['rows'] as $line) {
                $filled[] = str_repeat(dechex($tile), strlen((string) $line));
            }

            $this->entities[$index]['layers'][$position]['rows'] = $filled;

            if ($position === 0) {
                $this->entities[$index]['tiles'] = $filled;
            }

            return true;
        }

        return false;
    }

    /** @param array<string, mixed> $entity */
    private function resolveLayer(array $entity, ?string $layerId): ?array
    {
        $layers = (array) ($entity['layers'] ?? []);

        foreach ($layers as $layer) {
            if ($layerId === null || $layer['id'] === $layerId) {
                return $layer;
            }
        }

        return null;
    }

    /**
     * @param list<array{id: string, name: string, rows: list<string>, visible: bool, locked: bool}> $layers
     */
    private function layerPosition(array $layers, ?string $layerId): ?int
    {
        foreach ($layers as $position => $layer) {
            if ($layerId === null || $layer['id'] === $layerId) {
                return $position;
            }
        }

        return null;
    }

    /**
     * Aligne plusieurs entités.
     *
     * @param list<string> $ids
     * @param string $mode left|hcenter|right|top|vcenter|bottom
     */
    public function align(array $ids, string $mode): bool
    {
        $selected = [];

        foreach ($this->entities as $index => $entity) {
            if (in_array($entity['id'], $ids, true)) {
                $selected[$index] = $entity;
            }
        }

        if (count($selected) < 2) {
            return false;
        }

        $minX = null;
        $maxRight = null;
        $minY = null;
        $maxBottom = null;

        foreach ($selected as $entity) {
            $x = (int) $entity['x'];
            $y = (int) $entity['y'];
            $right = $x + (int) $entity['width'];
            $bottom = $y + (int) $entity['height'];
            $minX = $minX === null ? $x : min($minX, $x);
            $maxRight = $maxRight === null ? $right : max($maxRight, $right);
            $minY = $minY === null ? $y : min($minY, $y);
            $maxBottom = $maxBottom === null ? $bottom : max($maxBottom, $bottom);
        }

        $centerX = (int) round((($minX ?? 0) + ($maxRight ?? 0)) / 2);
        $centerY = (int) round((($minY ?? 0) + ($maxBottom ?? 0)) / 2);

        foreach ($selected as $index => $entity) {
            $x = (int) $entity['x'];
            $y = (int) $entity['y'];

            match ($mode) {
                'left' => $x = $minX ?? $x,
                'hcenter' => $x = $centerX - intdiv((int) $entity['width'], 2),
                'right' => $x = ($maxRight ?? $x) - (int) $entity['width'],
                'top' => $y = $minY ?? $y,
                'vcenter' => $y = $centerY - intdiv((int) $entity['height'], 2),
                'bottom' => $y = ($maxBottom ?? $y) - (int) $entity['height'],
                default => null,
            };

            $this->entities[$index]['x'] = max(0, $x);
            $this->entities[$index]['y'] = max(0, $y);
        }

        return true;
    }

    public function setVisible(string $id, bool $visible): bool
    {
        return $this->update($id, ['visible' => $visible]) !== null;
    }

    public function setLocked(string $id, bool $locked): bool
    {
        return $this->update($id, ['locked' => $locked]) !== null;
    }

    /**
     * Répartit régulièrement les entités entre la première et la dernière
     * position sur l’axe demandé.
     *
     * @param list<string> $ids
     * @param string $axis x|y
     */
    public function distribute(array $ids, string $axis): bool
    {
        if ($axis !== 'x' && $axis !== 'y') {
            return false;
        }

        $selected = [];

        foreach ($this->entities as $index => $entity) {
            if (in_array($entity['id'], $ids, true)) {
                $selected[$index] = $entity;
            }
        }

        if (count($selected) < 3) {
            return false;
        }

        uasort(
            $selected,
            static fn (array $left, array $right): int =>
                ((int) $left[$axis]) <=> ((int) $right[$axis]),
        );

        $positions = array_keys($selected);
        $first = (int) $selected[$positions[0]][$axis];
        $last = (int) $selected[$positions[count($positions) - 1]][$axis];
        $step = ($last - $first) / (count($positions) - 1);

        foreach ($positions as $offset => $index) {
            $this->entities[$index][$axis] = max(
                0,
                (int) round($first + ($step * $offset)),
            );
        }

        return true;
    }

    public function raise(string $id): bool
    {
        return $this->shift($id, 1);
    }

    public function lower(string $id): bool
    {
        return $this->shift($id, -1);
    }

    public function bringToFront(string $id): bool
    {
        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id) {
                continue;
            }

            if ($index === count($this->entities) - 1) {
                return false;
            }

            $entity = $this->entities[$index];
            array_splice($this->entities, $index, 1);
            $this->entities[] = $entity;

            return true;
        }

        return false;
    }

    public function sendToBack(string $id): bool
    {
        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id) {
                continue;
            }

            if ($index === 0) {
                return false;
            }

            $entity = $this->entities[$index];
            array_splice($this->entities, $index, 1);
            array_unshift($this->entities, $entity);

            return true;
        }

        return false;
    }

    public function remove(string $id): bool
    {
        foreach ($this->entities as $index => $entity) {
            if (($entity['id'] ?? null) === $id) {
                array_splice($this->entities, $index, 1);
                return true;
            }
        }

        return false;
    }

    private function shift(string $id, int $direction): bool
    {
        foreach ($this->entities as $index => $entity) {
            if ($entity['id'] !== $id) {
                continue;
            }

            $target = $index + $direction;

            if ($target < 0 || $target >= count($this->entities)) {
                return false;
            }

            $temporary = $this->entities[$index];
            $this->entities[$index] = $this->entities[$target];
            $this->entities[$target] = $temporary;

            return true;
        }

        return false;
    }

    /** @return null|array<string, mixed> */
    public function duplicate(string $id): ?array
    {
        $entity = $this->entity($id);

        if ($entity === null) {
            return null;
        }

        $copy = $entity;
        $copy['id'] = $this->nextId();
        $copy['name'] = 'Copie de ' . (string) $entity['name'];
        $copy['x'] = (int) $entity['x'] + 16;
        $copy['y'] = (int) $entity['y'] + 16;
        $copy = self::normalizeEntity($copy);
        $this->entities[] = $copy;

        return $copy;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'width' => $this->width,
            'height' => $this->height,
            'background' => $this->background,
            'entities' => array_values($this->entities),
            'logic' => $this->logic,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $scene = new self(
            (string) ($data['name'] ?? 'Main Scene'),
            (int) ($data['width'] ?? 800),
            (int) ($data['height'] ?? 600),
            (string) ($data['background'] ?? self::BACKGROUND),
        );

        $entities = $data['entities'] ?? [];

        if (!is_array($entities)) {
            throw new RuntimeException('liste d’entités invalide');
        }

        foreach ($entities as $entity) {
            if (!is_array($entity)) {
                continue;
            }

            $scene->entities[] = self::normalizeEntity($entity);
        }

        $scene->nextEntity = count($scene->entities) + 1;
        $scene->ensureUniqueCounter();
        $scene->logic = self::normalizeLogic(
            $data['logic'] ?? [],
            $scene->entities,
        );

        return $scene;
    }

    public function toJson(): string
    {
        $json = json_encode(
            $this->toArray(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        if ($json === false) {
            throw new RuntimeException('encodage JSON impossible');
        }

        return $json . "\n";
    }

    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true);

        if (!is_array($data)) {
            throw new RuntimeException('JSON de scène invalide');
        }

        return self::fromArray($data);
    }

    /** @return array{ok: bool, message: string, path: null|string} */
    public function save(string $root): array
    {
        return $this->saveTo(self::path($root, $this->name));
    }

    /** @return array{ok: bool, message: string, path: null|string} */
    public function saveTo(string $path): array
    {
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            return [
                'ok' => false,
                'message' => 'Impossible de créer : ' . $directory,
                'path' => null,
            ];
        }

        if (file_put_contents($path, $this->toJson()) === false) {
            return [
                'ok' => false,
                'message' => 'Impossible d’écrire : ' . $path,
                'path' => null,
            ];
        }

        return [
            'ok' => true,
            'message' => 'Scène enregistrée : ' . basename($path),
            'path' => $path,
        ];
    }

    public static function open(string $path): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Scène introuvable : ' . $path);
        }

        $json = file_get_contents($path);

        if ($json === false) {
            throw new RuntimeException('Lecture impossible : ' . $path);
        }

        return self::fromJson($json);
    }

    public static function path(string $root, string $name): string
    {
        return rtrim(realpath($root) ?: $root, '/')
            . '/scenes/' . self::slug($name) . '.scene.json';
    }

    /**
     * Liste les scènes enregistrées du projet.
     *
     * @return list<array{name: string, path: string}>
     */
    public static function listScenes(string $root): array
    {
        $directory = rtrim(realpath($root) ?: $root, '/') . '/scenes';

        if (!is_dir($directory)) {
            return [];
        }

        $paths = glob($directory . '/*.scene.json');

        if ($paths === false) {
            return [];
        }

        sort($paths);
        $scenes = [];

        foreach ($paths as $path) {
            $json = @file_get_contents($path);

            if (!is_string($json)) {
                continue;
            }

            $data = json_decode($json, true);

            if (!is_array($data)) {
                continue;
            }

            $name = trim((string) ($data['name'] ?? ''));

            if ($name === '') {
                $name = basename($path, '.scene.json');
            }

            $scenes[] = ['name' => $name, 'path' => $path];
        }

        return $scenes;
    }

    public static function slug(string $name): string
    {
        $ascii = $name;

        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT', $name);

            if (is_string($converted) && $converted !== '') {
                $ascii = $converted;
            }
        }

        $slug = strtolower($ascii);
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');

        return $slug !== '' ? $slug : 'scene';
    }

    /** @return array<string, mixed> */
    private static function defaults(string $type): array
    {
        return match ($type) {
            'sprite' => [
                'width' => 64,
                'height' => 64,
                'texture' => 'assets/icon.svg',
                'text' => '',
                'color' => '#3ddc97',
                'fontSize' => 18,
                'tileSize' => 32,
                'tileColumns' => 2,
                'tiles' => [],
            ],
            'rect' => [
                'width' => 120,
                'height' => 60,
                'texture' => '',
                'text' => '',
                'color' => '#3ddc97',
                'fontSize' => 18,
                'tileSize' => 32,
                'tileColumns' => 2,
                'tiles' => [],
            ],
            'text' => [
                'width' => 240,
                'height' => 32,
                'texture' => '',
                'text' => 'Texte',
                'color' => '#ffffff',
                'fontSize' => 18,
                'tileSize' => 32,
                'tileColumns' => 2,
                'tiles' => [],
            ],
            'tilemap' => [
                'width' => 320,
                'height' => 256,
                'texture' => 'assets/tileset.png',
                'text' => '',
                'color' => '#3ddc97',
                'fontSize' => 18,
                'tileSize' => 32,
                'tileColumns' => 2,
                'tiles' => array_fill(0, 8, str_repeat('0', 10)),
                'layers' => [],
            ],
            default => throw new InvalidArgumentException(
                'type de contrôle de scène inconnu : ' . $type,
            ),
        };
    }

    /** @param array<string, mixed> $entity */
    /** @return array<string, mixed> */
    private static function normalizeEntity(array $entity): array
    {
        $type = (string) ($entity['type'] ?? '');

        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(
                'type de contrôle de scène inconnu : ' . $type,
            );
        }

        $data = array_merge(self::defaults($type), $entity);
        $data['type'] = $type;
        $data['id'] = isset($entity['id']) && (string) $entity['id'] !== ''
            ? (string) $entity['id']
            : 'entity';
        $data['name'] = trim((string) ($data['name'] ?? '')) !== ''
            ? (string) $data['name']
            : self::defaultName($type);
        $data['x'] = (int) ($data['x'] ?? 0);
        $data['y'] = (int) ($data['y'] ?? 0);
        $data['width'] = max(1, (int) ($data['width'] ?? 1));
        $data['height'] = max(1, (int) ($data['height'] ?? 1));
        $data['texture'] = (string) ($data['texture'] ?? '');
        $data['text'] = (string) ($data['text'] ?? '');
        $data['color'] = self::normalizeColor((string) ($data['color'] ?? '#ffffff'));
        $data['fontSize'] = max(1, (int) ($data['fontSize'] ?? 18));
        $data['tileSize'] = max(1, (int) ($data['tileSize'] ?? 32));
        $data['tileColumns'] = max(1, (int) ($data['tileColumns'] ?? 2));
        $data['tiles'] = self::normalizeTiles($data['tiles'] ?? [], $type);
        $data['visible'] = (bool) ($data['visible'] ?? true);
        $data['locked'] = (bool) ($data['locked'] ?? false);
        $data['opacity'] = max(0.0, min(1.0, (float) ($data['opacity'] ?? 1.0)));
        $data['collision'] = self::normalizeCollision(
            $data['collision'] ?? [],
            $data,
        );
        $data['animation'] = self::normalizeAnimation(
            $data['animation'] ?? [],
            $data,
        );
        $rawTweens = [];

        if (is_array($data['tweens'] ?? null)) {
            foreach ((array) $data['tweens'] as $rawTween) {
                if (is_array($rawTween)) {
                    $rawTweens[] = $rawTween;
                }
            }
        }

        if ($rawTweens === []
            && !array_key_exists('tweens', $data)
            && is_array($data['tween'] ?? null)
        ) {
            $rawTweens[] = $data['tween'];
        }

        $normalizedTweens = [];

        foreach ($rawTweens as $rawTween) {
            $normalizedTween = self::normalizeTween($rawTween, $data);

            if ($normalizedTween !== null) {
                $normalizedTweens[] = $normalizedTween;
            }
        }

        $data['tweens'] = $normalizedTweens;
        $data['tween'] = $normalizedTweens[0] ?? null;

        if ($type === 'tilemap') {
            $data['layers'] = self::normalizeLayers(
                $data['layers'] ?? [],
                $data['tiles'],
            );
            $data['tiles'] = $data['layers'][0]['rows'];
            $data['width'] = strlen($data['tiles'][0]) * $data['tileSize'];
            $data['height'] = count($data['tiles']) * $data['tileSize'];
        }

        return $data;
    }

    /**
     * @param mixed $logic
     * @param list<array<string, mixed>> $entities
     * @return array{enabled: bool, player: string, speed: float, collide: bool}
     */
    private static function normalizeLogic(mixed $logic, array $entities): array
    {
        $data = is_array($logic) ? $logic : [];
        $player = (string) ($data['player'] ?? '');
        $ids = array_map(
            static fn (array $entity): string => (string) ($entity['id'] ?? ''),
            $entities,
        );

        if ($player !== '' && !in_array($player, $ids, true)) {
            $player = '';
        }

        return [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'player' => $player,
            'speed' => max(10.0, min(1000.0, (float) ($data['speed'] ?? 180.0))),
            'collide' => (bool) ($data['collide'] ?? true),
        ];
    }

    /**
     * @param mixed $animation
     * @param array<string, mixed> $entity
     * @return array{enabled: bool, frameWidth: int, frameHeight: int, frames: int, fps: float, loop: bool}
     */
    private static function normalizeAnimation(mixed $animation, array $entity): array
    {
        $data = is_array($animation) ? $animation : [];

        return [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'frameWidth' => max(1, (int) ($data['frameWidth'] ?? $entity['width'] ?? 1)),
            'frameHeight' => max(1, (int) ($data['frameHeight'] ?? $entity['height'] ?? 1)),
            'frames' => max(1, (int) ($data['frames'] ?? 1)),
            'fps' => max(0.1, min(120.0, (float) ($data['fps'] ?? 8.0))),
            'loop' => (bool) ($data['loop'] ?? true),
        ];
    }

    /**
     * @param mixed $collision
     * @param array<string, mixed> $entity
     * @return array{shape: string, width: float, height: float, radius: float, offsetX: float, offsetY: float}
     */
    private static function normalizeCollision(mixed $collision, array $entity): array
    {
        $data = is_array($collision) ? $collision : [];
        $width = max(1.0, (float) ($entity['width'] ?? 1));
        $height = max(1.0, (float) ($entity['height'] ?? 1));
        $shape = (string) ($data['shape'] ?? 'aabb');

        if (!in_array($shape, ['aabb', 'circle'], true)) {
            $shape = 'aabb';
        }

        return [
            'shape' => $shape,
            'width' => max(0.0, (float) ($data['width'] ?? $width)),
            'height' => max(0.0, (float) ($data['height'] ?? $height)),
            'radius' => max(0.0, (float) ($data['radius'] ?? (min($width, $height) / 2.0))),
            'offsetX' => (float) ($data['offsetX'] ?? 0.0),
            'offsetY' => (float) ($data['offsetY'] ?? 0.0),
        ];
    }

    /**
     * @param mixed $tween
     * @param array<string, mixed> $entity
     * @return null|array{enabled: bool, property: string, from: float, to: float, duration: float, delay: float, easing: string, mode: string}
     */
    private static function normalizeTween(mixed $tween, array $entity): ?array
    {
        if (!is_array($tween) || ($tween['enabled'] ?? true) === false) {
            return null;
        }

        $property = (string) ($tween['property'] ?? 'opacity');

        if (!in_array($property, self::TWEEN_PROPERTIES, true)) {
            $property = 'opacity';
        }

        $duration = max(0.05, (float) ($tween['duration'] ?? 1.0));
        $delay = max(0.0, (float) ($tween['delay'] ?? 0.0));
        $easing = (string) ($tween['easing'] ?? 'linear');

        if (!in_array($easing, self::TWEEN_EASINGS, true)) {
            $easing = 'linear';
        }

        $mode = (string) ($tween['mode'] ?? 'once');

        if (!in_array($mode, self::TWEEN_MODES, true)) {
            $mode = 'once';
        }

        if ($property === 'color') {
            $baseColor = self::normalizeColor(
                (string) ($entity['color'] ?? '#ffffff'),
            );

            return [
                'enabled' => true,
                'property' => 'color',
                'from' => self::normalizeColor(
                    (string) ($tween['from'] ?? $baseColor),
                ),
                'to' => self::normalizeColor(
                    (string) ($tween['to'] ?? (
                        $baseColor === '#ffffff' ? '#3ddc97' : '#ffffff'
                    )),
                ),
                'duration' => $duration,
                'delay' => $delay,
                'easing' => $easing,
                'mode' => $mode,
            ];
        }

        $base = match ($property) {
            'x' => (float) ($entity['x'] ?? 0),
            'y' => (float) ($entity['y'] ?? 0),
            'width' => (float) ($entity['width'] ?? 1),
            'height' => (float) ($entity['height'] ?? 1),
            'rotation' => 0.0,
            'fontSize' => (float) ($entity['fontSize'] ?? 18),
            'radius' => (float) (
                $entity['collision']['radius']
                ?? (min((float) ($entity['width'] ?? 1), (float) ($entity['height'] ?? 1)) / 2.0)
            ),
            default => (float) ($entity['opacity'] ?? 1.0),
        };

        $from = (float) ($tween['from'] ?? $base);
        $to = (float) ($tween['to'] ?? (
            $property === 'rotation'
                ? $from + 360.0
                : ($property === 'fontSize'
                    ? $from + 18.0
                    : ($property === 'radius'
                        ? $from + 32.0
                        : ($property === 'opacity' ? ($from >= 0.5 ? 0.2 : 1.0) : $from + 64.0)))
        ));

        if ($property === 'opacity') {
            $from = max(0.0, min(1.0, $from));
            $to = max(0.0, min(1.0, $to));
        }

        if ($property === 'width'
            || $property === 'height'
            || $property === 'fontSize'
        ) {
            $from = max(1.0, $from);
            $to = max(1.0, $to);
        }

        if ($property === 'radius') {
            $from = max(0.0, $from);
            $to = max(0.0, $to);
        }

        return [
            'enabled' => true,
            'property' => $property,
            'from' => $from,
            'to' => $to,
            'duration' => $duration,
            'delay' => $delay,
            'easing' => $easing,
            'mode' => $mode,
        ];
    }

    /**
     * @param mixed $layers
     * @param list<string> $fallbackRows
     * @return list<array{id: string, name: string, rows: list<string>, visible: bool, locked: bool, opacity: float}>
     */
    private static function normalizeLayers(mixed $layers, array $fallbackRows): array
    {
        if (!is_array($layers) || $layers === []) {
            return [[
                'id' => 'layer-1',
                'name' => 'Calque 1',
                'rows' => $fallbackRows,
                'visible' => true,
                'locked' => false,
                'opacity' => 1.0,
            ]];
        }

        $normalized = [];
        $ids = [];
        $columns = null;
        $rowCount = null;

        foreach ($layers as $position => $layer) {
            if (!is_array($layer)) {
                continue;
            }

            $rows = self::normalizeTiles($layer['rows'] ?? $fallbackRows, 'tilemap');
            $rowColumns = strlen($rows[0]);

            if ($columns === null) {
                $columns = $rowColumns;
                $rowCount = count($rows);
            } elseif ($rowColumns !== $columns || count($rows) !== $rowCount) {
                throw new InvalidArgumentException('dimensions de calques incohérentes');
            }

            $id = is_string($layer['id'] ?? null) && $layer['id'] !== ''
                ? $layer['id']
                : 'layer-' . ($position + 1);

            if (isset($ids[$id])) {
                $id .= '-' . ($position + 1);
            }

            $ids[$id] = true;
            $normalized[] = [
                'id' => $id,
                'name' => trim((string) ($layer['name'] ?? '')) !== ''
                    ? (string) $layer['name']
                    : 'Calque ' . ($position + 1),
                'rows' => $rows,
                'visible' => (bool) ($layer['visible'] ?? true),
                'locked' => (bool) ($layer['locked'] ?? false),
                'opacity' => max(0.0, min(1.0, (float) ($layer['opacity'] ?? 1.0))),
            ];
        }

        if ($normalized === []) {
            return [[
                'id' => 'layer-1',
                'name' => 'Calque 1',
                'rows' => $fallbackRows,
                'visible' => true,
                'locked' => false,
                'opacity' => 1.0,
            ]];
        }

        return $normalized;
    }

    /** @param mixed $tiles */
    /** @return list<string> */
    private static function normalizeTiles(mixed $tiles, string $type): array
    {
        if ($type !== 'tilemap') {
            return [];
        }

        if (!is_array($tiles) || $tiles === []) {
            throw new InvalidArgumentException('tuiles de tilemap invalides');
        }

        $rows = [];
        $columns = null;

        foreach ($tiles as $row) {
            if (!is_string($row) || $row === '') {
                throw new InvalidArgumentException('ligne de tilemap invalide');
            }

            if (!preg_match('/^[0-9a-fA-F]+$/', $row)) {
                throw new InvalidArgumentException('tuile invalide : ' . $row);
            }

            if ($columns === null) {
                $columns = strlen($row);
            } elseif (strlen($row) !== $columns) {
                throw new InvalidArgumentException('lignes de tilemap incohérentes');
            }

            $rows[] = strtolower($row);
        }

        return $rows;
    }

    private static function normalizeColor(string $color): string
    {
        $color = trim($color);

        if (preg_match('/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $color) === 1) {
            return strtolower($color);
        }

        return self::BACKGROUND;
    }

    private static function defaultName(string $type): string
    {
        return match ($type) {
            'sprite' => 'Sprite',
            'rect' => 'Rectangle',
            'text' => 'Texte',
            'tilemap' => 'Tilemap',
            default => 'Entité',
        };
    }

    private function countOfType(string $type): int
    {
        $count = 0;

        foreach ($this->entities as $entity) {
            if (($entity['type'] ?? null) === $type) {
                $count++;
            }
        }

        return $count;
    }

    private function nextId(): string
    {
        do {
            $id = 'entity-' . $this->nextEntity++;
        } while ($this->entity($id) !== null);

        return $id;
    }

    private function ensureUniqueCounter(): void
    {
        while ($this->entity('entity-' . $this->nextEntity) !== null) {
            $this->nextEntity++;
        }
    }
}
