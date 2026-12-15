# Cyonima-PHP-IDE

Un IDE pour PHP 8 et un compilateur d'applications desktop natives.

Cyonima-PHP-IDE est distribué sous **MIT**, en open source.

Deux axes, un même socle :

- **Le runtime** : des applications PHP avec une UI **native GTK4** (pas de
  WebView, pas de serveur HTTP), empaquetées en exécutables Linux autonomes.
- **L'IDE** : un environnement de développement PHP écrit lui-même en PHP, avec
  des widgets natifs, un éditeur GtkSourceView et un terminal VTE.

## État du projet

| Jalon | État |
|---|---|
| M0 — Spike de faisabilité | ✅ terminé |
| M1 — Générateur de bindings | ✅ tranche verticale Gtk (7 classes, 54 méthodes, différentiel PyGObject) |
| M2 — Runtime + façade OO | ✅ boucle à source unique, fibres, sous-processus, erreurs, `Application` |
| M3 — libadwaita | ✅ HeaderBar, ToolbarView, Clamp, Preferences, SwitchRow, Toast |
| M4 — GtkSourceView / VTE | ✅ éditeur PHP coloré, terminal PTY, mini-IDE de démonstration |
| M5 — IDE MVP | ✅ design inspiré de Visual Studio, fenêtre de démarrage, projets, licences de projet, assets, concepteur d’interface, édition multi-onglets, navigation rapide fichiers/symboles, palette de commandes, panneaux Git/Problèmes/Sortie/Diff, surveillance du projet, aperçu Markdown, terminal, LSP, Xdebug, recherche/remplacement projet et éditeur |
| M6 — Packaging | ✅ portable, **Flatpak construit et exécuté**, **AppImage autonome (PHP + GTK, 56 Mo)** |
| M7 — Release 0.2.0 | ✅ compilateur élargi, Git distant, solutions, recherche indexée, onglets déplaçables |
| M8 — Release 0.3.0 | ✅ finitions compilateur, callables avec tableaux, includes, `Throwable` |
| M9 — Release 0.4.0 | ✅ erreurs runtime, tables entières, finitions IDE, références, multi-racines |
| M10 — Release 0.5.0 | ✅ compatibilité desktop, `mbstring`/SPL partiels, briques bureau natives |
| M11 — Release 0.6.0 | ✅ navigation/édition avancées, recherche et symboles multi-racines, Git hunk/blame/conflits |
| M12 — Release 0.7.0 | ✅ diagnostics inline, formatage/lint à l’enregistrement, pliage, vue secondaire, multi-sélection du concepteur |
| M13 — Release 0.8.0 | ✅ performance éditeur, extensions embarquées vérifiées, nullsafe `?->`, navigation des problèmes |
| M14 — Release 0.9.0 | ✅ compilateur natif : enums, traits, arguments nommés/défauts, ternaire, readonly, ??=, destructuration |
| M15 — Release 0.10.0 | ✅ compilateur natif : court-circuit `?->` sur la chaîne, classes readonly, constantes typées, helpers tableaux/chaînes |
| M16 — Release 0.11.0 | ✅ compilateur natif : promotion de propriétés dans le constructeur et type de retour `never` |
| M17 — Release 0.12.0 | ✅ compilateur natif : enums implémentant des interfaces, boxage, dispatch vtable et `instanceof` |
| M18 — Release 0.13.0 | ✅ compilateur natif : itération SPL typée (`Iterator`, `IteratorAggregate`, `Traversable`) |
| M19 — Release 0.14.0 | ✅ compilateur natif : types union et rétrécissement (`is_*`, `instanceof`, `null`) |
| M20 — Release 0.15.0 | ✅ compatibilité : sondes PSR-3/PSR-11 et blocages documentés |
| M21 — Release 0.16.0 | ✅ compilateur natif : défauts `[]` et type `object` |
| M22 — Release 0.17.0 | ✅ compilateur natif : `??` sur clé ou index absent |
| M23 — Release 0.18.0 | ✅ compilateur natif : tableaux d’union et littéraux hétérogènes |
| M24 — Release 0.19.0 | ✅ IDE : création, renommage et suppression de fichiers |
| M25 — Release 0.20.0 | ✅ IDE : menu contextuel d’explorateur, duplication et suppression d’entrées |
| M26 — Release 0.21.0 | ✅ IDE : terminaux multiples à onglets VTE |
| M27 — Release 0.22.0 | ✅ IDE : couper/copier/coller des fichiers et dossiers |
| M28 — Release 0.23.0 | ✅ IDE : filtre en direct de l’explorateur |
| M29 — Release 0.24.0 | ✅ IDE : panneau Fichiers ouverts |
| M30 — Release 0.25.0 | ✅ IDE : Enregistrer tout, fermeture groupée et garde-fou |
| M31 — Release 0.26.0 | ✅ Concepteur : images externes et nommage Cyonima-PHP-IDE |
| M32 — Release 0.27.0 | ✅ Concepteur : grille de propriétés à la Visual Studio |
| M33 — Release 0.28.0 | ✅ Concepteur : boîte à outils à la Visual Studio |
| M34 — Release 0.29.0 | ✅ IDE : liste d’erreurs à la Visual Studio |
| M35 — Release 0.30.0 | ✅ IDE : arborescence de solution, épinglage et raccourcis |
| M36 — Release 0.31.0 | ✅ IDE : barre d’outils contextuelle et raccourcis Visual Studio |

Prérequis : PHP 8.3+ avec l'extension FFI, GTK4 (runtime), un serveur X/Wayland.

## Démarrage

Aucune dépendance PHP externe : un autoloader PSR-4 suffit. Composer reste
optionnel pour le développement.

```bash
# Dépendances interprétées optionnelles (MathPHP, etc.)
composer install

# Fenêtre de démarrage (création / ouverture de projet)
./bin/cyonima
./bin/cyonima --project=/chemin/du/projet
./bin/cyonima --solution=/chemin/de/la/solution
./bin/cyonima --solution=/chemin/de/la/solution --solution-project=API
./bin/cyonima --auto                # démonstration scriptée

# Migrations SQLite d'un projet (aussi disponibles dans le terminal de l'IDE)
./bin/cyonima db:status --project=/chemin/du/projet
./bin/cyonima db:migrate --project=/chemin/du/projet
./bin/cyonima db:rollback --project=/chemin/du/projet

# Génère les bindings depuis les .typelib (aucun paquet -dev requis)
composer generate

# Applications de démonstration (--auto = scénario scripté)
composer demo -- --auto
composer demo:async -- --auto
composer demo:adw -- --auto
composer demo:ide -- --auto

# LSP optionnel (ici avec le faux serveur des tests)
CYONIMA_LSP="php tests/fixtures/fake_lsp.php" \
  php -d ffi.enable=true examples/ide.php --auto

# Tests
composer test
```

## Fenêtre de démarrage

![Fenêtre de démarrage](docs/screenshot-start.png)

Au lancement normal, Cyonima affiche un choix de modèles inspiré de Visual
Studio :

| Modèle | Contenu |
|---|---|
| **Application GTK4** | fenêtre libadwaita, thème du projet, compteur d'exemple |
| **Application console** | script PHP 8.3 sans interface |
| **Bibliothèque** | classe `App\Greeter`, autoload PSR-4 et test |

La création produit un environnement dédié :

```
Mon Projet/
├── .cyonima/project.json   manifeste (modèle, licence, assets)
├── assets/                 icône SVG, thème CSS, assets importés
├── src/main.php            point d'entrée
├── autoload.php            runtime Cyonima + autoload du projet
├── composer.json           paquet, licence SPDX et PSR-4 App\ → src/
├── LICENSE                 texte de la licence choisie
├── README.md
└── .gitignore
```

Le manifeste est la source de vérité : nom, identifiant d'application, modèle,
licence SPDX et liste des assets. L'IDE lit `CYONIMA_PROJECT` et se lance sur ce
projet dans un processus séparé (`--project`).

Les solutions multi-projets sont décrites par `.cyonima/solution.json` et
regroupent plusieurs projets avec un projet par défaut. `--solution` ouvre la
solution, `--solution-project=NOM` choisit un projet ; la fenêtre de démarrage
détecte aussi une solution et lance son projet par défaut. Dans l'IDE, le
navigateur liste toutes les racines de la solution et permet de passer de l'une
à l'autre sans fermer la fenêtre.

### Licences des projets

Chaque projet choisit sa licence à la création : **MIT**, **Apache-2.0**,
**GPL-3.0** ou **propriétaire**. Le texte correspondant est écrit dans
`LICENSE` et le manifeste enregistre l'identifiant SPDX.

Après création, la vue **PROPRIÉTÉS** de l'IDE (icône engrenage) affiche les
métadonnées du projet et permet de changer la licence. `LICENSE` et
`.cyonima/project.json` sont réécrits, et la barre de statut se met à jour.

![Propriétés du projet](docs/screenshot-properties.png)

Cyonima-PHP-IDE lui-même est distribué sous **MIT**, en open source : aucune clé
d'activation, aucun plan payant, aucun appel réseau.

### Assets

![Panneau Assets](docs/screenshot-assets.png)

Chaque projet reçoit une icône SVG et un thème CSS. Le panneau **ASSETS** de
l'IDE liste les fichiers de `assets/`, importe un fichier par son chemin
(relatif au projet ou absolu), met à jour le manifeste et ouvre l'asset choisi
dans l'éditeur.

### Concepteur d'interface

![Concepteur d'interface](docs/screenshot-designer.png)

La vue **Concepteur d’interface** (icône pinceau de la barre d’activité, ou
menu **Affichage**) permet de dessiner plusieurs formulaires sans écrire de
code :

- liste des **formulaires du projet** et création de nouveaux formulaires ;
- colonne gauche défilante (formulaires, palette de contrôles) ;
- boîte à outils à la Visual Studio : recherche, groupes repliables par catégories
  (Texte, Interactions, Média, Structure) illustrés par icônes : texte, bouton,
  champ de saisie, interrupteur, case à cocher, liste déroulante, **image**,
  **vidéo**, séparateur et barre de menus ;
- sélection d’un outil au clic, ajout par **double-clic** ou **glisser-déposer**
  sur le canevas ;
- sélection, déplacement à la souris et redimensionnement via les propriétés ;
- nom du contrôle et événements prédéfinis ;
- **image à l’intérieur d’un bouton** : chemin d’asset + libellé ;
- grille de propriétés à la Visual Studio : catégories repliables, filtre insensible à la casse, tri Catégories / A→Z, ligne active et volet de description ;
- édition du texte, du chemin d’asset, de la position et de la taille ;
- suppression d’un contrôle ;
- enregistrement du modèle et génération du code PHP.

La fenêtre du concepteur se maximise ou passe en plein écran via les boutons
de la barre de titre (ou **F11**). Le concepteur écrit un jeu de fichiers par
formulaire :

```
.cyonima/forms/main-form.form.json   modèle du formulaire
src/Forms/MainFormBase.php           classe générée (propriétés + événements)
src/Forms/MainForm.php               sous-classe utilisateur (actions)
```

Les images et vidéos utilisent un chemin d’asset relatif au projet
(`assets/logo.png`, `assets/intro.mp4`). Le bouton **Choisir un fichier**
ouvre un sélecteur des assets du projet ; **Parcourir le système…** ouvre le
sélecteur natif pour un fichier extérieur. La lecture vidéo dépend des plugins
GStreamer disponibles sur le système.

### Éditeur de scènes de jeu

La vue **Éditeur de scènes** (icône manette de la barre d’activité, ou menu
**Affichage**) compose des niveaux 2D pour `Cyonima\Game` :

- canevas à taille et couleur de fond réglables, **zoom 50–150 %**, grille
  visuelle et magnétisme 16 px ;
- liste des scènes avec **miniatures**, aperçu au survol et navigation
  clavier ↑↓ ;
- entités **sprite**, **rectangle**, **texte** et **tilemap**, avec palette
  d’ajout illustrée ;
- sélection au clic, déplacement à la souris ou aux flèches (`Maj` ×10) ;
- sélection multiple, alignement (gauche, centre, droite, haut, milieu, bas)
  et distribution horizontale/verticale ;
- visibilité et verrouillage des entités ;
- ordre des calques : devant, derrière, premier plan, arrière-plan ;
- **tilemaps multi-calques** : ajout, duplication, suppression, renommage,
  réordonnancement, opacité, sélection du calque actif, visibilité et
  verrouillage par calque ;
- **peinture de tilemap** : palette `0-9`/`A-F` et canevas avec aperçu réel des
  tuiles du tileset, pinceau au clic et remplissage complet ;
- panneau de propriétés avec sections illustrées : nom, position, taille,
  texture, couleur, police, **curseur d’opacité**, tuile et colonnes de
  tileset ;
- **modèle de scène animé** : plusieurs tweens par entité (opacité, position,
  taille, couleur, rotation, police, rayon de collision), avec durée, délai,
  easing, mode `once`/`loop`/`yoyo` et réordonnancement des pistes, exportés en
  `Tween`/`ColorTween` natifs ;
- **panneau ANIMATION** : activation, propriété, départ/arrivée, durée, délai,
  courbe et mode, avec application immédiate, **duplication vers la
  sélection** et **lecture/arrêt de l’aperçu animé** dans le canevas ;
- **logique de jeu exportée** : choix du joueur, vitesse, déplacement aux
  flèches et collisions AABB avec les autres entités ;
- **sprites animés** : frames, largeur/hauteur de frame, fps et boucle,
  exportés en `Animation` natif ;
- **timeline** : liste des entités animées, durée totale, curseur temporel
  avec fenêtre 5/15/60 s pour scrubbing, et champs début/durée pour ajuster la
  piste active ;
- duplication simple (`Ctrl+D`), en ligne ou en colonne, suppression
  (`Suppr`), annulation/rétablissement ;
- sauvegarde dans `scenes/<slug>.scene.json` ;
- export d’un fichier PHP exécutable dans `scenes/<slug>.php`, ouvrable puis
  compilable en binaire natif.

Le JSON est la source de vérité ; le PHP exporté est un point de départ que
vous pouvez enrichir (entrées, collisions, animations).

### Session et récupération

L’IDE sauvegarde automatiquement l’état de travail dans le projet :

```
.cyonima/session.json          onglets ouverts, onglet actif, curseurs
.cyonima/recovery/*.json       contenu non enregistré des fichiers modifiés
```

- autosave toutes les 3 secondes des buffers modifiés ;
- restauration des onglets et du curseur au démarrage ;
- proposition silencieuse de récupération après un arrêt brutal : les fichiers
  concernés sont rouverts avec leur contenu non enregistré ;
- purge automatique des sauvegardes de plus de 7 jours ;
- commandes **Fichier → Effacer les sauvegardes de récupération** et
  **Effacer la session d’édition**.

Les écritures sont atomiques (fichier temporaire puis `rename`), pour éviter un
JSON tronqué si le processus est interrompu.

### Confiance des projets

Un projet ouvert n’est pas exécuté automatiquement. Les actions qui lancent du
code ou des outils externes (exécution, compilation, débogage, export,
formatage, analyse) sont bloquées tant que le dossier n’est pas approuvé :

- **Fichier → Faire confiance à ce dossier** ;
- **Fichier → Révoquer la confiance du projet**.

La liste est stockée dans `$XDG_CONFIG_HOME/cyonima/trusted-projects.json`.
`php -l` reste autorisé car il ne fait qu’analyser la syntaxe.

### Préférences

La fenêtre **Édition → Préférences…** règle le comportement global :

- largeur des tabulations (2 à 8) ;
- autosave activé/désactivé et intervalle (2 à 60 s) ;
- restauration de la session au démarrage ;
- avis de récupération après arrêt brutal ;
- nombre de projets récents (5 à 50).

Les préférences sont stockées dans
`$XDG_CONFIG_HOME/cyonima/preferences.json` (ou `CYONIMA_CONFIG_DIR`).

### Configurations d’exécution

Chaque projet peut définir plusieurs configurations dans
`.cyonima/run.json` et choisir la configuration active :

- type **PHP interprété** ou **natif (ELF)** ;
- fichier d’entrée, arguments, répertoire de travail ;
- variables d’environnement (`APP_ENV=dev; DEBUG=1`) ;
- modules natifs (`sqlite`, `math`, `gl`, etc.) ;
- packaging éventuel (`none`, `appimage`, `flatpak`).

Commandes : **Exécuter → Exécuter la configuration active**,
**Compiler la configuration active**, **Configurer les exécutions…**.
L’exécution utilise le terminal intégré, avec le répertoire et les variables
demandés.

### Navigation LSP et outils PHP

Quand un serveur LSP est configuré via `CYONIMA_LSP`, l’éditeur expose :

- **F12** : aller à la définition ;
- **Maj+F12** : références du symbole ;
- **F2** : renommer le symbole sur tout le projet ;
- **Ctrl+.** : code actions LSP ;
- **Ctrl+Alt+L** : formater la sélection avec `textDocument/rangeFormatting` ;
- **Ctrl+I** : documentation du symbole (`hover`) ;
- **Ctrl+Maj+Espace** : aide à la signature ;
- **Ctrl+Maj+O** : symboles du document.

Les positions LSP sont converties en **UTF-16** (avec gestion des paires de
substitution), ce qui couvre les caractères accentués et les emojis.

Les code actions qui portent un `Command` sont exécutées via
`workspace/executeCommand` ; si la commande renvoie un `WorkspaceEdit`, il est
appliqué comme un renommage. Les modifications LSP sont appliquées aux buffers
ouverts en mode modifié et écrites au prochain enregistrement. Le client envoie
aussi `didChange` (avec debounce) pour garder les positions à jour.

Le menu **Outils** ajoute :

- vérification de syntaxe avec `php -l` ;
- formatage avec **Pint** ou **php-cs-fixer** détectés dans `vendor/bin` ou le
  `PATH` ;
- analyse du projet avec **PHPStan** ou **Psalm**.

Les processus tournent hors de la boucle GTK et leur sortie s’affiche dans le
panneau **Sortie**.

![Sélecteur d'assets](docs/screenshot-asset-picker.png)

Chaque contrôle nommé devient une propriété publique de la classe de base :

```php
use App\Forms\MainForm;

$form = (new MainForm())->build();
$window->content($form);
```

Les événements sélectionnés appellent des méthodes dans la sous-classe
utilisateur, qui n’est créée qu’une fois :

```php
protected function onBtnValiderClick(): void
{
    // action exécutée au clic sur btnValider
}
```

`MainFormBase` est regénérée à chaque sauvegarde ; `MainForm.php` conserve les
actions écrites par le développeur.

Pour un bouton avec image, la propriété **Image du bouton** accepte un chemin
d’asset. Le PHP généré compose alors le contenu du bouton :

```php
$this->btnValider = (new Button())
    ->child((new Box(Orientation::HORIZONTAL, 6))->append(
        (new Image(dirname(__DIR__, 2) . '/assets/icon.svg'))->sizeRequest(20, 20),
        (new Label('Valider')),
    ))
    ->sizeRequest(160, 40);
```

## Exemple : UI native + handler PHP

```php
use Cyonima\Runtime\Application;
use Cyonima\UI\{Box, Button, Label};

$app = new Application('com.example.counter');
$count = 0;

$label = new Label('0');
$button = (new Button('Incrémenter'))->onClicked(function () use (&$count, $label) {
    $count++;
    $label->text((string) $count);
});

$window = $app->window('Démo', 420, 220);
$window->setChild(new Box(spacing: 12)->append($label, $button))->present();
$app->run();   // retourne à la fermeture de la dernière fenêtre
```

## Exemple : asynchrone sans figer l'UI

```php
use Cyonima\Runtime\{Async, Process};

$button->onClicked(function () use ($status) {
    $status->text('Tâche en cours…');

    // Sous-processus : le calcul ne bloque pas la boucle GTK.
    $result = Async::await(Process::php('usleep(900000); echo "OK";'));

    $status->text('Terminé : ' . $result->output());
});
```

Deux niveaux : **fibres coopératives** pour l'I/O et les séquences,
**sous-processus** pour le CPU. Détail dans [`docs/runtime.md`](docs/runtime.md).

## Exemple : fenêtre libadwaita

```php
use Cyonima\Runtime\AdwApplication;
use Cyonima\UI\{ActionRow, Clamp, PreferencesGroup, PreferencesPage, SwitchRow};

$app = new AdwApplication('com.example.reglages');
$page = (new PreferencesPage('Réglages', 'Construit depuis PHP'))
    ->add((new PreferencesGroup('Apparence'))
        ->add(new SwitchRow('Mode compact', 'Réduit les marges')));

$window = $app->window('Cyonima', 'libadwaita · GTK4 · PHP');
$window->content(new Clamp($page, 560))->present();
$app->run();
```

## Architecture

```
app PHP  →  Cyonima\UI         façade typée, écrite à la main
         →  Cyonima\Gtk\Raw    bindings générés depuis les .typelib
         →  FFI                un seul cdef, un seul dlopen
         →  GTK4 · Adw · GtkSourceView · VTE

runtime  →  Loop (un tick GLib)  →  Scheduler (fibres)
                                 →  Process (sous-processus)
                                 →  Errors (report unique)
```

Le typelib est la source de vérité des bindings : une méthode absente de l'API
fait échouer la génération, et un test différentiel contre PyGObject vérifie
l'interprétation.

## Exemple : mini IDE

`examples/ide.php` assemble : navigateur de projet (`FileBrowser`), éditeur
GtkSourceView avec ouverture/sauvegarde réelles, terminal VTE, exécution du
fichier courant, et client LSP optionnel (`CYONIMA_LSP`).

Avec un serveur LSP, `Ctrl+Espace` ouvre le popover de complétion ; les flèches
naviguent, `Entrée` insère, `Échap` ferme. Sans serveur, le reste de l'IDE
fonctionne normalement.

## Débogage Xdebug

L'IDE écoute sur `127.0.0.1:9003` (`CYONIMA_XDEBUG_PORT` pour changer). Avec
Xdebug installé :

```bash
XDEBUG_MODE=debug XDEBUG_SESSION=1 php chemin/script.php
```

Cliquer « Déboguer » dans l'IDE : la session se connecte, un point d'arrêt est
posé sur le fichier courant, et chaque pause ouvre le fichier à la bonne ligne.
Pas-à-pas (`step_into`/`step_over`/`step_out`), reprise et arrêt sont pilotés
par le protocole DBGp.

```php
use Cyonima\Runtime\AdwApplication;
use Cyonima\UI\{CodeEditor, Paned, ScrolledWindow, Terminal};

$app = new AdwApplication('com.example.ide');
$editor = new CodeEditor('php', $source);
$terminal = new Terminal();
$terminal->spawn(['/bin/bash']);

$window = $app->window('Éditeur', 'GtkSourceView · VTE');
$window->content(
    (new Paned())->start(new ScrolledWindow($editor))->end($terminal),
)->present();
$app->run();
```

Le bouton « Exécuter » de `examples/ide.php` écrit le contenu de l'éditeur dans
un fichier temporaire et l'envoie au shell du terminal.

## Design

Interface inspirée de Visual Studio : fenêtre de démarrage avec modèles,
barre de menus fonctionnelle (Fichier, Édition, Affichage, Exécuter, Aide),
barre d'activité, barre d'outils contextuelle (F5 exécuter, F7 compiler, F9 point d’arrêt), panneau latéral redimensionnable (explorateur arborescent avec épinglage et raccourcis clavier, recherche, git, débogage, assets, propriétés), onglets d'éditeur multiples, panneaux
liste d’erreurs à la Visual Studio (colonnes code/description/fichier/ligne, filtres sévérité/source, recherche), Sortie et Diff, terminal et barre de statut bleue.
IntelliSense intégré (suggestions PHP sans serveur, ou LSP si configuré) avec
filtrage de la liste pendant la frappe.
La recherche projet utilise un index mémoire incrémental, exclut les
dépendances et ouvre un résultat à la ligne exacte ; elle gère casse, mot
entier, expressions régulières et remplacement global. Les onglets se
réorganisent par glisser-déposer. Le panneau Git couvre les branches, le
merge, les conflits (`Mien`/`Leur`), le fetch/pull/push et le suivi
`↑ahead ↓behind`. `Ctrl+P` ouvre la navigation rapide par nom
de fichier avec filtrage flou ; `Ctrl+Shift+P` ouvre la palette de commandes
de l'IDE ; `Ctrl+T` recherche classes, fonctions et méthodes du projet.
`Ctrl+F`/`Ctrl+H` ouvrent la recherche et le remplacement dans l'éditeur.
`Ctrl+Shift+V` affiche l'aperçu Markdown natif des fichiers `.md`.
Détail dans [`docs/design.md`](docs/design.md).

![Aperçu de l'IDE](docs/screenshot-ide.png)

## Extensions PHP natives

Les runtimes embarqués intègrent un premier pack réseau/Linux :

| Extension | AppImage | Flatpak |
|---|---|---|
| `ssh2` + `libssh2` | ✅ | ✅ |
| `openssl` | ✅ | ✅ |
| `sockets` | ✅ | ✅ |
| `pcntl` | ✅ | ✅ |
| `posix` | ✅ | ✅ |
| `curl` | ✅ | ✅ |
| `intl` | ✅ | ✅ |
| `pdo_sqlite` / `sqlite3` | ✅ | ✅ |
| `zip` | ✅ | ✅ |
| `gd` (PNG/JPEG/WebP) | ✅ | ✅ |
| `ctype` | ✅ | ✅ |

Les applications exportées depuis l’IDE héritent du même pack PHP, y compris
dans les AppImages et les Flatpaks de projet. Les extensions sont donc
disponibles sans installation système.

Exemple :

```php
$connection = ssh2_connect('serveur.example', 22);
ssh2_auth_password($connection, 'user', 'secret');
```

Le pack réseau/Linux est désormais complet pour ce premier périmètre.

## Calculs avancés (mode interprété)

Cyonima charge automatiquement `vendor/autoload.php` lorsqu’il existe. Les
projets interprétés peuvent donc utiliser Composer, notamment **MathPHP** pour
les statistiques, les probabilités, les matrices et l’analyse numérique :

```bash
composer require markrogoyski/math-php
```

```php
use MathPHP\Statistics\Average;
use MathPHP\LinearAlgebra\MatrixFactory;

echo Average::mean([12, 15, 11, 18]);        // 14
echo Average::median([12, 15, 11, 18]);

$matrix = MatrixFactory::create([[1, 2], [3, 4]]);
echo $matrix->det();                         // -2
echo $matrix->trace();                       // 5
```

MathPHP n’est **pas** compilable par le pipeline natif : il reste réservé au
mode interprété. Pour les applications compilées, utiliser les préludes natifs
`Cyonima\Math\Finance`, `Decimal`, `Money`, `FinancialDate` et `DayCount`.
Exécuter `composer install` avant de construire un paquet afin que `vendor/`
soit inclus.

### Data science

La pile interprétée inclut aussi **Rubix ML** (machine learning) et
**phibble/phplyr** (DataFrames façon R/dplyr) :

```php
use Phibble\DataFrame;
use function Phplyr\{mean, n, phplyr};
use Rubix\ML\Classifiers\KNearestNeighbors;
use Rubix\ML\Datasets\Labeled;

$frame = DataFrame::fromRows([
    ['species' => 'Adelie', 'mass' => 3700.0],
    ['species' => 'Gentoo', 'mass' => 5000.0],
]);

echo phplyr($frame)
    ->groupBy('species')
    ->summarize(total: n(), average: mean('mass'))
    ->get();

$dataset = new Labeled([[1.0, 2.0], [2.0, 3.0]], ['a', 'b']);
$estimator = new KNearestNeighbors(1);
$estimator->train($dataset);
echo implode(', ', $estimator->predict($dataset));
```

Prérequis : `ext-mbstring` et `ext-pdo` pour phibble/phplyr. L’AppImage active
désormais `mbstring` (avec oniguruma) ; le Flatpak l’avait déjà. Ces
bibliothèques restent réservées au mode interprété et ne sont pas compilables
par le pipeline natif.

## Compilateur natif

Cyonima ajoute une chaîne de compilation native à côté du runtime interprété.
Elle vise un **sous-ensemble PHP strict** et couvre deux cibles :

```text
.form.json → FormDocument → C11 GTK4 → ELF
fichier PHP → Lexer → Parser → AST → IR → C11 → ELF
```

Le code C généré n’utilise ni PHP ni FFI. Pour un formulaire, il appelle
directement GTK4 et transforme les événements en handlers C typés. Pour un
fichier PHP, il produit un binaire autonome avec un runtime natif structuré
(`runtime/native/cyonima_runtime.h`) : allocation centralisée, racines par
fonction et GC mark-sweep aux retours de boucle.

```bash
# Formulaire : code C seul, puis binaire GTK4
bin/cyonima-compile --project=./mon-projet --form=main-form --emit=c
bin/cyonima-compile --project=./mon-projet --form=main-form --emit=elf

# PHP : binaire autonome
bin/cyonima-compile --project=./mon-projet --php=src/programme.php --emit=elf

# Application GTK4 native (ui_*)
bin/cyonima-compile --project=./mon-projet --php=examples/native-ui.php --emit=elf

# Projet multi-fichiers avec namespaces
bin/cyonima-compile --project=./mon-projet \
  --php=src/main.php --sources=src/Models --sources=src/Services --emit=elf

# Empaquetage direct d’un projet compilé
bin/cyonima-compile --project=./mon-projet --php=src/main.php --package=appimage
bin/cyonima-compile --project=./mon-projet --php=src/main.php --package=flatpak
```

Un projet peut déclarer ses sources dans `.cyonima/compiler.json` :

```json
{
  "autoload": true,
  "sources": ["src/Contracts", "src/Models", "src/Services"]
}
```

Les fichiers non-entry doivent contenir uniquement des déclarations. Voir
`examples/native-namespaces/`.

Le sous-ensemble 0.3 ajoute : namespaces avec accolades, `use const`/groupé,
autoload PSR-4 statique, constantes globales/classe/interface et expressions
constantes, `static::`/`parent::` statique, visibilité des propriétés,
indexation et tableaux imbriqués, scalaires nullables (`?int`, `?float`,
`?bool`), éléments `array<?T>`, `??`, `match` sans `default`, `isset` multiple,
`++`/`--`, affectations combinées, valeurs par défaut de propriétés,
`instanceof`, `clone`, classes/méthodes `final`, callables avec tableaux,
interpolation complexe, `require`/`include` statiques et `Throwable`.

`"autoload": true` lit `composer.json` (PSR-4, autoload-dev, classmap) et
ajoute les sources découvertes à la compilation ; `vendor` n’est pas scanné.
Les `require`/`include` à chemin littéral sont résolus à la compilation.

Le JSON est natif :

```php
echo json_encode(['a' => 1, 'b' => 2]);

$table = json_decode_map_int('{"a": 1, "b": 2}');
$list = json_decode_array_string('["a", "b"]');
```

`json_encode` est dispatché à la compilation (scalaires, tableaux/tables de
scalaires, structures imbriquées et éléments nullables). Le décodage est typé
via `json_decode_int`, `json_decode_array_*`, `json_decode_map_*`,
`json_decode_array_array_*` et `json_decode_map_array_*`. Voir
`examples/native-json.php`.

Une console native est fournie :

```php
use Cyonima\Console\Application;
use Cyonima\Console\Command;
use Cyonima\Console\Input;
use Cyonima\Console\Output;

final class GreetCommand extends Command {
    protected function configure(): void {
        $this->setName('greet');
        $this->addArgument('name', true, 'Nom');
    }

    public function run(Input $input, Output $output): int {
        $output->writeln('Hello ' . $input->argument('name', 'world'));
        return 0;
    }
}

$app = new Application('demo', '1.0.0');
$app->add(new GreetCommand());

return $app->run(cli_args());
```

Commandes intégrées : `list`, `help`, `--version`. Voir
`examples/native-console.php`.

La couche base de données encapsule SQLite :

```php
use Cyonima\Database\Connection;
use Cyonima\Database\Repository;

final class UserRepository extends Repository {
    public function __construct(Connection $connection) {
        parent::__construct($connection, 'users');
    }

    public function find(int $id): ?User {
        $row = $this->row('SELECT id, name FROM users WHERE id = ' . strval($id));

        if (count($row) === 0) {
            return null;
        }

        return new User(intval($row['id']), $row['name']);
    }
}
```

`Migrator` exécute des migrations transactionnelles, `Connection::quote()`
échappe les valeurs. Voir `examples/native-database.php`.

`Database::open()` ouvre `data/app.sqlite`, et
`Database::migrateDirectory($db, 'migrations')` applique les fichiers SQL d’un
dossier. Les commandes `cyonima db:status`, `db:migrate` et `db:rollback`
utilisent le même format depuis un terminal ; un rollback optionnel se place
dans `migrations/down/<même-nom>.sql`. Voir `docs/compiler.md`.

L’ORM léger ajoute des entités et une table gateway :

```php
final class Todo extends Entity
{
    public string $title;
    public bool $done;

    public function __construct(string $title, bool $done) {
        parent::__construct();
        $this->title = $title;
        $this->done = $done;
    }

    public function table(): string { return 'todos'; }

    /** @return array<string,string> */
    public function values(): array { /* colonnes → valeurs */ }

    /** @param array<string,string> $row */
    public function hydrate(array $row): void { /* row → objet */ }
}

$todo = new Todo('Compiler l’ORM', false);
$todo->save($db);
$todo->done = true;
$todo->save($db);
$todo->delete($db);
```

`Repository::store()` fournit `find`, `findWhere`, `ids`, `count`, `insert`,
`update`, `delete`, `belongsTo` et `hasMany`. `Connection::transaction(function
(): void { ... })` encapsule `BEGIN`/`COMMIT`/`ROLLBACK`. Le mapping reste
explicite, sans réflexion. Voir `examples/native-orm.php`.

Les relations restent explicites et typées dans le repository :

```php
$owner = $todos->belongsTo('users', $todo->userId)->row();
$ids = $todos->hasMany('todos', 'user_id', $user->id)->ids();
```

`BelongsTo` expose `row()`, `exists()`, `id()` ; `HasMany` expose `ids()`,
`count()`, `exists()` et `statement()`. Voir `examples/native-relations.php`.

Eager loading simple :

```php
$owners = $users->findMany($userIds);
$byId = [];

while ($owners->step() === 1) {
    $row = $owners->row();
    $user = new User('');
    $user->hydrate($row);
    $byId[strval($user->id)] = $user;
}

$owners->finalize();
```

`findMany`, `whereIn` et `HasMany::statement()` exécutent une seule requête
préparée pour N identifiants. Voir `examples/native-eager.php`.

Query builder :

```php
$statement = $users->query()
    ->whereString('name', 'LIKE', 'A%')
    ->orderBy('id', false)
    ->limit(10)
    ->get();

while ($statement->step() === 1) {
    $row = $statement->row();
}

$statement->finalize();
```

Voir `examples/native-query-builder.php`.

Jointures typées :

```php
$statement = $users->query()
    ->join('tasks', 'tasks.user_id', 'users.id')
    ->selectAs('users.name', 'user_name')
    ->selectAs('tasks.title', 'task_title')
    ->get();
```

`join` et `leftJoin` acceptent des références qualifiées (`table.colonne`) ;
`selectAs` évite les collisions de row maps. Voir `examples/native-joins.php`.

Les requêtes préparées sont disponibles :

```php
$insert = $db->prepare('INSERT INTO users (name) VALUES (?)');
$insert->bindString(1, "O'Reilly");
$insert->execute();
$insert->finalize();

$select = $db->prepare('SELECT * FROM users WHERE id = ?');
$select->bindInt(1, 1);

if ($select->step() === 1) {
    $row = $select->row();
}
```

`Statement` fournit `bind*`, `step`, `execute`, `reset`, `finalize`,
`column*`, `row` et `error`. Voir `examples/native-prepared.php`.

Les helpers ORM (`Table`, `Repository`, `BelongsTo`, `HasMany`) utilisent
désormais ces requêtes préparées pour toutes les valeurs ; `quote()` reste
disponible pour le SQL personnalisé.

La validation typée fournit des règles réutilisables :

```php
$validator = new Validator();
$validator->add('name', new Required());
$validator->add('name', new MinLength(3));
$validator->add('email', new Email());

$errors = $validator->validate($input);
```

`validateOrFail()` lève `ValidationException`, qui expose `getErrors()`.
Voir `examples/native-validation.php`.

Le sous-ensemble PHP actuel couvre les types scalaires, variables, fonctions
typées, `if`/`elseif`/`else`, `while`, `for`, `foreach`, `switch`, `match`,
`isset`, les exceptions typées avec hiérarchie `Exception`, `catch` multiple et
`finally`, les classes et objets
(`class`, propriétés, `new`, `$this`, méthodes), l’héritage avec dispatch
dynamique, la covariance des retours, les interfaces avec héritage multiple,
les classes abstraites, `parent::`, les membres
`static` (`Classe::méthode()`, `Classe::$propriété`, `self::`), les objets en
paramètres/retours/propriétés, les closures et arrow functions avec capture
par référence `use (&$x)`, les callables typés avec objets
(`callable(Todo):string`), les tableaux
indexés homogènes, les tables associatives `string => valeur`, les collections
d’objets `array<Classe>` / `array<string,Classe>`, les types nullables
`?string`, `?Classe`, `?Interface`, `?callable`, les namespaces, les imports et
la compilation multi-fichiers, l’encodage JSON et le décodage JSON typé, la
console native `Cyonima\Console` (commandes, arguments, options, aide), la
couche `Cyonima\Database` (connexion SQLite, repositories, migrations,
requêtes préparées), l’ORM
léger (`Entity`, `Table`, relations `BelongsTo`/`HasMany`, eager loading
simple, query builder, jointures typées, transactions), la
validation typée `Cyonima\Validation`, les templates `.ui` compilés vers GTK,
les fragments et includes, les listes GTK (`StringList`, `ObjectList`,
`DropDown`, `ListBox`, `ListView`), les menus popover (`MenuButton`,
`Popover`) et la
barre de menus native (`Menu`, `MenuBar`) avec items cochables, radio,
icônes, accélérateurs et états dynamiques, les raccourcis clavier, le binding
bidirectionnel widget ↔ état et les notifications de `StringList`,
les signatures annotées via PHPDoc avec
copie à l’appel, l’interpolation
de chaînes, `echo`, les opérateurs usuels, les natives `strlen`, `intval`,
`floatval`, `strval`, `abs`, `count`, le prélude financier
`Cyonima\Math\Finance`, le prélude système `Cyonima\Ops` et les modules natifs
SQLite, fichiers, mathématiques, TA-Lib, Ops, libcurl et libssh2.

L’analyse vérifie les types, l’affectation définie sur tous les chemins et les
retours exhaustifs. Les clés associatives entières, `static::`, `parent::`
statique, les méthodes statiques abstraites ou d’interface, l’héritage multiple
de classes, la contravariance des paramètres et les tableaux imbriqués restent
refusés explicitement avec un numéro de ligne.

Une couche UI native expose `ui_init`, `ui_window`, `ui_box`,
`ui_label`, `ui_button`, `ui_entry`, `ui_check_button`, `ui_progress_bar`,
`ui_separator`, `ui_image`, `ui_scrolled`, `ui_string_list`, `ui_drop_down`,
`ui_list_box`, `ui_set_name`, `ui_set_size`, `ui_add_class`, `ui_add_css`,
`ui_append`, `ui_on_click`, `ui_after`, `ui_run`, etc. Les callbacks acceptent
des noms de fonctions ou des closures.

La façade objet `Application` / `Widget` / `Window` / `Box` / `Label` /
`Button` / `Entry` / `CheckButton` / `ProgressBar` / `Separator` / `Popover` /
`MenuButton` / `Menu` / `MenuBar` / `Image` / `ScrolledWindow` /
`StringList` / `ObjectList` / `DropDown` / `ListBox` / `ListView` / `Binding`
est injectée automatiquement dès qu’un programme instancie l’une de ces
classes.
`Application` doit être créée avant tout widget GTK :

```php
$app = new Application('com.cyonima.demo');
$app->loadCss('.title { font-weight: bold; } .primary { background: #238636; }');

$label->addClass('title');
$button->onClicked(fn () => $label->setText('Cliqué !'));

$check = new CheckButton('Activer', true);
$progress = new ProgressBar();
$progress->setFraction(0.5);
$check->onToggled(fn (bool $active) => $progress->setFraction(0.75));

$logo = new Image('assets/logo.png');
$logo->setName('logo');
$logo->setSize(48, 48);
$scrolled = new ScrolledWindow();
$scrolled->setSize(-1, 160);

$model = new StringList(['Tous', 'Ouverts', 'Fermés']);
$drop = new DropDown($model, 0);
$drop->onChanged(function (int $index) use ($label): void {
    $label->setText('filtre ' . strval($index));
});

$list = new ListBox();
$list->append(new Label('Premier'));
$list->append(new Label('Second'));
$list->onRowActivated(function (int $index) use ($label): void {
    $label->setText('ligne ' . strval($index));
});

$objects = new ObjectList($todos); // Todo implements Listable
$typedDrop = DropDown::fromObjects($objects, 0);
$selected = $typedDrop->selectedObject();
$list->appendObjects($objects);

$viewModel = new StringList(['Premier', 'Deuxième']);
$view = new ListView($viewModel, 0);
$view->onActivated(function (int $index): void {
    echo 'ligne ', $index, "\n";
});
$viewModel->append('Troisième');

$menu = new MenuButton('Actions');
$popover = new Popover();
$content = new Box(true, 4);
$content->append(new Button('Ouvrir'));
$popover->setChild($content);
$menu->setPopover($popover);

$fileMenu = new Menu();
$fileMenu->addItem('Ouvrir', fn () => $label->setText('Ouvert'));
$fileMenu->addStyledItem('Nouveau', '<Control>n', 'document-new', fn () => $label->setText('Nouveau'));
$fileMenu->addSeparator();
$fileMenu->addItem('Quitter', fn () => $app->quit());
$fileMenu->addCheckItem('Compact', false, '', '', fn (bool $checked) => $label->setText('compact'));
$fileMenu->addRadioItem('align', 'Gauche', 'left', true, '', '', fn (string $value) => $label->setText($value));
$fileMenu->setEnabled(1, false);
$bar = new MenuBar();
$bar->add('Fichier', $fileMenu);

$window->shortcut('<Control>q', fn () => $app->quit());
$window->shortcut('F5', fn () => $label->setText('Rafraîchi'));

$name = 'Cyonima';
$entry = new Entry('Nom');
$binding = Binding::entry(
    $entry,
    function () use (&$name): string { return $name; },
    function (string $value) use (&$name): void { $name = $value; }
);

$name = 'Autre';
$binding->refresh();

$model->onChanged(function (): void {
    echo "modèle modifié\n";
});
$model->onIndexChanged(function (int $position): void {
    echo 'position ', $position, "\n";
});
```

`Binding` relie `Entry`, `Label`, `CheckButton`, `DropDown`, `ListBox` et
`ListView` à un état applicatif. Le widget met à jour l’état immédiatement ;
`refresh()` propage l’état vers le widget. Les bindings de listes s’abonnent
aussi aux changements du `StringList`.

`Listable` impose `listLabel(): string`. `DropDown::fromObjects()` et
`ListBox::appendObjects()` branchent directement un modèle métier.
`MenuButton` et `Popover` composent des menus à partir de widgets ordinaires ;
`Menu` et `MenuBar` produisent une barre native `GMenu`/`GAction`.
```

`Widget` fournit `setVisible`, `setName`, `setSize`, `addClass`,
`setTooltip` et `setSensitive`. `Entry` ajoute `setText` et `activate`.
`Application::loadCss(string)` charge une feuille CSS globale. Le registre de
widgets est dynamique : la limite de 256 a disparu.
Voir `examples/native-ui-object.php` et `examples/native-widgets.php`.

Les templates `.ui` sont compilés en classes `Cyonima\Templates\<Nom>` :

```html
@params(array<App\Todo> $todos, string $title, float $progress, callable():void $onAdd, callable(bool):void $onToggle)

<window title="{{ $title }}" width="440" height="520" id="task-window" class="task-window">
    <style>
        #task-window { background: #101418; color: #e6edf3; }
        .task-panel { padding: 16px; }
        .title { font-weight: bold; }
    </style>
    <box vertical="true" spacing="10" id="task-panel" class="task-panel">
        <label text="{{ $title }}" class="title" />
        <progress-bar fraction="{{ $progress }}" />
        <separator />
        <scrolled height="220" spacing="6">
            @foreach ($todos as $todo)
                <check-button
                    label="{{ $todo->title }}"
                    active="{{ $todo->done }}"
                    on-toggled="{{ $onToggle }}"
                />
            @endforeach
        </scrolled>
        <image src="assets/logo.png" width="32" height="32" />
        <button text="Ajouter" on-click="{{ $onAdd }}" class="primary" />
    </box>
</window>
```

```php
$application = new Application('com.cyonima.templates.demo');
$window = TodoList::build($todos, 'Tâches', 0.66, $onAdd, $onToggle);
$window->present();
$application->run();
```

Les balises `check-button`, `progress-bar`, `separator`, `image`, `scrolled`,
`drop-down`, `list-box` et `style` rejoignent `window`, `box`, `label`,
`button` et `entry`. Les attributs `id`, `class`, `tooltip` et `sensitive`
sont disponibles partout. `on-toggled` peut recevoir un `bool`,
`on-activate` une `string`, `on-change` un `int` ou une `string`,
`on-row-activated` un `int`.

```html
<drop-down options="Tous,Ouverts,Fermés" selected="0" on-change="{{ $onSelect }}" />

<list-box selection="single" on-row-activated="{{ $onSelect }}">
    @foreach ($options as $option)
        <label>{{ $option }}</label>
    @endforeach
</list-box>
```

`DropDown` accepte `options` (liste statique ou `array<string>`), `model`
(`StringList`) ou `items` (`ObjectList`). Voir `examples/native-lists.php`.

```html
<drop-down items="{{ $objects }}" selected="0" on-change="{{ $onSelect }}" />
<list-box items="{{ $objects }}" selection="single" on-row-activated="{{ $onSelect }}" />
<list-view options="{{ $options }}" selected="0" on-activate="{{ $onActivate }}" />
```

`ObjectList` regroupe des objets `Listable` ; le libellé vient de
`listLabel()`. Voir `examples/native-typed-lists.php`.

Un menu popover se déclare comme un bouton avec du contenu :

```html
<menu-button label="Fichier">
    <button text="Ouvrir" on-click="{{ $onOpen }}" />
    <separator />
    <button text="Quitter" on-click="{{ $onQuit }}" />
</menu-button>
```

Le contenu est enveloppé automatiquement dans un `Popover` et une `Box`.
Voir `examples/native-menu.php`.

Une barre de menus native se déclare avec `<menu-bar>` :

```html
<menu-bar>
    <menu label="Fichier">
        <item label="Ouvrir" accel="<Control>o" icon="document-open" on-click="{{ $onOpen }}" />
        <separator />
        <item label="Quitter" accel="<Control>q" on-click="{{ $onQuit }}" />
    </menu>
    <menu label="Affichage">
        <item label="Mode compact" checkable="true" checked="false" on-toggle="{{ $onToggle }}" />
        <separator />
        <item label="Gauche" radio="align" value="left" checked="true" on-select="{{ $onAlign }}" />
        <item label="Centre" radio="align" value="center" on-select="{{ $onAlign }}" />
        <item label="Ouvrir" enabled="{{ $menuEnabled }}" on-click="{{ $onOpen }}" />
    </menu>
    <menu label="Aide">
        <menu label="Plus">
            <item label="À propos" icon="help-about" on-click="{{ $onAbout }}" />
        </menu>
    </menu>
</menu-bar>
```

`accel` affiche un accélérateur, `icon` accepte un nom d’icône thème,
`checkable` / `checked` / `on-toggle` créent un élément cochable,
`radio` / `value` / `on-select` un groupe radio, et `enabled` active ou
désactive une entrée.

Voir `examples/native-menubar.php`.

Les raccourcis clavier se déclarent au niveau fenêtre :

```html
<window title="Raccourcis" width="420" height="320">
    <shortcut key="<Control>o" on-activate="{{ $onOpen }}" />
    <shortcut key="<Control>q" on-activate="{{ $onQuit }}" />
    <box>...</box>
</window>
```

`key` utilise la syntaxe GTK (`<Control>q`, `F5`). Voir
`examples/native-shortcuts.php`.

Un `.ui` sans `<window>` est un **fragment** qui retourne une `Box` :

```html
@params(App\Todo $todo, callable(bool):void $toggle)

<box vertical="false" spacing="8" class="task-row">
    <check-button label="{{ $todo->title }}" active="{{ $todo->done }}" on-toggled="{{ $toggle }}" />
    <label class="status">{{ $todo->status }}</label>
</box>
```

Il s’inclut par nom de paramètre :

```html
@foreach ($todos as $todo)
    <include file="partials/todo-row.ui" todo="{{ $todo }}" toggle="{{ $onToggle }}" />
@endforeach
```

Les paramètres typés objets, tableaux et callables exigent
`{{ expression }}` ; les scalaires acceptent aussi un littéral. Voir
`examples/partials/todo-row.ui`.

Aucun moteur de template n’est embarqué : les balises et directives sont
traduites en code PHP puis en C. Voir `examples/native-templates.php`.

Les erreurs indiquent le fichier et la ligne du template :

```text
templates/page.ui : template ligne 12 : balise inconnue <frame>
```

Un template peut aussi insérer un widget préconstruit :

```html
<widget value="{{ $entry }}" />
```

L’application complète
[`examples/native-demo`](examples/native-demo/) combine template, widgets
préconstruits, SQLite, ORM, relations, validation, menus, raccourcis et
`ListView`. Voir son `README.md`.

Les modules natifs **SQLite**, **fichiers**, **mathématiques**, **TA-Lib**,
**Ops**, **audio**, **manettes**, **OpenGL**, **libcurl** et **libssh2** sont
disponibles dans le code compilé. Le prélude
`Cyonima\Math\Finance` couvre les calculs de prêt, de rendement et de flux
actualisés :

```php
use Cyonima\Math\Finance;

$rate = 0.035 / 12.0;
$payment = Finance::pmt($rate, 360, 265000.0);
echo $payment;                                  // -1189.97
echo Finance::totalInterest($rate, 360, 265000.0);

$flows = [-1000.0, 300.0, 400.0, 500.0];
echo Finance::npv(0.10, $flows);
echo Finance::irr($flows);
```

Les montants exacts passent par `Decimal` et `Money`, sans `float` :

```php
use Cyonima\Math\Decimal;
use Cyonima\Math\Money;

$total = Money::of('19.99', 'EUR', 2)->multiply(Decimal::fromInt(3), 2);
echo $total->format();                        // 59.97 EUR
$shares = Money::of('100.00', 'EUR', 2)->allocate([2, 1, 1]);
```

Les dates financières couvrent jours ouvrés, bases de décompte et échéanciers :

```php
use Cyonima\Math\FinancialDate;
use Cyonima\Math\DayCount;
use Cyonima\Math\Schedule;

$start = FinancialDate::fromString('2024-01-31');
echo $start->addMonths(1)->toString();          // 2024-02-29
echo DayCount::actual365($start, $start->addYears(1));
$dates = Schedule::monthly($start, 12);
```

Les indicateurs techniques passent par TA-Lib (`--module=talib`) :

```php
$sma = ta_sma($close, 5);
$rsi = ta_rsi($close, 14);
$macd = ta_macd($close, 12, 26, 9);
$atr = ta_atr($high, $low, $close, 14);
```

Les sorties ne contiennent que les valeurs valides ; utilisez
`ta_sma_lookback(5)`, `ta_rsi_lookback(14)`, etc. pour les réaligner.

La gestion système distante est portée par `Cyonima\Ops` :

```php
use Cyonima\Ops\UbuntuOps;

$ops = (new UbuntuOps())
    ->setHost('192.0.2.10')
    ->setCredentials('deploy', 'secret');

$ops->openConnection();
echo $ops->installPackageWithPrivilegeNoPwd('nginx')->getStdout();
$ops->closeConnection();
```

BSD (`FreeBsdOps`, `OpenBsdOps`) et macOS (`MacOsOps`) sont également portés :
paquets `pkg`/`pkg_add`, services `service`, Homebrew, `pfctl`, `sysadminctl`.
Windows (`WindowsOps`) utilise PowerShell-over-SSH : services, utilisateurs,
fichiers, processus, journaux, réseau, pare-feu, winget/Chocolatey et AD.
Les classes `Network`, cloud, Docker, Kubernetes, bases de données et serveurs
web de la bibliothèque d’origine ne sont pas incluses. `libssh2` de
développement est requis pour compiler.

Une couche de jeu 2D native est disponible via `Cyonima\Game` :
`GtkDrawingArea` + Cairo, boucle à ~60 Hz, clavier/souris, rectangles, cercles,
lignes et texte.

```php
use Cyonima\Game\Canvas;
use Cyonima\Game\Color;
use Cyonima\Game\Game;
use Cyonima\Game\Input;
use Cyonima\Game\Vector2;

$game = new Game('com.cyonima.game', 'Mon jeu', 800, 600);
$pos = new Vector2(400.0, 300.0);

$game->onUpdate(function (float $dt) use (&$pos): void {
    if (Input::keyDown('Right')) {
        $pos->x = $pos->x + 200.0 * $dt;
    }
});

$game->onDraw(function (Canvas $canvas) use (&$pos): void {
    $canvas->clear(Color::black());
    $canvas->circle($pos->x, $pos->y, 20.0, Color::white(), true);
});

$game->run();
```

Les textures PNG/JPEG et les sprites sont disponibles via `Texture` et `Sprite`
(`Canvas::image`, `Canvas::imagePart`). L’audio passe par `Audio` (miniaudio,
WAV/MP3/FLAC) : `play`, `loop`, `music`, `stop`, volume. Les manettes passent
par `Gamepad` (libmanette, Linux) : boutons, axes, rumble, hotplug.
`Tilemap`, `Animation`, `AnimatedSprite` et `Collision` couvrent les niveaux,
les frames et les collisions AABB/cercles. `Sprite`, `Animation` et
`AnimatedSprite` acceptent une opacité (`setOpacity`), et l’opacité d’un
`AnimatedSprite` se combine à celle de son animation. `Tween::opacity()` fournit un fondu linéaire ou lissé avec boucle via
`reverse()`. `Tween::of()` interpole n’importe quelle valeur avec `easedValue()`,
`easeInValue()`, `easeOutValue()` et `valueWith('in'|'out'|'smooth')`.
`Vector2Tween::between()` anime positions et caméra. `ColorTween::between()`
interpole couleurs et alpha. `Tween::then()` chaîne plusieurs tweens sans
tableau d’objets. `pause()`, `resume()`, `repeat()` et `progress()` contrôlent
la lecture. `with()` crée un groupe parallèle de tweens. `setEasing()`, `thenEased()` et
`withEased()` choisissent la courbe par segment (`linear`, `smooth`, `in`,
`out`, `quad`, `cubic`, `quart`, `back`, `bounce`, `elastic`,
`elastic-in`). L’easing est hérité par
les segments suivants s’ils n’en définissent pas. `Easing::cubicBezier()` et
`Tween::setCurve()` appliquent une courbe personnalisée de type CSS ;
`Easing::linear()`, `ease()`, `easeIn()`, `easeOut()` et `easeInOut()`
fournissent des préréglages. `Tween::delay()` retarde le démarrage. L’**éditeur de scènes** de l’IDE
génère ces mêmes éléments en PHP prêt à compiler.

La 3D passe par `Game3D` et `Canvas3D` (GtkGLArea + OpenGL 3.3 via libepoxy) :
caméra, cubes, cubes orientés, lignes et grilles, éclairage directionnel avec
normales, avec shaders intégrés. `Node3D` fournit une hiérarchie de
transformations et `Canvas3D::cubeNode()` / `lineBetween()` dessinent aux
positions monde. `ObjModel::load()` charge un modèle OBJ et le dessine en
fil de fer ; `Canvas3D::texturedCube()` applique une texture PNG aux cubes ;
`queueCube()`/`flushCubes()` trient les cubes transparents du plus lointain au
plus proche.
`Collision3D`, `Aabb3D` et `Vector3` fournissent les tests et résolutions de
collisions 3D.

```php
use Cyonima\Game\Canvas3D;
use Cyonima\Game\Color;
use Cyonima\Game\Game3D;

$game = new Game3D('com.cyonima.game3d', 'Mon jeu 3D', 800, 600);

$game->onDraw(function (Canvas3D $canvas): void {
    $canvas->clear(new Color(0.03, 0.04, 0.07, 1.0));
    $canvas->camera(7.0, 5.0, 10.0, 0.0, 1.0, 0.0, 55.0, 0.1, 200.0);
    $canvas->grid(0.0, 8.0, 1.0, new Color(0.2, 0.25, 0.35, 1.0));
    $canvas->cube(0.0, 1.0, 0.0, 1.8, new Color(0.24, 0.86, 0.59, 1.0));
});

$game->run();
```

```bash
bin/cyonima-compile --project=./mon-projet \
  --php=examples/native-sqlite.php --emit=elf --module=sqlite
```

```php
$db = sqlite_open(':memory:');
sqlite_exec($db, 'CREATE TABLE t (id INTEGER PRIMARY KEY, name TEXT)');
sqlite_exec($db, "INSERT INTO t (name) VALUES ('alpha')");
echo sqlite_query_int($db, 'SELECT count(*) FROM t');
sqlite_close($db);
```

```php
$curl = curl_init('https://example.com');

if (curl_perform($curl)) {
    echo curl_body($curl);
} else {
    echo curl_error($curl);
}

curl_close($curl);
```

```php
$ssh = ssh2_connect('example.org', 22);

if (ssh2_auth_password($ssh, 'demo', 'secret')) {
    echo ssh2_exec($ssh, 'uname -a');
}

ssh2_disconnect($ssh);
```

Les modules sont aussi activés automatiquement dès qu’une fonction du module
est appelée. Les handles sont des `int`, `0` signale une erreur. Le C généré
lie les bibliothèques via pkg-config (`sqlite3`, `ta-lib`, `libcurl`, `libssh2`)
et utilise `libm` pour les fonctions mathématiques.

Un projet compilé peut être empaqueté directement en AppImage ou Flatpak :

```bash
bin/cyonima-compile --project=./mon-projet \
  --php=src/main.php --package=appimage

bin/cyonima-compile --project=./mon-projet \
  --php=src/main.php --package=flatpak
```

Les métadonnées viennent de `.cyonima/project.json`. L’AppImage embarque le
binaire, ses bibliothèques non système et GTK4 si nécessaire. Le Flatpak
utilise `org.gnome.Platform//49` et embarque `libssh2` lorsque le module ssh2
est utilisé. PHP n’est pas embarqué dans une application native.

Le concepteur d’interface expose aussi **Compiler en natif**. En l’absence de
GTK4 de développement, l’IDE génère le C et affiche le chemin produit.

Les constructions non supportées doivent échouer explicitement, avec repli sur
l’interpréteur. La feuille de route complète (phases 2 à 5) et les prérequis
sont détaillés dans [`docs/compiler.md`](docs/compiler.md).

## Packaging

```bash
packaging/build-portable.sh      # dist/cyonima-0.31.0-linux-x86_64.tar.gz
./dist/cyonima-0.31.0/bin/cyonima --auto
packaging/test-portable.sh       # vérifie le bundle de bout en bout
php packaging/check.php          # manifeste, desktop, icône, lanceurs
packaging/test-flatpak.sh        # vérifie le Flatpak installé
packaging/appimage/build-php.sh   # PHP embarqué (une fois)
packaging/appimage/build-appimage.sh   # AppImage PHP + GTK
packaging/test-appimage.sh        # vérifie l'AppImage
```

Voir [`packaging/README.md`](packaging/README.md) pour AppImage et Flatpak.

## Autonomie des livrables

### Cyonima-PHP-IDE

| Livrable | PHP 8 requis ? | GTK/Adw/GtkSourceView/VTE | Autonomie réelle |
|---|---|---|---|
| **Portable** `tar.gz` | **Oui**, PHP 8.3+ avec `ext-ffi` | Oui, fournis par le système | Dépend de l’environnement PHP/GTK de l’hôte |
| **AppImage** `56 Mo` | **Non** | **Embarqués** | PHP + pile GTK inclus ; glibc, pilotes GPU et X/Wayland restent ceux de l’hôte |
| **Flatpak** `com.cyonima.Ide` | **Non** | Fournis par `org.gnome.Platform//49` | Nécessite Flatpak + le runtime GNOME ; PHP 8.3.14 est compilé dans l’application |

L’AppImage a été testée avec les bibliothèques GTK système masquées : elle
démarre avec son propre PHP et sa propre pile GTK. Le bundle portable, lui,
est volontairement léger et utilise le PHP/GTK de la machine.

Pour la vidéo, les codecs dépendent de GStreamer : l’AppImage peut utiliser les
plugins de l’hôte, et le Flatpak ceux du runtime GNOME. Un format non couvert
par les codecs installés ne sera pas lisible.

### Applications créées avec Cyonima

Une application générée par l’IDE n’est **pas encore un exécutable autonome**
au sens « aucun runtime à installer ». Son `autoload.php` pointe vers Cyonima :

```php
$cyonimaHome = getenv('CYONIMA_HOME') ?: '/chemin/vers/Cyonima';
require $cyonimaHome . '/autoload.php';
```

L’utilisateur final a donc besoin, selon le mode de livraison :

- de **Cyonima** installé ;
- ou de **PHP 8.3 + GTK4 + le runtime Cyonima** ;
- ou d’un empaquetage dédié qui embarque le projet avec PHP et GTK.

Les scripts `build-portable.sh`, `build-appimage.sh` et le manifest Flatpak
empaquettent **Cyonima-PHP-IDE**.

### Exporter une application autonome depuis l’IDE

Le menu **Fichier → Exporter l’application autonome** (ou le bouton archive de
la barre de titre) construit une application autonome avec PHP, GTK, le runtime
Cyonima et le projet.

Le format dépend de l’installation de l’IDE :

| IDE utilisé | Sortie |
|---|---|
| **IDE source** | **AppImage** ou **Flatpak** (`flatpak-builder` + SDK requis) |
| **IDE AppImage installé** | **AppImage** ; **Flatpak** si `flatpak-builder`/SDK sont disponibles sur l’hôte |
| **IDE Flatpak installé** | **AppImage** (outils embarqués) ; Flatpak par projet indisponible dans le bac à sable |
| **IDE portable** | Build autonome indisponible : aucun runtime PHP/GTK n’est embarqué |

En ligne de commande :

```bash
# AppImage (environnement de développement)
packaging/appimage/build-project.sh /chemin/du/projet

# Bundle portable autonome (réutilise le runtime de l'IDE)
CYONIMA_RUNTIME_ROOT=/chemin/vers/runtime packaging/appimage/build-project-bundle.sh /chemin/du/projet
```

L’application générée contient :

- PHP embarqué ;
- GTK4, libadwaita, GtkSourceView et VTE ;
- le runtime Cyonima ;
- le projet, ses assets et ses formulaires.

L’utilisateur final n’a donc besoin ni de PHP ni de GTK. Pour le bundle :

```bash
tar -xzf mon-app-0.31.0-linux-x86_64.tar.gz
./mon-app-0.31.0/AppRun
```

Prérequis AppImage en environnement source : `packaging/appimage/build-php.sh`.
L’AppImage et le Flatpak embarquent `appimagetool`, `mksquashfs` et
`unsquashfs` : ils produisent directement une AppImage de projet. La cible
Flatpak génère un manifeste et un bundle `.flatpak` via `flatpak-builder` ; elle
nécessite le SDK GNOME et n’est pas disponible depuis le bac à sable Flatpak de
l’IDE.

Le menu **Fichier** propose les deux cibles : **Exporter l’application
(AppImage)** et **Exporter l’application (Flatpak)**.

En résumé :

| Cas | PHP 8 chez l’utilisateur final |
|---|---|
| **IDE portable** | Oui |
| **IDE AppImage** | Non |
| **IDE Flatpak** | Non |
| **Application générée, livrée telle quelle** | Oui, avec Cyonima/PHP + GTK |
| **Application générée empaquetée avec runtime** | Non (AppImage ou bundle autonome) |

## CI/CD GitHub

Trois workflows sont fournis dans `.github/workflows/` :

| Workflow | Déclencheur | Contenu |
|---|---|---|
| `ci.yml` | push `main`/`master`, pull request, manuel | lint PHP, packaging, AppStream, `composer install`, tests GTK sous Xvfb (Ubuntu 24.04 et Fedora 41), bundle portable |
| `build.yml` | tags `v*`, manuel | Portable, AppImage et Flatpak autonomes, sommes SHA-256 |
| `native-flatpak.yml` | manuel, hebdomadaire | tests complets avec packaging Flatpak natif |

Le workflow `ci.yml` construit et teste aussi le bundle portable, puis publie
l’artefact sur les pushes. Les workflows de tests installent
`libmanette-0.2-dev` et `libepoxy-dev`, compilent TA-Lib 0.4.0 depuis les
sources (`make -j1` pour éviter la course de `gen_code`), et valident les
métadonnées AppStream avec `appstreamcli`. Un job
Fedora 41 vérifie en plus la compilation et les tests sur GTK 4.16.

Le dossier [`packaging/flathub/`](packaging/flathub/README.md) prépare une
soumission Flathub : génération d’un manifeste avec source taguée, validation,
checklist de revue et permissions à justifier.

Le workflow de build publie trois artefacts :

```text
cyonima-0.31.0-linux-x86_64.tar.gz
Cyonima-0.31.0-x86_64.AppImage
Cyonima-0.31.0-x86_64.flatpak
```

Lors d’un tag `v*`, ces fichiers et `SHA256SUMS` sont attachés automatiquement
à la release GitHub. Le tag doit correspondre à `VERSION` dans
`.github/workflows/build.yml`. Les jobs AppImage et Flatpak utilisent des
caches pour le PHP embarqué, `appimagetool` et les runtimes GNOME.

Pour lancer un build sans tag :

```text
GitHub → Actions → Build → Run workflow
```

Pour valider le packaging Flatpak d’une application générée :

```text
GitHub → Actions → Native Flatpak → Run workflow
```

## Documents

- [`docs/etude-faisabilite.md`](docs/etude-faisabilite.md) — mesures, risques, plan
- [`docs/decisions.md`](docs/decisions.md) — ADR et règles techniques (R1/R2)
- [`docs/generateur.md`](docs/generateur.md) — fonctionnement du générateur
- [`docs/runtime.md`](docs/runtime.md) — boucle, fibres, processus, erreurs
- [`docs/design.md`](docs/design.md) — thème et disposition inspirés de Visual Studio
- [`docs/compatibility.md`](docs/compatibility.md) — matrice de compatibilité desktop et bibliothèques
- [`docs/release.md`](docs/release.md) — checklist de publication, tag et Flathub
- [`spike/`](spike/README.md) — POC de faisabilité et mesures de fuite

## Décisions actées

| # | Décision |
|---|---|
| ADR-001 | Stack GNOME complet : GTK4 + libadwaita + GtkSourceView5 + VTE |
| ADR-002 | Bindings bruts générés (`Cyonima\Gtk\Raw`) + façade OO (`Cyonima\UI`) |
| ADR-003 | UI impérative retained-mode, sans moteur de re-render |
| ADR-004 | PHP 8.3 minimum |
| ADR-005 | Flatpak pour l'IDE, AppImage avec GTK bundlé pour les apps produites |
