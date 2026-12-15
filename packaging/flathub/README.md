# Soumission Flathub

Ce dossier prépare une soumission Flathub sans modifier le manifeste de
développement (`packaging/flatpak/com.cyonima.Ide.json`).

Le manifeste `com.cyonima.Ide.json` présent dans ce dossier est généré pour la
release `v0.28.0` et pointe sur le tag Git publié. Il peut être copié tel quel
dans le dépôt Flathub après revue de l’App ID.

## 1. Créer une release source

Flathub refuse `type: dir` : la source doit être un tag ou un commit distant.
La release `v0.28.0` est publiée :

<https://github.com/LudovicBoudi/Cyonima-PHP-IDE/releases/tag/v0.28.0>

```bash
git tag -a v0.28.0 -m "Cyonima-PHP-IDE 0.28.0"
git push origin v0.28.0
```

## 2. Générer le manifeste Flathub

```bash
php packaging/flathub/prepare.php --tag v0.28.0
# ou
php packaging/flathub/prepare.php --commit <sha>
```

Le script :

- remplace la source locale `../..` par le dépôt GitHub au tag/commit demandé ;
- remplace `--filesystem=host` par `--filesystem=home` pour la revue Flathub ;
- conserve les modules PHP, libssh2, VTE, squashfs-tools et appimagetool.

## 3. Valider localement

```bash
appstreamcli validate --no-net packaging/com.cyonima.Ide.metainfo.xml
flatpak-builder --force-clean --repo=/tmp/cyonima-repo \
  /tmp/cyonima-build packaging/flathub/com.cyonima.Ide.json
flatpak-builder-lint manifest packaging/flathub/com.cyonima.Ide.json
```

`flatpak-builder-lint` est l’outil utilisé par Flathub ; l’installer depuis
<https://github.com/flathub/flatpak-builder-lint>.

## 4. Soumettre

1. Forker <https://github.com/flathub/flathub>.
2. Créer une branche `com.cyonima.Ide`.
3. Copier `packaging/flathub/com.cyonima.Ide.json` à la racine sous le nom
   `com.cyonima.Ide.json` :

   ```bash
   cp packaging/flathub/com.cyonima.Ide.json /chemin/vers/flathub/com.cyonima.Ide.json
   ```

4. Ouvrir une pull request « New app: com.cyonima.Ide ».
5. Répondre aux demandes du bot `flathubbot` (build, lint, permissions).

## Points de revue à anticiper

- **App ID** : `com.cyonima.Ide` doit correspondre à un domaine contrôlé
  (`cyonima.com`) ou être remplacé par un ID GitHub
  (`io.github.LudovicBoudi.Cyonima`) dans le desktop, l’AppStream et le
  manifeste.
- **`--filesystem=home`** : nécessaire pour ouvrir n’importe quel projet.
  Justifier dans la PR ; un accès portail serait plus restrictif mais demandera
  une adaptation du navigateur de fichiers.
- **`--share=network`** : requis pour Composer, les dépôts de paquets et les
  mises à jour de dépendances.
- **`--device=all`** : requis pour les manettes (libmanette) de la couche jeu.
- **`--device=dri`** : requis pour le rendu 3D GtkGLArea.
- **`--socket=pulseaudio`** : requis pour l’audio miniaudio.
- **Captures AppStream** : elles pointent vers `raw.githubusercontent.com`.
  Flathub accepte les URL distantes, mais un hébergement stable est préférable.
- **Version** : la release AppStream (`0.28.0`) doit correspondre au tag source.
