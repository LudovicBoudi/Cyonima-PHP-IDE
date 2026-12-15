# Release Cyonima-PHP-IDE

Checklist de publication d’une version (exemple : `0.29.0`).

## 1. Vérifications locales

```bash
php packaging/check.php
appstreamcli validate --no-net packaging/com.cyonima.Ide.metainfo.xml
composer test
bin/cyonima --auto
```

Les builds de distribution doivent passer :

```bash
bash packaging/build-portable.sh && bash packaging/test-portable.sh
bash packaging/appimage/build-appimage.sh && bash packaging/test-appimage.sh
flatpak-builder --user --install --force-clean build-dir packaging/flatpak/com.cyonima.Ide.json
bash packaging/test-flatpak.sh
```

## 2. Cohérence de version

- `VERSION` contient la version sans préfixe (`0.29.0`) ;
- `CHANGELOG.md` possède une section `## [0.29.0] — AAAA-MM-JJ` ;
- `.github/workflows/build.yml` utilise la même valeur dans `env.VERSION`.

Le job `version` du workflow échoue si le tag ne correspond pas à `VERSION`.

## 3. Tag et CI

```bash
git tag -a v0.29.0 -m "Cyonima-PHP-IDE 0.29.0"
git push origin main
git push origin v0.29.0
```

Le push du tag déclenche `.github/workflows/build.yml` :

- bundle portable ;
- AppImage ;
- Flatpak ;
- publication des artefacts sur la release GitHub.

## 4. Flathub

La release `v0.29.0` est publiée :
<https://github.com/LudovicBoudi/Cyonima-PHP-IDE/releases/tag/v0.29.0>

```bash
php packaging/flathub/prepare.php --tag v0.29.0
```

Le manifeste généré est versionné dans
`packaging/flathub/com.cyonima.Ide.json`. Points manuels :

- vérifier la propriété de l’App ID `com.cyonima.Ide` ;
- fournir les captures AppStream (écran de démarrage, IDE, concepteur, scènes) ;
- soumettre le manifeste généré dans un dépôt `flathub/com.cyonima.Ide` ;
- répondre aux remarques de revue (permissions, sources reproductibles).

## 5. Après publication

- vérifier l’installation depuis l’AppImage et le Flatpak ;
- mettre à jour `README.md` si les captures ou le parcours changent ;
- ouvrir la section suivante du `CHANGELOG.md`.
