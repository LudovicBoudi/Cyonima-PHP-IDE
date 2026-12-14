# Compatibilité desktop

Profil **desktop-linux** — PHP 8.3 — mise à jour 2026-12-09

Source : `spec/compatibility.json`. Les statuts sont vérifiés par
`php bin/cyonima-compat --check` : `compilé` et `partiel` exécutent la
sonde dans un binaire natif, `interprété` la lance avec PHP, `absent`
vérifie que la compilation échoue explicitement.

## Frontière du profil

- type `mixed` : non supporté
- tableaux hétérogènes : supportés

Le profil compilé refuse mixed. Les tableaux hétérogènes sont fusionnés en union typée lorsque les éléments sont scalaires, objets, classes/interfaces ou null ; les éléments array, callable ou enum restent refusés. Les bibliothèques dépendant de mixed (ArrayObject, PDO, Doctrine, Twig, PhpSpreadsheet) restent exécutées par l’interpréteur PHP.

Bilan : compilé : 1 · partiel : 3 · interprété : 1 · absent : 1.

## Extensions PHP

| Nom | Priorité | Statut | Sonde | Notes |
|---|---|---|---|---|
| `json` | P0 | partiel | `json.php` | Encodage typé et décodage scalaire/tableaux ; pas de json_decode générique. |
| `mbstring` | P0 | partiel | `mbstring.php` | UTF-8 : longueur, sous-chaîne, casse ASCII/Latin-1, position, validation de base, découpage. Pas de conversion d’encodage. |
| `spl` | P0 | partiel | `spl.php` | Countable, Stringable, Iterator, IteratorAggregate et Traversable compilés ; ArrayObject/ArrayAccess restent interprétés (mixed dynamique). |
| `pdo` | P0 | interprété | `pdo.php` | API PDO interprétée ; le natif utilise Cyonima\Database\Connection. |
| `zip` | P1 | absent | `zip.php` | Absent du profil compilé ; l’interprété dépend des extensions du PHP hôte. |

## Modules natifs

| Nom | Priorité | Statut | Sonde | Notes |
|---|---|---|---|---|
| `sqlite` | P0 | compilé | `sqlite.php` | Module natif sqlite_open/sqlite_exec/sqlite_query_int. |

## Bibliothèques

| Bibliothèque | Statut | Dépend de | Sonde | Notes |
|---|---|---|---|---|
| `psr/log` | partiel | `json`, `spl` | `psr-log.php` | Interface PSR-3 adaptée compilée (union string\|Stringable, contexte annoté, défaut []) ; l’interface réelle reste bloquée par log($level) sans type et les annotations mixed[]. |
| `psr/container` | partiel | `spl` | `psr-container.php` | Conteneur PSR-11 adapté compilé (retour string\|object) ; l’interface réelle reste bloquée par get() sans type de retour et le mixed implicite. |
| `monolog/monolog` | non testé | `json`, `spl` | — | Journalisation ; dépend surtout de SPL. |
| `symfony/yaml` | non testé | `ctype`, `spl` | — | Configuration YAML pure PHP. |
| `ramsey/uuid` | non testé | `core` | — | Identifiants ; dépend de random_bytes. |
| `twig/twig` | non testé | `mbstring`, `ctype`, `spl`, `json` | — | Templates ; cible après mbstring. |
| `symfony/console` | non testé | `mbstring`, `spl` | — | Outils en ligne de commande. |
| `nesbot/carbon` | non testé | `date`, `json` | — | Dates ; nécessite DateTime compilé. |
| `guzzlehttp/guzzle` | non testé | `curl`, `json` | — | HTTP ; le module curl natif existe déjà. |
| `doctrine/dbal` | non testé | `pdo`, `spl` | — | Couche base de données. |
| `phpoffice/phpspreadsheet` | non testé | `zip`, `dom`, `simplexml`, `mbstring`, `gd` | — | Tableurs ; cible lourde mais forte valeur bureau. |
| `dompdf/dompdf` | non testé | `dom`, `mbstring`, `gd` | — | Export PDF. |
