# Changelog

Toutes les dates sont au format AAAA-MM-JJ.

## [Unreleased]

## [0.31.0] — 2026-12-15

Trente-et-unième version : barre d’outils contextuelle et raccourcis Visual Studio.

- IDE : `EditorToolbar` avec Enregistrer, Exécuter, Compiler, Déboguer, Point d’arrêt et Exporter, activés selon le document, le projet et l’état du débogueur ;
- IDE : libellé contextuel du langage et du document courants, boutons actifs pour point d’arrêt et débogage ;
- IDE : `F5` exécute, `F7` compile en natif, `F9` ajoute/retire un point d’arrêt sur la ligne du curseur ;
- IDE : `Breakpoints` par fichier, marques de marge `cyonima-breakpoint` et transmission de tous les points d’arrêt à Xdebug à la connexion.

## [0.30.0] — 2026-12-15

Trentième version : arborescence de solution à la Visual Studio.

- IDE : `FileBrowser` en mode arborescent avec racines et dossiers repliables, tri dossiers/fichiers et révélation des ancêtres ;
- IDE : épinglage de fichiers et dossiers sous l’en-tête ÉPINGLÉS, avec désépinglage et ouverture/révélation ;
- IDE : navigation clavier ↑↓, → pour déplier, ← pour replier ou remonter, Espace pour basculer, Entrée pour ouvrir, F2/Suppr pour les actions ;
- IDE : le filtre reste plat et révèle le dossier sélectionné dans l’arbre.

## [0.29.0] — 2026-12-15

Vingt-neuvième version : liste d’erreurs à la Visual Studio dans l’IDE.

- diagnostics : conservation du `code` texte ou numérique fourni par le LSP dans `Diagnostics` ;
- IDE : `ProblemsPanel` en colonnes **Code**, **Description**, **Fichier** et **Ligne**, avec repli de la source dans la colonne Code ;
- IDE : filtres combinables de sévérité et de source, recherche texte insensible à la casse et résumé des lignes masquées ;
- IDE : navigation `F8` / `Maj+F8` limitée aux lignes visibles et message dédié lorsqu’aucun problème ne correspond.

## [0.28.0] — 2026-12-15

Vingt-huitième version : boîte à outils du concepteur à la Visual Studio.

- concepteur : `Toolbox` avec recherche insensible à la casse sur type, nom, description et catégorie ;
- concepteur : groupes TEXTE, INTERACTIONS, MÉDIA et STRUCTURE repliables, dépliés temporairement pendant une recherche ;
- concepteur : sélection visuelle d’un outil, ajout par double-clic en cascade ou glisser-déposer à la position visée ;
- concepteur : message Aucun contrôle correspondant lorsque la recherche ne renvoie rien.

## [0.27.0] — 2026-12-15

Vingt-septième version : grille de propriétés du concepteur à la Visual Studio.

- concepteur : `PropertyGrid` avec catégories repliables, tri Catégories / A→Z, filtre insensible à la casse et volet de description ;
- concepteur : ligne active, libellés et visibilités adaptés au type de contrôle, masquage des propriétés non applicables ;
- concepteur : bascule entre l’objet Formulaire (sans sélection) et l’objet Contrôle (sélection courante) ;
- documentation : rapprochement de l’expérience du concepteur avec Visual Studio Community.

## [0.26.0] — 2026-12-15

Vingt-sixième version : images externes du concepteur et nommage public.

- concepteur : images externes par chemin absolu canonicalisé, `~` développé dans le code généré ;
- concepteur : filtres d’images insensibles à la casse et parcours système différé après le popover ;
- concepteur : `Entrée` applique les propriétés sans cliquer sur **Appliquer** ;
- nommage : l’application publique s’appelle **Cyonima-PHP-IDE** dans l’interface, les paquets et la documentation.

## [0.25.0] — 2026-12-15

Vingt-cinquième version : enregistrement et fermeture groupés dans l’IDE.

- IDE : Enregistrer tout (`Ctrl+Alt+S`) sur tous les documents modifiés ;
- IDE : Fermer les autres onglets et Fermer tous les onglets, refusés si un onglet est modifié ;
- IDE : garde-fou à la fermeture de la fenêtre avec confirmation « Fermer sans enregistrer » ;
- IDE : `EditorSession::dirtyPaths` et factorisation de l’enregistrement d’un document.

## [0.24.0] — 2026-12-15

Vingt-quatrième version : panneau Fichiers ouverts dans l’IDE.

- IDE : liste des documents ouverts avec nom, dossier relatif, point modifié et ligne active ;
- IDE : activation au clic, fermeture par ×, synchronisation avec onglets, renommages, déplacements et suppressions ;
- IDE : bouton de barre d’activité, entrée dans le menu Affichage et commande de palette.

## [0.23.0] — 2026-12-15

Vingt-troisième version : filtre en direct de l’explorateur.

- IDE : champ Filtrer les fichiers… avec recherche récursive par chemin relatif ;
- IDE : préfixe des racines en multi-projets, exclusions des dossiers lourds et limite de 500 résultats ;
- IDE : clic fichier pour ouvrir, clic dossier pour naviguer et vider le filtre ;
- IDE : commande de palette pour effacer le filtre.

## [0.22.0] — 2026-12-15

Vingt-deuxième version : presse-papiers de fichiers dans l’explorateur.

- IDE : Couper, Copier et Coller ici dans le menu contextuel ;
- IDE : copie réutilisable et déplacement avec vidage du presse-papiers après succès ;
- IDE : refus des collisions et de la copie/déplacement d’un dossier dans lui-même ;
- IDE : déplacement mettant à jour onglets, vue secondaire, LSP, fichiers récents et index.

## [0.21.0] — 2026-12-15

Vingt-et-unième version : terminaux multiples à onglets dans l’IDE.

- IDE : onglets VTE avec création, fermeture, renommage et navigation ;
- IDE : bouton + pour lancer un shell dans la racine du projet, bouton × pour fermer ;
- IDE : redirection des écritures et commandes vers le terminal actif ;
- IDE : commandes de palette et menu Affichage dédiées aux terminaux.

## [0.20.0] — 2026-12-15

Vingtième version : menu contextuel de l’explorateur et opérations sur les entrées.

- IDE : clic droit sur une entrée pour ouvrir, dupliquer, renommer, supprimer et créer dans le dossier ciblé ;
- IDE : duplication récursive des dossiers et fichiers (`nom-copie`, `-copie-2`…) ;
- IDE : suppression des dossiers vides uniquement, refus si des fichiers ouverts sont concernés ;
- bindings : `GtkGestureSingle::setButton` généré pour le clic droit.

## [0.19.0] — 2026-12-14

Dix-neuvième version : opérations de fichiers dans l’IDE.

- IDE : création de fichiers et dossiers depuis l’explorateur (`Ctrl+N`, `Ctrl+Shift+N`) ;
- IDE : renommage et suppression du fichier courant, avec confirmation ;
- IDE : mise à jour des onglets, de la vue secondaire, du LSP, des fichiers récents et des index ;
- IDE : helpers `ProjectFiles` et popovers de saisie/confirmation.

## [0.18.0] — 2026-12-14

Dix-huitième version : tableaux d’union dans le compilateur natif.

- compilateur natif : `array<int|string>`, `array<string,A|B|null>`, éléments `object` et nullable ;
- compilateur natif : fusion automatique des littéraux hétérogènes compatibles en union ;
- compilateur natif : lecture, écriture, `foreach`, `in_array`, `??` et rétrécissement sur éléments d’union ;
- compatibilité : frontière mise à jour, tableaux hétérogènes compatibles supportés.

## [0.17.0] — 2026-12-14

Dix-septième version : coalescence sûre sur clé ou index absent.

- compilateur natif : `$tableau[$clé] ?? $défaut` sans exception si la clé ou l’index est absent ;
- compilateur natif : fallback aussi déclenché par une valeur `null` ;
- compilateur natif : fusion typée du résultat (même type, assignabilité, `float`, union, `T|null`) ;
- compatibilité : la sonde PSR-3 exerce un contexte vide et une clé absente.

## [0.16.0] — 2026-12-14

Seizième version : défauts de collections vides et type `object`.

- compilateur natif : valeur par défaut `[]` pour paramètres et propriétés (liste ou table selon l’annotation) ;
- compilateur natif : type `object` en paramètre, retour, propriété, union et `instanceof` ;
- compilateur natif : préservation des valeurs par défaut lors de l’application des annotations de docblock ;
- compatibilité : sondes PSR-3/PSR-11 mises à jour (défaut `[]` et retour `string|object`).

## [0.15.0] — 2026-12-14

Quinzième version : mesure de compatibilité PSR-3 et PSR-11.

- compatibilité : les bibliothèques peuvent avoir une sonde exécutée par `cyonima-compat` ;
- compatibilité : `psr/log` et `psr/container` passent en partiel avec des interfaces adaptées compilées ;
- documentation : blocages réels identifiés (`log($level)` non typé, `mixed[]`, valeurs par défaut `[]`, `get()` sans type de retour).

## [0.14.0] — 2026-12-14

Quatorzième version : types union et rétrécissement de type dans le
compilateur natif.

- compilateur natif : `int|string`, `string|Stringable`, `A|B|null` en `CyValue` taggé ;
- compilateur natif : rétrécissement par `is_int`, `is_string`, `is_float`, `is_bool`, `is_null`, `instanceof` et comparaison à `null` ;
- compilateur natif : combinaisons `!`, `&&`, `||` et retours anticipés ;
- compilateur natif : unions en paramètres, retours, propriétés et promotion de constructeur ;
- compilateur natif : `is_int`, `is_string`, `is_float`, `is_bool`, `is_object`, `is_null` natifs.

## [0.13.0] — 2026-12-14

Treizième version : itération SPL typée dans le compilateur natif.

- compilateur natif : interfaces `Traversable`, `Iterator` et `IteratorAggregate` ;
- compilateur natif : `foreach` sur une classe concrète `Iterator` avec `rewind`/`valid`/`current`/`key`/`next` ;
- compilateur natif : `IteratorAggregate::getIterator()` retournant une classe concrète ;
- compilateur natif : `current()`/`key()` covariants avec les retours `mixed` de SPL ;
- compilateur natif : sonde de compatibilité SPL étendue à l’itération.

## [0.12.0] — 2026-12-14

Douzième version : les enums peuvent implémenter des interfaces, avec boxage
automatique, dispatch via vtable et `instanceof` résolu à la compilation.

- compilateur natif : `enum X implements I` avec contrôle des signatures ;
- compilateur natif : boxage des enums vers les interfaces (paramètres, retours, propriétés, éléments de tableau) ;
- compilateur natif : dispatch des méthodes d’interface, `Countable`/`Stringable` et conversions nullables ;
- compilateur natif : `instanceof` sur un enum résolu à la compilation.

## [0.11.0] — 2026-12-14

Onzième version : ergonomie du compilateur natif — promotion de propriétés
dans le constructeur et type de retour `never`.

- compilateur natif : promotion de propriétés dans le constructeur (`public readonly`, visibilité, virgule finale) ;
- compilateur natif : type de retour `never` (toutes les branches par `throw`).

## [0.10.0] — 2026-12-11

Dixième version : consolidation du compilateur natif — classes readonly,
constantes typées, helpers de tableaux et de chaînes, court-circuit `?->`
propagé sur toute la chaîne.

- compilateur natif : court-circuit `?->` propagé sur toute la chaîne ;
- compilateur natif : classes `readonly` (toutes propriétés readonly) ;
- compilateur natif : constantes de classe/interface/enum typées ;
- compilateur natif : `str_ends_with`, `str_repeat`, `array_keys`, `array_values`, `in_array`.

## [0.9.0] — 2026-12-11

Neuvième version : grande tranche compilateur natif — enums complets, traits,
arguments nommés et valeurs par défaut, ternaire, `readonly`, `??=` et
destructuration.

- compilateur natif : arguments nommés pour fonctions, méthodes, constructeurs, appels statiques et `parent::` ;
- compilateur natif : valeurs par défaut scalaires ou `null` des paramètres ;
- compilateur natif : traits (`trait`, `use A, B;`, composition et override) ;
- compilateur natif : enums unitaires (`enum`, `Enum::Case`, `->name`) ;
- compilateur natif : enums backed (`: string`/`: int`, `->value`, `from`, `tryFrom`) ;
- compilateur natif : méthodes d’instance et constantes d’enum ;
- compilateur natif : `match` avec sujet et résultats de type enum ;
- compilateur natif : méthodes statiques d’enum et appels `self::` ;
- compilateur natif : traits utilisés par les enums (méthodes et constantes) ;
- compilateur natif : constantes d’enum référençant une case (`self::Case`) ;
- compilateur natif : enums nullables représentés par `CyOptInt`, sans sentinelle `-1` ;
- compilateur natif : opérateur ternaire `? :` et forme courte `?:` ;
- compilateur natif : propriétés `readonly` (initialisation dans le constructeur) ;
- compilateur natif : affectation `??=` sur variables, propriétés et index ;
- compilateur natif : `??=` évalue la base de la cible une seule fois ;
- compilateur natif : `??=` traite une clé ou un index absent comme `null` ;
- compilateur natif : destructuration `[$a, $b]` et `['clé' => $a]` ;
- compilateur natif : destructuration avec valeurs par défaut et clés absentes ;
- compilateur natif : adaptations de traits `insteadof` et `as alias` ;
- compilateur natif : court-circuit `?->` propagé sur toute la chaîne ;
- compilateur natif : classes `readonly` (toutes propriétés readonly).
- compilateur natif : ternaire non associatif, parenthèses obligatoires pour les chaînes.

## [0.8.0] — 2026-12-10

Huitième version : performance de l’éditeur, extensions PHP vérifiées dans les
paquets, nullsafe `?->` dans le compilateur natif et navigation des problèmes.

- en-têtes persistants (« sticky scroll ») des classes et fonctions PHP dans l’éditeur ;
- icônes d’erreur et d’avertissement dans la marge de l’éditeur ;
- chevrons de pliage cliquables dans la marge (replier/déplier un bloc) ;
- PHP embarqué (AppImage, Flatpak) : extension `tokenizer` activée pour le pliage ;
- éditeur : rafraîchissement différé (250 ms) et cache par version pour le pliage et les en-têtes collants ;
- packaging : vérification des extensions PHP embarquées (`tokenizer`, `ffi`, `mbstring`, `sqlite3`, `curl`) par les tests AppImage/Flatpak et par la suite PHPUnit ;
- compilateur natif : `catch (A | B $e)` multi-types ;
- compilateur natif : opérateur nullsafe `?->` (propriétés et méthodes) ;
- panneau Problèmes : navigation `F8` / `Maj+F8` avec bouclage ;
- le texte replié reste inclus dans la lecture du buffer (enregistrement, lint, LSP).

## [0.7.0] — 2026-12-10

Septième version : retours du compilateur et du lint directement dans
l’éditeur, formatage à l’enregistrement, pliage de code, vue secondaire et
édition groupée dans le concepteur.

- diagnostics du compilateur et de `php -l` surlignés dans l’éditeur et le panneau Problèmes ;
- formatage (Pint/php-cs-fixer) et lint à l’enregistrement, configurables dans les préférences ;
- pliage de code par bloc (`Ctrl+Shift+[`) et dépliage global (`Ctrl+Shift+]`) ;
- vue secondaire pouvant afficher un second fichier indépendant ;
- concepteur : multi-sélection (Ctrl/Maj+clic), déplacement et suppression
  groupés, alignement et répartition.

## [0.6.0] — 2026-12-10

Sixième version : navigation et édition avancées de l’IDE, recherche et
symboles multi-racines, et outillage Git par hunk/blame/conflits.

- fil d’Ariane cliquable au-dessus de l’éditeur (fichier, namespace, classe, méthode) ;
- panneau Plan du document avec les symboles du buffer courant ;
- historique d’annulation/rétablissement propre à chaque document (un buffer GtkSourceView par fichier) ;
- éditeur scindé vertical partageant le buffer courant (`Ctrl+\`) ;
- remplacement sélectif d’un résultat de recherche, avec bouton par ligne ;
- recherche et remplacement projet sur toutes les racines d’une solution ;
- Git par hunk (indexer/désindexer un hunk) et blame ligne à ligne dans le panneau Sortie ;
- édition inline de la version courante depuis le panneau Diff, avec surlignage des lignes ajoutées ;
- éditeur de conflits Git à trois volets (Mien/Base/Leur), aperçu et indexation après résolution ;
- recherche de symboles sur toutes les racines d’une solution ;
- lanceur de tests PHPUnit/harnais avec panneau TESTS et résultats cliquables.

## [0.5.0] — 2026-12-09

Cinquième version : compatibilité desktop mesurée, `mbstring`/SPL partiels,
et briques bureau natives (fichiers, presse-papiers, notifications, PDF,
impression, glisser-déposer).

- matrice de compatibilité desktop (`spec/compatibility.json`, `bin/cyonima-compat`) et sondes CI ;
- `mbstring` UTF-8 partiel dans le runtime natif (`mb_strlen`, `mb_substr`, `mb_strtolower`, `mb_strtoupper`, `mb_strpos`, `mb_check_encoding`, `mb_str_split`) ;
- interface native `Countable` et `count($objet)` compilé ;
- interface native `Stringable` pour `echo`, la concaténation et les paramètres typés ;
- frontière du profil natif documentée : pas de `mixed` ni de tableaux hétérogènes, bibliothèques dépendantes laissées à l’interpréteur ;
- dialogues fichiers natifs `GtkFileDialog` (ouvrir, enregistrer sous, choisir un dossier) et raccourcis `Ctrl+O` / `Ctrl+Shift+S` dans l’IDE ;
- presse-papiers natif `GdkClipboard` (écriture, lecture asynchrone) et actions IDE copier/ouvrir le chemin ;
- notifications système `GNotification` à la fin des exports et action de test ;
- export PDF via Cairo (`PdfDocument`) avec rendu Markdown simple et notification de fin ;
- API natives compilées `ui_open_file`, `ui_save_file`, `ui_select_folder`, `ui_clipboard_set/get`, `ui_notify`, `ui_export_pdf`, `ui_print` et `ui_on_drop` ;
- glisser-déposer de fichiers dans l’IDE (`DropTarget`) et dans les applications compilées ;
- impression native multi-pages (`ui_print`) avec pagination par blocs de lignes ;
- filtres de dialogues fichiers dans l’IDE (`FilePicker`) et côté compilé (`ui_open_file_filtered`, `ui_save_file_filtered`) ;
- fichiers récents de l’IDE (`RecentFiles`) avec sélection rapide et purge.

## [0.4.0] — 2026-12-09

Quatrième version : erreurs runtime capturables, tables à clés entières,
finitions IDE, paramètres par référence et navigateur multi-racines.

- erreurs runtime d’index/clé levées comme exceptions `string` capturables ;
- tables associatives à clés entières `array<int,T>` ;
- aperçu diff avant remplacement global dans la recherche projet ;
- barre d’onglets défilante ;
- historique des commandes de la palette ;
- recherche de symboles étendue aux constantes, propriétés et cas d’énumération ;
- paramètres par référence `&$x` pour les fonctions, méthodes et constructeurs ;
- navigateur multi-racines pour les solutions.

## [0.3.0] — 2026-12-09

Troisième version : finitions du compilateur PHP, callables avec tableaux,
includes statiques et exceptions `Throwable`.

- `match` sans `default` (exception `string` si aucune branche ne correspond) ;
- `isset` avec plusieurs accès indexés (ET logique) ;
- `++`/`--` préfixes et postfixes, affectations combinées `+= -= *= /= %= .=` ;
- valeurs par défaut des propriétés instance et statiques ;
- `instanceof` classes, interfaces, `self`/`parent`/`static` et nullables ;
- `clone` avec `__clone(): void` ;
- classes `final` et méthodes `final` ;
- callables et closures avec tableaux annotés en paramètres/retours ;
- `require`/`include` statiques à chemin littéral, imbriqués et dédupliqués ;
- `Throwable`, `Error` et `catch` d’interface.

## [0.2.0] — 2026-12-08

Deuxième version : compilateur PHP nettement élargi, IDE plus rapide et Git
distant, solutions multi-projets.

### Compilateur

- namespaces avec accolades, `use const`, `use` groupé et autoload PSR-4
  statique ;
- constantes globales, de classe et d’interface, expressions constantes
  calculées et `use const` ;
- `static::`, `parent::` statique, visibilité des méthodes et des propriétés ;
- indexation imbriquée, tableaux imbriqués et décodage JSON imbriqué ;
- scalaires nullables `?int`/`?float`/`?bool`, éléments `array<?T>` et
  opérateur `??` ;
- interpolation complexe `"{$matrix[0][1]}"` et expressions arbitraires ;
- `json_decode_array_array_*` / `json_decode_map_array_*`.

### IDE

- index mémoire incrémental pour la recherche projet ;
- onglets réorganisables par glisser-déposer ;
- Git distant : fetch/pull/push, suivi `↑↓` et résolution de conflits
  `ours`/`theirs` ;
- solutions multi-projets `.cyonima/solution.json` et options
  `--solution`/`--solution-project` ;
- `composer.json` généré dans les nouveaux projets ;
- version affichée dynamiquement depuis `VERSION`.

## [0.1.0] — 2026-12-07

Première version publique de Cyonima-PHP-IDE : IDE PHP GTK4, compilateur natif,
packaging et couche jeu.

### IDE

- fenêtre de démarrage, création/ouverture de projets, licences et assets ;
- éditeur PHP multi-onglets (GtkSourceView 5), LSP, IntelliSense, Xdebug ;
- navigation LSP : définition, références, renommage, code actions,
  formatage de sélection, hover, signature help et symboles de document ;
- positions LSP UTF-16 et gestion des emojis ;
- Git, terminal VTE, problèmes, sortie, diff, aperçu Markdown ;
- recherche/remplacement, navigation rapide fichiers et symboles ;
- concepteur d’interfaces GTK avec formulaires, événements et export natif ;
- palette du concepteur illustrée par icônes, descriptions et catégories ;
- colonne gauche scrollable et boutons maximiser/plein écran ;
- palette de l’éditeur de scènes et actions principales avec icônes ;
- aperçu réel des tuiles du tileset dans la palette et le canevas de scène ;
- calques de tilemap imbriqués, duplication, renommage, ordre, opacité,
  visibilité et verrouillage ;
- opacité par entité (rectangles, textes, sprites, tilemaps) avec curseur
  graphique ;
- opacité des animations 2D et des sprites, composition sur `AnimatedSprite` ;
- tween de fondu d’opacité (`Tween::opacity`), tween générique (`Tween::of`),
  `Vector2Tween`, `ColorTween`, séquences `then`, groupes parallèles `with`,
  easing par segment (`thenEased`/`withEased`), courbes
  quad/cubic/quart/back/bounce/elastic, courbes cubic-bezier personnalisées,
  préréglages CSS (`ease`, `easeIn`, `easeOut`, `easeInOut`), délai de
  démarrage, héritage de courbe, pause/reprise, répétition ;
- repères 0/50/100 et champ numérique synchronisé sur le curseur d’opacité ;
- zoom 50–150 %, grille visuelle et magnétisme 16 px du canevas ;
- ordre des calques (devant/derrière, premier/arrière-plan) ;
- tweens d’opacité, de position et de taille par entité de scène, exportés en
  `Tween` natif avec durée, délai, easing et modes `once`/`loop`/`yoyo` ;
- tweens de couleur par entité, exportés en `ColorTween` et prévisualisés en
  RGB ;
- tweens de rotation par entité, exportés en `rotate(deg_to_rad(...))` et
  prévisualisés en CSS ;
- tweens de taille de police pour les textes ;
- plusieurs pistes d’animation par entité, avec sélecteur de piste et timeline
  par piste ;
- réordonnancement des pistes (monter/descendre) ;
- édition directe du début et de la durée dans la timeline, fenêtre 5/15/60 s ;
- bloc `collision` par entité et tween de rayon avec cercle de debug ;
- tilemaps hexadécimales (16 tuiles, palette `0-9`/`A-F`) ;
- logique de jeu exportée : joueur, vitesse, entrées flèches et collisions
  AABB ;
- animations de sprites exportées (frames, fps, boucle) ;
- collisions 3D (`Vector3`, `Aabb3D`, `Collision3D`) ;
- éclairage 3D directionnel avec normales et ambiance ;
- graphe de scène `Node3D` (hiérarchie, positions monde, dessin) ;
- primitives de chaînes `explode`, `implode`, `strpos` ;
- chargement de modèles OBJ en fil de fer (`ObjModel`) ;
- textures 3D PNG sur cubes (`texturedCube`, UV et cache GL) ;
- transparence triée (`blend`, `queueCube`, `flushCubes`) ;
- tableaux d’objets typés (`array<T>`, `array<string,T>`) ;
- `break` et `continue` dans les boucles ;
- tableaux nullables `?array<T>` et `?array<string,T>` ;
- namespaces multiples par fichier et `use function` ;
- indexation et ajout directs sur les propriétés tableaux ;
- `static::` (comme `self::`) et visibilité des méthodes ;
- `use` groupé de classes et de fonctions ;
- tableaux imbriqués et `json_encode` de structures imbriquées ;
- `json_decode_array_array_*` et `json_decode_map_array_*` (deux niveaux) ;
- scalaires nullables `?int`, `?float` et `?bool` ;
- constantes globales et namespacées, `use const` et groupes ;
- visibilité des propriétés instance et statiques ;
- `parent::` statique ;
- indexation imbriquée et ajouts chaînés ;
- éléments de tableau nullables `array<?T>` et `array<string,?T>` ;
- constantes de classe `Classe::NOM`, `self::`, `static::` et `parent::` ;
- opérateur `??` avec évaluation paresseuse de l’alternative ;
- autoload PSR-4/Composer statique opt-in ;
- namespaces avec accolades, y compris `namespace { ... }` global ;
- expressions constantes calculées (arithmétique, concaténation, logique) ;
- constantes d’interface, héritées par `extends` et `implements` ;
- interpolation complexe `"{$matrix[0][1]}"` et expressions arbitraires ;
- index mémoire incrémental pour la recherche projet ;
- onglets réorganisables par glisser-déposer ;
- Git distant (fetch/pull/push, suivi) et résolution ours/theirs ;
- solutions multi-projets (`.cyonima/solution.json`, `--solution`) ;
- `composer.json` généré pour les nouveaux projets ;
- panneau ANIMATION de l’éditeur de scènes (propriété, départ/arrivée, durée,
  délai, courbe, mode) ;
- duplication de l’animation vers toutes les entités sélectionnées ;
- timeline des entités animées avec curseur de scrubbing 0–60 s ;
- détachement propre des popovers de listes déroulantes à la fermeture ;
- aperçu animé des tweens de scène dans le canevas (lecture/arrêt, sans
  modifier le document) ;
- sélection multiple, alignement, distribution et duplication en ligne/colonne ;
- visibilité et verrouillage des entités ;
- miniatures des scènes, aperçu au survol et navigation clavier ;
- en-têtes de sections illustrés dans le concepteur et l’éditeur de scènes ;
- éditeur de scènes 2D : sprites, rectangles, textes, tilemaps et peinture de
  tuiles ;
- session, autosave, récupération après arrêt brutal ;
- préférences globales et configurations d’exécution par projet ;
- outils PHP : `php -l`, Pint/php-cs-fixer, PHPStan/Psalm ;
- confiance des projets et blocage des exécutions non approuvées.

### Compilateur et runtime

- pipeline lexer → parser → AST → analyse sémantique → IR → C11 → `gcc` ;
- classes, héritage, interfaces, closures, collections, namespaces,
  multi-fichiers ;
- runtime mémoire centralisé avec GC mark-sweep ;
- modules natifs SQLite, fichiers, math, TA-Lib, Ops/SSH, audio, manettes,
  OpenGL, libcurl et libssh2 ;
- couche jeu 2D/3D : Cairo, textures, audio miniaudio, libmanette, tilemaps,
  animations, collisions et GtkGLArea.

### Packaging et CI

- bundle portable, AppImage et Flatpak ;
- métadonnées AppStream et préparation Flathub ;
- CI Ubuntu 24.04 et Fedora 41, TA-Lib compilé depuis les sources ;
- sanitizers ASan/UBSan, fuzz lexer/parser et 1870+ tests automatisés.

### Limites connues

- sous-ensemble PHP strict, pas de compatibilité PHP complète ;
- positions LSP en UTF-8, pas encore UTF-16 ;
- pas de thème clair ni d’internationalisation ;
- éditeur de scènes 2D uniquement, sans calques ;
- moteur 3D immédiat sans modèles ni éclairage avancé ;
- pas encore de soumission Flathub effective.

[0.3.0]: https://github.com/LudovicBoudi/Cyonima-PHP-IDE/releases/tag/v0.3.0
[0.2.0]: https://github.com/LudovicBoudi/Cyonima-PHP-IDE/releases/tag/v0.2.0
[0.1.0]: https://github.com/LudovicBoudi/Cyonima-PHP-IDE/releases/tag/v0.1.0
