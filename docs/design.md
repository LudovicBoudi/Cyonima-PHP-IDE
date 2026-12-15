# Design — inspiration Visual Studio

L'interface reprend la disposition et la palette de Visual Studio (thème sombre),
sans dépendre d'Adwaita pour le chrome.

## Disposition

```
┌ menus ·················· Cyonima ················· actions ┐
│ ┌──┐ ┌──────────────┐ ┌──────────────────────────────────┐ │
│ │  │ │ EXPLORER     │ │ onglet                           │ │
│ │  │ │              │ ├──────────────────────────────────┤ │
│ │  │ │  adw.php     │ │                                  │ │
│ │  │ │  async.php   │ │           éditeur                │ │
│ │  │ │  counter.php │ │                                  │ │
│ │  │ │  hello.php   │ │                                  │ │
│ │  │ ├──────────────┤ ├──────────────────────────────────┤ │
│ │  │ │ Pile         │ │ PROBLÈMES SORTIE TERMINAL        │ │
│ │  │ │ Variables    │ │ terminal VTE                     │ │
│ └──┘ └──────────────┘ └──────────────────────────────────┘ │
├────────────────────────────────────────────────────────────┤
│ main              Ln 1, Col 1  Espaces : 4  UTF-8  PHP 8.3 │
└────────────────────────────────────────────────────────────┘
```

Composants :

| Zone | Implémentation |
|---|---|
| Barre de menus | `MenuBar` : boutons + `GtkPopover` |
| Barre d’outils | `EditorToolbar` contextuelle (Enregistrer, Exécuter, Compiler, Déboguer, Point d’arrêt, Exporter) |
| Actions | `IconButton` dans la barre d’outils et la barre de titre |
| Barre d'activité | `Box` vertical de 48 px, icônes symboliques, indicateur bleu |
| Panneau latéral | `EXPLORER`, `RECHERCHE`, `GIT`, `DÉBOGAGE`, `ASSETS` ou `PROPRIÉTÉS` |
| Onglets | un onglet par fichier, point de modification, fermeture, bascule, glisser-déposer |
| Éditeur | GtkSourceView + schéma `vs-dark` |
| Panneau bas | onglets cliquables PROBLÈMES / SORTIE / DIFF / TERMINAL, diagnostics, journal, diff + VTE |
| Barre de statut | bleue `#007acc`, position, encodage, version PHP |

## Palette

| Rôle | Couleur |
|---|---|
| Fond éditeur | `#1e1e1e` |
| Chrome / barre de titre | `#2d2d30` |
| Panneau latéral | `#252526` |
| Barre d'activité | `#333333` |
| Bordures | `#3f3f46` |
| Texte | `#cccccc` |
| Texte atténué | `#969696` |
| Accent | `#007acc` |
| Sélection de liste | `#094771` |
| Survol de liste | `#2a2d2e` |

## Barre d’outils contextuelle

Sous la barre de menus, `EditorToolbar` reprend la barre standard de Visual
Studio avec les actions **Enregistrer**, **Exécuter** (`F5`), **Compiler en
natif** (`F7`), **Déboguer**, **Point d’arrêt** (`F9`) et **Exporter**. Les
boutons s’activent selon le contexte : enregistrement et exécution si un
document est ouvert, compilation et export si un projet est chargé, point
d’arrêt uniquement pour un fichier PHP, débogage si un projet est disponible.
Le bouton **Point d’arrêt** est surligné quand la ligne du curseur porte un
point d’arrêt ; le bouton **Déboguer** est surligné quand Xdebug est connecté.
Un libellé à droite rappelle le langage et le document courants (`PHP ·
main.php •`), ou **Projet prêt** / **Aucun fichier**.

Les raccourcis sont traités dans l’éditeur : `F5` exécute le fichier courant,
`F7` compile en natif, `F9` ajoute ou retire un point d’arrêt sur la ligne du
curseur. Les points d’arrêt sont stockés par fichier (`Breakpoints`, lignes en
base 1) et matérialisés dans la marge de l’éditeur par une marque
`cyonima-breakpoint` ; ils sont transmis à Xdebug à la connexion. Si aucun
point d’arrêt n’est défini, la ligne du curseur sert de repli comme auparavant.

## Explorateur redimensionnable

La zone latérale et l'éditeur sont dans un `GtkPaned` horizontal (position
initiale 270 px, largeur minimale 180 px). `resize_start_child=false` : quand on
redimensionne la fenêtre, c'est l'éditeur qui grandit, pas l'explorateur. Le
séparateur se glisse à la souris.

## Arborescence de solution

L’explorateur de l’IDE active le mode arborescent de `FileBrowser`
(`setTreeMode(true)`) : chaque racine est un nœud dépliable, les dossiers
affichent un chevron `▸`/`▾`, les enfants sont triés dossiers puis fichiers et
les liens symboliques de dossier ne sont pas parcourus. Les nœuds dépliés sont
mémorisés pendant la session ; `revealPath()` déplie les ancêtres d’un fichier
et le sélectionne. Le clavier agit sur la ligne sélectionnée : `↑`/`↓` parcourent
les lignes visibles avec bouclage, `→` déplie un dossier, `←` le replie ou
remonte au parent, `Espace` bascule un dossier, `Entrée` ouvre un fichier (ou
active un dossier) et `F2`/`Suppr` déclenchent le renommage ou la suppression
quand les actions sont disponibles.

Le menu contextuel propose **Épingler dans l’explorateur** sur un fichier ou un
dossier : les chemins épinglés apparaissent en tête sous l’en-tête **ÉPINGLÉS**
avec une étoile et restent visibles quel que soit le niveau déplié ;
**Désépingler** les retire. L’épinglage est une vue de l’explorateur : ouvrir
un élément épinglé ouvre le fichier, ou révèle et déplie le dossier dans
l’arbre. Le mode plat historique reste disponible pour les usages qui listent un
seul répertoire.

## Opérations de fichiers

Le panneau **EXPLORER** possède deux boutons de création (fichier et dossier)
au-dessus de l'arborescence. `Ctrl+N` crée un fichier dans le dossier courant,
`Ctrl+Shift+N` un dossier ; le nom est saisi dans un popover et validé par
`ProjectFiles` (pas de séparateur, noms réservés et caractères de contrôle
refusés). Un fichier `.php` créé est amorcé avec `<?php`. Les entrées existantes
sont refusées pour éviter tout écrasement.

Un **clic droit** sur une entrée de l'explorateur ouvre un menu contextuel
ancré à la ligne : **Ouvrir**, **Dupliquer**, **Renommer…**,
**Supprimer…**, **Couper**, **Copier**, **Épingler dans l’explorateur** (mode
arborescent), **Coller ici** (si le presse-papiers de
fichiers est rempli), ainsi que **Nouveau fichier…** et **Nouveau dossier…**
dans le dossier ciblé (le dossier de l'entrée, ou son parent pour un fichier). La
duplication crée `nom-copie.ext`, puis `nom-copie-2.ext`, etc., et copie
récursivement les dossiers. Un dossier n'est supprimé que s'il est vide ; les
fichiers ouverts sous un dossier renommé ou supprimé doivent d'abord être
fermés.

Le presse-papiers de fichiers est interne à l’IDE : **Couper** mémorise une
entrée pour un déplacement, **Copier** pour une copie réutilisable. **Coller
ici** copie dans le dossier ciblé ou déplace l’entrée coupée (le presse-papiers
est vidé après un déplacement réussi). Les conflits de nom sont refusés, ainsi
que copier ou déplacer un dossier dans lui-même. Un déplacement met à jour le
fichier ouvert, les onglets, la vue secondaire, LSP, les fichiers récents et
les index, comme un renommage ; les dossiers contenant des fichiers ouverts
doivent être fermés avant d’être déplacés.

La palette et le menu **Fichier** proposent aussi **Renommer le fichier** et
**Supprimer le fichier** pour l'onglet courant. Ces actions exigent un fichier
enregistré et sans modification ; le renommage reste dans le même dossier. La
suppression demande une confirmation destructive. Après une opération, l'IDE
met à jour l'onglet, le buffer, la vue secondaire, LSP (`didClose`/`didOpen`),
les fichiers récents, les index de recherche/symboles et l'explorateur.

## Filtre de l’explorateur

Un champ **Filtrer les fichiers…** au-dessus de l’arborescence filtre
l’explorateur en direct. La requête est comparée sans tenir compte de la casse
au chemin relatif de chaque entrée, récursivement depuis chaque racine (les
multi-racines sont préfixées par leur nom). Sont ignorés les fichiers cachés,
les liens symboliques de dossier et les répertoires `vendor`, `node_modules`,
`dist`, `build`, `build-dir` et `.git`. La liste est triée, limitée à 500
résultats et le libellé affiche le nombre de correspondances.

Un clic sur un fichier résultat l’ouvre ; un clic sur un dossier résultat
navigue dans ce dossier en mode plat, ou le révèle et le déplie en mode
arborescent, puis vide le filtre (le champ est réinitialisé via le callback
`onFilterReset`). Le menu contextuel reste disponible sur les
résultats filtrés, et la palette propose **Explorateur : effacer le filtre**.

## Fichiers ouverts

Le bouton **Fichiers ouverts** de la barre d’activité ouvre un panneau listant
les documents ouverts dans l’ordre des onglets. Chaque ligne affiche le nom du
fichier, son dossier relatif à la racine du projet et un point si le document
est modifié ; la ligne active est surlignée. Un clic sur le nom active le
document, le bouton **×** le ferme via le même chemin que l’onglet
(`closeDocument`), et le panneau se rafraîchit à chaque rendu d’onglets, à
chaque changement d’état modifié et après renommage, déplacement ou
suppression. Le panneau est aussi accessible par le menu **Affichage** et la
palette.

## Enregistrer tout et fermeture groupée

**Enregistrer tout** (`Ctrl+Alt+S`, palette, menu **Fichier**) écrit tous les
documents marqués modifiés dans l’ordre des onglets : le document courant
utilise le contenu de l’éditeur, les autres leur dernier contenu mémorisé.
Chaque fichier est invalidé dans l’index de symboles, le Git est rafraîchi et
le lint/formatage à l’enregistrement s’applique.

**Fermer les autres onglets** et **Fermer tous les onglets** refusent
l’opération si l’un des onglets concernés est modifié, sans perte de donnée.
La fermeture de la fenêtre est interceptée par `close-request` : si des
documents sont modifiés, un popover de confirmation propose **Fermer sans
enregistrer** ou **Annuler**, et la fermeture est bloquée (`return true`). Une
fois confirmée, la surveillance du projet est annulée, le défilement
synchronisé détaché et la session enregistrée avant la fermeture effective.

## Git

Le bouton Git de la barre d'activité ouvre le panneau `GIT`. `GitRepository`
découvre la racine du dépôt, lit la branche et le statut porcelain, et expose
indexation, désindexation, commit et diff. Le panneau affiche la branche, le
nombre de modifications et les fichiers avec leurs codes d'état
(`??`, `M`, `A`, `D`…). Chaque ligne propose **Ouvrir**, **Diff** et
**Indexer**/**Désindexer** ; **Indexer tout** reste disponible dans la barre
d'outils. Le champ de message et **Commit** créent le commit des fichiers
indexés. La branche courante remplace le libellé statique dans la barre de
statut, et le statut est rafraîchi après chaque sauvegarde. Les commandes
Git sont aussi disponibles dans la palette : actualiser, indexer tout,
afficher le diff du projet, changer ou créer une branche.

Le bouton de branche ouvre un popover listant les branches locales, la branche
courante étant marquée `●`. Un clic bascule via `git checkout`. Le champ
« Nouvelle branche » et **Créer** lancent `git checkout -b`. Le champ
« Fusionner une branche » et **Fusionner** lancent `git merge --no-edit`.
Après une bascule ou une fusion réussie, le fichier courant est rechargé s'il
n'a pas de modifications non enregistrées.

En cas de conflit, la sortie Git est journalisée dans Sortie, la liste est
rafraîchie et le résumé affiche le nombre de conflits. Les fichiers concernés
sont marqués en rouge et proposent **Mien**, **Leur** et **Marquer résolu**.
**Mien** indexe la version locale (`git checkout --ours -- <fichier>`),
**Leur** la version distante (`git checkout --theirs -- <fichier>`), puis le
fichier est ajouté. Une fois tous les conflits résolus, une notification
rappelle qu'il faut committer pour terminer le merge. Le bouton
**Abandonner** apparaît tant qu'un merge est en cours et lance
`git merge --abort`.

Le panneau affiche aussi le suivi distant : `origin/branche · ↑ahead ↓behind`
et les boutons **Fetch**, **Pull** et **Push**. `GitRepository` expose
`remotes()`, `remoteUrl()`, `addRemote()`, `setRemoteUrl()`, `upstream()`,
`aheadBehind()`, `fetch()`, `pull()` et `push()`. Les opérations réseau
désactivent les invites Git (`GIT_TERMINAL_PROMPT=0`) ; le panneau relaie le
résultat dans le journal et rafraîchit le statut.

Le diff d'un fichier s'ouvre dans l'onglet **DIFF** du panneau bas
(`DiffPanel`) : vue colorée par GtkSourceView. Les fichiers suivis affichent
leurs diffs indexé et non indexé ; un fichier non suivi est comparé à
`/dev/null` pour montrer son contenu complet. Le bouton **Éditer** charge la
version courante du fichier dans le panneau, surligne les lignes ajoutées et
permet de l'enregistrer sans quitter le diff ; **Annuler** revient à la vue
initiale. Le bouton **Hunks**
liste les hunks du fichier et permet de les indexer ou désindexer
individuellement. Le bouton **Blame** écrit l'annotation ligne à ligne dans le
panneau **SORTIE**.

Les fichiers en conflit ouvrent l'onglet **CONFLITS** : chaque bloc affiche
**Mien**, **Base** et **Leur** côte à côte, avec les choix Mien/Base/Leur/Les
deux. L'aperçu du résultat est reconstruit à chaque choix ; **Enregistrer la
résolution** réécrit le fichier puis l'indexe (`git add`).

Limites : pas de rebase, suppression ni renommage de branche ; le diff reste
textuel, sans édition inline.

## Onglets multiples

L'éditeur conserve un document par fichier dans l'ordre d'ouverture : contenu,
langage, état de modification, ligne et colonne du curseur. Cliquer sur un
onglet ou rouvrir un fichier déjà présent réactive son document sans relire le
disque ; les modifications non enregistrées sont conservées en mémoire. Un
onglet modifié affiche un point et son titre est suffixé `•` dans la barre de
titre. La fermeture (`Ctrl+W` ou croix) est refusée tant que le document est
modifié, pour éviter toute perte. `Ctrl+Tab`, `Ctrl+Shift+Tab`,
`Ctrl+Page_Down` et `Ctrl+Page_Up` font le tour des onglets. Fermer l'onglet
actif active le voisin ; fermer le dernier vide l'éditeur. Les onglets peuvent
être réordonnés par glisser-déposer : un geste horizontal déplace l'onglet
devant ou derrière ses voisins selon la position du pointeur ; `TabOrder`
calcule l'index cible et l'ordre est conservé pour la session. La barre est
placée dans un `GtkScrolledWindow` horizontal : au-delà de la largeur de la
fenêtre, elle défile.

Chaque document possède son propre `GtkSourceBuffer` et donc sa propre pile
d’annulation/rétablissement : basculer d’onglet ne perd plus l’historique.
Les tags de recherche, le langage et le schéma de couleurs sont appliqués au
buffer à sa création ou à son activation.

## Éditeur scindé

`Ctrl+\` ou **Affichage → Éditeur scindé** ajoute une seconde vue verticale
partageant le buffer courant : les frappes, l’annulation et les modifications
sont communes aux deux vues, mais chaque vue garde son curseur et son
défilement. Tant qu’aucun fichier distinct n’est choisi, la seconde vue suit
le document actif lors d’un changement d’onglet. Elle est masquée par défaut
et se ferme par le même raccourci.

## Vue secondaire (deux fichiers)

La vue secondaire peut afficher un fichier différent de la vue principale.
Chaque document garde son `RawBuffer` ; « Choisir… » liste les documents
ouverts et le menu **Affichage** propose « vue secondaire : fichier courant ».
Fermer un document affiché en secondaire réinitialise la vue. L’édition reste
synchronisée quand les deux vues partagent le même buffer.

## Défilement collant

Lorsqu’une classe ou une fonction sort par le haut de la zone visible, son
en-tête reste affiché au-dessus de l’éditeur (jusqu’à trois niveaux
d’imbrication). `StickyHeaders` repère les déclarations via le tokenizer,
`GtkText::lineAtY()` donne la ligne au sommet du viewport et chaque en-tête est
un bouton qui ramène le curseur sur sa déclaration. Les en-têtes sont recalculés
au défilement ; le tokenizer n’est relancé qu’après une pause de 250 ms et un
changement de version du buffer.

## Pliage de code
`Ctrl+Shift+[` replie le bloc englobant le curseur, `Ctrl+Shift+]` déplie tout.
`FoldRegions` apparie les accolades du source (hors interpolation de chaînes)
et `CodeEditor::foldLineRange()` applique le tag invisible `cyonima-fold` aux
lignes intérieures. Les commandes sont aussi dans le menu Affichage et la
palette. Chaque région repliable porte un chevron dans la marge
(`go-down-symbolic` déplié, `go-next-symbolic` replié) ; un clic sur la colonne
des chevrons replie ou déplie le bloc de la ligne cliquée. L’état replié est
mémorisé par buffer.

## Formatage et lint à l’enregistrement

Les préférences **Éditeur** proposent « Formater à l’enregistrement » et
« Vérifier la syntaxe à l’enregistrement ». Après une sauvegarde PHP, l’IDE
lance Pint ou php-cs-fixer (si présent) puis `php -l` dans un sous-processus
avec le répertoire du projet. Le fichier formaté est rechargé si le buffer
n’est pas redevenu modifié ; un lint en échec met à jour les diagnostics
inline.

## Fil d’Ariane

Une barre discrète au-dessus de l’éditeur affiche le chemin logique du curseur :
fichier, espace de noms, classe/interface/trait/énumération, puis
fonction/méthode. `Breadcrumbs` suit les accolades avec `token_get_all` et
sélectionne les symboles dont la plage de lignes contient le curseur ; les
closures ne remplacent pas la méthode englobante. Chaque segment sauf le
dernier est cliquable et replace le curseur sur la ligne du symbole.

## Diagnostics du compilateur

Les erreurs de compilation Cyonima (`ligne N : …`) et de `php -l`
(`on line N`) sont converties en diagnostics du panneau **PROBLÈMES** et
surlignent la ligne fautive dans l’éditeur avec le tag
`cyonima-diagnostic-error`. Un `php -l` réussi efface le surlignage et les
diagnostics du fichier. Les mêmes lignes reçoivent une marque
`GtkSourceMark` (`dialog-error-symbolic` / `dialog-warning-symbolic`)
visible dans la marge gauche. `F8` et `Maj+F8` parcourent les problèmes dans
l’ordre du panneau, en bouclant.

## Lanceur de tests

L'onglet **TESTS** découvre `vendor/bin/phpunit` (avec `phpunit.xml` ou
`phpunit.xml.dist`) ou, à défaut, `tests/run.php`. Il liste les fichiers
`*Test.php` et le harnais, lance tous les tests ou le fichier courant dans un
sous-processus (`Process`, répertoire du projet), puis affiche le résumé et les
échecs. Un échec PHPUnit localisé (`fichier:ligne`) est cliquable.

Limite : pas encore d'icônes de test dans la marge de l'éditeur.

## Plan du document

Le bouton **Plan du document** de la barre d’activité ouvre un panneau listant
les symboles du fichier courant : classes, interfaces, traits, énumérations,
fonctions, méthodes, propriétés, constantes et cas d’énumération.
`SymbolIndex::scanSource()` analyse le buffer de l’éditeur, y compris les
modifications non enregistrées ; les membres sont indentés et colorés par
type. Un clic ouvre le fichier à la ligne du symbole. Le panneau est rafraîchi
au changement de document et par le bouton **Rafraîchir**.

## Navigation rapide

`Ctrl+P` ouvre un popover centré avec un champ de recherche. La liste est
rechargée à chaque ouverture à partir des fichiers du projet (mêmes exclusions
et limite de taille que la recherche). Le filtrage est flou : le nom de fichier
exact, puis son préfixe, puis une sous-chaîne, puis une sous-séquence de
caractères ; les correspondances en début de segment (`/`, `-`, `_`, `.`) sont
favorisées. Les flèches parcourent les résultats, Entrée ou un clic ouvre le
fichier dans un onglet, Échap ou un clic extérieur ferme le popover. Les 50
premiers résultats sont affichés.

## Palette de commandes

`Ctrl+Shift+P` ouvre la palette de commandes, construite sur le même popover
que la navigation rapide (`QuickPick`). Le filtre flou s'applique aux libellés
préfixés par leur domaine (`Fichier :`, `Affichage :`, `Exécuter :`,
`Exporter :`, `Aide :`). Chaque commande affiche son raccourci quand il existe ;
Entrée ou un clic exécute l'action après fermeture de la palette. Les commandes
couvrent l'enregistrement, les onglets, la navigation, les panneaux, le
concepteur, le terminal, l'exécution, la compilation native, le débogage, les
exports et l'aide. Les commandes exécutées sont mémorisées dans
`command-history.json` et apparaissent en tête aux ouvertures suivantes.

## Problèmes LSP

Les notifications `textDocument/publishDiagnostics` alimentent `Diagnostics`,
qui agrège les entrées par fichier, conserve le `code` texte ou numérique et
les trie par chemin, ligne et colonne. Le panneau `ProblemsPanel` prend la
forme d’une **liste d’erreurs à la Visual Studio** avec les colonnes **Code**,
**Description**, **Fichier** et **Ligne** (ligne:colonne en base 1) ; si aucun
code n’est fourni par le serveur, la source sert de repli dans la colonne Code.
La barre d’outils combine une recherche texte insensible à la casse (code,
description, fichier, source, sévérité), un filtre de **sévérité** (toutes,
erreurs, avertissements, informations, indications) et un filtre de **source**
construit dynamiquement à partir des diagnostics présents (les entrées sans
source apparaissent sous « Sans source »). Les filtres se combinent, le résumé
indique le nombre de lignes affichées et masquées, et `F8` / `Maj+F8` naviguent
uniquement parmi les lignes visibles. Un clic ouvre le fichier à la ligne. Les
diagnostics vides retirent le fichier de la liste ; une sévérité inconnue est
ramenée à « Information ». L’onglet `PROBLÈMES` affiche le nombre courant,
`SORTIE` reste un espace réservé et `TERMINAL` garde le VTE.

## Sortie

`OutputPanel` journalise les actions de processus dans un `OutputLog`
horodaté : exécution de fichier (terminal), compilation native (ELF ou C
généré), export AppImage/Flatpak. Chaque ligne peut porter un canal (`IDE`,
`Exécuter`, `Compiler`, `Export`), le journal est borné à 2 000 entrées et
défile automatiquement vers le bas. L'export est asynchrone : son code de
sortie, sa durée et ses sorties standard/erreur sont ajoutés à la fin. Un
bouton `Vider` et la commande de palette `Sortie : vider` remettent le journal
à zéro.

## Terminaux multiples

Le panneau `TERMINAL` héberge `TerminalTabs`, une barre d'onglets au-dessus
d'une pile de widgets VTE. Chaque onglet possède son propre PTY et son nom
(`Terminal 1`, `Terminal 2`… ou un nom personnalisé). Le bouton **+** crée un
terminal et lance `/bin/bash` dans la racine du projet ; le bouton **×** ferme
l'onglet actif ou ciblé, avec au moins un terminal obligatoire. Un clic sur un
onglet l'active et lui rend le focus ; un double-clic ouvre le popover de
renommage ancré au groupe. La palette et le menu **Affichage** exposent aussi
**Nouveau terminal**, **Terminal suivant/précédent**, **Renommer le terminal
actif…** et **Fermer le terminal actif**.

`TerminalTabs` redirige `spawn()` et `write()` vers le terminal actif, ce qui
permet aux commandes d'exécution, de compilation et de migration de continuer
à écrire dans le shell visible sans connaître l'onglet courant. Les nouveaux
onglets reçoivent le handler `child-exited` enregistré sur le groupe.

## Recherche de symboles

`Ctrl+T` ouvre une recherche de définitions PHP du projet, construite sur le
même popover que Ctrl+P. `SymbolIndex` parcourt les fichiers `.php` avec
`token_get_all` et relève classes, interfaces, traits, énumérations, fonctions,
méthodes, constantes globales/de classe, propriétés et cas d’énumération, en
tenant compte de l'espace de noms et de la classe englobante.
Chaque entrée affiche le nom qualifié, le type et `chemin:ligne` ; le choix
ouvre le fichier à la ligne. Pour une solution, `SymbolSearch` indexe chaque
racine et préfixe l’affichage par le nom de la racine. Les définitions conditionnelles, les fermetures et
les classes anonymes ne sont pas indexées ; le résultat est limité à 5 000
symboles.

L'index est conservé en mémoire et incrémental : chaque fichier est identifié
par sa taille et sa date de modification, et n'est réanalysé que s'il change.
Les fichiers disparus sont retirés du cache. Une sauvegarde ou un remplacement
projet invalide les fichiers concernés pour forcer leur réanalyse à la
prochaine ouverture de Ctrl+T.

## Surveillance du projet

`WorkspaceWatcher` crée un `GFileMonitor` Gio par dossier du projet, en
excluant les mêmes répertoires que la recherche (`vendor`, `node_modules`,
`dist`, `build`, `.git`), avec un plafond de 200 dossiers. Les événements sont
regroupés pendant 200 ms, puis l'IDE rafraîchit l'explorateur, invalide les
fichiers touchés dans l'index de symboles et relit le statut Git. La création
ou la suppression de dossiers reconstruit les moniteurs. Les moniteurs sont
annulés à la fermeture de la fenêtre.

Les bindings Gio ne sont pas générés : `FileWatcher` déclare le strict
nécessaire en FFI (`libgio-2.0.so.0`) et garde le callback PHP en vie. Si Gio
est indisponible, la surveillance est désactivée sans bloquer l'IDE.

## Rechercher et remplacer

`Ctrl+F` ouvre la barre de recherche au-dessus de l'éditeur, `Ctrl+H` sa
variante avec remplacement. La recherche locale accepte la casse, le mot
entier et les expressions régulières ; `Entrée`/`Maj+Entrée` parcourent les
occurrences avec bouclage, et le compteur affiche `position/total`.
**Remplacer** traite l'occurrence sélectionnée, **Tout remplacer** applique les
remplacements de la fin vers le début pour préserver les offsets, en conservant
l'historique d'annulation. En mode expression régulière, les références arrière
(`$1`, `$2`…) sont développées occurrence par occurrence ; hors regex, le
remplacement est strictement littéral (un `$1` saisi reste `$1`). Toutes les
occurrences sont surlignées via deux `GtkTextTag` (courante en orange, autres
en brun), dans la limite de 500 surlignages ; les tags sont retirés à la
fermeture. `Échap` ferme la barre et rend le focus à l'éditeur. Les
remplacements passent par `CodeEditor::replaceRange` et déclenchent les signaux
normaux de modification. Les requêtes exécutées sont mémorisées dans
`~/.config/cyonima/search-history.json` (20 entrées, dédupliquées) :
`Alt+↑`/`Alt+↓` parcourent l'historique, le bouton dédié ouvre une liste
déroulante filtrable des requêtes récentes (même popover que Ctrl+P), et la
palette permet de vider l'historique.

## Aperçu Markdown

`Ctrl+Shift+V` (ou Affichage → Aperçu Markdown) ouvre un volet d'aperçu à
droite de l'éditeur pour les fichiers `.md`. `Markdown::toPango` rend un
sous-ensemble : titres, gras, italique, code inline, blocs de code, listes,
citations, liens, images (affichées comme texte) et règles horizontales. Le
texte est échappé avant l'application des styles, donc le HTML brut reste
affiché littéralement. L'aperçu se rafraîchit à chaque modification et suit la
bascule d'onglet ; il se ferme automatiquement quand le fichier actif n'est
plus du Markdown. Le rendu est natif (Pango), sans WebKit. Un bouton
**Sommaire (N)** liste les titres numérotés (`1`, `1.1`, `1.2`, `2`…) avec
leur niveau ; les sections parentes se replient/déplient via une flèche et un
clic sur un titre positionne l'éditeur et l'aperçu sur la ligne
correspondante. Le défilement vertical est synchronisé avec l'éditeur : une
cartographie ligne source → ligne affichée (établie pendant le rendu) permet un
alignement par bloc plutôt qu'une simple proportion, avec verrou anti-rétroaction
et resynchronisation à l'ouverture.

Limites : pas de tableaux, de cases à cocher ni de HTML rendu ; les liens sont
affichés mais pas ouverts par clic.

## Recherche projet

Le bouton loupe de la barre d'activité ouvre le panneau `RECHERCHE`. La requête
est lancée par Entrée ou par le bouton ; `ProjectSearchIndex` conserve en
mémoire les lignes des fichiers texte de chaque racine (1 Mio max, `vendor`,
`node_modules`, `dist`, `build`, `build-dir` et `.git` exclus) et ne relit un
fichier que si sa taille ou sa date de modification change. Chaque résultat
affiche `chemin:ligne  extrait` et un clic ouvre le fichier dans l'éditeur avec
le curseur positionné sur la ligne. La recherche est limitée à 200 résultats ;
elle liste la première occurrence de chaque ligne, et le remplacement unitaire
permet de traiter les occurrences suivantes après rafraîchissement.

Trois bascules s'appliquent à la recherche et au remplacement : casse (`Aa`),
mot entier (`Ab|`) et expression régulière (`.*`). Le bouton **Aperçu** calcule
le diff sans écrire et l'affiche dans l'onglet **DIFF**. Le champ
« Remplacer par » et le bouton « Tout remplacer » réécrivent toutes les
occurrences des fichiers correspondants, puis rafraîchissent la liste. Chaque
résultat dispose aussi d'un bouton de remplacement unitaire : seule
l'occurrence ciblée est réécrite, puis la recherche est relancée. L'IDE affiche
le bilan et recharge le fichier courant s'il a été modifié, sauf s'il reste
des modifications non enregistrées.

## Fenêtre de démarrage

![Fenêtre de démarrage](screenshot-start.png)

Le lancement sans argument affiche un choix de modèles à gauche et un formulaire
à droite, comme la fenêtre de création de Visual Studio. Les projets récents
sont listés dans la barre latérale et ouvrables en un clic.

La création écrit un environnement complet (`.cyonima/project.json`, `src/`,
`assets/`, `LICENSE`, `README.md`, `composer.json`) puis lance l'IDE dans un
processus séparé avec `--project`. Le `composer.json` déclare le paquet
`cyonima/<slug>`, la licence SPDX et le mapping PSR-4 `App\` → `src/`. La fenêtre de démarrage se ferme : chaque projet a son propre
environnement.

Les **solutions multi-projets** sont décrites par `.cyonima/solution.json` :

```json
{
  "name": "Monorepo",
  "projects": [
    {"path": "apps/api", "name": "API", "default": true},
    {"path": "apps/web", "name": "Web"}
  ]
}
```

`Solution` résout les chemins relativement à la racine, contrôle l'existence,
gère l'ajout, la suppression et le projet par défaut, et sauvegarde de façon
atomique. `cyonima --solution=<dossier>` ouvre le projet par défaut ;
`--solution-project=NOM` choisit un autre projet. Ouvrir dans la fenêtre de
démarrage un dossier contenant une solution lance aussi son projet par défaut
et propage `CYONIMA_SOLUTION` au processus IDE.

Dans l'IDE, `Solution::discover()` collecte les projets existants et les passe
au navigateur : chaque racine apparaît en tête de liste (`●` active, `○`
inactive) et un clic bascule de racine sans fermer la fenêtre. Les fichiers de
toutes les racines s'ouvrent dans les mêmes onglets. La recherche projet, les
symboles, la compilation et le débogage restent indexés sur le projet
principal.

## Licences des projets

Le formulaire de création choisit la licence du projet : MIT, Apache-2.0,
GPL-3.0 ou propriétaire. Le texte est écrit dans `LICENSE` et le manifeste
enregistre l'identifiant SPDX. Cyonima-PHP-IDE reste sous licence MIT, sans activation
ni fonctionnalité payante.

La vue **PROPRIÉTÉS** (icône engrenage de la barre d'activité) affiche nom,
chemin, modèle, identifiant, version et nombre d'assets. Elle permet de changer
la licence après création : `LICENSE` et le manifeste sont réécrits, puis la
barre de statut est actualisée.

![Propriétés du projet](screenshot-properties.png)

## Assets

![Panneau Assets](screenshot-assets.png)

Troisième vue du panneau latéral : elle liste `assets/` avec type et taille,
importe un fichier (chemin relatif au projet ou absolu), rafraîchit le manifeste
et ouvre l'asset dans l'éditeur. L'icône SVG et le thème CSS générés servent
d'exemple ; `assets/theme.css` est chargé par l'application GTK produite.

## Menus

![Menu Fichier](screenshot-menu.png)

La barre de menus est fonctionnelle : chaque titre ouvre un `GtkPopover` ancré
à son bouton. Une fois un menu ouvert, survoler un autre titre bascule
directement dessus, comme dans Visual Studio. Les actions couvrent les
opérations réelles de l'IDE. Les dialogues d'ouverture, d'enregistrement et de
sélection de dossier utilisent `GtkFileDialog` de façon asynchrone
(`FilePicker`) : le dernier dossier ou nom de fichier sert de point de départ,
et des filtres (PHP, Markdown, PDF, images/vidéos, tous les fichiers) sont
appliqués selon l’action.

| Menu | Actions |
|---|---|
| Fichier | Ouvrir un fichier, Fichiers récents, Enregistrer, Enregistrer sous, Exporter en PDF, Fermer l'onglet, onglet suivant/précédent, Quitter |
| Édition | Annuler, Rétablir, Rechercher, Remplacer, Tout sélectionner, Copier le chemin, Ouvrir le chemin du presse-papiers |
| Affichage | Palette de commandes, Explorateur, Recherche, Git, changer de branche, fusionner une branche, Problèmes, Sortie, Diff, Aperçu Markdown, Aller au fichier, rechercher un symbole, Débogage, Assets, Propriétés, terminal |
| Exécuter | Exécuter le fichier, Déboguer, Arrêter le débogage |
| Base de données | État des migrations, Appliquer les migrations, Annuler la dernière migration |
| Aide | Raccourcis clavier, À propos, notification de test, Licence MIT |

Raccourcis : `F5`, `F7`, `F9`, `Ctrl+S`, `Ctrl+F`, `Ctrl+H`, `Ctrl+P`, `Ctrl+T`, `Ctrl+Shift+P`,
`Ctrl+Shift+V`, `Ctrl+W`, `Ctrl+Tab` / `Ctrl+Shift+Tab`, `Ctrl+Z`,
`Ctrl+Shift+Z`/`Ctrl+Y`, `Ctrl+A`, `Ctrl+Espace` et `F5`.

## Concepteur d'interface

![Concepteur d'interface](screenshot-designer.png)

Fenêtre séparée, ouverte depuis l’icône pinceau ou le menu **Affichage**, avec
trois zones :

| Zone | Contenu |
|---|---|
| Palette | formulaires du projet + boîte à outils à la Visual Studio (recherche, groupes repliables) pour texte, bouton, champ, interrupteur, case à cocher, liste déroulante, barre de menus, image, vidéo, séparateur |
| Canevas | `GtkFixed` 720 × 480, dépôt et déplacement des contrôles |
| Propriétés | grille à la Visual Studio : catégories repliables, filtre, tri A→Z, volet de description ; nom, texte, image du bouton, position, taille, événements, suppression |

Le dépôt utilise `GtkGestureDrag` : les coordonnées sont converties du bouton
de palette vers le canevas avec `gtk_widget_compute_point()`. Les contrôles
placés reçoivent un cadre de sélection ; un glissement met à jour leur position.

La boîte à outils des contrôles (`Toolbox`) reprend la présentation de Visual
Studio : un champ **Rechercher dans la boîte à outils…** filtre sans tenir compte
de la casse sur le type, le nom, la description ou la catégorie ; les groupes
**TEXTE**, **INTERACTIONS**, **MÉDIA** et **STRUCTURE** se replient au clic sur
leur en-tête. Un simple clic sélectionne l’outil, un double-clic l’insère sur le
canevas en cascade et un glisser-déposer le place à la position visée. Pendant
une recherche, les groupes repliés sont dépliés pour montrer les correspondances
et un message **Aucun contrôle correspondant.** apparaît si rien ne convient.

Le panneau de droite repose sur `PropertyGrid`, inspiré de Visual Studio : une
barre de recherche filtre les propriétés par identifiant, libellé, catégorie ou
description (recherche insensible à la casse), le bouton **Catégories** bascule
vers le tri global **A→Z**, les en-têtes de catégorie se replient au clic et la
ligne active affiche sa description dans le volet inférieur. Sans contrôle
sélectionné (ou après `Échap`), la grille montre l’objet **Formulaire** (nom,
largeur, hauteur, **Appliquer la taille**) ; dès qu’un contrôle est sélectionné,
elle montre l’objet **Contrôle** avec les catégories **Général**, **Disposition**
et **Événements**. Le libellé et l’aide du champ texte s’adaptent au type
(`Chemin du fichier` pour une image ou une vidéo, `Texte (ignoré)` pour un
séparateur), l’image du bouton n’apparaît que pour les boutons et la catégorie
**Événements** est masquée pour les types sans événement. Pendant une recherche,
les catégories repliées sont dépliées pour laisser apparaître les correspondances.

**Multi-sélection** : `Ctrl+clic` ajoute ou retire un contrôle, `Maj+clic`
l’ajoute, le dernier cliqué devient la sélection primaire (cadre plus épais).
Le glissement, les flèches et la suppression agissent sur tout le groupe ; les
contrôles restent dans les limites du canevas. Le bouton **Aligner…** ouvre une
liste d’actions : gauche, centre horizontal, droite, haut, centre vertical,
bas, et répartition horizontale ou verticale à espacement égal. Chaque
alignement crée une seule entrée d’historique.

La palette liste les formulaires déjà présents dans
`.cyonima/forms/`, avec une vignette schématique de chaque formulaire et un
champ de recherche par nom, slug ou classe. Un survol de 300 ms agrandit la
vignette dans un popover, avec un bouton **Ouvrir** pour charger le formulaire
et un résumé de ses réglages (marge, seuil, grille, guides, filtres). Les champs
**Marge**, **Seuil**, **Pas**, **L** et **H** avec **OK** permettent une édition
rapide, avec des bascules **Grille**, **Guides** et les cinq filtres de repères. Les boutons
**−/+** redimensionnent l’aperçu (180–480 × 120–320), taille mémorisée dans
les préférences. Les données
des vignettes sont mises en cache avec une signature taille + SHA-1 du fichier.
Haut/Bas
parcourent les résultats, Entrée ouvre le formulaire surligné et Échap vide la
recherche. `Ctrl+D` duplique le résultat courant et `Ctrl+Suppr` le supprime.
La requête est mémorisée avec un débounce de 150 ms. La palette
permet aussi d’en créer d’autres. Changer de formulaire
enregistre silencieusement le formulaire courant avant de charger le suivant.
Le bouton **Dupliquer le formulaire** crée une copie `<nom>-copie` avec tous
les contrôles et réglages du formulaire courant. Chaque ligne de formulaire de
la palette possède aussi une icône **Dupliquer** qui clone directement ce
formulaire, même s’il n’est pas ouvert. Un popover demande le nom de la copie
(prérempli avec `<nom>-copie`) avant de l’enregistrer (JSON et classes PHP) et
de l’ouvrir ; sa sous-classe utilisateur est recopiée avec les noms de classes
adaptés. Modifier le **Nom du formulaire** puis enregistrer déplace le JSON et
les classes PHP, renomme la sous-classe utilisateur et supprime les anciens
fichiers. Une icône **Supprimer** sur chaque ligne demande confirmation puis
déplace le JSON, la classe de base et la sous-classe utilisateur dans la
corbeille ; le dernier formulaire ne peut pas être supprimé. Le bouton
**Corbeille (N)** liste les suppressions et permet de restaurer chaque
formulaire ; un champ de recherche filtre les entrées par nom, classe ou date
et le bouton **Tri : date / nom** change l’ordre d’affichage ; le bouton
**↑/↓** inverse le sens du tri. La recherche, le tri et le sens sont mémorisés
dans les préférences du concepteur ; la recherche est débouncée de 150 ms avant
écriture. Les entrées de plus de 30 jours sont purgées
automatiquement à l’ouverture ; le champ **Rétention (j)** permet de modifier
ce délai (0 désactive la purge). Si son nom est déjà pris lors d’une
restauration unitaire, un popover demande un autre nom, prérempli avec
`<nom>-restaure` ; les restaurations groupées conservent le repli automatique. Une icône
par entrée permet de sélectionner plusieurs formulaires ; **Restaurer la
sélection (N)** et **Supprimer la sélection (N)** ne traitent que ceux-là, cette
dernière avec confirmation. **Tout sélectionner** bascule la sélection complète. Le bouton **Tout restaurer** restaure toutes les entrées en
une fois. Le bouton **Vider la corbeille** demande une confirmation en deux
temps avant de purger définitivement les entrées.
Les images (`GtkImage`) et vidéos (`GtkVideo`) utilisent un chemin d’asset
relatif au projet ; la vidéo nécessite les codecs GStreamer de la machine. Un
bouton peut recevoir une image via **Image du bouton** ; le générateur compose
alors `Image` + `Label` dans un `Box` placé dans le bouton. Une **case à cocher**
utilise `Checkbox`, une **liste déroulante** utilise `Select` avec des options
séparées par `|`, et une **barre de menus** utilise le format
`Titre:Action1,Action2,-,Action3|Autre:...` (`-` insère un séparateur). Les
actions de menu appellent `onMenuAction()` dans la classe de base.

Petites améliorations d’usage : le canevas a le focus dès la sélection d’un
contrôle ; les flèches déplacent la sélection de 1 px et `Maj+Flèches` de
10 px, `Ctrl+D` la duplique avec un nom `_copy` unique, `Suppr` / `Retour
arrière` la retire et `Échap` la désélectionne. Le bouton **Grille** active
l’aimantation des dépôts, déplacements et champs de position ; l’état est
visualisé par le bouton et le canevas affiche alors une grille claire. Le champ
**Pas** (4–32 px) règle l’espacement de la grille visible et de l’aimantation.
Le champ **Marge** (0–96 px, 16 px par défaut) règle l’inset d’aimantation et
les lignes de marge bleues. Le bouton **Guides** active l’alignement sur les
bords et centres des autres contrôles (seuil 6 px) : des lignes orange indiquent
l’alignement retenu et des lignes violettes marquent le centre du canevas, avec
aimantation possible. Des lignes vertes matérialisent les espacements réguliers
entre contrôles ; le contrôle peut s’aimanter avant, après ou entre deux voisins
avec un écart identique. Une étiquette indique la distance en pixels au milieu
de chaque espacement retenu. Les quatre écarts aux bords du canevas sont cotés
en bleu et la distance au voisin le plus proche en orange, avec un segment tracé
à la longueur réelle. Le bouton **Repères : N/5** ouvre un filtre pour masquer
indépendamment les marges, le centre, les alignements, les espacements et le
voisin ; un type masqué ne participe plus à l’aimantation. Le même popover
permet de régler le **seuil d’aimantation** (0–24 px, 6 px par défaut). Les
repères et les cotes restent affichés pour le contrôle sélectionné
après le glissement et suivent les déplacements clavier ou les changements de
propriétés. La largeur et la hauteur
du canevas sont éditables dans le panneau de propriétés (**Appliquer la
taille**) : les contrôles sont replacés dans les nouvelles limites. Les boutons
d’en-tête et `Ctrl+Z` / `Ctrl+Maj+Z` (ou `Ctrl+Y`) annulent et rétablissent les
50 dernières modifications du formulaire ; changer de formulaire réinitialise
l’historique. Les états de la grille, des guides et du filtre des repères, le
pas, la marge et le seuil de repli ainsi que la taille de la fenêtre sont
conservés dans `designer-settings.json` du profil utilisateur ; l’activation de
la grille et des guides, le pas, la marge, le seuil et le filtre des repères
courants sont aussi enregistrés dans chaque `.form.json`. Le bouton icône
de réinitialisation, à droite de **Guides**, rétablit grille active, guides
actifs, pas de 8 px, marge de 16 px, seuil de 6 px et fenêtre de 1240 × 800 ;
l’action est immédiate et confirmée dans la barre d’état.

Le bouton **Choisir un fichier** ouvre un `AssetPicker` ancré, qui liste les
fichiers de `assets/` et propose **Parcourir le système…** via `GtkFileDialog`.
Le dialogue système est ouvert après fermeture du popover ; ses filtres
d’images acceptent aussi les extensions en majuscules (`.JPG`, `.PNG`…). Le
chemin sélectionné est converti en chemin relatif au projet quand il se trouve
sous la racine, sinon conservé en chemin absolu canonicalisé (un `~` saisi est
développé via `HOME`). Les images externes sont donc prévisualisées par
`GtkImage` depuis leur chemin absolu et le code généré par `FormDocument`
développe `~` à l’exécution. Les champs de propriétés appliquent aussi la
modification sur `Entrée`, sans devoir cliquer sur **Appliquer**.

![Sélecteur d'assets](screenshot-asset-picker.png)

**Enregistrer et générer** écrit `.cyonima/forms/<nom>.form.json`,
`src/Forms/<Nom>Base.php` et `src/Forms/<Nom>.php`. Le nom d’un contrôle devient
une propriété PHP publique de la classe de base ; les événements cochés
(`Sur clic`, `Sur double-clic`, `Sur modification`, `Sur activation`) sont
câblés vers des méthodes `on<Nom><Événement>()` que le développeur implémente
dans la sous-classe utilisateur, préservée entre les générations.

## IntelliSense

![Popup IntelliSense](screenshot-intellisense.png)

Après filtrage local (préfixe `strl`), la liste ne garde que `strlen` et se
redimensionne :

![Popup IntelliSense filtré](screenshot-intellisense-filter.png)

- déclenchement automatique **180 ms** après une frappe quand le préfixe fait
  au moins 2 caractères (ou après `.`/`>` quand un serveur LSP est actif) ;
- `Ctrl+Espace` force la liste ;
- popup **ancré au curseur** : `gtk_text_view_get_cursor_locations()` +
  `gtk_popover_set_pointing_to()` ;
- **sans LSP** : suggestions PHP intégrées (`PhpIntellisense`) — mots-clés et
  fonctions avec signatures ;
- **avec LSP** : résultats du serveur, repli local si la réponse est vide ;
- **filtrage local pendant la frappe** : tant que le préfixe s'allonge, la
  liste est filtrée sans nouvelle requête. Le popover est masqué pendant la
  frappe (l'éditeur garde le focus), puis réaffiché **90 ms** après la dernière
  touche avec la taille correcte ;
- une nouvelle requête n'est faite que si le préfixe est raccourci, change de
  mot, ou si la liste est fermée ;
- après insertion, une fenêtre de suppression de 400 ms évite le
  redéclenchement (le buffer émet deux signaux `changed`).

## Schéma d'éditeur

`src/UI/Theme.php` embarque un schéma GtkSourceView `vs-dark` (XML) et l'installe
au démarrage :

1. écriture dans `$TMPDIR/cyonima-styles/vs-dark.xml` ;
2. `append_search_path()` puis `force_rescan()` sur le gestionnaire de schémas ;
3. repli sur `Adwaita-dark` si le chargement échoue.

Les couleurs suivent VS Dark : mots-clés `#569cd6`, chaînes `#ce9178`,
commentaires `#6a9955`, types `#4ec9b0`, fonctions `#dcdcaa`, variables
`#9cdcfe`.

## Personnalisation

Tout le chrome est dans la constante `Theme::CSS` : classes `.activity-bar`,
`.side-panel`, `.panel-header`, `.tab`, `.statusbar`, `.menu-item`. Modifier la
constante suffit à changer le thème, aucune ressource externe n'est requise.

## Écarts assumés avec Visual Studio

- les menus (Fichier, Édition, Affichage…) déclenchent les actions principales,
  mais restent gérés par l'IDE plutôt que par des `GAction` partagées ;
- la barre de titre garde les boutons de fenêtre GNOME, simplement aplatis ;
- la palette mémorise les commandes récentes mais ne permet pas de
  personnaliser les raccourcis ;
- l'intégration Git couvre le statut local, les branches, le merge, les
  conflits, le fetch/pull/push et le suivi distant, mais pas la gestion des
  identifiants/SSH ni le rebase interactif ;
- les solutions affichent plusieurs racines dans le navigateur, et la
  recherche projet comme les symboles couvrent toutes les racines ; l'exécution
  reste limitée au projet principal ;
- les couleurs du terminal VTE viennent du thème système, pas du CSS.
