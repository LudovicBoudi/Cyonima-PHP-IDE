# Contribuer

## Prérequis

- PHP 8.3+ avec `ext-ffi`, `mbstring` et `simplexml` ;
- GTK4, libadwaita, GtkSourceView 5, VTE GTK4 ;
- pour les modules natifs : `sqlite3`, `libcurl`, `libssh2`, TA-Lib,
  `libmanette-0.2`, `libepoxy` ;
- un serveur X ou Wayland, ou `xvfb-run` pour les tests.

```bash
composer install
composer test
composer sanitize   # ASan/UBSan sur des programmes natifs
```

## Vérifications avant commit

```bash
find src examples tests bin packaging -name '*.php' -print0 \
  | xargs -0 -n1 php -l
php packaging/check.php
appstreamcli validate --no-net packaging/com.cyonima.Ide.metainfo.xml
composer test
composer sanitize   # ASan/UBSan sur des programmes natifs
```

Pour le packaging :

```bash
bash packaging/build-portable.sh
bash packaging/test-portable.sh
bash packaging/appimage/build-appimage.sh
bash packaging/test-appimage.sh
flatpak-builder --user --install --force-clean build-dir \
  packaging/flatpak/com.cyonima.Ide.json
bash packaging/test-flatpak.sh
```

## Style

- PHP `declare(strict_types=1)`, typage des paramètres et retours ;
- respecter la séparation `Runtime` / `UI` / `App` / `Compiler` ;
- pas de FFI dans `src/UI` : les bindings bruts restent dans `src/Gtk` et
  `src/Adw` ;
- toute nouvelle brique runtime doit avoir des tests dans `tests/run.php`
  (`T::ok`, `T::same`) ;
- les textes d’interface sont en français pour l’instant ;
- mettre à jour `CHANGELOG.md`, `docs/decisions.md` et la documentation
  concernée pour toute fonctionnalité visible.

## Version

La version unique est dans le fichier `VERSION`. Les paquets et
`bin/cyonima --version` la lisent via `Cyonima\Runtime\Version`.

## Licence

Les contributions sont sous licence MIT.
