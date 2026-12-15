# Décisions d'architecture (ADR)

Décisions actées le 19/11/2026. Chaque ADR est contraignante jusqu'à
révision explicite.

---

## ADR-001 — Périmètre des bindings M1 : stack GNOME complet

**Statut :** accepté

**Décision :** le jalon M1 couvre les quatre bibliothèques dès le départ :
GTK4, libadwaita, GtkSourceView5 et VTE.

**Contexte :** libadwaita définit la structure même des applications
(`AdwApplication`, `AdwApplicationWindow`, `AdwHeaderBar`, `AdwNavigationView`,
`AdwPreferencesWindow`, `AdwToast`). Le rétrofitter après coup impose de
réécrire tout le code applicatif. À l'inverse, GtkSourceView5 (éditeur de code,
coloration PHP) et VTE (terminal) sont des widgets feuilles, mais ils sont
indispensables à la cible IDE et leur surface est faible.

**Surface mesurée (typelib) :** Gtk 4.0 = 889 types, Adw 1 = 178,
GtkSource 5 = 130, Vte 3.91 = 41, GObject 2.0 = 312.

**Conséquences :**
- M1 plus long (≈ 6–10 semaines au lieu de 4–8), première fenêtre plus tardive.
- Le sous-ensemble curaté reste nécessaire : on ne génère pas 1 550 types,
  on en expose ~120–150 au départ.
- Flatpak `org.gnome.Platform` fournit les quatre bibliothèques : cohérent
  avec ADR-005.

---

## ADR-002 — Deux couches : bindings bruts + façade orientée objet

**Statut :** accepté

**Décision :**
1. `Cyonima\Gtk\Raw\*` — généré mécaniquement depuis les `.typelib`, miroir
   fidèle du C, sans sucre syntaxique.
2. `Cyonima\UI\*` — façade OO écrite à la main : `new Label('…')`,
   `$button->onClicked(...)`, avec `->raw()` comme échappatoire.

**Contexte :** un générateur qui produit directement une API « jolie » doit
encoder des choix de design et devient impossible à régénérer quand GTK évolue.
La couche brute reste testable par différentiation et régénérable ; la couche
facade est le seul endroit où l'on met du goût.

**Conséquences :**
- Deux fois plus de code à maintenir, mais la partie générée ne s'édite jamais
  à la main.
- Le backend devient remplaçable (extension C, autre toolkit) sans toucher au
  code applicatif.
- `->raw()` doit rester documenté et utilisé dans les tests.

---

## ADR-003 — Modèle d'UI impératif retained-mode

**Statut :** accepté

**Décision :** API impérative orientée objet, widgets persistants, plus des
helpers de composition (`VBox::of()`, `Form::row()`, `Binding::bind()`).
Aucun moteur de re-render, aucun diffing.

**Contexte :** GTK est *stateful*. Les modèles déclaratifs avec re-render
(style React) exigent de diffe un arbre de widgets dont l'état réel vit dans le
C ; c'est un puits sans fond. Un IDE est par nature plein d'état impératif
(onglets, curseurs, éditeurs, arbres de fichiers). GNOME Builder, l'application
la plus proche de notre cible, suit exactement ce modèle.

**Conséquences :**
- La responsabilité de la cohérence de l'UI revient au code applicatif.
- Les helpers doivent rester minces : pas de framework caché.
- Les tests d'UI se font par émission de signaux synthétiques
  (`g_signal_emit_by_name`), déjà validé dans le spike.

---

## ADR-004 — PHP 8.3 minimum

**Statut :** accepté

**Décision :** plancher PHP 8.3. CI sur 8.3, 8.4 et 8.5. Interdiction de la
syntaxe 8.4+ dans les bibliothèques `Raw`/`UI`/runtime.

**Contexte :** PHP 8.1 est EOL depuis décembre 2025, 8.2 est en support
sécurité seulement, Ubuntu 24.04 livre 8.3 et Debian 13 livre 8.4. Le runtime
des applications produites étant embarqué, le plancher ne concerne que le
développement depuis les sources.

**Conséquences :**
- On peut utiliser les classes `readonly`, les constantes de classe typées,
  `json_validate()`.
- Les callbacks FFI sont validés sur 8.3.6 ; un test dédié doit tourner sur
  chaque version de la CI.
- La doc PHP signale que les callbacks FFI ne sont pas supportés sur toutes
  les plateformes libffi : le support se limite à Linux x86_64/aarch64.

---

## ADR-005 — Flatpak pour l'IDE, AppImage pour les apps produites

**Statut :** accepté

**Décision :**
- **IDE** : Flatpak sur `org.gnome.Platform` (49/50/51 disponibles sur Flathub).
- **Applications produites** : AppImage avec GTK bundlé, plus tard export
  Flatpak optionnel.

**Contexte :** le runtime GNOME contient déjà GTK4, libadwaita, GtkSourceView5
et VTE. Empaqueter soi-même ces quatre bibliothèques est du travail inutile et
une source de bugs de version. Pour les applications livrées à des utilisateurs
non-GNOME (KDE, XFCE, minimal), la version de GTK varie trop (4.6 sur Ubuntu
22.04, 4.8 sur Debian 12, 4.14 sur Ubuntu 24.04) : il faut bundler.

**Conséquences :**
- L'IDE demande des permissions Flatpak larges (`--filesystem=host`,
  `--share=network`, `--socket=session-bus`) : c'est le prix d'un outil de dev,
  GNOME Builder fait de même.
- Les apps produites embarquent ~60–120 Mo de runtime selon les backends
  graphiques ; prévoir une option `--system-gtk` pour les binaires légers.
- Le pipeline de build doit produire des AppImages reproductibles (CI).

---

## Règles techniques issues des mesures

### R1 — Ne jamais enregistrer une closure par événement

Mesures du 19/11/2026 :

| Scénario | Volume | Delta RSS |
|---|---|---|
| Signal GTK, handler connecté une fois | 300 000 appels | +1,75 Mo puis plateau |
| Closure convertie à chaque appel (`qsort`) | 500 000 appels | +99 Mo |
| `g_timeout_add` par événement | 100 000 enregistrements | +44 Mo |
| `g_idle_add` par événement | 100 000 enregistrements | +43 Mo |
| `g_idle_add` + `g_source_remove` immédiat | 100 000 enregistrements | +20 Mo |

La fuite est **par conversion closure → pointeur de fonction** (~200–650 o
selon le chemin), pas par invocation. Conséquences :

- un handler de signal connecté une fois peut être appelé des millions de fois ;
- les timers et idle sources doivent être **enregistrés une seule fois** au
  démarrage, puis dépiler des files PHP ;
- tout code qui appelle `g_timeout_add`/`g_idle_add` dans une boucle est
  interdit ;
- un test de RSS en CI doit couvrir la boucle d'événements sur 10 minutes.

### R2 — Aucune exception ne traverse la frontière C

`Throwing from FFI callbacks is not allowed`. Chaque handler est encapsulé
dans un adaptateur qui capture `Throwable`, le stocke, et le remonte après
retour dans PHP.

### R3 — Toute conversion d'API passe par la couche brute

La façade OO ne déclare jamais de `FFI::cdef` ni ne manipule de `CData` : elle
appelle `Cyonima\Gtk\Raw`. Cela garantit que la validation et la gestion des
références restent centralisées.

---

## Notes d'implémentation issues de la tranche M1

Trois écarts assumés par rapport au miroir strict du C :

1. **`GObject.Object` n'est pas généré sous ce nom** : PHP réserve le nom de
   classe `Object`. `Cyonima\Gtk\Raw\RawObject` sert de racine et porte la
   gestion des références, des signaux et des erreurs de callback.
2. **Les interfaces et structs non générés sont opaques** : ils circulent en
   `\FFI\CData` (ex. `GtkStyleProvider`, `GdkDisplay`). La façade convertit
   explicitement quand nécessaire (`->handle()`).
3. **`Symbols::ensureInitialized()`** est appelé par chaque constructeur généré :
   `gtk_init_check()` doit précéder toute création de widget, sinon segfault.

## Notes d'implémentation issues du runtime (M2)

4. **Un seul tick GLib de 16 ms** : tous les timers applicatifs vivent dans une
   file PHP (`Loop::after`), ce qui rend R1 structurel et non déclaratif.
5. **Le dispatcher de signaux est installé par `Application`** : les signaux
   void deviennent des fibres, les signaux à retour booléen restent synchrones.
   `Cyonima\Gtk\Raw` ne dépend pas du runtime : il expose un point d'injection.
6. **Deux niveaux d'asynchrone** : fibres coopératives pour l'I/O et les
   séquences, sous-processus pour le CPU. Une fibre sans point de suspension
   fige l'UI, c'est assumé et documenté.

### Notes d'implémentation Adw (M3)

7. **`g_application_register()` sans `g_application_run()`** : Adw exige le
   signal `startup` avant de créer une `AdwApplicationWindow`, mais on conserve
   la boucle du runtime. `AdwWindow` utilise `AdwToolbarView` + `AdwHeaderBar`
   (`set_titlebar()` est interdit par libadwaita sur ce type de fenêtre).
8. **Deux namespaces = deux `Symbols`** : un handle libffi par bibliothèque
   (`libgtk-4.so.1`, `libadwaita-1.so.0`), avec `adw_init()` dans le bootstrap
   du namespace Adw.

### Notes d'implémentation GtkSourceView/VTE (M4)

9. **Un cdef par signature de signal** : les callbacks libffi doivent connaître
   le type exact des paramètres, sinon un `gint` arrive en `CData`. Les cdefs
   sont générés à la demande et mis en cache par signature.
10. **Constructeurs explicites plutôt que downcast** : `View::get_buffer()`
    renvoie le type déclaré (`GtkTextBuffer`), pas le type réel. On construit
    donc `GtkSourceBuffer` puis on l'injecte via `View::new_with_buffer()`.
11. **Pont VTE** : `spawn_async` (tableaux + callbacks) reste hors du
    générateur ; `Runtime\Vte` construit `argv` en mémoire C et gère la
    callback de spawn.

### Notes d'implémentation IDE (M5)

12. **Lecture du buffer sans shim C** : `GtkTextIter` est une struct publique de
    80 octets, alignement 8 (vérifié via GObject Introspection). `GtkText`
    déclare un blob aligné de cette taille pour appeler `get_text`.
13. **Déconnexion des signaux à la destruction du wrapper** : un GObject
    parenté survit à son wrapper PHP ; sans `g_signal_handler_disconnect`, la
    trampoline C pointerait vers une closure libérée.
14. **LSP sur stdio** : client JSON-RPC minimal, non bloquant, branché sur le
    tick. Aucune dépendance à un serveur particulier.

15. **Complétion sans widget dédié** : `GtkPopover` + `GtkListBox` + un
    `GtkEventControllerKey` sur l'éditeur. Le popover ne prend pas le focus,
    donc les flèches/Entrée/Échap restent gérées par l'éditeur.

16. **Parsing DBGp** : sur un nœud d'un namespace non par défaut, l'accès
    tableau SimpleXML (`$node['attr']`) ne résout pas les attributs ; il faut
    `$node->attributes()`. Les événements du client Xdebug sont émis avec des
    arguments positionnels (PHP 8 interpréterait un tableau à clés string
    comme des arguments nommés).
17. **Le débogueur n'ajoute aucun binding** : DBGp est du XML sur TCP, hors du
    périmètre du générateur. `XdebugClient` est un composant runtime.

18. **Aucune dépendance PHP externe** : autoloader PSR-4 maison, Composer
    optionnel. Le bundle portable n'embarque ni `vendor/` ni outil de build.
19. **Bundle portable** : archive tar.gz + lanceur `bin/cyonima` (force
    `ffi.enable=1`), `.desktop` et icône SVG. Testé de bout en bout depuis un
    répertoire temporaire.
20. **Flatpak construit et exécuté** : PHP 8.3.14 (archive officielle,
    SHA256 vérifié) et VTE 0.76.0 compilés, app lancée dans le bac à sable.
    Le runtime GNOME ne fournit ni PHP ni VTE. VTE est construit avec
    `-Dlibdir=lib` car `/app/lib64` n'est pas dans le chemin de recherche.
    Xdebug n'est pas inclus et `--filesystem=host` reste nécessaire.
21. **AppImage autonome (56 Mo)** : PHP 8.3.14 et toute la pile GTK
    (GTK4/Adw/GtkSourceView/VTE + 107 dépendances), schémas, loaders et thèmes
    sont embarqués. glibc et les pilotes GPU restent ceux de l'hôte. Preuves :
    `ldd` sans dépendance non résolue, `LD_DEBUG` montrant GTK dans le montage,
    et exécution avec les bibliothèques GTK système masquées dans un namespace
    utilisateur. `mbstring` absent (repli ASCII).

22. **Réponses DBGp corrélées** : chaque requête (`stack_get`, `context_get`,
    `property_get`) porte un `-i` et une callback en attente, indexée par
    `transaction_id`. Sans cela, une réponse `status="break"` serait confondue
    avec un nouvel arrêt.

23. **Activation des rows GTK4** : au clic, `gtk_list_box_activate()` émet
    `row-activated` sur la `GtkListBox`, **pas** `activate` sur la
    `GtkListBoxRow`. Le FileBrowser écoute donc `row-activated` et mappe
    l'index de la row. L'émission manuelle de `activate` masquait le bug dans
    les premiers tests ; un clic X11 réel l'a révélé.
24. **Instances multiples** : `AdwApplication` utilise
    `G_APPLICATION_NON_UNIQUE`. Sans ce drapeau, une seconde instance devient
    « distante » et `gtk_window_set_application()` plante pendant la création
    de fenêtre.

25. **Design inspiré de Visual Studio** : chrome sombre, barre d'activité,
    onglet d'éditeur et barre de statut bleue. Le schéma GtkSourceView `vs-dark`
    est écrit dans `$TMPDIR` puis chargé via `append_search_path()` +
    `force_rescan()`, avec repli `Adwaita-dark`. Tout le chrome est en CSS
    (constante `Theme::CSS`), sans ressource externe.

26. **IntelliSense** : déclenchement débouncé à la frappe, popup ancré au
    curseur via `gtk_text_view_get_cursor_locations()` +
    `gtk_popover_set_pointing_to()`. Repli `PhpIntellisense` sans serveur LSP.
    Après insertion, suppression de 400 ms car `replacePrefix()` émet deux
    signaux `changed`.
27. **Explorateur redimensionnable** : `GtkPaned` horizontal,
    `resize_start_child=false` pour que l'éditeur absorbe les changements de
    taille de fenêtre.

28. **Filtrage local IntelliSense** : tant que le préfixe s'allonge, la liste
    est filtrée sans requête. Le popover est masqué pendant la frappe (focus
    conservé par l'éditeur), puis réaffiché 90 ms après la dernière touche ;
    la surface popover est recréée à la bonne taille (elle ne se redimensionne
    pas quand seul son enfant change). Nouvelle requête uniquement si le préfixe
    est raccourci, change de mot ou si la liste est fermée.

29. **Fenêtre de démarrage façon Visual Studio** : sans argument, l'exécutable
    affiche modèles (GTK4, console, bibliothèque), projets récents et création
    d'environnement. `ProjectFactory` écrit `.cyonima/project.json`, `src/`,
    `assets/`, `LICENSE`, `README.md`, `.gitignore`. L'IDE est ensuite lancé
    dans un processus séparé avec `--project`, qui exporte `CYONIMA_PROJECT` et
    `CYONIMA_HOME`. `--auto` conserve le scénario de test direct.

30. **Licences des projets** : MIT, Apache-2.0, GPL-3.0 ou propriétaire, choisie
    à la création ; le texte est écrit dans `LICENSE` et l'identifiant SPDX dans
    le manifeste. La vue `PROPRIÉTÉS` permet de changer la licence après coup :
    `ProjectFactory::updateLicense()` réécrit `LICENSE` et le manifeste, sans
    toucher au README ni aux assets ; la barre de statut de l'IDE est actualisée.
    Cyonima-PHP-IDE est distribué sous MIT, en open source : pas de clé d'activation,
    pas de plan payant, pas de vérification réseau. Le répertoire de
    configuration (`CYONIMA_CONFIG_DIR`) ne sert qu'aux projets récents et
    préférences.

31. **Assets de projet** : chaque création génère `assets/icon.svg` et
    `assets/theme.css` ; le panneau ASSETS liste, importe (chemin relatif au
    projet ou absolu) et ouvre les fichiers. `ProjectFactory::removeAsset()`
    couvre la suppression côté runtime. Toute modification rafraîchit la liste
    `assets` du manifeste. Les chemins relatifs sont résolus depuis la racine
    du projet, pas depuis le répertoire courant de l'IDE.

32. **Barre de menus native** : `MenuBar` construit des boutons et des
    `GtkPopover` ancrés. Sans rectangle de visée, GTK place les popovers hors
    écran ; on pointe donc sur une largeur de 320 px pour aligner le menu à
    gauche du bouton. Le survol d'un autre titre bascule immédiatement le menu
    via un `GtkEventControllerMotion` synchrone, sans devoir fermer le menu
    courant. Les actions sont des closures et les raccourcis clavier
    (`Ctrl+S`, `Ctrl+Z`, `Ctrl+A`, `F5`…) passent par le contrôleur de
    l'éditeur.

33. **Concepteur d'interface** : palette + canevas `GtkFixed` + panneau de
    propriétés. Le glisser-déposer utilise `GtkGestureDrag` et
    `gtk_widget_compute_point()` pour convertir les coordonnées palette →
    canevas. Le modèle (`FormDocument`) est sérialisé en JSON et généré en
    `App\Forms\<Nom>Base` + `App\Forms\<Nom>`. Un projet peut contenir
    plusieurs formulaires, listés dans la palette et sauvegardés dans
    `.cyonima/forms/`. Chaque contrôle porte un nom PHP unique et expose des
    événements prédéfinis câblés vers des méthodes `on<Nom><Événement>()`. La
    classe de base est regénérée ; la sous-classe utilisateur est préservée
    pour recevoir les actions. Les types image, vidéo et séparateur utilisent
    `GtkImage`, `GtkVideo` et `GtkSeparator` ; les chemins d’assets sont
    relatifs au projet. Un bouton peut embarquer une image : le code généré
    compose alors un `Box(Image, Label)` passé à `Button::child()`. Le
    sélecteur d’assets est un popover intégré listant `assets/`, avec accès
    optionnel au sélecteur natif `GtkFileDialog`.

34. **Export d'application autonome** : deux cibles officielles.
    `build-project.sh` produit une AppImage en environnement de développement
    et depuis l'IDE installé qui embarque `appimagetool` + `mksquashfs`.
    `build-project-flatpak.sh` génère un manifeste et un `.flatpak` via
    `flatpak-builder`/SDK GNOME. Le bundle portable reste un secours interne.
    L'IDE expose les formats via `ProjectBuilder` et `Process`.

35. **Extensions PHP natives (lot réseau/Linux)** : `ssh2` via libssh2, plus
    `openssl`, `sockets`, `pcntl` et `posix` dans les PHP embarqués AppImage et
    Flatpak. Les extensions sont copiées dans les applications exportées.
    `curl`, `intl`, SQLite/PDO, `zip` et GD sont ajoutés dans le même lot.

36. **Compilateur natif — phase 1** : une chaîne de compilation s’ajoute au
    runtime interprété, qui reste la référence de compatibilité. La cible
    long terme est un sous-ensemble PHP strict compilé en C11 puis GTK4/Adw,
    avec des erreurs explicites hors périmètre. La première étape compile les
    formulaires du concepteur : `.form.json → FormDocument → CGenerator →
    gcc + GTK4 → ELF`. `FormCompiler` produit aussi le C seul (`--emit=c`)
    lorsque les en-têtes GTK4 manquent. Le binaire généré ne dépend ni de PHP
    ni de FFI. L’IDE expose l’action **Compiler en natif** dans le concepteur,
    avec repli documenté sur la génération C. Les phases suivantes ajoutent
    lexer/parser/AST/IR du sous-ensemble PHP, puis le runtime UI natif et les
    modules natifs. Voir `docs/compiler.md`.

37. **Compilateur PHP — phase 2** : le sous-ensemble PHP est compilé par un
    pipeline séparé `Lexer → Parser → AST → SemanticAnalyzer → IrBuilder →
    PhpCGenerator → gcc`. Le typage est statique et strict : types scalaires
    (`int`, `float`, `bool`, `string`), fonctions typées, `if`/`elseif`/`else`,
    `while`, `echo`, opérateurs usuels et quelques natives (`strlen`, `intval`,
    `floatval`, `strval`, `abs`). Les constructions hors périmètre (`for`,
    `foreach`, tableaux, objets, classes, closures, interpolation, exceptions)
    échouent avec un message et une ligne. Le backend produit un ELF autonome
    avec `runtime/native/cyonima_runtime.h` ; les chaînes concaténées sont
    allouées sans libération pour l’instant. La CLI expose `--php=FILE`. Voir
    `docs/compiler.md`.

38. **Tableaux, boucles et interpolation** : le sous-ensemble PHP ajoute
    `for`, `foreach`, les tableaux indexés homogènes (`[...]`, `array(...)`,
    `$a[i]`, `$a[]`, `count`) et l’interpolation `"Bonjour $nom"` /
    `"{$nom}"`. Les tableaux sont typés par élément (`array<int>`, etc.) et
    copiés à l’affectation ; les tableaux associatifs, imbriqués et les
    signatures de fonctions avec tableaux restent hors périmètre. L’analyse
    de flux vérifie l’affectation définie sur tous les chemins et les retours
    exhaustifs des fonctions non `void`.

39. **Runtime mémoire structuré** : toutes les allocations passent par
    `cy_alloc`/`cy_free`. Chaque fonction pousse une frame de racines pour ses
    variables et temporaires chaîne/tableau. Une GC mark-sweep est déclenchée
    aux retours de boucle selon des seuils d’allocations et d’octets ;
    `cy_runtime_shutdown` libère le reste à la sortie via `atexit`. Le modèle
    reste simple (pas de refcount ni de compaction) mais borne la mémoire des
    boucles longues.

40. **Runtime UI natif procédural** : une première couche `ui_*`
    (`ui_init`, `ui_window`, `ui_box`, `ui_label`, `ui_button`, `ui_entry`,
    `ui_append`, `ui_set_child`, `ui_present`, `ui_on_click`,
    `ui_on_activate`, `ui_after`, `ui_set_text`, `ui_entry_text`, `ui_quit`,
    `ui_run`) relie le PHP compilé à GTK4 sans FFI. Les widgets sont des
    handles `int` (1..256). Les gestionnaires sont des fonctions compilées
    `function h(): void` ou `function h(int $handle): void`, transmis comme
    chaînes littérales et reliés aux signaux GTK par des wrappers C. La façade
    objet `Cyonima\UI` sera construite au-dessus. La compilation ELF d’une
    application UI exige GTK4 de développement.

41. **Tables associatives** : le sous-ensemble ajoute `['clé' => valeur]`,
    l’accès et l’affectation par clé, `foreach` clé/valeur et `count`. Les
    tables sont typées `array<string, T>` avec des valeurs homogènes ; les
    clés sont des chaînes, les clés entières associatives restent hors
    périmètre. Le runtime ajoute `CyMap` (vecteur d’entrées, ordre
    d’insertion, recherche linéaire dans cette version), la copie à
    l’affectation, les racines `CY_ROOT_MAP` et le marquage GC des clés et
    valeurs. Une clé absente ou un `[]` sur une table associative échoue
    explicitement.

42. **switch, match et isset** : `switch` est abaissé en comparaisons et
    sauts, avec fall-through, `default` à n’importe quelle position et
    `break` limité au `switch`. `match` est une expression à comparaison
    stricte, `default` obligatoire et branches de types compatibles. `isset`
    accepte un seul accès `$tableau[$clé]` sur un tableau indexé ou une table
    associative, sans lever d’erreur si la clé manque. L’analyse de flux
    reconnaît les retours exhaustifs via `switch` lorsque `default` est
    présent et que tous les chemins retournent.

43. **Exceptions** : `throw` transporte une chaîne, `try`/`catch (string $e)`
    capture une exception, une seule clause `catch` et pas de `finally`. La
    propagation utilise un drapeau global contrôlé après chaque appel, sans
    `setjmp`/`longjmp` : les fonctions reviennent normalement, les frames de
    racines et les cleanups C s’exécutent, puis l’appelant saute vers son
    `catch` ou son chemin d’exception. Une fonction non `void` retourne une
    valeur par défaut sur son chemin d’exception ; `main` affiche l’exception
    non capturée et retourne `1`. Le message est une racine GC globale entre
    `throw` et `catch`. Les erreurs fatales du runtime (bornes, clé absente)
    restent fatales dans cette version.

44. **Classes et objets** : classes top-level avec propriétés typées
    (`int`, `float`, `bool`, `string`), méthodes, `__construct`, `new`,
    `$this`, accès/affectation de propriétés et appels de méthodes. Les
    propriétés sont initialisées à zéro/`false`/`""` ; les objets sont alloués
    via `cy_object_new` avec une fonction de marquage GC par classe pour les
    propriétés chaîne. L’affectation d’objet partage la référence. Les
    méthodes sont compilées en fonctions C `fn_Classe__méthode` avec `$this`
    comme premier paramètre. La visibilité est acceptée mais ignorée. Pas
    encore d’héritage, interfaces, `static`, objets en paramètres/retours ou
    propriétés, valeurs par défaut de propriétés, `clone` ou `instanceof`.

45. **Closures et callbacks** : `function (...) use (...)` et
    `fn (...) => ...` produisent un type `callable(params):retour`. Les
    captures sont par valeur, copiées pour les tableaux/tables ; les arrow
    functions capturent automatiquement leurs variables libres. Le backend
    génère une structure `CyClosureData_N` (champ `invoke` + captures), une
    fonction `cy_closure_N` et une fonction de marquage GC des captures. Les
    appels `$fn(...)` utilisent un cast de pointeur de fonction adapté à la
    signature. Une closure anonyme doit déclarer son type de retour ; une
    arrow function peut l’inférer. Pas encore de capture par référence, de
    `$this` capturé, de closure `static`, ni de callables en paramètres,
    retours, propriétés ou tableaux.

46. **Façade objet UI** : un prélude `UiPrelude` est analysé uniquement
    lorsqu’un programme fait `new Application`, `Window`, `Box`, `Label`,
    `Button` ou `Entry`. Les classes encapsulent un handle `int` et délèguent
    aux fonctions `ui_*`. Les callbacks sont des closures `callable():void`
    enregistrées via `ui_on_click_closure`, `ui_on_activate_closure` et
    `ui_after_closure` ; les closures sont retenues par des racines GC
    supplémentaires. Le runtime utilise `gtk_init`, `GtkWindow` et une
    `GMainLoop` plutôt qu’une `GtkApplication`, ce qui évite la dépendance
    D-Bus/portail et rend le lancement déterministe. La composition passe
    encore par `$widget->handle` ; l’héritage et les objets en paramètres
    viendront ensuite.

47. **Héritage et objets en signatures** : `class X extends Y` hérite des
    propriétés et méthodes, avec surcharge de signature identique. Chaque
    classe possède une vtable ; les appels de méthode passent par un slot et
    dispatchent l’implémentation la plus dérivée. Les objets sont acceptés en
    paramètres, retours et propriétés ; un enfant est assignable à un parent,
    avec cast C explicite. Les constructeurs sont hérités si l’enfant n’en
    déclare pas. Les structures C gardent un préfixe compatible
    (`cy_vtable` + propriétés du parent), ce qui permet le dispatch et l’accès
    aux propriétés héritées. La façade UI utilise désormais `Widget` comme
    base et compose directement `$box->append($label)` /
    `$window->setChild($box)`. Pas encore d’interfaces, classes abstraites,
    `parent::`, covariance ni membres `static`.

48. **Interfaces, classes abstraites et parent::** : `interface` +
    `implements` (plusieurs interfaces), méthodes d’interface abstraites,
    `abstract class` non instanciable, `abstract function` sans corps,
    implémentation obligatoire dans les classes concrètes. Chaque objet porte
    un `CyObjectHeader` avec la vtable de classe et un tableau `cy_ifaces` ;
    les appels via une interface utilisent la vtable d’interface. `parent::`
    appelle directement l’implémentation parente (constructeur ou méthode),
    avec cast de `$this` vers la classe propriétaire. Les membres `static`,
    l’héritage d’interfaces et la covariance restent hors périmètre.

49. **Membres statiques** : `static` sur propriétés et méthodes. Une propriété
    statique est une globale C `cy_static_<Classe>_<propriété>`, déclarée une
    seule fois dans la classe propriétaire et partagée par les sous-classes.
    Les méthodes statiques sont compilées en fonctions C sans paramètre
    `$this` et ne figurent pas dans les vtables. `Classe::méthode()`,
    `Classe::$propriété`, `self::` et `self::$propriété` sont abaissés en
    appels/accès directs ; la classe cible est résolue à l’analyse. Toutes les
    propriétés statiques de type référence (chaîne, tableau/table, objet,
    closure) sont enregistrées comme racines GC permanentes via
    `cy_add_root_slot`. Sont refusés explicitement : `static::`, `parent::`
    statique, méthodes statiques abstraites ou d’interface, appels croisés
    instance/statique et valeurs par défaut de propriétés statiques.

50. **Héritage d’interfaces** : `interface B extends A` et
    `interface C extends A, B`. La résolution est récursive, détecte les
    cycles et fusionne les méthodes héritées dans l’ordre des parents puis des
    déclarations locales. Une redéclaration doit avoir une signature
    strictement identique ; les collisions entre parents sont refusées. La
    liste `interfaces` d’une interface contient tous ses ancêtres, et celle
    d’une classe est étendue transitivement : un objet implémentant une
    interface enfant est donc dispatchable via chaque interface parente, avec
    une vtable d’interface dédiée par interface. Une interface ne peut hériter
    que d’interfaces, une classe ne peut implémenter qu’une interface.

51. **Covariance des retours** : une méthode enfant peut déclarer un retour
    plus précis que celui du parent (`Dog` pour `Animal`, classe pour
    interface, interface fille pour interface parente). Les paramètres restent
    invariants ; les scalaires, `void` et les callables restent invariants.
    La vérification s’appuie sur une carte `rawTypes` construite avant la
    résolution, ce qui permet de comparer des types encore en cours de
    résolution sans dépendre des `ClassInfo` complets. Pour la fusion de
    plusieurs interfaces parentes, le retour le plus précis est conservé quel
    que soit l’ordre de déclaration ; deux retours non liés sont refusés.
    Aucun changement d’ABI : les vtables stockent des pointeurs de fonction
    opaques et les appels utilisent le type statique de la classe ou de
    l’interface.

52. **Tableaux en signatures** : annotations `array<T>` et
    `array<string,T>` dans les paramètres, retours, propriétés, méthodes,
    constructeurs et interfaces. Le code source reste du PHP valide : le type
    PHP est `array`, raffiné par les annotations PHPDoc `@param`, `@return`
    et `@var` (`array<int>`, `array<string,T>`). Le lexer attache le docblock
    au prochain jeton, le parser l’applique à la déclaration et l’analyse
    refuse `array` seul. Les tableaux restent homogènes et scalaires. La
    sémantique de valeur PHP est préservée : copie à l’affectation, au passage
    d’argument, au retour via l’affectation du résultat, et à l’écriture d’une
    propriété ou d’une propriété statique. Un littéral `[]` est raffiné par le
    contexte typé (argument, retour, affectation). Les tableaux de tableaux,
    les tableaux dans les closures et les callables restent hors périmètre.

53. **Capture par référence** : `function (...) use (&$x)` capture une
    variable via une cellule GC allouée sur le tas. La variable est « boxée »
    dans le scope qui la possède : toutes les lectures/écritures passent par
    la cellule, et les closures stockent un pointeur vers celle-ci. La cellule
    est un objet GC dont la fonction de marquage protège le contenu (chaîne,
    tableau/table, objet ou closure) via `cy_cell_mark_string` /
    `cy_cell_mark_pointer`. Une cellule survit au retour de la fonction et
    persiste entre callbacks GTK. Les closures imbriquées réutilisent la
    cellule existante ou boxent une variable locale du scope intermédiaire.
    Les variables capturées par valeur conservent la sémantique de copie
    existante. Sont refusés : `use (&$this)`, les captures dupliquées, les
    variables non définies ou non affectées sur tous les chemins, et les
    paramètres par référence `&$x`.

54. **Modules natifs** : interface `Cyonima\Compiler\Native\NativeModule`
    déclarant signatures PHP, includes C, code des shims et options de liaison.
    Le registre active automatiquement un module lorsqu’une de ses fonctions
    est appelée, ou via `--module=NAME`. Les fonctions natives sont injectées
    dans l’analyse sémantique comme des `FunctionInfo` ; elles ne font pas
    partie de l’AST et le backend les appelle directement sous le nom
    `fn_<nom>`. Le module `sqlite` fournit des handles `int`, des requêtes
    scalaires et une copie des textes dans le tas managé ; son code est émis
    avant les fonctions utilisateur, et les options de `pkg-config` sont
    ajoutées à l’édition de liens. Un conflit entre fonction utilisateur et
    fonction native est refusé. `libcurl` et `libssh2` restent à ajouter.

55. **Modules libcurl et libssh2** : `curl_*` expose un handle (URL, méthode,
  corps, en-têtes), `curl_perform`, le statut HTTP, le corps et l’erreur ;
  les tampons internes utilisent malloc/realloc et les résultats texte sont
  copiés avec `cy_strdup`. `ssh2_*` expose la connexion TCP + handshake,
  l’authentification mot de passe, l’exécution de commande, le statut de
  sortie, l’erreur et la déconnexion ; l’erreur de connexion sans handle est
  conservée dans un état global. Les deux modules sont liés via pkg-config
  (`libcurl`, `libssh2`) et activés automatiquement ou par `--module`.
  `_POSIX_C_SOURCE=200809L` est défini en tête du C généré pour exposer
  `getaddrinfo`. Les tests curl utilisent une URL `file://` ; les tests ssh2
  vérifient le chemin d’échec de connexion, le chemin complet ayant été
  validé avec un serveur Paramiko local.

56. **Packaging direct natif** : `--package=appimage|flatpak` compile puis
  assemble l’application dans la foulée. `NativePackager` lit
  `.cyonima/project.json` (nom, appId, version), force la sortie ELF et appelle
  un script dédié. L’AppImage installe le binaire dans `/usr/bin`, collecte
  récursivement ses dépendances non système, ajoute GTK4/Adw, les schémas
  GSettings, les loaders GdkPixbuf et les icônes si le binaire dépend de GTK,
  puis génère l’AppImage. Le Flatpak utilise `org.gnome.Platform//49`, installe
  le binaire, un lanceur avec `LD_LIBRARY_PATH` et les bibliothèques déclarées
  par les modules natifs (`libssh2.so.1` pour ssh2), puis produit un bundle
  installable. Aucun interpréteur PHP n’est embarqué dans ces paquets natifs.
  Les deux formats ont été validés avec un programme console, SQLite et une
  application GTK4.

57. **Collections d’objets** : `array<Classe>` et
  `array<string,Classe>` sont supportés dans les littéraux, indexations,
  ajouts, `foreach`, paramètres, retours, propriétés instance et statiques,
  closures et signatures PHPDoc. Le runtime ajoute `CY_VALUE_OBJECT` et les
  opérations `cy_array_*_object` / `cy_map_*_object` ; le GC marque les objets
  contenus dans les tableaux et tables. Les éléments d’un littéral sont
  fusionnés vers un ancêtre commun ou une interface commune, et
  `array<Enfant>` est assignable à `array<Parent>` ou `array<Interface>`.
  Les éléments `callable`, les tableaux imbriqués et les annotations de
  closures restent hors périmètre. C’est le premier incrément de la feuille de
  route « Web-to-Desktop », avant les types nullables, les namespaces et le
  multi-fichiers.

58. **Types nullables** : `?string`, `?Classe`, `?Interface` et
  `?callable(signature)` en paramètres, retours, propriétés instance/statiques
  et captures. Les valeurs nullables sont représentées par le pointeur C
  (`NULL`), sans wrapper optionnel. `null` est assignable aux types nullables
  et comparable avec `===`/`!==`/`==`/`!=` ; les chaînes nullables sont
  concaténées/affichées comme une chaîne vide. L’accès à une propriété, l’appel
  de méthode et l’invocation d’une closure nullable émettent une garde
  runtime qui lève une exception `string` si la valeur est `NULL`, suivie
  d’un contrôle de propagation. Les retours covariants acceptent
  `T → ?Parent` et `?T → ?Parent`. Les scalaires optionnels (`?int`, etc.),
  les tableaux nullables, les éléments nullables et les signatures de
  closures/callables nullables restent hors périmètre.

59. **Namespaces et compilation multi-fichiers** : `namespace`, `use` et
  alias sont supportés, avec résolution relative au namespace/imports et noms
  absolus. Les fonctions non qualifiées tentent le namespace courant puis le
  global, ce qui préserve les builtins, les modules natifs et les fonctions
  globales. Les déclarations reçoivent un nom pleinement qualifié ; le backend
  C encode `\` en `__` (`App\Models\User` → `CyObj_App__Models__User`). Un
  projet peut lister des fichiers/dossiers dans `.cyonima/compiler.json`
  (`sources`) ou via `--sources` ; l’entrée reste `--php`. Les fichiers
  non-entry ne peuvent contenir que des déclarations, le code exécutable
  non-entry est refusé. La découverte est statique à la compilation : pas
  d’autoload runtime, pas de Composer, pas de `require`/`include`. Les
  namespaces multiples par fichier, les namespaces avec accolades, `use
  function`/`use const` et `use` groupé restent hors périmètre.

60. **JSON natif** : `json_encode` est un builtin dispatché à la compilation
  selon le type statique (scalaires, `?string`, listes/tables de scalaires,
  tableau vide, `null`), avec échappement complet des chaînes. Le décodage est
  typé : `json_decode_int/float/bool/string`, `json_decode_array_*` et
  `json_decode_map_*`, car le langage n’a pas de `mixed`. Le runtime contient
  un encodeur JSON (buffer malloc/realloc, copie finale dans le tas managé) et
  un parseur plat avec échappements `\uXXXX` et paires de substitution. Une
  erreur de syntaxe ou de type lève une exception `string` propagée par le
  mécanisme existant. Les objets, closures, tableaux d’objets, structures
  imbriquées et le décodage non typé restent hors périmètre.

61. **Hiérarchie d’exceptions et finally** : `Exception`, `RuntimeException`,
  `LogicException`, `InvalidArgumentException` et `DomainException` sont
  injectées comme classes globales. `throw` accepte une chaîne ou une instance
  d’`Exception` ; les exceptions objets portent `message` et `getMessage()`.
  Le runtime conserve l’objet et son identifiant de classe, et le GC les
  marque. Chaque objet porte `cy_class_id`; une table de parents générée
  permet `catch (Parent $e)` via `cy_class_is_a`. Les `catch` multiples sont
  évalués dans l’ordre, les catches string et objets ne se mélangent pas.
  `finally` est généré sur le chemin normal et sur le chemin exceptionnel ;
  une exception en attente est suspendue/reprise pendant le finally. Un
  `return` dans un `try`/`catch` exécute les `finally` en attente. Limites :
  pas de `Throwable`/catch d’interface, pas de catch union, `break` dans un
  try/catch avec finally refusé, duplication du code finally.

62. **Console native** : prélude `Cyonima\Console` injecté à la demande
  (`Application`, `Command`, `Input`, `Output`, `Argument`, `Option`).
  `Command::configure()` déclare nom, description, arguments et options ;
  `Application::run(cli_args())` gère `list`, `help`, `--help`, `--version`,
  les arguments positionnels, les options longues/courtes et les erreurs avec
  code de sortie. `cli_args()` expose `argv` via `cy_cli_args()`, et
  `stderr_write` via `cy_cli_error()`. Ajout de `str_starts_with`,
  `str_contains`, `substr`, `substr_len`. Les paramètres CLI sont séparés
  (`--name value`), sans `--name=value`, sous-commandes ni couleurs ANSI. Le
  modificateur `final` est accepté et ignoré.

63. **Base de données native** : prélude `Cyonima\Database` (`Connection`,
  `Repository`, `Migration`, `Migrator`) injecté à la demande, avec activation
  automatique du module natif `sqlite`. `Connection` expose SQL, requêtes
  scalaires, row map `array<string,string>`, quoting SQL, transactions et
  fermeture. `Repository` fournit `count`, `exists(id)`, `delete(id)`, `row`,
  `execute`, `lastId`, `changes`. `Migrator` crée `cyonima_migrations`, applique
  chaque version une fois, utilise une transaction par migration et fait un
  rollback en cas d’échec. Ajout de `sqlite_query_row_string` et
  `sqlite_quote` au module. Pas d’ORM, de relations, de requêtes préparées ni
  de migrations descendantes ; les helpers `exists`/`delete` supposent une clé
  entière `id`.

64. **Validation typée** : prélude `Cyonima\Validation` injecté à la demande
  (`Validator`, `Rule`, `ValidationException`, règles `Required`, `MinLength`,
  `MaxLength`, `Email`, `Integer`, `Numeric`, `MinValue`, `MaxValue`, `In`).
  Les règles implémentent une interface, sont stockées dans une liste
  `array<RuleEntry>` et validées sur `array<string,string>`. Une seule erreur
  par champ est conservée. `validateOrFail()` lève une `ValidationException`
  qui expose `getErrors()` et un résumé dans `getMessage()`. Ajout de `trim`,
  `is_numeric`, `is_integer`. Limitations : chaînes uniquement, pas de regex,
  pas de messages personnalisés par règle, pas d’objets ni de tableaux
  imbriqués.

65. **Templates `.ui` compilés** : un mini-langage déclaratif (balises
  `window`, `box`, `label`, `button`, `entry`, directives `@params`, `@if`,
  `@elseif`, `@else`, `@endif`, `@foreach`, `@endforeach`, interpolation
  `{{ }}`) est traduit en une classe PHP `Cyonima\Templates\<Nom>` avec
  `static build(...): Window`, puis compilée comme le reste du programme.
  Aucun moteur de template n’est embarqué. Découverte dans `templates/`,
  `.cyonima/templates`, la clé `templates` de `compiler.json` et l’option
  `--templates`. Le prélude UI est injecté dès qu’un template est présent.
  Les types de `@params` utilisent les noms absolus (`App\Todo`) et les
  expressions restent du PHP du sous-ensemble analysé statiquement.
  Limitations : une seule fenêtre racine, pas de fragments ni d’inclusion,
  pas de balises imbriquées dans `label`/`button`, pas de CSS ni d’identifiants,
  recompilation à chaque build.

66. **ORM léger** : couche data mapper explicite au-dessus de SQLite, sans
  réflexion. `Entity` porte `id` (`0` = non persisté), `table()`, `values()`,
  `hydrate()`, `save()` et `delete()`. `Table` construit les `INSERT`/`UPDATE`
  avec quoting, fournit `find`, `findWhere`, `delete`, `exists`, `count`,
  `ids`. `Repository::store()` expose la table ; `Connection::transaction()`
  encapsule `BEGIN`/`COMMIT`/`ROLLBACK`. Ajout de
  `sqlite_query_column_int` et `Connection::columnInt`. Les repositories
  typés restent écrits à la main (`findOrFail`, `all(): array<Todo>`) car le
  sous-ensemble n’a ni génériques, ni réflexion, ni `static` de retour.
  Les identifiants SQL sont validés. Limitations : clé entière `id`, pas de
  relations, lazy loading, identity map, cascade, query builder, timestamps,
  soft delete ni transactions imbriquées ; `all()` fait N+1 requêtes.

67. **Widgets enrichis et CSS** : ajout de `CheckButton` (label, `active`,
  `setActive`, `onToggled`), `ProgressBar` (`fraction`, `setFraction`),
  `Separator`, et de méthodes communes `Widget::addClass`, `setTooltip`,
  `setSensitive`. `Application::loadCss()` installe une feuille globale via
  `GtkCssProvider`. Nouvelles primitives natives `cy_ui_check_button`,
  `cy_ui_progress_*`, `cy_ui_separator`, `cy_ui_add_class`, `cy_ui_add_css`,
  `cy_ui_set_tooltip`, `cy_ui_set_sensitive`, `cy_ui_on_toggle_closure`.
  Les templates gagnent `<check-button>`, `<progress-bar>`, `<separator>` et
  les attributs communs `class`, `tooltip`, `sensitive` ; `class` accepte
  plusieurs noms ou une classe dynamique. Limitations : CSS global seulement,
  pas d’identifiants de widgets, callbacks toujours `callable():void`.

68. **Réduction des limites UI** : le registre de widgets devient dynamique
  (`realloc`), la limite de 256 disparaît. `Widget::setName()` et `setSize()`
  exposent les identifiants CSS et les tailles demandées. Ajout de `Image`,
  `ScrolledWindow`, `Entry::setText()`, `Entry::activate()` et des balises
  `<image>`, `<scrolled>`, `<style>`. Le bloc `<style>` est compilé en
  `Window::loadCss()` et reste global à l’affichage, mais ciblable par `#id`
  ou `.classe`. Les closures stockent leur arité (`CyClosure.arity`) :
  `onToggled` accepte `callable():void` ou `callable(bool):void`,
  `onActivate` accepte `callable():void` ou `callable(string):void`. Le
  dispatch se fait à l’exécution selon l’arité. Limites restantes : pas de
  fragments de template, de listes GTK, de menus ni de modèles de données.

69. **Fragments de templates** : un `.ui` sans `<window>` devient une classe
  `Cyonima\Templates\<Nom>` dont `build()` retourne une `Box`. Les fragments
  sont découverts automatiquement et peuvent être inclus à la demande par
  `<include file="..." />` ; le chemin est relatif au template parent et les
  paramètres sont passés par nom dans l’ordre de `@params`. Les types scalaires
  acceptent des littéraux, les objets/tableaux/callables exigent
  `{{ expression }}`. L’include d’une page (`<window>`) et l’auto-inclusion
  directe sont refusés. Les `<style>` de fragment sont compilés en
  `ui_add_css()`. Les cycles indirects ne sont pas détectés.

70. **Listes et modèles de chaînes** : `StringList` encapsule un
  `GtkStringList` dans un registre de modèles natif séparé (`ui_string_list*`,
  `ui_drop_down*`, `ui_list_box*`). `DropDown(StringList, selected)` expose
  `selectedIndex`, `selectedText`, `setSelected`, `onChanged` ; le signal
  `notify::selected` transmet un index (`int`) ou le texte (`string`) selon
  la signature de la closure. `ListBox` expose `append`, `selectedIndex`,
  `selectIndex`, `setSelectionMode`, `activate`, `onRowActivated` ; chaque
  enfant ajouté est automatiquement enveloppé dans un `GtkListBoxRow`.
  `CyClosure` stocke en plus `param_kind` pour distinguer `int`, `bool`,
  `string`, `float` et objet au moment du dispatch. Templates : `<drop-down>`
  avec `options` (liste statique ou `array<string>`) ou `model`, et
  `<list-box>` avec `selection` et `on-row-activated`. Limites : pas de
  `GtkListView`, pas de modèle métier typé ni de liaison automatique.

71. **Modèle métier typé** : interface `Listable` (`listLabel(): string`) et
  `ObjectList(array<Listable>)` (`add`, `count`, `item`, `labels`).
  `DropDown::fromObjects(ObjectList, selected)` dérive un `StringList` des
  libellés, conserve l’`ObjectList` et expose `selectedObject(): ?Listable`.
  `ListBox::appendObject` / `appendObjects` créent une ligne par objet.
  Templates : `<drop-down items="{{ $objects }}" />` et
  `<list-box items="{{ $objects }}" />`, mutuellement exclusifs avec `options`
  et `model`. Les collections `array<Todo>` sont acceptées comme
  `array<Listable>` par covariance. Limitations : pas de `GtkListView`, pas de
  liaison bidirectionnelle, `selectedObject()` dépend de l’index courant.

72. **Menus popover** : `Popover` (`setChild`) et `MenuButton`
  (`setLabel`, `setPopover`, `popup`, `popdown`) s’appuient sur
  `GtkPopover` / `GtkMenuButton`. Le template `<menu-button label>` enveloppe
  automatiquement son contenu dans un `Popover` et une `Box` paramétrable
  (`vertical`, `spacing`). Les entrées sont des widgets ordinaires, donc les
  callbacks, séparateurs, classes et images existants fonctionnent.
  `popup()` exige un menu attaché à une fenêtre. Limitation : pas de `GMenu`,
  `GtkPopoverMenuBar` ni de `GAction`.

73. **Barre de menus native** : `Menu` encapsule un `GMenu` et
  `MenuBar` un `GtkPopoverMenuBar`. Les entrées deviennent des
  `GSimpleAction` dans un `GSimpleActionGroup` global inséré dans la barre
  sous le préfixe `cymenu` ; les actions sont nommées `itemN` et les items les
  référencent par action détaillée. `Menu::addItem`, `addSeparator`,
  `addSubmenu`, `activate` ; `MenuBar::add(label, menu)`. Templates :
  `<menu-bar>`, `<menu label>`, `<item label on-click>`, `<separator>`.
  Limitations : callbacks sans argument, pas d’accélérateurs, d’items
  cochables/radio, d’icônes ni d’états dynamiques.

74. **Raccourcis clavier** : `Window::shortcut(accelerator, callable)` crée un
  `GtkShortcutController` avec un `GtkShortcut` (`gtk_shortcut_trigger_parse_string`
  + `gtk_callback_action_new`) attaché à la fenêtre. Les callbacks sont sans
  argument, conservés par les racines GC. Template : `<shortcut key
  on-activate>` collecté au niveau fenêtre ; interdit dans un fragment.
  Accélérateurs au format GTK (`<Control>q`, `F5`, ...). Limitations : portée
  fenêtre uniquement, pas d’accélérateur affiché dans les menus, pas de
  combinaisons dynamiques.

75. **Items de menu enrichis** : `Menu::addStyledItem(label, accel, icon,
  callback)` et `addCheckItem(label, checked, accel, icon, callback)`.
  `GMenuItem` reçoit l’attribut `accel`, une `GIcon` thématique, et
  l’attribut `toggle` pour les éléments cochables. Les items cochables
  utilisent une `GSimpleAction` stateful booléenne ; `change-state` met à jour
  l’état et appelle la closure (`bool` ou sans argument). `Menu::setChecked`
  change l’état par programme. Template : attributs `accel`, `icon`,
  `checkable`, `checked`, `on-toggle` ; `on-click` et `on-toggle` exclusifs.
  Limitations : pas d’items radio, pas d’activation/désactivation dynamique,
  icônes limitées aux noms de thème.

76. **Items radio et états dynamiques** : `Menu::addRadioItem(group, label,
  value, checked, accel, icon, callback)` crée une `GSimpleAction` stateful
  string par item, avec cible `value`, attribut `radio` et un registre de
  groupes natif. La sélection met l’état de l’item à sa valeur et remet les
  autres à `""` ; le callback reçoit la valeur (`string`) ou rien.
  `Menu::setRadio(position)` sélectionne par programme. `setEnabled` /
  `isEnabled` agissent sur `GSimpleAction::enabled`. Template : attributs
  `radio`, `value`, `on-select`, `enabled`. Limitations : pas de sous-groupes
  radio imbriqués ni de valeurs non scalaires.

77. **Binding bidirectionnel** : `Binding` relie un widget à un état via des
  callables typés. Fabriques `entry(getter():string, setter(string))`,
  `label`, `check(getter():bool, setter(bool))`, `dropIndex(int)`,
  `dropText(string)`, `listIndex(int)`. Le widget met à jour l’état via les
  signaux GTK (`changed`, `toggled`, `selected`, `row-activated`) ; l’état met
  à jour le widget via `refresh()`, appelé automatiquement à la création.
  Ajout de `Entry::onChanged`, `Label::text` et `DropDown::selectText`.
  Limitation : pas de notifications de propriétés ; le sens modèle → widget
  reste explicite.

78. **GtkListView** : `ListView(StringList, selected)` crée un `GtkListView`
  adossé à `GtkSingleSelection` et à une `GtkSignalListItemFactory` dont les
  lignes sont des `GtkLabel` (classe `list-row`). Sélection par index ou texte,
  activation par position, `selectedObject()` via `ListView::fromObjects`,
  `setSingleClick`. Template : `<list-view>` avec `options`, `model` ou `items`,
  `on-activate`, `single-click`. Bindings `viewIndex` / `viewText`. Le modèle
  `GtkStringList` peut évoluer après création. Limitations : lignes limitées
  à des libellés, pas de factory personnalisée ni de sélection multiple.

79. **Diagnostics de templates** : `TemplateCompiler` suit la ligne source et
  préfixe les erreurs par `template ligne N`. Les nœuds AST portent leur ligne
  et les lignes générées sont annotées par `// template-line N`. `PhpCompiler`
  décale chaque template dans un espace de lignes distinct (100000+) et
  remappe les erreurs du parseur et de l’analyse sémantique vers le fichier
  `.ui` et sa ligne. Les erreurs incluent le chemin relatif au projet.

80. **Callables typés avec objets** : les signatures `callable(Todo):string`,
  `callable(string):Todo`, `callable(?Todo):void` sont acceptées pour les
  closures, propriétés, paramètres et retours. Le parseur autorise les classes,
  interfaces et nullables d’objet/`?string` ; les tableaux et scalaires
  nullables restent refusés. La validation sémantique vérifie l’existence des
  classes et la compatibilité des arguments. Le backend C utilise les pointeurs
  d’objets existants (`CyObj_*`) pour les paramètres et retours de closures.
  La compatibilité des signatures reste exacte (pas de contravariance).

81. **Notifications de modèle** : `StringList::onChanged(callable():void)` et
  `onIndexChanged(callable(int):void)` relient le signal `items-changed` de
  `GtkStringList`. Les bindings `dropIndex`, `dropText`, `viewIndex` et
  `viewText` s’abonnent au modèle et rejouent `refresh()` quand il change.
  Les bindings d’état applicatif restent explicites : pas de notifications de
  propriétés arbitraires.

82. **Relations ORM explicites** : `BelongsTo` (`row`, `exists`, `id`) et
  `HasMany` (`ids`, `count`, `exists`) sont accessibles via
  `Table::belongsTo` / `hasMany` et `Repository::belongsTo` / `hasMany`.
  Les noms de table et de clé étrangère passent par la validation
  d’identifiants existante. Les relations retournent des row maps ou des
  identifiants, l’hydratation typée reste écrite dans le repository.
  Limitations : pas de lazy loading, identity map, cascade, eager loading ni
  de requête jointe typée ; `HasMany` induit du N+1.

83. **Composition de widgets et démo complète** : balise `<widget
  value="{{ $widget }}" />` pour insérer un widget préconstruit dans un
  template. Le paramètre est typé `Widget` (ou sous-classe) et les bindings,
  callbacks et modèles restent gérés dans le code PHP. L’exemple
  `examples/native-demo` assemble template, SQLite, migrations, entités,
  `belongsTo`, validation, menu natif, raccourci, `ListView` et widgets
  préconstruits. Un mode `--auto` ferme l’application pour les tests.

84. **Requêtes préparées SQLite** : `Connection::prepare()` crée un
  `Statement` (`bindInt/Float/String/Bool/Null`, `step`, `execute`, `reset`,
  `finalize`, `columnInt/Float/String/Bool`, `row`, `error`). Les statements
  sont suivis dans un registre natif et utilisent `sqlite3_bind_*`,
  `sqlite3_step`, `sqlite3_column_*`. Les erreurs de préparation lèvent une
  `RuntimeException`. Le `Statement` doit être finalisé explicitement. Les
  helpers ORM continuent d’utiliser `quote()`.

85. **ORM sur requêtes préparées** : `Table::insert`, `update`, `find`,
  `findWhere`, `delete`, `exists`, `count`, `ids` et les méthodes `HasMany`
  utilisent `Connection::prepare`, `bind*`, `step` et `finalize` au lieu de
  concaténer les valeurs. Les valeurs restent des `array<string,string>` et
  sont liées en `string` ; les identifiants entiers sont liés en `int`.
  `Connection::quote()` reste disponible pour le SQL personnalisé.

86. **Eager loading simple** : `Table::findMany(array<int>)` et
  `whereIn(column, array<int>)` préparent un `SELECT ... WHERE ... IN (...)`
  et retournent un `Statement` à parcourir. `HasMany::statement()` fait de même
  pour une clé étrangère. Les résultats restent des row maps hydratées
  explicitement dans des maps `array<string,Entity>` indexées par id. Une seule
  requête remplace N appels à `find()`. Limitations : pas de graphe d’objets
  automatique, pas de jointures typées, liste d’ids non paginée.

87. **Query builder typé** : `Table::query()` / `Repository::query()`
  retournent un `QueryBuilder` qui construit un `SELECT` préparé avec
  `select(array<string>)`, `whereString/Int/Float/Bool`, `whereNull`,
  `whereNotNull`, `orderBy`, `limit`, `offset`, `get()`, `count()` et
  `exists()`. Les colonnes passent par la validation d’identifiants ; les
  opérateurs sont limités à `=`, `!=`, `<`, `<=`, `>`, `>=`, `LIKE` ; les
  valeurs sont liées via `Statement`. Limitations : pas de jointures,
  d’agrégats personnalisés ni de sous-requêtes.

88. **Jointures typées** : `QueryBuilder::join` / `leftJoin` ajoutent des
  `INNER JOIN` / `LEFT JOIN` avec table, colonne gauche et colonne droite.
  `selectAs(column, alias)` permet des row maps sans collision ;
  `Table::reference()` valide les références qualifiées (`users.name`). Les
  conditions et `orderBy` acceptent aussi ces références. Les valeurs restent
  liées par statements préparés. Limitations : pas d’alias de table, pas de
  jointures multiples sur la même table, pas d’agrégats ni de sous-requêtes.

89. **Recherche projet** : `ProjectSearch` parcourt récursivement les fichiers
  texte sous un projet, exclut `vendor`, `node_modules`, `dist`, `build`,
  `build-dir`, `.git`, limite la taille des fichiers et le nombre de résultats,
  et ignore les contenus binaires. `SearchPanel` ajoute une requête, un compte
  de résultats et une liste activable ; l’IDE ouvre le fichier et positionne
  le curseur sur la ligne. Recherche insensible à la casse, sans index.

90. **Remplacement projet** : `ProjectSearch::replace` réutilise le même
  parcours et les mêmes exclusions que la recherche. Les options
  `caseSensitive`, `wholeWord` et `regex` s’appliquent à la recherche comme au
  remplacement ; les références arrière (`$1`) sont supportées en mode regex.
  Le remplacement est appliqué fichier par fichier avec verrou d’écriture et
  renvoie le détail (`files`, `changes`, `replacements`). `SearchPanel` expose
  les trois bascules, un champ de remplacement, « Tout remplacer », et
  rafraîchit les résultats. L’IDE notifie le bilan et recharge le fichier
  courant s’il a été modifié, sauf s’il contient des changements non
  enregistrés. Limitations : pas d’aperçu diff, pas d’annulation globale, pas
  de remplacement sélectif par résultat.

91. **Onglets multiples** : l’IDE garde un document par fichier (contenu,
  langage, état modifié, ligne/colonne du curseur) dans l’ordre d’ouverture.
  Un seul `CodeEditor` et un seul buffer sont réutilisés : le contenu du
  document quitté est mémorisé, puis le document cible est rechargé avec
  l’historique d’annulation neutralisé. Les onglets sont reconstruits à chaque
  bascule, avec point de modification et fermeture. La fermeture d’un document
  modifié est refusée ; la fermeture de l’onglet actif active le voisin.
  Raccourcis : `Ctrl+W`, `Ctrl+Tab`, `Ctrl+Shift+Tab`, `Ctrl+Page_Up/Down`.
  `CodeEditor::moveCursorTo(ligne, colonne)` restaure la position exacte.
  Limitations : pas de réorganisation, pas de défilement horizontal de la
  barre d’onglets, pas d’historique d’annulation par document.

92. **Navigation rapide** : `QuickOpen` affiche un `GtkPopover` centré, avec un
  champ de saisie et une liste défilante. `QuickOpenMatcher` classe les chemins
  relatifs par pertinence : nom exact, préfixe de nom, sous-chaîne, puis
  sous-séquence floue avec bonus en début de segment. Les fichiers sont
  rechargés à chaque ouverture via `ProjectSearch::files`, sans index. Les
  flèches, Entrée, Échap et le clic sont gérés ; la sélection ouvre le fichier
  dans un onglet. Le popover est détaché de la fenêtre à sa fermeture pour
  éviter un avertissement GTK. Limitations : 50 résultats, pas de symboles ni
  de commandes, pas de score affiché.

93. **Palette de commandes** : le popover de sélection est extrait dans
  `QuickPick` (champ, liste, filtrage, clavier, détachement à la fermeture),
  réutilisé par `QuickOpen` et `CommandPalette`. `QuickOpenMatcher::matchLabels`
  applique le même score flou aux libellés de commandes. `CommandPalette`
  enregistre des actions nommées avec raccourci optionnel ; le choix ferme la
  palette puis exécute l'action. L'IDE expose les commandes Fichier, Affichage,
  Exécuter, Exporter et Aide. Limitations : pas d'historique des commandes
  récentes, pas de personnalisation des raccourcis, liste statique construite au
  démarrage.

94. **Problèmes LSP** : `Diagnostics` agrège les notifications
  `textDocument/publishDiagnostics` par fichier, normalise les URI `file://`,
  ignore les messages vides, borne les sévérités à 1–4 et trie par chemin,
  ligne, colonne. `ProblemsPanel` rend les entrées activables et affiche un
  résumé erreurs/avertissements. Le panneau bas devient interactif :
  `PROBLÈMES` (liste), `SORTIE` (espace réservé) et `TERMINAL` (VTE). L'onglet
  Problèmes affiche le nombre de diagnostics ; un clic ouvre le fichier à la
  ligne. Limitations : pas de filtre par sévérité ni par fichier, pas de
  regroupement arborescent, `SORTIE` non alimenté.

95. **Panneau Sortie** : `OutputLog` conserve des lignes horodatées avec canal
  optionnel (borne 2 000 entrées). `OutputPanel` les affiche dans un
  `GtkScrolledWindow` défilant automatiquement via `GtkScroll` (helper FFI sur
  `GtkAdjustment`, absent des bindings générés). L'exécution est journalisée au
  moment du lancement dans le terminal ; la compilation native journalise le
  résultat ELF ou le C généré ; l'export asynchrone journalise stdout, stderr,
  code de sortie et durée. Le panneau s'ouvre automatiquement au début d'une
  compilation ou d'un export ; `Vider` et la palette remettent le journal à
  zéro. Limitations : la sortie du terminal VTE n'est pas recopiée, pas de
  canaux filtrables ni d'export du journal.

96. **Intégration Git** : `GitRepository` découvre la racine via
  `rev-parse --show-toplevel`, lit la branche, le statut porcelain v1 `-z`, les
  diffs indexé/non indexé et expose `stage`, `stageAll`, `unstage` et `commit`.
  Les commandes passent par `proc_open` avec un tableau d'arguments,
  `GIT_TERMINAL_PROMPT=0` et `-C <racine>` : pas de shell ni d'invite
  interactive. `GitPanel` affiche branche, compteur, fichiers et états, permet
  l'indexation globale et le commit des fichiers indexés ; un clic ouvre le
  fichier. La branche alimente la barre de statut et le panneau se rafraîchit
  après sauvegarde. La palette expose actualiser, indexer tout et diff (dans
  Sortie). Limitations : pas de branches/merge/push/pull, pas de staging
  fichier par fichier, pas de résolution de conflits.

97. **Staging fichier par fichier** : chaque ligne du panneau Git porte deux
  boutons icône, ouvrir et indexer/désindexer. Le bouton bascule selon l'état :
  un fichier entièrement indexé (`index` actif, `worktree` vide) est désindexé
  avec `git reset -- <path>` ; sinon il est indexé avec `git add -- <path>`.
  `GitPanel::stageRow()` applique cette règle, `stage()`/`unstage()` exposent
  les opérations unitaires et rafraîchissent la liste. Les lignes ne sont plus
  activables au clic simple pour éviter qu'un clic sur un bouton n'ouvre le
  fichier ; l'ouverture passe par le bouton dédié ou `activateRow()` côté API.
  L'indexation globale `Indexer tout` reste disponible.

98. **Diff par fichier** : `GitRepository::fileDiff()` combine le diff indexé
  et le diff non indexé d'un chemin ; pour un fichier non suivi, il utilise
  `git diff --no-index -- /dev/null <path>` afin d'afficher le contenu complet
  en ajout. `GitPanel` ajoute un bouton **Diff** par ligne, délègue via un
  callback et expose `diffAt()`/`showDiff()`. L'IDE affiche le résultat dans
  `DiffPanel`, un `CodeEditor` en lecture seule avec le langage GtkSourceView
  `diff`, dans un nouvel onglet **DIFF** du panneau bas. La commande de palette
  « afficher le diff du projet » cible désormais cet onglet. Limitations : pas
  de navigation entre hunks, pas d'édition du patch, pas de diff binaire.

99. **Gestion des branches locales** : `GitRepository::branches()` liste
  `refs/heads` via `for-each-ref` ; `createBranch()` lance
  `git checkout -b <nom>` et `switchBranch()` vérifie l'existence puis lance
  `git checkout <nom>`. Les noms vides ou inconnus sont refusés. `GitPanel`
  expose un bouton de branche ouvrant un popover (branche courante marquée
  `●`), un champ « Nouvelle branche » et un bouton **Créer**. Une bascule
  réussie rafraîchit le panneau, met à jour la barre de statut et notifie
  l'IDE via `onBranchChanged`, qui recharge le fichier courant s'il est propre.
  Le popover est détaché dans le destructeur du panneau. Limitations : pas de
  merge, rebase, push/pull, suppression, renommage ni branches distantes.

100. **Merge de branches** : `GitRepository::merge()` vérifie que la branche
  existe puis lance `git merge --no-edit <branche>`. `GitPanel` ajoute un champ
  « Fusionner une branche » et un bouton **Fusionner** ; le résultat est
  notifié, le panneau est rafraîchi dans tous les cas (les conflits apparaissent
  en `UU`) et le fichier courant est rechargé si la fusion réussit et qu'il est
  propre. La palette et le menu Affichage exposent « fusionner une branche ».
  Limitations : pas de rebase, de résolution assistée des conflits, ni de
  merge de branches distantes.

101. **Assistant de conflits** : `GitRepository::status()` ajoute un drapeau
  `conflict` calculé sur les codes porcelain (`U`, `AA`, `DD`).
  `conflicts()` filtre ces entrées, `mergeInProgress()` teste la présence de
  `MERGE_HEAD` (avec `clearstatcache`, le cache de stat de PHP masquant sa
  suppression), `resolve()` indexe `git add -A -- <fichier>` et
  `abortMerge()` lance `git merge --abort`. `GitPanel` affiche les conflits en
  rouge, remplace l'action de ligne par **Marquer résolu**, ajoute le nombre de
  conflits au résumé et affiche un bouton **Abandonner** tant que le merge
  dure. Après résolution du dernier conflit, l'utilisateur est invité à
  committer. Limitations : pas d'éditeur de conflits à trois volets ni de
  résolution automatique.

102. **Recherche de symboles** : `SymbolIndex::scan()` parcourt les fichiers
  `.php` retournés par `ProjectSearch::files` et utilise `token_get_all` pour
  relever classes, interfaces, traits, énumérations, fonctions et méthodes.
  L'espace de noms est reconstruit et les méthodes sont qualifiées
  `Namespace\Classe::méthode` ; la profondeur des accolades distingue méthodes
  et fonctions. `SymbolSearch` réutilise `QuickPick` et le filtre flou
  `matchLabels`, affiche le type et `chemin:ligne`, et ouvre le fichier via
  `openFile`. Raccourci `Ctrl+T`, menu Affichage et palette. Limites : 5 000
  symboles, pas de constantes/propriétés, définitions conditionnelles et
  classes anonymes ignorées, espace de noms à accolades non suivi.

103. **Indexation incrémentale des symboles** : `SymbolIndex` devient une
  instance avec cache mémoire `chemin => {mtime, size, symboles}`. À chaque
  `refresh()`, `clearstatcache` est appelé, les fichiers `.php` sont listés via
  `ProjectSearch::files`, les entrées disparues sont retirées et seuls les
  fichiers dont la taille ou la mtime change sont relus/tokenisés. `stats()`
  expose le nombre de fichiers en cache et le nombre analysé lors du dernier
  passage. `SymbolSearch` réutilise l'instance ; `invalidate($path)` est appelé
  après sauvegarde et après remplacement projet. Le cache est propre au
  processus, sans persistance disque.

104. **Surveillance des fichiers** : `FileWatcher` encapsule un `GFileMonitor`
  Gio via FFI (`libgio-2.0.so.0`), avec callback PHP conservé dans l'instance,
  annulation et libération explicites. `WorkspaceWatcher` crée un moniteur par
  dossier (hors répertoires exclus, plafond 200), regroupe les événements
  pendant 200 ms et fournit la liste des chemins touchés. L'IDE rafraîchit
  l'explorateur, invalide les fichiers dans `SymbolIndex` et rafraîchit Git ;
  les événements de structure reconstruisent les moniteurs. Tout est annulé à
  la fermeture de la fenêtre. Si Gio est indisponible, la surveillance est
  ignorée. Limitations : pas de surveillance des fichiers hors projet, plafond
  de dossiers, pas de persistance.

105. **Rechercher/Remplacer dans l’éditeur** : `TextSearch` fournit les
  correspondances et le remplacement avec options casse, mot entier et regex.
  `FindBar` (Ctrl+F/Ctrl+H) affiche les champs, les options, le compteur
  `position/total`, les boutons suivant/précédent, remplacer et tout
  remplacer. Le parcours boucle ; les remplacements unitaires utilisent
  `CodeEditor::selectRange`/`replaceRange` (nouveaux helpers `GtkText` sur
  offsets), le remplacement global part de la fin pour préserver les offsets.
  `Échap` ferme et rend le focus à l’éditeur ; la barre se rafraîchit quand le
  texte change. Limitations : pas de surlignage de toutes les occurrences, pas
  d’historique de recherches, remplacement unitaire littéral (les références
  arrière ne sont appliquées qu’au remplacement global).

106. **Surlignage des occurrences** : `GtkText` expose les tags de buffer
  (`create_tag` via varargs FFI, `apply_tag_by_name`, `remove_tag_by_name`) et
  `hasTagAtOffset` pour les tests. `FindBar` installe `cyonima-find`
  (fond brun) et `cyonima-find-current` (fond orange, texte blanc), applique le
  tag courant et les autres occurrences après chaque rafraîchissement, et
  nettoie tout à la fermeture. Le surlignage est plafonné à 500 occurrences
  pour rester fluide ; les correspondances au-delà restent navigables.
  Limitations : couleurs fixes, pas de configuration utilisateur.

107. **Références arrière par occurrence** : `TextSearch::replaceMatch()`
  applique le remplacement à la correspondance exacte, en développant `$1`,
  `$2`… uniquement en mode regex. Hors regex, `TextSearch` et `ProjectSearch`
  échappent `$` et `\` avant `preg_replace`, donc un remplacement littéral
  contenant `$1` reste inchangé. `FindBar` utilise `replaceMatch` pour
  « Remplacer » et pour chaque occurrence de « Tout remplacer ». Limitations :
  pas de syntaxe `${1}` étendue ni de transformations conditionnelles.

108. **Aperçu Markdown** : `Markdown::toPango()` convertit un sous-ensemble
  (titres, gras, italique, code inline et blocs, listes, citations, liens,
  images en texte, règles) en balisage Pango. Le HTML brut est échappé avant
  les styles ; les fragments de code sont protégés par placeholders. Le rendu
  est natif via `MarkdownPreview` (GtkLabel markup, sélectionnable), sans
  WebKit. L’IDE ajoute un volet `Paned` à droite de l’éditeur, togglé par
  `Ctrl+Shift+V` ou le menu Affichage, rafraîchi à chaque modification et
  synchronisé aux changements d’onglet ; il se ferme pour un fichier non `.md`.
  Limitations : tableaux, cases à cocher et HTML non rendus, liens non
  cliquables.

109. **Défilement synchronisé de l’aperçu** : `GtkScroll` expose les
  `GtkAdjustment` d’un `GtkScrolledWindow` (valeur, bornes, page), la
  connexion/déconnexion de `value-changed` et une synchronisation par fraction
  de la plage défilable. `ScrollSync` relie éditeur et aperçu dans les deux
  sens avec un verrou anti-rétroaction et des callbacks conservés côté FFI.
  L’aperçu est resynchronisé à l’ouverture et au changement d’onglet ; les
  handlers sont détachés à la fermeture. Limitations : synchronisation
  proportionnelle, pas alignement ligne à ligne, pas de synchronisation
  horizontale.

110. **Alignement ligne à ligne de l’aperçu** : `Markdown::toPangoMapped()`
  retourne le balisage et `map[ligne source] = ligne affichée`, en émettant les
  lignes de code une par une pour conserver la correspondance. `MarkdownPreview`
  expose `previewLineForSourceLine()` et `sourceLineForPreviewLine()`.
  `ScrollSync` accepte un mapper `(bool $fromSource, float $fraction): float`
  et applique la fraction calculée ; l’IDE convertit la fraction de défilement
  en ligne source, la mappe vers la ligne d’aperçu (ou l’inverse), puis
  reconstruit la fraction cible. Limitations : les lignes longues sont
  enveloppées par Pango, donc l’alignement reste approximatif à l’intérieur
  d’un paragraphe ; pas de synchronisation horizontale.

111. **Historique de recherches** : `SearchHistory` persiste les requêtes dans
  `Config::dir()/search-history.json`, déduplique, borne à 20 entrées et
  ignore les requêtes vides. `FindBar` l’alimente lors des actions
  rechercher/remplacer, expose `historyPrevious()`/`historyNext()` sur
  `Alt+↑`/`Alt+↓`, et un bouton d’historique revient à la requête précédente.
  La palette permet de vider l’historique. Les tests injectent un fichier
  temporaire pour ne pas toucher au profil utilisateur. Limitations : pas de
  liste déroulante, pas d’horodatage ni de synchronisation entre profils.

112. **Liste déroulante d’historique** : `FindBar` reçoit la fenêtre et crée un
  `QuickPick` dédié, rempli avec `SearchHistory::all()`. Le bouton historique
  ouvre cette liste filtrable ; la sélection remplit le champ sans relancer la
  recherche. Si aucune fenêtre n’est fournie (tests, usage isolé), le bouton
  retombe sur la requête précédente. Le popup est parenté à la fenêtre, évitant
  les warnings de mesure d’un popover ancré dans la barre. `Alt+↑/↓` reste
  disponible. Limitations : liste non groupée par date, maximum 20 entrées.

113. **Sommaire Markdown** : `Markdown::headings()` relève les titres hors
  blocs de code, avec niveau, texte nettoyé et ligne source.
  `MarkdownPreview::render()` construit un sommaire (liste activable, replié
  par défaut, bouton `Sommaire (N)`, hauteur limitée). Un clic remonte la ligne
  source via `setOnNavigate()` ; l’IDE déplace le curseur, fait défiler
  l’éditeur avec `CodeEditor::scrollToLine()` puis positionne l’aperçu via la
  cartographie de lignes. Limitations : pas de sommaire en popover, pas de
  numérotation automatique ni de liens d’ancre HTML.

114. **Sommaire numéroté et repliable** : `Markdown::headings()` calcule une
  numérotation hiérarchique (`1`, `1.1`, `1.1.1`, remise à zéro des niveaux
  profonds). `MarkdownPreview` construit un arbre des titres par niveau ;
  chaque parent reçoit une flèche `pan-down`/`pan-end` et un état replié
  indépendant. Le rendu de la liste est reconstruit à chaque pli/dépli et
  conserve une correspondance ligne affichée → index de titre pour
  l’activation. Les titres sans enfant reçoivent un espaceur pour aligner les
  libellés. Limitations : pas de mémorisation de l’état replié entre
  documents, pas de « tout replier ».

115. **Concepteur — petit lot UX** : `FormDocument` expose `snap()`,
  `setSize()`, `nudge()` et `duplicate()` ; la duplication conserve texte,
  icône, taille et événements sous un nom `_copy` unique. Le canevas reçoit un
  `GtkEventControllerKey` et devient focalisable : flèches (1 px),
  `Maj+Flèches` (10 px), `Ctrl+D`, `Suppr`/`Retour arrière` et `Échap`. Une
  aimantation à une grille de 8 px s’applique aux dépôts, glissements et
  champs de position, avec un bouton d’activation visible dans l’en-tête.
  Les champs de taille du canevas permettent de redimensionner le formulaire
  en replaçant les contrôles dans les limites.

116. **Concepteur — annuler/rétablir** : `UndoStack` conserve 50 états au
  plus, compare les snapshots avec une comparaison stricte et vide la pile de
  rétablissement dès qu’un nouvel état est validé. `DesignerWindow` sérialise
  le `FormDocument` avant chaque mutation (ajout, duplication, déplacement,
  suppression, événements, propriétés, taille du canevas, nom) et restaure le
  document complet avec reconstruction du canevas et re-sélection. Les boutons
  de l’en-tête reflètent la disponibilité ; `Ctrl+Z`, `Ctrl+Maj+Z` et `Ctrl+Y`
  fonctionnent même sans sélection. Changer ou créer un formulaire réinitialise
  l’historique. Limitations : pas d’historique persistant entre sessions, pas
  de regroupement des actions successives en une seule étape, pas d’annulation
  des fichiers PHP générés déjà écrits sur disque.

117. **Concepteur — guides d’alignement magnétiques** : `AlignmentGuides`
  compare les bords et centres du contrôle déplacé à ceux des autres contrôles,
  choisit le candidat le plus proche dans un seuil de 6 px et retourne les
  coordonnées des lignes à afficher. La grille est appliquée en premier, puis
  les guides peuvent la corriger. `DesignerWindow` dessine ces guides comme des
  enfants non interactifs du `GtkFixed` et propose un bouton d’activation dans
  l’en-tête.

118. **Concepteur — préférences persistantes** : `DesignerSettings` lit et écrit
  `designer-settings.json` dans le profil `Config::dir()` (grille, guides, pas
  de repli, marge, seuil d’aimantation, filtre des repères, taille de la
  fenêtre). Les valeurs sont bornées et un JSON
  invalide retombe sur les valeurs par défaut. `DesignerWindow` applique les
  réglages à l’ouverture, les met à jour dès la bascule des boutons et
  enregistre la taille réelle de la fenêtre à la fermeture via
  `gtk_window_get_width/height`. Un objet `DesignerSettings` explicite peut être
  injecté pour les tests ou un profil isolé. Limitation : pas de synchronisation
  entre plusieurs instances ouvertes simultanément.

119. **Concepteur — grille visible et pas configurable** : un `CssProvider`
  dédié, ajouté au display avec une priorité 700, dessine la grille du canevas
  avec deux `repeating-linear-gradient` verticaux et horizontaux. La classe
  `.designer-canvas.grid-visible` n’est active que lorsque l’aimantation est
  activée. Les arrêts de couleur sont explicites (`0px`, `1px`, `Npx`) car le
  parseur GTK4 refuse la forme abrégée `0 1px`. Le champ **Pas** borne la valeur
  entre 4 et 32 px, met à jour `DesignerSettings`, le libellé du bouton, le CSS
  et l’aimantation de `snapPoint()`. Limitations : la grille n’est pas dessinée
  dans le rendu des applications générées, le contraste reste fixe.

120. **Concepteur — réinitialisation des préférences** : `DesignerSettings`
  expose `defaults()` et `reset()` pour réécrire `designer-settings.json` avec
  les valeurs d’origine (grille, guides, pas 8 px, marge 16 px, fenêtre
  1240 × 800). Le
  bouton icône de l’en-tête du canevas appelle `DesignerWindow::resetPreferences()`,
  qui réapplique les réglages aux commandes, au CSS et à la fenêtre via
  `gtk_window_resize()`. Un message de confirmation apparaît dans la barre
  d’état. Limitations : pas de dialogue de confirmation, pas d’historique
  annulable pour cette action.

121. **Concepteur — marges et espacements réguliers** : `AlignmentGuides`
  reçoit les dimensions du canevas et détecte deux familles de candidats
  supplémentaires. Les marges (gauche/droite, haut/bas) sont des positions
  d’aimantation et sont toujours retournées dans `margins` pour être dessinées
  en bleu pendant le glissement. L’espacement régulier compare les paires de
  contrôles qui se chevauchent sur l’axe transversal : le contrôle déplacé peut
  se placer avant, après ou entre eux avec un écart identique. `DesignerWindow`
  dessine les limites de ces écarts en vert. Les candidats sont filtrés aux
  limites du canevas avant la sélection du plus proche. Limitation : l’espacement
  égal n’est proposé que si les deux contrôles de référence se chevauchent sur
  l’autre axe.

122. **Concepteur — marge du canevas configurable** : `DesignerSettings` stocke
  `margin` avec une valeur par défaut de 16 px, bornée entre 0 et 96 px et
  persistée dans `designer-settings.json`. Le champ **Marge** de l’en-tête et
  son bouton d’application mettent à jour la valeur, le message d’état et
  l’aimantation ; `previewAlignment()` transmet la marge à `AlignmentGuides`.
  Une valeur de 0 désactive les lignes et l’aimantation sur les marges tout en
  conservant les guides d’alignement et d’espacement. La réinitialisation des
  préférences rétablit 16 px. La valeur de `DesignerSettings` sert de repli aux
  anciens formulaires et de valeur initiale aux nouveaux.

123. **Concepteur — marge propre à chaque formulaire** : `FormDocument` porte
  une propriété `margin` bornée entre 0 et 96 px, sérialisée dans
  `.cyonima/forms/*.form.json` avec la largeur et la hauteur. `fromArray()` et
  `load()` acceptent une marge de repli pour les fichiers antérieurs qui n’en
  contiennent pas. `DesignerWindow` applique la marge du formulaire chargé,
  l’actualise lors d’un changement de formulaire ou d’une annulation, et
  `newForm()` reprend la marge globale des préférences. `setMargin()` met à jour
  le formulaire, les préférences, le champ et l’historique ; la valeur est donc
  annulable et rétablie. Limitation : la marge reste une propriété du concepteur,
  elle n’est pas utilisée par le runtime des applications générées.

124. **Concepteur — guides de centre du canevas** : `AlignmentGuides` calcule le
  centre géométrique du canevas et ajoute deux candidats d’aimantation qui
  alignent le centre du contrôle déplacé sur l’axe vertical ou horizontal. Le
  résultat expose `centers` (`vertical`, `horizontal`) même sans aimantation,
  afin que `DesignerWindow` dessine les deux lignes violettes pendant le
  glissement. Les candidats de centre restent actifs avec une marge nulle et
  sont filtrés aux limites du canevas comme les autres. Limitation : le centre
  est recalculé à chaque déplacement et n’est pas mémorisé dans le formulaire.

125. **Concepteur — repères visibles hors glissement** : `DesignerWindow`
  entretient les guides de la sélection courante via `refreshSelectionGuides()`,
  appelé à la sélection, au déplacement clavier, à la validation des propriétés,
  au redimensionnement du canevas, au changement de marge, à la fin d’un
  glissement, à l’annulation/rétablissement et à la réactivation du bouton
  **Guides**. La méthode réutilise `previewAlignment()` avec la position réelle
  du contrôle sélectionné : les marges, le centre, les alignements et les
  espacements restent donc affichés au repos. La désélection, la suppression ou
  la désactivation des guides les retire. Limitation : les repères sont liés à
  un seul contrôle sélectionné et peuvent être nombreux sur un canevas chargé.

126. **Concepteur — cotes de distance** : les segments d’espacement retournés
  par `AlignmentGuides` portent une coordonnée `cross`, centre du chevauchement
  des deux contrôles sur l’axe transversal. Pendant un glissement,
  `DesignerWindow` ajoute au milieu de chaque segment une étiquette
  non interactive « N px », bornée au canevas et stylée avec la couleur des
  espacements. `previewAlignment()` expose `showDistances` (vrai par défaut),
  ce qui permet aussi de conserver les cotes pour le contrôle sélectionné au
  repos.

127. **Concepteur — cotes de marges et du voisin le plus proche** : en plus des
  espacements égaux, `AlignmentGuides` retourne `distances` avec les quatre
  écarts du contrôle aux bords du canevas (si la marge est active) et l’écart
  minimal au voisin qui chevauche le contrôle sur l’axe transversal. Chaque
  segment porte son axe, ses bornes, sa valeur et une coordonnée `cross`.
  `DesignerWindow` dessine le segment à sa longueur réelle, ajoute une étiquette
  colorée selon le type (`margin` en bleu, `nearest` en orange) et ignore un
  segment déjà couvert par un espacement égal pour éviter les doublons.
  Limitation : le voisin le plus proche est choisi parmi les contrôles qui se
  chevauchent sur l’autre axe, pas en distance euclidienne.

128. **Concepteur — cotes visibles au repos** : `refreshSelectionGuides()`
  appelle `previewAlignment()` avec `showDistances=true` et `snap=false` : les
  repères utilisent la position réelle du contrôle, pas une position déjà
  arrondie à la grille. Les cotes des marges, du voisin le plus proche et des
  espacements égaux restent donc affichées tant qu’un contrôle est sélectionné,
  et suivent les déplacements clavier, les propriétés, les changements de marge,
  le redimensionnement du canevas et les annulations. Elles disparaissent avec
  la désélection ou la désactivation des guides. Limitation : les cotes au repos
  peuvent se superposer aux contrôles dans les zones denses.

129. **Concepteur — filtre des repères et cotes** : `DistanceFilter` est un
  popover compact ancré au bouton **Repères : N/5**, avec cinq options
  indépendantes : marges, centre du canevas, alignements, espacements égaux et
  voisin le plus proche. Les catégories marges, espacements et alignements
  contrôlent à la fois les lignes et les cotes correspondantes ; centre ne
  contrôle que les lignes violettes, et voisin seulement la cote orange. L’état
  est conservé dans `DesignerSettings` (`distanceMargins`, `distanceNearest`,
  `distanceSpacing`, `guideCenters`, `guideAlignments`), réinitialisé avec les
  autres préférences et appliqué sans redémarrage. Si les cotes d’espacement
  sont masquées, la cote du voisin le plus proche réutilise le même segment au
  lieu d’être supprimée.

130. **Concepteur — filtre d’aimantation** : `AlignmentGuides::align()` reçoit
  les quatre filtres d’aimantation (`margins`, `centers`, `alignments`,
  `spacing`) en plus des dimensions et de la marge. Les candidats désactivés
  sont ignorés avant la sélection du plus proche : un type masqué ne capture
  donc plus le contrôle, au lieu de seulement disparaître du rendu. Le filtre
  `nearest` ne concerne que la cote orange, car il ne s’agit pas d’une cible
  d’aimantation. `previewAlignment()` transmet les filtres courants ;
  `refreshSelectionGuides()` en bénéficie automatiquement. Limitation : la grille
  reste un repère global ; les quatre types listés sont filtrés, ainsi que leurs
  lignes et cotes.

131. **Concepteur — seuil d’aimantation configurable** : `DesignerSettings`
  stocke `snapThreshold` (6 px par défaut, borné entre 0 et 24 px) et le
  persiste avec les autres préférences. Le popover **Repères** contient un
  champ numérique et un bouton **Appliquer** ; Entrée valide aussi la valeur.
  `DesignerWindow::setSnapThreshold()` borne la saisie, met à jour le réglage,
  le champ du popover et les guides, puis `previewAlignment()` transmet le seuil
  à `AlignmentGuides::align()`. Une valeur de 0 n’autorise que les alignements
  exacts. La réinitialisation rétablit 6 px. La valeur globale sert de repli aux
  anciens formulaires et de valeur initiale aux nouveaux.

132. **Concepteur — seuil propre à chaque formulaire** : `FormDocument` porte
  `snapThreshold` (0–24) avec 6 px par défaut, sérialisé dans chaque
  `.form.json`. `fromArray()` et `load()` acceptent un seuil de repli pour les
  fichiers antérieurs. `DesignerWindow` applique le seuil du formulaire chargé,
  l’actualise au changement de formulaire et lors d’une annulation, et
  `newForm()` reprend le seuil global. `setSnapThreshold()` met à jour le
  formulaire, les préférences, le champ du popover et l’historique ; la valeur
  est donc annulable et rétablie. Limitation : le seuil reste une propriété du
  concepteur, il n’est pas utilisé par le runtime des applications générées.

133. **Concepteur — pas de grille propre à chaque formulaire** : `FormDocument`
  porte `gridSize` (4–32 px, 8 px par défaut), sérialisé dans chaque
  `.form.json`. `fromArray()` et `load()` acceptent un pas de repli pour les
  fichiers antérieurs. `DesignerWindow` applique le pas du formulaire chargé,
  l’actualise au changement de formulaire et lors d’une annulation, met à jour
  le CSS de grille, le champ d’en-tête et l’historique. `newForm()` reprend le
  pas global des préférences. La réinitialisation rétablit 8 px. Limitation : la
  taille du pas reste une propriété du concepteur, elle n’est pas utilisée par
  le runtime des applications générées.

134. **Concepteur — grille et guides propres à chaque formulaire** :
  `FormDocument` stocke `gridEnabled` et `guidesEnabled`, sérialisés dans chaque
  `.form.json`. Les anciens fichiers utilisent les préférences globales comme
  repli, et `newForm()` reprend ces valeurs. `DesignerWindow` applique les états
  du formulaire chargé, les met à jour au changement de formulaire ou lors
  d’une annulation, et `setSnapToGrid()` / `setGuidesEnabled()` mettent à jour
  le formulaire, les préférences de repli et l’historique. Les helpers
  `applySnapToGridUi()` et `applyGuidesUi()` séparent le rendu des commandes de
  la persistance. Limitation : ces états restent des propriétés du concepteur,
  ils ne changent pas le rendu des applications générées.

135. **Concepteur — filtre des repères propre à chaque formulaire** :
  `FormDocument` stocke `guideFilters` (marges, voisin, espacements, centre,
  alignements) et le sérialise dans chaque `.form.json`. Les anciens fichiers
  utilisent les préférences globales comme repli, et `newForm()` reprend ces
  valeurs. `DesignerWindow` applique les filtres du formulaire chargé, les
  réinitialise dans le popover au changement de formulaire ou lors d’une
  annulation, et `setGuideFilters()` met à jour le formulaire, les préférences
  de repli, le popover et l’historique. Limitation : ces filtres restent des
  propriétés du concepteur, ils ne changent pas le rendu des applications
  générées.

136. **Concepteur — duplication d’un formulaire** : le bouton **Dupliquer le
  formulaire** de la palette persiste le formulaire courant, crée un nom unique
  `<nom>-copie`, puis clone son `FormDocument` via `toArray()`/`fromArray()`.
  La copie reprend les contrôles et tous les réglages : taille, marge, seuil,
  pas de grille, activation de la grille et des guides, filtres des repères.
  `DesignerWindow` bascule sur la copie, reconstruit le canevas et réinitialise
  l’historique. La copie reste en mémoire tant qu’elle n’a pas été enregistrée,
  comme un nouveau formulaire. Limitation : les identifiants internes des
  contrôles sont conservés, ce qui est sans conséquence tant que chaque
  formulaire reste dans son propre fichier.

137. **Concepteur — duplication depuis chaque ligne de formulaire** : chaque
  ligne de la palette reçoit un bouton icône **Dupliquer**. Il appelle
  `duplicateForm($nom)` : le formulaire courant est persisté, puis la source
  demandée est chargée depuis le disque si elle diffère du formulaire courant.
  La copie reprend les réglages de cette source, pas ceux du formulaire affiché,
  et s’ouvre sous un nom unique `<source>-copie`.

138. **Concepteur — duplication persistante** : `duplicateForm()` appelle
  immédiatement `FormDocument::save()` sur la copie avant de basculer dessus.
  Le `.form.json`, la classe de base et la sous-classe utilisateur sont donc
  écrits dès la duplication ; la copie apparaît dans la palette comme un
  formulaire normal. En cas d’échec d’écriture, le formulaire courant reste
  ouvert et un message d’erreur est affiché.

139. **Concepteur — sous-classe utilisateur dupliquée** : après
  l’enregistrement de la copie, `copyUserSubclass()` lit le fichier
  `src/Forms/<Source>.php` et le réécrit vers la classe cible en renommant la
  classe et sa classe de base. Le code personnalisé, les méthodes et les
  actions de l’utilisateur sont donc conservés. Si le fichier source est absent,
  la classe générée par défaut reste utilisée. Un échec de copie est signalé
  dans la barre d’état sans bloquer l’ouverture de la copie. Limitation : le
  renommage remplace toutes les occurrences textuelles des noms de classes,
  y compris dans d’éventuelles chaînes de caractères.

140. **Concepteur — nommage avant duplication** : `FormDuplicatePrompt` est un
  popover ancré au bouton de duplication (global ou icône de ligne). Il
  préremplit un nom unique `<source>-copie`, valide le champ et propose
  **Annuler** / **Dupliquer** ; Entrée confirme. `duplicateForm()` accepte
  désormais un nom explicite et le passe à `FormDocument::uniqueFormName()` pour
  garantir l’unicité. Le popover est fermé à l’annulation, à la validation, à
  la fermeture de la fenêtre ou par auto-hide. Limitation : pas de validation
  avancée des caractères du nom au-delà du nom non vide et de l’unicité.

141. **Concepteur — renommage d’un formulaire** : `renameForm()` valide le nom,
  refuse un slug déjà utilisé, renomme le `FormDocument`, enregistre le nouveau
  JSON et les nouvelles classes, puis recopie la sous-classe utilisateur via
  `copyUserClass()`. En cas de succès, les anciens fichiers JSON, base et
  sous-classe sont supprimés ; en cas d’échec de copie, ils sont conservés et
  un message d’avertissement est affiché. `saveForm()` délègue au renommage
  lorsque le slug du champ diffère de celui du formulaire courant. Le nom et
  les réglages du formulaire sont préservés dans l’historique. Limitation : le
  renommage déplace les fichiers mais ne met pas à jour d’éventuelles
  références externes à l’ancienne classe dans le reste du projet.

142. **Concepteur — suppression d’un formulaire** : chaque ligne de la palette
  possède une icône **Supprimer** ouvrant `FormDeletePrompt`, un popover de
  confirmation. `deleteForm()` retrouve le formulaire, supprime son JSON, sa
  classe de base et sa sous-classe utilisateur. Si le formulaire courant est
  ciblé, le concepteur ouvre d’abord un autre formulaire sans persister celui
  qui va être supprimé. Le dernier formulaire ne peut pas être supprimé.

143. **Concepteur — corbeille et restauration** : `FormTrash` déplace le JSON,
  la classe de base et la sous-classe utilisateur dans
  `.cyonima/trash/forms/<id>/`, avec un `entry.json` horodaté. Le bouton
  **Corbeille (N)** ouvre `FormTrashPopover`, qui liste les entrées et propose
  **Restaurer**. La restauration vérifie les conflits avant de déplacer les
  fichiers vers leurs chemins d’origine, puis supprime l’entrée. En cas de
  conflit ou d’échec d’écriture, l’entrée reste dans la corbeille et un message
  est affiché. La restauration en masse et la purge sont ajoutées ensuite.

144. **Concepteur — restauration sous un autre nom** : `FormTrash::restore()`
  accepte un nom explicite. Sans nom, un conflit déclenche un repli automatique
  sur `<nom>-restaure`, rendu unique par `FormDocument::uniqueFormName()`. Le
  JSON restauré est réécrit avec le nouveau nom, et les classes PHP sont
  renommées, y compris la classe de base et la sous-classe utilisateur. Le
  résultat expose `renamed` pour informer l’interface. Limitation : le repli
  automatique ne demande pas confirmation et le renommage textuel des classes
  peut aussi modifier d’éventuelles chaînes de caractères.

145. **Concepteur — purge de la corbeille** : `FormTrash::purge()` supprime
  toutes les entrées, ou une entrée ciblée, et retourne le nombre purgé. Le
  popover **Corbeille** propose **Vider la corbeille** avec une confirmation en
  deux temps : le premier clic affiche **Confirmer la purge**, le second efface
  définitivement les entrées. Le bouton est désactivé quand la corbeille est
  vide. `DesignerWindow::purgeTrash()` affiche le bilan et rafraîchit la liste.
  Limitation : action définitive, sans annulation ni sauvegarde intermédiaire.

146. **Concepteur — restauration en masse** : `FormTrash::restoreAll()` parcourt
  les entrées et appelle `restore()` pour chacune, en conservant les replis de
  nom en cas de conflit. Il retourne le nombre restauré et le nombre d’échecs.
  Le popover **Corbeille** expose **Tout restaurer** à côté de la purge, avec
  sensibilité désactivée quand la corbeille est vide. `DesignerWindow` affiche
  le bilan, rafraîchit la palette et la corbeille.

147. **Concepteur — restauration partielle** : chaque entrée de la corbeille
  possède une icône de sélection. Le bouton **Restaurer la sélection (N)** est
  désactivé sans sélection. `FormTrash::restoreMany()` restaure uniquement les
  identifiants demandés, en réutilisant les replis de nom et les renommages de
  classes. `restoreAll()` s’appuie sur `restoreMany()` pour éviter la
  duplication de logique. La sélection est vidée à chaque rafraîchissement du
  popover. Le bouton **Tout sélectionner** sélectionne ou désélectionne toutes
  les entrées et synchronise les icônes de ligne. Limitation : sélection stockée
  seulement en mémoire du popover, sans persistance entre ouvertures.

148. **Concepteur — recherche dans la corbeille** : un champ de recherche filtre
  les entrées par nom, slug, classe ou date. `FormTrash::search()` effectue un
  `stripos` insensible à la casse et `FormTrashPopover` reconstruit la liste à
  chaque frappe. Le compteur du bouton reste le total de la corbeille, tandis
  que la sélection, « tout sélectionner » et les restaurations portent sur les
  entrées visibles. Un message distingue une corbeille vide d’une recherche sans
  résultat. Limitation : recherche textuelle simple, sans tokens.

149. **Concepteur — tri de la corbeille** : `FormTrash::all()` et `search()`
  acceptent `SORT_DATE` ou `SORT_NAME`. Le tri par date place les suppressions
  les plus récentes en premier, avec repli sur le nom ; le tri par nom est
  insensible à la casse, avec repli sur la date. Le bouton **Tri : date / nom**
  du popover bascule entre les deux modes et reconstruit la liste filtrée.

150. **Concepteur — sens du tri de la corbeille** : `SORT_ASC` et `SORT_DESC`
  sont ajoutés à `FormTrash`. `all()` et `search()` acceptent une direction ;
  sans direction explicite, la date reste décroissante et le nom croissant. Le
  bouton **↑/↓** du popover inverse le sens courant et reconstruit la liste
  filtrée. Le tri secondaire reste stable lors d’une égalité. Limitation : pas
  de tri par taille.

151. **Concepteur — état persistant de la corbeille** : `DesignerSettings`
  stocke `trashSearch`, `trashSort` et `trashDirection`, avec normalisation des
  valeurs de tri. `FormTrashPopover` reçoit cet état à la construction et
  notifie tout changement via `setTrashState()`. La recherche, le tri et le sens
  sont donc restaurés entre sessions. La réinitialisation des préférences remet
  la recherche vide, le tri par date et l’ordre décroissant.

152. **Concepteur — purge automatique des entrées anciennes** :
  `FormTrash::purgeOlderThan()` supprime les entrées dont `deletedAt` dépasse la
  rétention, 30 jours par défaut. La purge est appelée à la construction du
  concepteur et à chaque ouverture du popover de corbeille. Une valeur de jours
  nulle ou négative désactive la purge.

153. **Concepteur — rétention configurable de la corbeille** :
  `DesignerSettings` stocke `trashRetentionDays` (30 par défaut, borné entre 0 et
  365). Le popover **Corbeille** contient un champ **Rétention (j)** et un
  bouton **OK** ; Entrée valide aussi. La valeur est persistée, appliquée
  immédiatement via `FormTrash::purgeOlderThan()` puis relue à l’ouverture du
  concepteur et du popover. Une valeur de 0 désactive la purge automatique.
  La réinitialisation rétablit 30 jours. Limitation : rétention globale au
  concepteur, pas par projet.

154. **Concepteur — purge des entrées sélectionnées** :
  `FormTrash::purgeMany()` supprime uniquement une liste d’identifiants et
  retourne le nombre purgé. Le popover **Corbeille** expose **Supprimer la
  sélection (N)** avec confirmation en deux temps ; toute modification de
  sélection réinitialise la confirmation. Le bouton est désactivé sans
  sélection. `DesignerWindow::purgeForms()` affiche le bilan et rafraîchit la
  corbeille. Limitation : action définitive, sans annulation.

155. **Concepteur — nommage lors d’un conflit de restauration** :
  `FormTrash::restore()` accepte `autoRename` (vrai par défaut pour les
  restaurations en masse). `DesignerWindow::restoreForm()` l’appelle avec
  `autoRename=false` : en cas de conflit, `FormRestorePrompt` s’ouvre avec un
  nom suggéré `<nom>-restaure`. L’utilisateur peut annuler ou valider un autre
  nom ; Entrée confirme. La restauration explicite conserve le renommage JSON
  et PHP. Limitation : le prompt est ancré au bouton Corbeille et le service
  garde son repli automatique pour les restaurations groupées.

156. **Concepteur — débounce de la recherche de corbeille** : la saisie filtre
  immédiatement la liste, mais l’écriture de `trashSearch` est retardée de
  150 ms via `Loop::after()`. Chaque nouvelle frappe annule le timer précédent.
  La fermeture du popover annule le timer et force l’écriture immédiate. Les
  changements de tri et de sens restent persistés sans délai. Limitation : le
  délai est fixe et non configurable.

157. **Concepteur — recherche des formulaires** : un champ **Rechercher un
  formulaire…** filtre la palette. `FormDocument::filterForms()` compare la
  requête, sans casse, au nom, au slug et à la classe. Le formulaire courant est
  inclus dans la source avant filtrage et peut donc être masqué par la
  recherche. La liste affiche « Aucun formulaire correspondant. » si rien ne
  correspond.

158. **Concepteur — navigation clavier des formulaires** : le champ de recherche
  capture Haut/Bas pour parcourir les résultats avec bouclage, Entrée pour ouvrir
  le résultat surligné (ou le premier), et Échap pour vider le filtre. Le focus
  reste dans le champ ; la ligne courante reçoit la classe
  `keyboard-selected`. La navigation est reconstruite à chaque frappe et inclut
  les résultats filtrés.

159. **Concepteur — recherche de formulaires persistante** :
  `DesignerSettings` stocke `formSearch`, initialisé dans le champ de palette
  et réappliqué à l’ouverture. La saisie filtre immédiatement, mais l’écriture
  est débouncée de 150 ms. La fermeture du concepteur annule le timer et force
  l’écriture. La réinitialisation des préférences vide la recherche. Limitation :
  délai fixe de 150 ms.

160. **Concepteur — raccourcis dans la recherche de formulaires** : `Ctrl+D`
  ouvre le prompt de duplication sur le résultat surligné (ou le premier), et
  `Ctrl+Suppr` ouvre la confirmation de suppression. Les raccourcis réutilisent
  les popovers existants et restent dans le champ de recherche. Un tooltip
  rappelle les touches disponibles. Limitation : les raccourcis agissent
  toujours sur le résultat courant ou le premier, sans sélection multiple.

161. **Concepteur — vignettes des formulaires** : `FormThumbnail::layout()`
  calcule l’échelle et les rectangles des contrôles, `render()` produit un
  `Fixed` miniature avec des boîtes colorées par type. Les positions et tailles
  sont bornées à la vignette, sans instancier les widgets réels. Chaque ligne de
  la palette affiche la vignette à gauche du nom ; la liste a une hauteur de
  150 px. Limitation : rendu schématique sans texte ni styles réels, et les
  formulaires sont relus pour construire les vignettes.

162. **Concepteur — aperçu agrandi au survol** : `FormThumbnailPreview` affiche
  un popover avec une vignette 240 × 160 et le nom du formulaire. Un
  `GtkEventControllerMotion` sur chaque vignette déclenche l’aperçu après
  300 ms ; la sortie annule le timer et ferme le popover. Le cache de vignette
  est reconstruit à chaque affichage, et l’aperçu est fermé lors d’un
  rafraîchissement de palette ou de la fenêtre.

163. **Concepteur — cache des vignettes** : `DesignerWindow` conserve les
  données de formulaire par slug. `thumbnailDataForForm()` réutilise le cache
  pour la palette et les aperçus au survol ; le formulaire courant est toujours
  lu en mémoire. Le cache est invalidé lors d’un renommage ou d’une suppression,
  et une signature changée déclenche une relecture. Limitation : le cache ne
  contient pas les widgets GTK rendus, seulement les données.

164. **Concepteur — signature par hash de contenu** :
  `FormDocument::fileSignature()` combine la taille et un SHA-1 du contenu du
  fichier, avec repli sur `filemtime` si le hash échoue. Le cache des vignettes
  utilise cette signature : une modification externe de même taille est
  désormais détectée. Limitation : le hash relit le fichier à chaque
  rafraîchissement, ce qui coûte davantage que `filemtime` seul.

165. **Concepteur — ouverture depuis l’aperçu agrandi** :
  `FormThumbnailPreview` ajoute un bouton **Ouvrir** sous la vignette. Le
  popover reste interactif : sa sortie programme une fermeture différée de
  600 ms, annulée si le pointeur entre dans l’aperçu. Le clic appelle
  `switchForm()` puis ferme l’aperçu. Limitation : la fermeture différée peut
  laisser l’aperçu visible brièvement après la sortie.

166. **Concepteur — réglages dans l’aperçu agrandi** :
  `FormThumbnailPreview::summary()` affiche marge, seuil, pas, activation
  grille/guides et nombre de filtres de repères actifs. Le résumé est mis à jour
  à chaque survol, avec un label Pango compact et repliable. Les valeurs
  absentes reprennent les défauts du formulaire. Limitation : résumé textuel,
  sans édition directe depuis l’aperçu.

167. **Concepteur — édition rapide depuis l’aperçu** : l’aperçu agrandi expose
  trois champs **Marge**, **Seuil** et **Pas** avec un bouton **OK**.
  `DesignerWindow::updateFormSettings()` applique les bornes, met à jour le
  formulaire courant via les setters existants, ou charge et sauvegarde un autre
  formulaire avant de rafraîchir la palette. Le cache de vignette est invalidé.
  L’aperçu se ferme après succès.

168. **Concepteur — activations et filtres dans l’aperçu** : l’aperçu ajoute
  deux bascules **Grille** et **Guides**, ainsi que cinq boutons compacts
  (marges, voisin, espacements, centre, alignements). `updateFormSettings()`
  accepte les activations et le tableau de filtres, les borne/normalise et les
  applique au formulaire courant ou à un autre formulaire avant sauvegarde.
  Limitation : les bascules n’ont pas de libellé complet, seulement une
  infobulle.

169. **Concepteur — taille du canevas dans l’aperçu** : deux champs **L** et
  **H** permettent d’éditer la largeur et la hauteur. `updateFormSettings()`
  accepte ces valeurs, les applique via `setCanvasSize()` pour le formulaire
  courant ou `FormDocument::setSize()` pour un autre formulaire. Le résumé de
  l’aperçu commence par `Canevas L × H`. Limitation : bornes 200–4096 en largeur
  et 160–4096 en hauteur, imposées par le modèle.

170. **Concepteur — aperçu redimensionnable** : l’aperçu agrandi expose des
  boutons **−/+** et un indicateur de taille. `FormThumbnailPreview::resize()`
  ajuste la largeur par pas de 40 px, avec un ratio 3:2 et des bornes
  180–480 × 120–320. Le rendu est refait immédiatement pour le formulaire
  courant. Limitation : pas de redimensionnement à la souris.

171. **Concepteur — taille d’aperçu persistante** : `DesignerSettings` stocke
  `thumbnailWidth` et `thumbnailHeight`, bornés séparément à 180–480 et
  120–320. Les boutons **−/+** notifient le réglage après chaque changement, et
  l’aperçu démarre avec la taille mémorisée. La réinitialisation rétablit
  240 × 160. Limitation : largeur et hauteur sont bornées indépendamment, sans
  maintien strict du ratio lors d’un chargement manuel du JSON.

172. **Concepteur — menus, listes déroulantes et cases à cocher** : trois types
  sont ajoutés à `FormDocument`. `checkbox` utilise la façade `Checkbox`
  (bouton plat ☐/☑ avec événement `changed`), `select` utilise `Select`
  (bouton + popover d’options, événement `changed`), et `menu` utilise `MenuBar`.
  Les options de liste sont séparées par `|`. Les menus suivent
  `Titre:Action1,Action2,-,Action3|Autre:...`, le `-` produisant un séparateur.
  Les actions générées appellent `onMenuAction(string $menu, string $item)` dans
  la classe de base. Limitation : `Select` et `Checkbox` sont des composants
  maison (pas `GtkDropDown`/`GtkCheckButton`), et les menus générés ne
  mémorisent pas d’état coché/radio.

173. **SQLite intégré par défaut aux applications natives** : `Database::open()`
  ouvre `data/app.sqlite` via `sqlite_data_path`, avec `CYONIMA_DATA_DIR` comme
  surcharge. `openFile()`/`pathFor()` permettent un autre fichier. L’ouverture
  applique `foreign_keys`, `journal_mode=WAL`, `busy_timeout=5000` et crée
  `cyonima_migrations`. `Database::migrate()` exécute et enregistre une migration
  une seule fois, avec rollback en cas d’échec. Les nouveaux projets créent
  `data/.gitkeep` et ignorent les fichiers SQLite ; le Flatpak embarque
  `libsqlite3.so.0`. Limitation : le chemin par défaut est relatif au dossier de
  travail sauf si `CYONIMA_DATA_DIR` est défini.

174. **Runner de migrations versionnées** : `Database::migrateDirectory($db,
  'migrations')` liste les fichiers du dossier via le module natif `fs`
  (`fs_list`, `fs_read`, `fs_exists`), retient les `*.sql`, les applique par
  ordre alphabétique et renvoie le nombre appliqué. Chaque nom de fichier sert
  de version ; une migration déjà enregistrée n’est pas rejouée. Les fichiers
  non `.sql` sont ignorés et une erreur annule la transaction. Les nouveaux
  projets contiennent un dossier `migrations/`. Limitation : pas de détection
  de doublons de numéro, pas de migration « down », et le tri est
  lexicographique (préfixes numériques à largeur fixe recommandés).

175. **Commandes de migration dans l’IDE** : `cyonima db:status`, `db:migrate`
  et `db:rollback` (alias `status`, `migrate`, `rollback`) opèrent sur le
  dossier `migrations/` d’un projet. Le runner IDE est
  `Cyonima\Runtime\MigrationRunner`, adossé à un pont FFI vers
  `libsqlite3.so.0` (`Cyonima\Runtime\Sqlite`) car le PHP local n’a pas
  forcément `pdo_sqlite`. Il partage la table `cyonima_migrations` et les noms
  de version avec le runtime compilé. Les rollbacks optionnels vivent dans
  `migrations/down/<même-nom>.sql` ; sans ce fichier, le rollback échoue
  explicitement. `--json` expose l’état, `--database` et `--steps` paramètrent
  l’exécution. L’IDE ajoute un menu **Base de données** et trois entrées de
  palette qui écrivent la commande dans le terminal VTE. Limitation : le pont
  FFI suppose `libsqlite3.so.0` présente ; le rollback n’est pas exposé au
  runtime compilé.

176. **Prélude financier natif et module `math`** : `Cyonima\Math\Finance` est
  injecté automatiquement quand le source référence `Cyonima\Math`. Il fournit
  `pmt`, `fv`, `pv`, `nper`, `ipmt`, `ppmt`, `npv`, `irr`, `mirr`, `xnpv`,
  `xirr`, `rate`, `compound`, `effectiveRate`, `nominalRate`, `totalPayment`
  et `totalInterest`, avec des variantes `Full` pour la valeur future et le
  mode début/fin de période (le sous-ensemble n’accepte pas les paramètres par
  défaut). Le module `math` expose `pow`, `sqrt`, `log`, `log10`, `exp`,
  `floor`, `ceil`, `round`, `round_to`, `fmod`, `fmin`, `fmax`, `is_nan` et
  `math_pi` via `libm`, déjà liée par le compilateur. `IRR`/`XIRR` utilisent
  Newton puis une bisection de secours et lèvent une exception si aucune
  racine réelle n’est trouvée. Limites : calculs en `float`, pas de décimaux
  exacts ni de calendriers de jours ; les montants monétaires doivent passer
  par des centimes entiers ou une future couche décimale.

177. **Décimal et monnaie exacts** : `Cyonima\Math\Decimal` stocke
  `units / 10^scale` dans des entiers 64 bits, avec arrondi demi-supérieur,
  arithmétique alignée sur les échelles et garde-fous de dépassement.
  `Cyonima\Math\Money` ajoute une devise, une échelle explicite, les opérations
  de même devise, le pourcentage et l’allocation proportionnelle avec
  distribution des restes. Aucune dépendance externe n’est nécessaire ;
  `Decimal::fromString()` refuse la notation scientifique et les séparateurs.
  Limites : unités 64 bits, pas de table de devises ni de conversion, pas de
  précision arbitraire. GMP/libmpdec pourront remplacer le stockage interne
  sans changer l’API ; leurs en-têtes ne sont pas requis pour cette version.

178. **Dates financières** : `Cyonima\Math\FinancialDate` représente une date
  civile (année, mois, jour) et convertit vers un numéro de jour depuis
  1970-01-01, ce qui rend les écarts exacts. Il fournit `addDays`,
  `addMonths` (jour borné au dernier jour du mois), `addYears`, `daysBetween`,
  `dayOfWeek` (1 = lundi), `isWeekend` et les comparaisons. `BusinessCalendar`
  gère les fériés explicites, `addBusinessDays`, `nextBusinessDay` et
  `businessDaysBetween`. `DayCount` expose `30/360` US, `30E/360`, `ACT/365`,
  `ACT/360` et `yearFraction`. `Schedule` génère des dates mensuelles,
  trimestrielles, semestrielles ou annuelles, et `Schedule::loan` construit un
  échéancier en `Money`/`Decimal` avec intérêts, principal et solde ; la
  dernière échéance solde exactement le capital et l’échéancier s’arrête si le
  solde est remboursé avant terme. Limites : pas de fuseau horaire, pas de
  calendrier de fériés embarqué, pas de `ACT/ACT` ISDA ni de règle avancée de
  fin de mois pour `30/360`.

179. **MathPHP en mode interprété** : `markrogoyski/math-php` (MIT, v2.13) est
  ajouté aux dépendances Composer. `autoload.php` charge
  `vendor/autoload.php` s’il existe ; le cœur de Cyonima reste utilisable sans
  vendor. Le template `autoload.php` des nouveaux projets charge aussi leur
  propre `vendor/autoload.php`, ce qui permet d’ajouter MathPHP à un projet
  interprété. Les scripts Portable, AppImage et Flatpak copient `vendor/` et
  `composer.lock` quand ils sont présents. MathPHP reste réservé au mode
  interprété et n’est pas compilable par le pipeline natif ; les paquets
  doivent être construits après `composer install`. Limitation : sans
  `composer install`, les classes MathPHP sont simplement indisponibles.

180. **Module natif TA-Lib** : le module `talib` expose SMA, EMA, RSI, MACD
  (ligne, signal, histogramme), Bollinger, ATR, Stochastic et OBV, avec des
  entrées `array<float>`, des sorties `array<float>` et des fonctions
  `ta_*_lookback()`. Les sorties ne contiennent que les valeurs valides ; les
  fonctions multi-sorties recalculent l’indicateur. Détection via `pkg-config
  ta-lib`, liaison `-lta-lib`, `libta-lib.so.1` déclarée pour les Flatpaks de
  projets natifs. Le compilateur ajoute désormais `pkg-config --cflags` aux
  modules, nécessaire pour TA-Lib installé dans un préfixe local. Limites :
  sélection partielle des indicateurs TA-Lib ; pas d’exposition des types de
  moyennes mobiles ni des autres réglages avancés.

181. **Prélude Ops natif — SSH et Linux** : la partie système de
  `Cyonima.ops.php.lib` est portée dans `Cyonima\Ops`, à l’exclusion des
  équipements réseau, du cloud, de Docker/Kubernetes, des bases de données et
  des serveurs web. `AbstractOps` gère mot de passe et clé RSA via le module
  `ssh2` ; `ssh2_exec_result()` renvoie stdout, stderr et exit code.
  `AbstractLinuxOps` fournit fichiers, processus, logs, services, utilisateurs,
  réseau, pare-feu, SELinux et AppArmor ; `AptOps`, `YumOps`, `DnfOps` et
  `ZypperOps` couvrent les distributions. `SystemOps` fournit l’inventaire.
  Le module `ops` ajoute `shell_escape`, `base64_encode` et `ops_token` pour
  construire des commandes sûres et le sudo par fichier temporaire. Limites :
  pas encore de SCP/SFTP, WinRM, BSD, macOS ni Windows ; les classes sont
  aplaties dans `Cyonima\Ops` au lieu de `Cyonima\Ops\Linux\...` ; lecture
  stdout puis stderr (risque de blocage sur un très gros stderr).

182. **Ops BSD et macOS natifs** : `AbstractBsdOps`, `FreeBsdOps`,
  `OpenBsdOps` et `AbstractMacOsOps`/`MacOsOps` sont ajoutés. BSD couvre
  `pkg`/`pkg_add`, `service`, fichiers, utilisateurs (`pw`/`useradd`),
  `ifconfig`/`netstat`/`route` et `pfctl`, avec `sudo sh -lc`. macOS couvre
  `sw_vers`, Homebrew (`brew`, `brew services`), `sysadminctl` et `dscl`.
  Le module `ops` gagne `strtolower` pour normaliser les actions de service.
  Les traits de la bibliothèque sont aplatis en méthodes de classe. Limites :
  Windows et WinRM non portés, classes toujours dans `Cyonima\Ops`, pas de
  SCP/SFTP.

183. **Ops Windows natif — PowerShell-over-SSH** : `AbstractWindowsOps` et
  `WindowsOps` exécutent PowerShell via SSH (`powershell -NoProfile
  -NonInteractive -ExecutionPolicy Bypass -Command`). Couverture : version,
  services, utilisateurs locaux, fichiers, processus, journaux d’événements,
  réseau, pare-feu, winget/Chocolatey, jonction de domaine et utilisateurs AD.
  Le module `ops` ajoute `powershell_escape` (guillemets simples doublés).
  Limites : WinRM natif non porté, SCP/SFTP non portés, classes toujours dans
  `Cyonima\Ops`, pas de gestion des credentials sécurisés hors SSH.

184. **Data science interprétée** : ajout de `rubix/ml` 3.3 (ML, pipelines,
  cross-validation), `phpstats/phibble` 0.8 (DataFrame typé) et
  `phpstats/phplyr` 0.4 (verbes dplyr). Tous MIT, utilisables via Composer en
  mode interprété ; `vendor/` est déjà chargé par `autoload.php`. L’AppImage
  compile désormais `mbstring` avec oniguruma (`libonig-dev`/`libonig5`
  téléchargés au build) pour satisfaire phibble/phplyr ; le Flatpak avait déjà
  `mbstring`. Ces bibliothèques ne sont pas compilables par le pipeline natif.
  Limites : taille de `vendor/` (~31 Mo), performances pure PHP inférieures à
  Python, `ext-tensor`/`ext-svm` non embarquées, Flow PHP reste bloqué par son
  exigence PHP 8.5.

185. **Couche jeu 2D native GTK4 + Cairo** : `Cyonima\Game` fournit `Game`,
  `Canvas`, `Color`, `Vector2`, `Rect`, `Input` et `GameArea`. Le rendu passe
  par `GtkDrawingArea` et un contexte Cairo valide pendant le callback de
  dessin ; la boucle utilise `g_timeout_add(16)` avec delta time borné à
  100 ms. Les entrées clavier/souris sont capturées par des contrôleurs GTK
  (`GtkEventControllerKey`, `GtkEventControllerMotion`, `GtkGestureClick`).
  Primitives disponibles : clear, rectangle, cercle, ligne, texte, push/pop,
  translation, échelle, rotation. Aucune dépendance externe : GTK4/Cairo déjà
  présents. Limites : pas encore de sprites/textures, d’audio, de manettes, de
  tilemaps ni de GLArea/3D ; les noms de touches sont ceux de
  `gdk_keyval_name` (`Left`, `Right`, `space`, `a`…).

186. **Textures et sprites 2D** : `Canvas::image()` et `Canvas::imagePart()`
  dessinent des PNG/JPEG via GdkPixbuf dans le contexte Cairo, avec cache par
  chemin. `game_image_width()`/`game_image_height()` exposent les dimensions.
  `Texture` encapsule le chemin et les dimensions ; `Sprite` combine texture,
  position, taille et visibilité. Le compilateur UI lie désormais
  `gdk-pixbuf-2.0` en plus de GTK4. Limites : pas encore d’animation de frames,
  d’audio, de manettes ni de 3D/GLArea ; `gdk_cairo_set_source_pixbuf` est
  déprécié dans GTK 4.20 mais reste fonctionnel.

187. **Audio natif miniaudio** : le module `audio` vendorise `miniaudio.h`
  0.11.26 (domaine public / MIT-0) et expose `audio_init`, `audio_play`,
  `audio_stop`, `audio_pause`, `audio_resume`, `audio_set_volume`,
  `audio_set_master_volume`, `audio_is_playing`. `Cyonima\Game\Audio` fournit
  `play`, `loop`, `music`, `stop`, `pause`, `resume`, volumes et état. Les
  effets courts sont décodés en mémoire, les musiques utilisent le streaming.
  Le module est lié avec `-lpthread -ldl` ; aucune bibliothèque audio n’est
  embarquée (ALSA/PulseAudio sont chargés dynamiquement). Le manifeste Flatpak
  natif ajoute `--socket=pulseaudio`. Limites : WAV/MP3/FLAC selon miniaudio,
  pas de mixer par bus ni d’effets DSP, pas encore de manettes/3D.

188. **Manettes libmanette** : le module `gamepad` utilise libmanette 0.2
  (Linux) et expose `gamepad_init`, `gamepad_connected`, `gamepad_name`,
  `gamepad_button_down`, `gamepad_axis`, `gamepad_rumble`. Les codes evdev
  restent internes ; PHP utilise des identifiants logiques stables
  (South/East/West/North, shoulders, sticks, start/select/mode, D-pad) et des
  axes nommés (`leftX`, `leftY`, `rightX`, `rightY`, triggers).
  `Cyonima\Game\Gamepad` fournit la façade statique, le hotplug via
  `ManetteMonitor` et le rumble. Détection par `pkg-config manette-0.2`,
  `libmanette-0.2.so.0` déclarée pour les Flatpaks natifs ; `--device=all`
  ajouté aux manifests. Limites : Linux uniquement, un seul contrôleur suivi
  (le dernier connecté), pas de mapping personnalisé ni de jeux de boutons
  multiples.

189. **Tilemaps, animations et collisions** : `Tilemap` charge des lignes de
  chiffres (`fromRows`), expose `at`/`set`/`isSolid`/`draw`/`rectCollides` et
  dessine un tileset via `Canvas::imagePart`. `Animation` gère des frames
  horizontales avec durée et boucle ; `AnimatedSprite` combine animation,
  position et `bounds()`. `Collision` fournit AABB, point/rectangle,
  cercle/rectangle, cercle/cercle et `resolveAabb()` (vecteur de séparation
  minimal). Limites : tuiles `0-9`, animations horizontales, pas de moteur
  physique, pas de tilemap éditable dans l’IDE.

190. **Éditeur de scènes GTK** : `SceneDocument` sérialise une scène dans
  `scenes/<slug>.scene.json` (taille, fond, entités `sprite`/`rect`/`text`/
  `tilemap`, tuiles `0-9`, colonnes de tileset). `SceneEditorWindow` fournit
  canevas `GtkFixed`, sélection, déplacement souris/clavier, duplication,
  suppression, historique, réglages de scène et panneau de propriétés.
  `SceneCompiler` exporte un fichier PHP `scenes/<slug>.php` utilisant
  `Cyonima\Game`, compilable en binaire natif. Le JSON reste la source de
  vérité ; l’export ne contient pas de logique de jeu et l’aperçu des tuiles
  reste schématique.

191. **Jeu 3D OpenGL** : `Game3D` et `Canvas3D` reposent sur `GtkGLArea`
  (OpenGL 3.3 core) et libepoxy, sans moteur externe. Le module natif `gl`
  fournit le contexte, les shaders intégrés, les matrices perspective/lookAt/
  modèle et un VBO dynamique ; l’API expose caméra, cubes, cubes orientés,
  lignes et grilles. La boucle de rendu est un timer GTK de 16 ms, avec
  `onUpdate(float)` pour l’animation. Limites : rendu immédiat, pas de graphe
  de scène, de modèles OBJ/glTF, d’éclairage par normales, de transparence
  triée ni de collisions 3D.

192. **Session et autosave** : `EditorSession` conserve les onglets ouverts et
  les curseurs dans `.cyonima/session.json`, et les buffers modifiés dans
  `.cyonima/recovery/<sha1>.json` (contenu, chemin, horodatage). L’IDE écrit
  une sauvegarde toutes les 3 s et la session toutes les 5 s ; au démarrage,
  les onglets sont rouverts, les contenus de récupération différents du disque
  sont réinjectés en mode modifié, et les sauvegardes de plus de 7 jours sont
  purgées. Les écritures sont atomiques. Limites : un fichier supprimé hors de
  l’IDE n’est pas recréé automatiquement ; la récupération est signalée par un
  toast, sans dialogue de choix fichier par fichier.

193. **Préférences et configurations d’exécution** : `Preferences` stocke les
  réglages globaux dans `$XDG_CONFIG_HOME/cyonima/preferences.json`
  (tabulations, autosave, restauration de session, avis de récupération,
  projets récents) et les borne à la lecture/écriture. `RunConfiguration`
  stocke dans `.cyonima/run.json` plusieurs profils d’exécution (type `php` ou
  `native`, entrée, arguments, répertoire, environnement, modules, packaging)
  avec un profil actif. L’IDE expose une fenêtre de préférences et un éditeur
  de configurations ; l’exécution passe par le terminal intégré. Les chemins
  d’entrée absolus ou contenant `..` sont normalisés vers `src/main.php`.

194. **Peinture de tilemaps** : `SceneDocument::tileAt`, `setTile` et
  `fillTile` valident les coordonnées et la plage `0-9`. L’éditeur de scènes
  ajoute un mode peinture, une palette de dix tuiles colorées, le pinceau au
  clic et le remplissage complet. Chaque case est mise à jour sans reconstruire
  la scène, avec une entrée d’historique par trait. L’aperçu reste schématique
  (couleur par index, sans découpe du tileset) et il n’y a pas encore de
  calques ni de sélection multiple.

195. **Navigation LSP et outils PHP** : le client LSP gère désormais
  `didChange`, `textDocument/definition`, `textDocument/references` et
  `textDocument/rename`. Les `Location`/`LocationLink` et `WorkspaceEdit`
  (`changes` et `documentChanges`) sont normalisés ; `TextEdit` applique les
  positions UTF-8 ligne/colonne de la fin vers le début. Les renommages
  modifient les buffers en mémoire et sont écrits au prochain enregistrement.
  `PhpTooling` détecte Pint/php-cs-fixer, PHPStan/Psalm dans `vendor/bin` puis
  le `PATH`, et lance `php -l`, le formatage ou l’analyse via `Process` sans
  bloquer l’UI. Limites : positions UTF-16 non gérées, renommage non écrit
  automatiquement sur disque, pas de code actions ni de formatage de sélection.

196. **Code actions et formatage de sélection** : `GtkText::selection()` expose
  les bornes de sélection ; `LspClient` normalise `textDocument/codeAction`
  (uniquement les actions portant un `WorkspaceEdit`) et
  `textDocument/rangeFormatting`. L’IDE ouvre les code actions avec `Ctrl+.`
  et applique le formatage de sélection avec `Ctrl+Alt+L`. Les code actions
  qui portent une `Command` sont exécutées via `workspace/executeCommand` ;
  un `WorkspaceEdit` renvoyé par la commande est appliqué.

197. **AppStream et CI native** : `packaging/com.cyonima.Ide.metainfo.xml`
  fournit les métadonnées Flathub/GNOME et est installé par les trois formats.
  `packaging/check.php` valide l’XML et l’installation Flatpak ; la CI lance
  `appstreamcli validate --no-net`. Les workflows installent
  `libmanette-0.2-dev` et `libepoxy-dev` puis compilent TA-Lib 0.4.0 depuis
  les sources (`--prefix=/usr/local`), afin que les tests manette, 3D et
  TA-Lib ne soient plus ignorés.

198. **Commandes LSP, Flathub et CI Fedora** : les code actions portant une
  `Command` sont exécutées via `workspace/executeCommand` ; un `WorkspaceEdit`
  renvoyé est appliqué. `packaging/flathub/prepare.php` transforme le manifeste
  de développement en manifeste Flathub avec source `git` taguée/commit et
  `--filesystem=home`. `packaging/flathub/README.md` décrit la soumission, les
  permissions et les points de revue. La CI ajoute un job Fedora 41 (GTK 4.16)
  qui installe les dépendances DNF, compile TA-Lib et exécute la suite de
  tests.

199. **Release candidate et finitions** : la version est centralisée dans le
  fichier `VERSION`, lu par `Cyonima\Runtime\Version` ; les scripts de
  packaging, `bin/cyonima --version`, l’AppStream et les manifestes
  l’utilisent. Ajout de `CHANGELOG.md` et `CONTRIBUTING.md`. La préférence
  « projets récents » est désormais appliquée par `RecentProjects`. Le panneau
  de débogage expose quatre actions (continuer, pas principal, entrer,
  sortir) reliées à Xdebug. La limite connue reste l’absence de points d’arrêt
  dans la marge et de watch expressions.

200. **LSP avancé** : le client négocie `general.positionEncodings = ['utf-16']`
  et `TextEdit` convertit les colonnes LSP UTF-16 vers les points de code de
  GTK (avec gestion des paires de substitution). Ajout de
  `textDocument/hover`, `textDocument/signatureHelp` et
  `textDocument/documentSymbol` (DocumentSymbol imbriqués et
  SymbolInformation), affichés dans un `HoverPopover` ou un `QuickPick`.
  Raccourcis : Ctrl+I, Ctrl+Maj+Espace, Ctrl+Maj+O. Limites : pas encore de
  code lens, semantic tokens ni workspace/symbol.

201. **Durcissement et confiance projet** : `tests/sanitize.php` compile et
  exécute plusieurs programmes natifs avec AddressSanitizer et
  UndefinedBehaviorSanitizer (`composer sanitize`, CI Ubuntu et Fedora). La
  suite principale ajoute un fuzz déterministe du lexer/parser et un test de
  parenthèses profondes. `ProjectTrust` stocke les dossiers approuvés dans
  `trusted-projects.json` ; l’IDE bloque exécution, compilation, débogage,
  export, formatage et analyse tant que le projet n’est pas approuvé, avec des
  commandes d’approbation/révocation. `php -l` reste autorisé. Limites : la
  confiance est liée au chemin, pas à une signature de contenu, et le terminal
  reste accessible.

202. **Palette du concepteur iconographique** : chaque type de contrôle possède
  une icône symbolique Adwaita et une description courte. La palette affiche
  une carte horizontale icône + nom + usage, avec survol accentué. Le pont
  `GtkIcon` (runtime) crée un `GtkImage` depuis un nom d’icône sans dépendre
  d’un chemin de fichier ; `UI\Icon` l’expose. Les icônes restent dans le
  thème système et s’adaptent à la couleur CSS.

203. **Design graphique des palettes** : la palette du concepteur est groupée
  en quatre catégories (Texte, Interactions, Média, Structure) avec en-têtes
  discrets, icônes symboliques et descriptions. Les actions d’enregistrement,
  compilation et les boutons de l’éditeur de scènes utilisent aussi des icônes.
  L’objectif est de réduire le texte répétitif et d’accélérer la reconnaissance
  visuelle des contrôles.

204. **En-têtes de section illustrés** : `UI\SectionLabel` unifie les titres de
  panneaux (icône Adwaita + libellé). Le concepteur, l’éditeur de scènes et
  l’éditeur d’exécutions l’utilisent pour « Formulaire », « Contrôles »,
  « Canevas », « Propriétés », « Peinture », « Journal », etc. Les actions
  principales de l’éditeur de scènes sont également illustrées. Objectif :
  cohérence visuelle et lecture plus rapide des panneaux.

205. **Aperçu réel des tilesets** : `Runtime\GdkPixbuf` charge une image et
  découpe une sous-image ; `GtkIcon::newImageFromPixbuf` et `UI\TileImage`
  produisent un widget GTK sans fichier temporaire. La palette de peinture
  affiche les dix tuiles réelles du tileset, avec repli sur les index colorés
  si le fichier manque. Les références GdkPixbuf sont libérées explicitement.
  Le canevas de scène reste schématique.

206. **Canevas de scène avec vraies tuiles** : l’aperçu d’une tilemap découpe
  chaque case depuis le tileset via `UI\TileImage` ; la peinture met à jour
  l’image de la case sans reconstruire toute la scène. Repli automatique sur
  les index colorés si le tileset est absent. Les sprites, images et textes
  restent inchangés.

207. **Zoom et grille du canevas de scène** : le canevas applique un facteur
  de zoom 50–150 % aux positions, tailles, sprites, tuiles et tailles de
  police. La grille est dessinée via un dégradé CSS répété, dont le pas suit le
  zoom. Les gestes de déplacement divisent les offsets écran par le zoom ; la
  peinture reste exprimée en coordonnées de scène.

208. **Magnétisme du canevas de scène** : un mode optionnel aligne les
  déplacements clavier, le glisser-déposer et les propriétés X/Y sur une grille
  de 16 px (`SceneEditorWindow::snapValue`). L’activation du magnétisme active
  aussi la grille visuelle ; le pas reste exprimé en coordonnées de scène, donc
  indépendant du zoom.

209. **Ordre des calques de scène** : `SceneDocument` expose `raise`, `lower`,
  `bringToFront` et `sendToBack` (l’ordre du tableau est l’ordre de rendu,
  l’index le plus grand étant au premier plan). L’éditeur propose quatre
  actions illustrées « Devant », « Derrière », « Premier plan » et
  « Arrière-plan ». L’export PHP conserve cet ordre.

210. **Miniatures de scènes** : `UI\SceneThumbnail` calcule une mise en page
  proportionnelle des entités et dessine des rectangles colorés par type
  (rect, sprite, texte, tilemap). La liste des scènes affiche la miniature,
  le nom et un tooltip dimensions/nombre d’entités. Au survol, un popover
  affiche une miniature 320×220 avec dimensions et nombre d’entités. Aucun
  widget de jeu n’est instancié.

211. **Sélection multiple et alignement** : le mode « Multi » permet de
  sélectionner plusieurs entités au clic. Les flèches, la duplication et la
  suppression s’appliquent à toute la sélection. `SceneDocument::align()`
  fournit gauche/centre/droite/haut/milieu/bas ; six boutons illustrés sont
  actifs dès deux entités sélectionnées. Les propriétés restent éditées sur
  l’entité primaire (dernière cliquée).

212. **Visibilité et verrouillage des entités** : chaque entité porte
  `visible` et `locked`. Une entité masquée n’est plus rendue dans le canevas
  ni exportée par `SceneCompiler` ; une entité verrouillée ne peut plus être
  déplacée (flèches ou glisser), supprimée ni modifiée via les propriétés.
  L’éditeur expose deux boutons illustrés et signale l’état dans la liste.

213. **Distribution des entités** : `SceneDocument::distribute($ids, 'x'|'y')`
  trie les entités sélectionnées puis répartit régulièrement leurs positions
  entre la première et la dernière. L’éditeur expose deux boutons illustrés,
  actifs dès trois entités sélectionnées.

214. **Navigation clavier des scènes** : chaque bouton de scène accepte ↑/↓
  pour charger la scène précédente/suivante, avec focus conservé sur l’entrée
  correspondante après reconstruction de la liste. Les boutons indiquent le
  raccourci dans leur tooltip.

215. **Duplication en ligne/colonne** : `SceneEditorWindow::duplicateInLine`
  duplique chaque entité sélectionnée jusqu’à dix fois avec un décalage
  configurable. Deux boutons illustrés créent trois copies en ligne (32 px) ou
  en colonne (0, 32) ; l’opération est une seule entrée d’historique.

216. **Ergonomie du concepteur** : la colonne gauche est enveloppée dans un
  `GtkScrolledWindow`, ce qui rend accessibles tous les contrôles même sur une
  fenêtre courte. `Runtime\GtkWindow` expose maximisation, restauration et
  plein écran ; `AdwWindow` fournit les bascules et le concepteur ajoute deux
  boutons dans la barre de titre, avec F11 pour le plein écran.

217. **Calques de tilemap imbriqués** : chaque tilemap porte une liste
  `layers` (`id`, `name`, `rows`, `visible`, `locked`), avec migration
  automatique de l’ancien champ `tiles` vers un calque initial.
  `SceneDocument` expose `addLayer`, `removeLayer`, `setLayerVisible`,
  `setLayerLocked` et les opérations de tuiles ciblées par calque. L’éditeur
  ajoute un sélecteur de calque et des boutons ajouter/supprimer/visibilité/
  verrou ; la peinture est bloquée sur un calque verrouillé. Le canevas
  superpose les calques visibles et `SceneCompiler` exporte un `Tilemap` par
  calque visible.

218. **Gestion avancée des calques tilemap** : `SceneDocument` expose
  `renameLayer`, `raiseLayer` et `lowerLayer` (l’ordre du tableau reste
  l’ordre de rendu). L’éditeur ajoute un champ de nom, un bouton renommer et
  deux boutons monter/descendre ; les boutons sont bornés aux extrémités.

219. **Duplication de calque** : `SceneDocument::duplicateLayer` copie le
  contenu du calque, l’insère juste au-dessus et crée une copie modifiable
  (`visible`, `locked` réinitialisés). L’éditeur ajoute un bouton illustré et
  active automatiquement la copie.

220. **Opacité par calque tilemap** : `SceneDocument` normalise et expose une
  opacité `0..1` par calque. L’aperçu applique une règle CSS `opacity` au
  groupe de cellules du calque. L’export utilise
  `Canvas::imagePartAlpha` (`cairo_paint_with_alpha`) via
  `Tilemap::drawWithOpacity` ; le runtime fournit
  `cy_game_draw_image_part_alpha` et `cy_game_draw_image_part` reste un
  wrapper à opacité 1.

221. **Opacité des entités** : chaque entité porte une opacité `0..1`.
  L’aperçu applique `opacity` au wrapper CSS. À l’export, rectangles et textes
  modulent l’alpha de `Color`, les sprites utilisent
  `Canvas::imagePartAlpha`, et les tilemaps multiplient opacité d’entité et de
  calque dans `Tilemap::drawWithOpacity`.

222. **Curseur d’opacité et animations** : `Runtime\GtkRange` expose
  `GtkScale` ; `UI\OpacityScale` fournit un curseur 0–100 % avec valeur
  affichée et debounce d’application. Il remplace les champs numériques dans
  les propriétés d’entité et de calque. `Animation::setOpacity()` applique
  l’alpha aux frames via `Canvas::imagePartAlpha` ; `AnimatedSprite` relaie
  l’opacité.

223. **Repères et opacité des sprites** : le curseur d’opacité affiche des
  repères 0/50/100 %. `Sprite` possède une opacité propre et bascule sur
  `imagePartAlpha` en dessous de 1. `Animation::drawWithOpacity` permet à
  `AnimatedSprite` de combiner son opacité avec celle de l’animation.

224. **Champ d’opacité synchronisé** : entité et calque affichent un curseur
  et un champ pourcentage liés dans les deux sens. Le curseur met à jour le
  champ ; Entrée dans le champ applique la valeur au curseur puis déclenche
  l’application. Les valeurs sont bornées 0–100 %.

225. **Tween d’opacité** : `Tween::opacity($from, $to, $duration)` fournit une
  interpolation linéaire et lissée, `update`, `value`, `easedValue`,
  `isComplete`, `reset` et `reverse`. L’exemple sprite fait clignoter
  doucement l’opacité entre 1 et 0,35.

226. **Tween générique et easings** : `Tween::of()` accepte toute valeur sans
  bornage 0–1 ; `Tween::opacity()` conserve le bornage. Ajout de
  `easeInValue()` et `easeOutValue()` en plus du smoothstep `easedValue()`.
  Les tweens peuvent donc animer positions, échelles et rotations.

227. **Vector2Tween et easing nommé** : `Vector2Tween::between()` interpole
  une position via deux `Tween` internes ; `valueWith('in'|'out'|'smooth')`
  sélectionne une courbe. Utile pour déplacements de sprites et caméra.

228. **ColorTween** : `ColorTween::between()` interpole les composantes RGBA
  via quatre `Tween`. `Tween` expose `duration()` et `remaining()` pour de
  futures compositions. Les séquences/groupes de tweens restent reportés : le
  sous-ensemble natif n’autorise pas les tableaux d’objets.

229. **Séquences de tweens par chaînage** : `Tween::then()` crée une liste
  liée de tweens (`?Tween $next`), sans tableau d’objets. Le delta excédentaire
  est transmis au tween suivant ; `value`, `easedValue`, `isComplete` et
  `reset` suivent la chaîne. Évite la limitation du compilateur sur les
  tableaux d’objets.

230. **Contrôle de lecture des tweens** : `pause`, `resume`, `isPaused`,
  `repeat(int $additionalRuns)` et `progress()` sur `Tween`. La répétition
  reporte le temps excédentaire sur le cycle suivant ; les durées nulles ne
  bouclent pas.

231. **Groupes parallèles de tweens** : `Tween::with()` attache un tween
  parallèle ; `update`, `isComplete`, `reset` et `reverse` le propagent.
  Le chaînage `$a->with($b)->with($c)` fonctionne par liste liée, sans tableau
  d’objets.

232. **Easing par segment** : `Tween::setEasing`, `thenEased` et `withEased`
  attachent une courbe (`linear`, `smooth`, `in`, `out`) à chaque tween d’une
  séquence ou d’un groupe. `ColorTween::setEasing` applique la courbe aux
  quatre composantes.

233. **Courbes d’easing supplémentaires** : `quad`, `cubic`, `quart` et `back`
  rejoignent `linear`, `smooth`, `in` et `out` dans `easeProgress` /
  `valueWith`. `back` dépasse légèrement la cible avant stabilisation.

234. **Easing bounce et héritage** : ajout de la courbe `bounce` par morceaux
  (constantes 7,5625 / 2,75). `then()` et `with()` transmettent l’easing du
  tween courant aux tweens qui n’en définissent pas explicitement.

235. **Easing élastique et trigonométrie native** : le module `math` expose
  `sin`, `cos`, `tan`, `atan2`, `deg_to_rad` et `rad_to_deg`. Les courbes
  `elastic` (`easeOutElastic`) et `elastic-in` utilisent `pow` et `sin` avec
  la constante `(2π)/3` ; `elastic` dépasse la cible avant de se stabiliser.
  `elastic-out` est accepté comme alias de `elastic`.

236. **Courbes cubic-bezier** : `Easing::cubicBezier(x1, y1, x2, y2)` crée une
  courbe de type CSS ; `Tween::setCurve()` la branche sur le tween et
  `then()`/`with()` l’héritent. L’évaluation résout `x(t)` par 24 dichotomies
  puis calcule `y(t)`. Les abscisses de contrôle sont bornées à 0–1, les
  ordonnées restent libres pour autoriser les dépassements.

237. **Préréglages d’easing et délai** : `Easing::linear`, `ease`, `easeIn`,
  `easeOut` et `easeInOut` reprennent les courbes CSS usuelles.
  `Tween::delay($seconds)` suspend le démarrage sans consommer la durée ;
  `value()` renvoie la valeur de départ pendant l’attente, `isComplete()`
  reste faux et `reset()` restaure le délai initial. Le délai ne s’applique
  qu’au premier cycle d’une répétition.

238. **Tweens dans les scènes** : chaque entité peut porter un bloc `tween`
  (`property`, `from`, `to`, `duration`, `delay`, `easing`, `mode`). Le modèle
  valide et borne les valeurs ; `setTween`, `tween` et `clearTween` les
  manipulent. `SceneCompiler` émet un `Tween::opacity` ou `Tween::of` dans le
  préambule, un `onUpdate($delta)` pour l’animer et lit `value()` dans le
  rendu. `loop` réinitialise, `yoyo` inverse. L’interface dédiée est décrite
  dans la décision 239 ; le format JSON est stable.

239. **Panneau d’animation de scène** : section `ANIMATION` dans l’éditeur,
  avec activation, propriété, départ/arrivée, durée, délai, courbe et mode.
  Les listes traduisent les valeurs du modèle en libellés français ;
  `applyTween()` relit les champs, `updateTweenControls()` désactive les
  champs quand l’animation est inactive. `setSelectionTween()` et
  `clearSelectionTween()` permettent aux démos et tests d’agir sans passer par
  les widgets.

240. **Aperçu animé de scène** : `Cyonima\Runtime\SceneTween` évalue un bloc
  `tween` à un temps donné (délai, `once`/`loop`/`yoyo`, courbes identiques au
  runtime natif, bornage de l’opacité). `SceneEditorWindow` anime les entités
  visibles à chaque tick via un second fournisseur CSS (priorité 800) pour
  l’opacité et `Fixed::move` pour les positions ; le document reste intact et
  l’arrêt recharge le rendu statique.

241. **Tweens de taille** : `SceneDocument` accepte `width` et `height` comme
  propriétés animées, avec minimum 1 px. `SceneCompiler` remplace les
  dimensions littérales du rendu par `$tween->value()` ; l’aperçu redimensionne
  le widget via `sizeRequest`. Les textes restent pilotés par `fontSize` et
  les tilemaps par leur grille, indépendamment de ces tweens.

242. **Tweens de couleur** : `SceneDocument` stocke `from`/`to` en hexadécimal
  pour `property = color` et les normalise. `SceneCompiler` émet
  `ColorTween::between()` et l’utilise comme `Color` du rendu ; `ColorTween`
  gagne `delay()` par délégation aux quatre canaux. `SceneTween::colorAt()`
  interpole en RGB pour l’aperçu CSS. Les sprites texturés ne sont pas
  recolorés.

243. **Duplication d’animation** : `SceneEditorWindow::applyTweenSelection()`
  recopie le bloc d’animation courant sur toutes les entités sélectionnées non
  verrouillées (`tweenChanges()` partagé avec `applyTween`). Si la case est
  décochée, l’animation est retirée de chaque entité. Le compteur est affiché
  dans le journal et l’opération reste annulable. L’ajout d’une entité à une
  sélection multiple conserve l’entité active, afin que les champs d’animation
  ne basculent pas sur une entité sans tween.

244. **Détachement des popovers `Select`** : chaque `Select` s’enregistre dans
  un `WeakMap` et un `register_shutdown_function` détache les popovers avant
  le teardown GTK. `detach()` est idempotent et `__destruct` l’appelle. Cela
  supprime les avertissements « Finalizing GtkButton … children left » et le
  segfault de fermeture observé dans le Flatpak.

245. **Timeline de scène** : `SceneEditorWindow::timelineEntries()` expose
  `id`, `nom`, propriété, durée, délai et fin de chaque entité animée ;
  `timelineDuration()` donne la portée totale. `TimelineScale` fournit un
  curseur 0–60 s ; `scrubTimeline()` applique l’état des tweens à un instant
  sans lancer la lecture. La liste est reconstruite à chaque `renderScene()`.

246. **Tweens de rotation** : `rotation` est exprimé en degrés (0 → 360 par
  défaut). L’export entoure le dessin de l’entité d’un
  `push/translate(centre)/rotate(deg_to_rad(valeur))/translate(-centre)/pop`.
  L’aperçu applique `transform: rotate(…deg)` avec origine au centre. Le
  compilateur natif accepte l’expression de translation négative.

247. **Tweens de police** : `fontSize` anime la taille des textes (18 → 36 par
  défaut, minimum 1 px). L’export utilise `$tween->value()` pour la taille et
  recalcule la ligne de base `y + taille` ; l’aperçu applique `font-size` en
  tenant compte du zoom.

248. **Plusieurs tweens par entité** : le document stocke une liste `tweens` ;
  `tween` reste le miroir de la première piste pour les anciens fichiers.
  `tweens()`, `setTweens()`, `addTween()` et `removeTween()` complètent
  l’API. `SceneCompiler` émet un `Tween` par piste et utilise la dernière
  piste de chaque propriété. L’éditeur expose un sélecteur de piste et des
  boutons ajouter/dupliquer/supprimer ; la timeline liste chaque piste.

249. **Réordonnancement des pistes** : `SceneDocument::moveTween()`,
  `raiseTween()` et `lowerTween()` déplacent une piste dans la liste ;
  `SceneEditorWindow::moveTweenTrack()` expose les flèches monter/descendre.
  L’ordre est celui de l’export : pour une même propriété, la dernière piste
  l’emporte.

250. **Édition temporelle dans la timeline** : la section TIMELINE expose
  `Début (s)` et `Durée (s)` pour la piste active
  (`applyTimelineTrack()`, `setTimelineTiming()`). `TimelineScale::setSpan()`
  limite le curseur à 5, 15 ou 60 s et redessine ses repères ;
  `GtkRange::setRange()` et `clearMarks()` complètent le pont GTK.

251. **Rayon de collision** : chaque entité porte un bloc `collision`
  (`shape`, `width`, `height`, `radius`, `offsetX`, `offsetY`) normalisé depuis
  ses dimensions. La propriété de tween `radius` part du rayon de collision et
  l’export dessine un cercle de debug animé autour du centre. Le rayon n’est
  pas encore utilisé par une résolution de collisions dans l’export.

252. **Tilemaps hexadécimales** : les lignes de tuiles acceptent `0-9` et
  `A-F` (minuscules normalisées), soit 16 tuiles. `setTile()` et `fillTile()`
  bornent à `0-15` et écrivent un caractère hexadécimal unique.
  `Tilemap::tileIndex()` convertit les caractères côté runtime natif ; la
  palette de l’éditeur passe à 4×4 avec libellés `A-F`.

253. **Logique de jeu à l’export** : un bloc de scène `logic` (`enabled`,
  `player`, `speed`, `collide`) est normalisé et persisté. Si un joueur valide
  est choisi, `SceneCompiler` génère `$playerPosition`, un `Rect` par entité
  solide, la lecture des flèches et un déplacement axe par axe avec annulation
  sur collision AABB. L’éditeur expose une section JEU (joueur, vitesse,
  collisions). Les animations de sprites restent à générer.

254. **Animations de sprites à l’export** : chaque entité porte un bloc
  `animation` (`enabled`, `frameWidth`, `frameHeight`, `frames`, `fps`,
  `loop`). `SceneCompiler` émet `new Animation(...)`, l’anime dans `onUpdate`
  et le rend par `drawWithOpacity()`, en composant l’opacité de l’entité et de
  ses tweens. L’éditeur expose une section SPRITE ANIMÉ.

255. **Collisions 3D** : ajout de `Vector3`, `Aabb3D` et `Collision3D`
  (`aabb`, `sphereAabb`, `distance`, `resolveAabb`). La résolution choisit
  l’axe de pénétration minimale et renvoie un vecteur de correction. Les
  formules évitent les ternaires non supportés par le compilateur natif.

256. **Éclairage 3D** : le format de sommet passe à position + normale
  (6 floats), avec attributs 0 et 1. Les shaders reçoivent `u_model`,
  `u_light`, `u_ambient` et `u_lit` ; les cubes utilisent un facteur diffus,
  lignes et grilles restent non éclairées. `Canvas3D::light()` règle direction
  et ambiance.

257. **Graphe de scène 3D** : `Node3D` stocke nom, position/rotation/échelle
  locales, parent et enfants en liste liée (`firstChild`/`nextSibling`).
  `worldPosition()` additionne les translations parentes ; les rotations et
  échelles ne sont pas encore composées. `Canvas3D::cubeNode()` et
  `lineBetween()` utilisent les positions monde.

258. **Primitives de chaînes** : `explode`, `implode` et `strpos` rejoignent le
  sous-ensemble natif (`cy_explode`, `cy_implode`, `cy_strpos`). Elles
  permettent le parsing de fichiers texte, notamment les modèles OBJ.

259. **Modèles OBJ** : `ObjModel::load()` lit `v` et `f`, convertit les
  indices `a/b/c` en indices de sommets et dessine chaque triangle en fil de
  fer. Le module natif `fs` est activé pour les builds 3D. Les polygones sont
  réduits à leur premier triangle et les indices négatifs ne sont pas gérés.

260. **Textures 3D** : le sommet passe à position + normale + UV (8 floats,
  attributs 0–2). Le shader échantillonne `u_texture` quand `u_textured` vaut
  1. `Canvas3D::texturedCube()` charge un PNG via `GdkPixbuf`, met la texture
  en cache par canvas (`glTexImage2D`) et dessine un cube UV-mappé. Les
  modèles OBJ ne sont pas encore texturés.

261. **Transparence triée** : `blend(true)` active le blending alpha et coupe
  l’écriture de profondeur. `queueCube()` mémorise les cubes dans des tableaux
  parallèles ; `flushCubes()` les trie par distance décroissante à l’œil de la
  caméra (tri par insertion, sans `usort`) puis les dessine. Les cubes
  texturés et non texturés partagent la même file.

262. **Tableaux d’objets typés** : `array<T>` et `array<string,T>` acceptent
  désormais un nom de classe comme élément (syntaxe du parser). Les tableaux
  locaux et les propriétés typées fonctionnent ; l’ajout et la lecture
  passent par une copie locale (`$items = $this->items; ...;
  $this->items = $items;`). Les tableaux associatifs vides sont coercés vers
  le type déclaré lors d’une affectation de propriété.

263. **`break`/`continue` dans les boucles** : `continue` est ajouté au lexer,
  au parser et à l’IR. Chaque boucle empile sa cible `break` et `continue`
  (`for` : étiquette avant le pas ; `foreach` : avant l’incrément). Le
  `break` de `switch` reste indépendant, et `continue` dans un `switch`
  vise la boucle englobante. `continue` dans `try/finally` est refusé.

264. **Tableaux nullables** : `?array<T>` et `?array<string,T>` sont acceptés
  en propriétés, paramètres et retours. Comme les tableaux sont des pointeurs,
  `null` est représenté par `NULL` ; `isListType`/`isMapType` ignorent le
  préfixe `?`. Le motif supporté est de tester `=== null`, puis de copier dans
  une variable locale avant `count`, `foreach` ou indexation. Les scalaires
  nullables restent refusés.

265. **Namespaces multiples et `use function`** : plusieurs blocs
  `namespace X;` par fichier sont acceptés ; chaque bloc réinitialise les
  imports. `use function A\f` et `use function A\f as g` sont résolus par le
  parser avant l’analyse. `use const`, `use` groupé et les namespaces avec
  accolades restent refusés.

266. **Indexation directe des propriétés tableaux** : `IndexExpr`,
  `AppendExpr` et `IndexAssignExpr` acceptent une `PropertyAccessExpr` comme
  cible. La sémantique type la propriété puis applique les mêmes règles que
  pour une variable locale ; le codegen pousse/écrit directement dans le
  pointeur `CyArray`/`CyMap` de l’objet.

267. **`static::` et visibilité des méthodes** : `static::` est résolu comme
  `self::` (pas de late static binding). `MethodDecl` conserve la visibilité ;
  un appel `->` ou `::` vers une méthode `private` hors de sa classe, ou
  `protected` hors classe/hiérarchie, est refusé à la compilation. La
  visibilité des propriétés sera traitée séparément.

268. **`use` groupé** : `use A\{B, C as D};`, `use function A\{f, g};` et les
  alias internes au groupe sont développés par le parser en imports
  individuels, avec les mêmes contrôles de doublons. `use const` reste refusé.

269. **Tableaux imbriqués et JSON** : `array<array<T>>` et
  `array<string,array<T>>` sont acceptés ; le parser récursive les types, les
  helpers de type gèrent les génériques imbriqués, et `cy_array_push_array/map`
  ainsi que les accès associatifs correspondants sont ajoutés. `json_encode`
  encode les structures imbriquées.

270. **Décodage JSON imbriqué** : `cy_json_decode_array_at` et
  `cy_json_decode_nested_array` factorisent le parsing d’un tableau JSON ;
  `json_decode_array_array_{int,float,bool,string}` renvoient des listes de
  listes et `json_decode_map_array_*` des tables de listes. Un élément non
  conforme à la forme attendue lève la même exception `string` que le décodage
  plat. Les formes plus profondes ou mixtes restent hors périmètre.

271. **Scalaires nullables** : `?int`, `?float` et `?bool` sont représentés en
  C par `CyOptInt`/`CyOptFloat`/`CyOptBool` (`bool has` + valeur), avec des
  littéraux composés pour l’initialisation statique. `castOperand` encapsule
  la valeur au passage vers un nullable et refuse toute extraction implicite ;
  l’arithmétique reste interdite. `echo`, `strval`, `intval`, `floatval`, la
  concaténation et `json_encode` gèrent l’absence (vide, `0` ou `null`). Les
  signatures `callable(...)` et les closures acceptent aussi `?int`, `?float`
  et `?bool`. Les éléments de tableau nullables et le décodage vers un
  nullable restent hors périmètre.

272. **Constantes et `use const`** : `const NOM = valeur;` est accepté au
  niveau global et dans les namespaces, avec valeurs littérales, négation
  unaire et référence à une constante déjà déclarée du même fichier. Le parser
  résout les alias d’import (`use const`, `as`, groupe) et produit un
  `ConstantExpr` portant le nom qualifié et un éventuel repli global ; la
  sémantique fusionne les constantes de tous les fichiers du projet, résout la
  valeur et l’IR l’abaisse en `ConstantOperand`. Aucun stockage runtime n’est
  nécessaire. Les expressions constantes calculées et les constantes de classe
  restent hors périmètre.

273. **Visibilité des propriétés** : `PropertyDecl` conserve la visibilité et
  `ClassInfo` suit le propriétaire et la visibilité de chaque propriété
  instance et statique. Les accès `->` et `::` sont contrôlés comme les
  méthodes : `private` uniquement dans la classe déclarante, `protected` dans
  la classe et ses sous-classes, accès externe refusé à la compilation. La
  visibilité est héritée avec la propriété et un propriétaire privé reste
  inaccessible depuis une sous-classe.

274. **`parent::` statique** : `ParentCallExpr` résout la classe courante via
  `$this` en méthode d’instance ou `currentClass` en méthode statique.
  `ParentCallInstruction` porte un drapeau `isStatic` ; le backend omet alors
  le paramètre objet. Une méthode statique peut appeler une méthode statique
  parente, une méthode d’instance peut appeler les deux, une méthode statique
  ne peut pas appeler une méthode d’instance parente, et la visibilité de la
  méthode parente est contrôlée.

275. **Indexation imbriquée** : le parser accepte un `IndexExpr` comme cible
  d’un nouveau `[]`, ce qui permet `$matrix[0][1]`, `$matrix[0][1] = 9` et
  `$table['a'][] = 5`. La sémantique analyse la cible comme une expression
  (type d’élément de tableau ou de table) et l’IR chaîne les instructions
  `Index`/`MapIndex` existantes ; le backend réutilise les helpers
  `cy_array_get_*`/`cy_map_get_string_*` sans copie. Les copies restent
  limitées aux affectations vers une variable, un paramètre ou un retour.

276. **Éléments de tableau nullables** : `array<?T>` et `array<string,?T>`
  acceptent scalaires, chaînes, classes et interfaces. Le parser récursive le
  `?` dans les types génériques ; la sémantique infère `?T` depuis un littéral
  contenant `null` et élargit une variable (`$x = [1]; $x[] = null;`). Les
  scalaires nullables sont stockés dans les `CyValue` existantes (`null` si
  absent, valeur typée sinon), avec les helpers `cy_array_*_opt_*` et
  `cy_map_*_opt_*`. Les chaînes/objets nullables réutilisent les
  représentations pointeur `string`/`object`. L’élargissement ne s’applique
  pas aux propriétés et un tableau composé uniquement de `null` est refusé.

277. **Constantes de classe** : `const NOM = valeur;` est accepté dans le
  corps d’une classe, avec visibilité et plusieurs déclarations par ligne.
  Les valeurs sont évaluées à la compilation par le parser (littéraux,
  négation, constantes globales connues). `ClassInfo` porte les constantes
  héritées avec leur propriétaire et leur visibilité ; une sous-classe peut
  redéfinir un nom. L’accès `Classe::NOM`, `self::NOM`, `static::NOM` et
  `parent::NOM` produit un `ClassConstantExpr` résolu en `ConstantOperand`,
  avec contrôle de visibilité. `static` sur une constante est refusé.

278. **Coalescence `??`** : jeton `Coalesce` dédié et expression
  `NullCoalesceExpr` associative à droite, de précédence inférieure à `||`.
  La sémantique exige un type alternatif compatible avec le type interne du
  nullable et calcule le type résultat. L’IR abaisse en
  `JumpIfNullInstruction` + `UnwrapNullableInstruction` + labels : la branche
  de droite n’est évaluée que si la gauche est nulle ; pour un scalaire
  nullable, l’absence est testée via `.has` et la valeur extraite via
  `.value`. Une gauche non nullable renvoie directement sa valeur sans
  évaluation de la droite.

279. **Autoload statique Composer** : quand `.cyonima/compiler.json` contient
  `"autoload": true`, `PhpCompiler::sourceFiles()` lit `composer.json` et
  ajoute les chemins `autoload.psr-4`, `autoload-dev.psr-4` et
  `autoload.classmap` aux sources scannées. Aucun `vendor/autoload.php` n’est
  exécuté ; les fichiers découverts sont parsés et fusionnés comme les
  sources explicites, avec les mêmes contrôles de doublons. L’option est
  opt-in pour éviter d’aspirer les sources PHP modernes d’un projet hôte
  lorsqu’on compile un exemple natif avec `--project=.`.

280. **Namespaces avec accolades** : le parsing du niveau supérieur est
  factorisé dans `parseTopLevel()`. `namespace X { ... }` et
  `namespace { ... }` ouvrent un scope temporaire (namespace + imports), les
  déclarations et instructions sont ajoutées aux mêmes listes, puis le scope
  précédent est restauré après `}`. Les imports restent limités au bloc, un
  namespace imbriqué est refusé et un bloc non fermé produit une erreur
  explicite. La forme `namespace X;` conserve son comportement.

281. **Expressions constantes calculées** : `Parser::evaluateConstantExpression`
  évalue récursivement les binaires `+ - * / %`, `.`, comparaisons, égalités
  strictes/non strictes, `&&`/`\|\|` et les unaires `-`, `+`, `!`, avec
  contrôle de types, division par zéro et concaténation compatible avec le
  runtime (`bool` → `"1"`/`""`, float `%.14g`). Les constantes de classe de la
  classe en cours sont résolues via un contexte `self::`/`static::`/`Classe::`
  maintenu pendant le parsing du corps ; une constante d’une autre classe ou
  d’un parent reste non résoluble à la compilation.

282. **Constantes d’interface** : les interfaces acceptent
  `const NOM = valeur;` (public implicite, refus de `private`/`protected` et
  de `static`). Les constantes d’interface sont stockées dans
  `ClassInfo::classConstants` avec l’interface comme propriétaire, fusionnées
  par `extends` puis reprises par les classes qui implémentent l’interface
  sans écraser une constante de classe. `resolveStaticClass()` accepte les
  interfaces uniquement pour la résolution d’une constante ; les accès
  méthodes/propriétés statiques restent interdits.

283. **Interpolation complexe** : `"{$...}"` capture désormais l’expression
  brute jusqu’à l’accolade fermante (suivi des accolades et chaînes
  imbriquées) ; le parser la tokenise via un `Lexer` récursif
  (`<?php ` + fragment) et l’insère dans l’arbre comme n’importe quelle
  expression. Cela couvre `"{$matrix[0][1]}"`, `"{$obj->method()}"`,
  `"{$a + $b}"`, etc. La forme simple `"$nom"` reste inchangée ; une
  interpolation non terminée ou une expression invalide produit une erreur
  explicite.

284. **Index de recherche projet** : `ProjectSearchIndex` conserve en mémoire
  les lignes des fichiers texte découverts par `ProjectSearch::files()` et ne
  relit un fichier que si sa taille ou sa date de modification change. Il
  réutilise `ProjectSearch::pattern()` et expose `search()`, `refresh()`,
  `invalidate()` et `stats()`. `SearchPanel` l'instancie à la construction,
  l'utilise pour chaque requête et l'invalide après un remplacement global. Le
  format des résultats et les options (casse, mot entier, regex) restent
  identiques à `ProjectSearch::search()`.

285. **Réordonnancement des onglets** : `TabOrder` centralise la logique pure
  (déplacement vers un index, index cible selon les largeurs et la position
  horizontale). Chaque onglet reçoit un `GtkGestureDrag` : `drag-begin`
  mémorise le point de départ, `drag-end` calcule la position absolue
  (largeurs cumulées + départ + décalage), en déduit la cible et réordonne
  `$documentOrder` avant de redessiner la barre. `$renderTabs` capture
  désormais `$documents` et `$documentOrder` par référence, ce qui garantit
  que la barre reflète les tableaux courants.

286. **Git distant et résolution de conflits** : `GitRepository` gagne
  `remotes()`, `remoteUrl()`, `addRemote()`, `setRemoteUrl()`, `upstream()`,
  `aheadBehind()` (via `rev-list --left-right --count`), `fetch()`, `pull()`,
  `push()` et `resolveWith('ours'|'theirs')` (checkout ciblé puis `git add`).
  `GitPanel` affiche `origin/branche · ↑ahead ↓behind`, ajoute les boutons
  Fetch/Pull/Push, et chaque ligne en conflit propose Mien/Leur en plus de
  Marquer résolu. Les commandes réseau gardent `GIT_TERMINAL_PROMPT=0` ; les
  tests utilisent un dépôt bare local et un clone pour vérifier le cycle
  push/fetch/pull et les deux résolutions de conflit.

287. **Solutions multi-projets** : `Solution` lit/écrit
  `.cyonima/solution.json` (`name`, `projects[].path/name/default`), résout
  les chemins relativement à la racine, expose `projects()`, `add()`,
  `remove()`, `setDefault()`, `defaultProject()`, `project()`, `rename()`,
  `save()` et `discover()`. La sauvegarde est atomique (`.tmp` + rename).
  `bin/cyonima` accepte `--solution` et `--solution-project` et ouvre le
  projet choisi ; la fenêtre de démarrage détecte une solution et lance son
  projet par défaut en propageant `CYONIMA_SOLUTION`. Une seule racine reste
  ouverte par fenêtre.

288. **`composer.json` des nouveaux projets** : `ProjectFactory::create()` écrit
  un `composer.json` avec le nom `cyonima/<slug>`, une description, le type
  `project`, la licence SPDX (`proprietary` pour le modèle propriétaire), PHP
  `>=8.3`, l'autoload PSR-4 `App\` → `src/`, `App\Tests\` → `tests/` et les
  options Composer (`sort-packages`, `optimize-autoloader`). Le README généré
  documente le fichier et `composer dump-autoload`.

289. **Version 0.2.0** : `VERSION` et `Version::FALLBACK` passent à `0.2.0`,
  le workflow de build, les exemples de release, le manifeste Flathub
  (régénéré sur le tag `v0.2.0`), l’AppStream et le changelog sont alignés.
  L’IDE affiche la version via `Version::label()` au lieu d’une chaîne
  codée en dur.

290. **`match` sans `default` et `isset` multiple** : une expression `match`
  sans branche `default` saute vers un bloc qui lève l’exception string
  `match sans valeur correspondante` avant de rejoindre le gestionnaire
  courant. `isset($a[$i], $b[$k], …)` valide chaque argument indexé et l’IR
  chaîne les `HasIndexInstruction` avec des `&&`. Les types et le résultat
  booléen restent inchangés.

291. **Incréments et affectations combinées** : nouveaux jetons `++`, `--`,
  `+=`, `-=`, `*=`, `/=`, `%=`, `.=`, et expressions `UpdateExpr` /
  `CompoundAssignExpr`. La sémantique vérifie la cible (variable, propriété,
  index, propriété statique), la numericité de `++`/`--` et le type du
  résultat ; une variable peut s’élargir `int` → `float`. L’IR factorise
  `lowerLValueRead()`/`lowerLValueWrite()` pour lire et réécrire la cible sans
  dupliquer l’évaluation, puis renvoie l’ancienne valeur (postfixe) ou la
  nouvelle (préfixe).

292. **Valeurs par défaut des propriétés** : `PropertyDecl` porte la valeur et
  son type ; le parser évalue l’expression constante. `ClassInfo` exonère
  `propertyDefaults` et `staticPropertyDefaults`, héritées puis remplacées
  par la classe. La sémantique vérifie que la valeur est assignable au type
  déclaré. Le backend initialise les propriétés d’instance dans
  `NewInstruction` et les statiques à la déclaration, avec les littéraux C
  adaptés (nullable scalaire via compound literal, chaînes via `cString`).
  Les tableaux/objets par défaut restent hors périmètre.

293. **`instanceof`** : jeton `instanceof` dédié, expression `InstanceofExpr`
  au niveau des comparaisons. La sémantique exige un objet (ou nullable),
  résout `self`/`static`/`parent` et vérifie la classe cible. L’IR émet une
  `InstanceofInstruction` portant la classe, l’indicateur interface et
  l’identifiant. Le backend compare `cy_class_id` via `cy_class_is_a()` ou
  teste `cy_ifaces[id] != NULL`, avec garde `!= NULL` pour les sources
  nullables.

294. **`clone`** : jeton `clone`, expression `CloneExpr` uniaire. La
  sémantique exige un objet non nullable et valide `__clone(): void` sans
  paramètre. L’IR émet `CloneInstruction` puis un `MethodCallInstruction`
  vers `__clone` si la classe (ou un parent) le déclare. Le backend alloue un
  nouvel objet avec le marqueur GC de la classe puis copie la structure avec
  `memcpy` (copie superficielle) ; les scalaires deviennent indépendants, les
  pointeurs tableau/objet restent partagés.

295. **Classes et méthodes `final`** : `ClassDecl` et `MethodDecl` portent
  `isFinal`, `FunctionInfo` également. Une classe finale ne peut pas être
  étendue, une méthode finale ne peut pas être surchargée et
  `final abstract` est refusé. Les contrôles sont effectués pendant la
  résolution de l’héritage ; le backend est inchangé.

296. **Callables avec tableaux** : `CallableType::parse()` découpe les
  paramètres au niveau supérieur en respectant les génériques
  (`array<string,int>`), et remplace les regex de signature dans la
  sémantique, l’IR et le backend. Le parser et les validateurs acceptent
  `array<T>`/`array<string,T>` en paramètre et retour de callable/closure
  (annotation obligatoire). Les appels de closure passent par
  `valueExpression()` et les retours par la même voie, ce qui copie les
  tableaux et tables comme pour les fonctions.

297. **`require`/`include` statiques** : jetons dédiés et `IncludeStmt`
  (no-op sémantique/IR). `PhpCompiler::expandIncludes()` scanne les tokens de
  chaque fichier, résout les chemins littéraux (simples ou doubles sans
  interpolation) relativement au fichier courant, ajoute les fichiers à la
  liste des sources, gère les includes imbriqués et les cycles. Les fichiers
  inclus doivent contenir uniquement des déclarations ; les includes sont
  autorisés dans ces fichiers et ignorés à l’exécution. Un chemin dynamique
  ou introuvable produit une erreur de compilation explicite.

298. **`Throwable` et catch d’interface** : le prélude déclare l’interface
  `Throwable` (`getMessage`) implémentée par `Exception` et `Error`. `throw`
  accepte tout `Throwable`. Les catches acceptent `string`, `Throwable`, une
  interface qui l’étend ou une classe d’exception. `ExceptionMatchInstruction`
  porte `interface` et `interfaceId` ; le backend teste
  `cy_ifaces[id] != NULL` sur l’objet exception. Le type commun des variables
  de catch est unifié (type unique ou `Throwable`).

299. **Version 0.3.0** : `VERSION`, `Version::FALLBACK`, le workflow de build,
  l’AppStream, le manifeste Flathub (`v0.3.0`), le README et les exemples de
  release passent à `0.3.0`. Le changelog clôt la section Unreleased avec les
  finitions du compilateur (callables tableaux, includes, `Throwable`).

300. **Erreurs runtime capturables** : `cy_throw_format()` construit un message
  managé (`vsnprintf` + allocation GC). Les accès index hors limites, les
  affectations négatives/trop grandes et les clés absentes lèvent désormais une
  exception `string` au lieu de `exit(1)` ; les getters typés retournent une
  valeur sûre sans écraser le message quand une exception est déjà en attente.
  L’IR ajoute `ExceptionCheckInstruction` après les lectures/écritures
  indexées, y compris via `lowerLValueRead/Write`. Non capturée, l’exception
  conserve la sortie `stderr` et le code `1`.

301. **Clés associatives entières** : `array<int,T>` est accepté par le
  parser, les annotations et les helpers de type. `CyMap` gagne
  `cy_map_find_int`, `set/get_value_int`, `has_int`, les setters/getters typés
  `cy_map_{set,get}_int_*`, `cy_map_key_int` et l’encodage JSON des clés
  entières. La sémantique infère `array<int,T>` pour les littéraux à clés
  entières, refuse les clés mélangées et vérifie le type de clé à l’indexation,
  à l’affectation, à `isset` et dans `foreach`. Le backend choisit la variante
  `int`/`string` d’après le type de la table.

302. **Aperçu de remplacement projet** : `ProjectSearch::previewReplace()`
  calcule les remplacements sans écrire, produit un diff ligne à ligne
  (`--- a/…`, `+++ b/…`, `@@`) et le nombre d’occurrences par fichier. Le
  panneau `SearchPanel` ajoute un bouton **Aperçu** et un callback
  `onPreview` ; l’IDE affiche le diff dans l’onglet `DIFF`. Le remplacement
  réel reste déclenché séparément par **Tout remplacer**.

303. **Barre d’onglets défilante** : la barre `tab-bar` est enveloppée dans un
  `ScrolledWindow` horizontal de hauteur fixe (36 px) ; le défilement natif
  GTK prend le relais quand les onglets dépassent la largeur, sans changer
  `renderTabs`, le drag-and-drop ni l’ordre des documents.

304. **Historique de la palette** : `CommandHistory` stocke les libellés
  exécutés dans `command-history.json` (dédoublonnés, plus récent en tête,
  limite 10). `CommandPalette` enveloppe chaque action pour enregistrer le
  libellé, réordonne les items avec les commandes récentes en premier et expose
  `history()`. La personnalisation des raccourcis reste hors périmètre.

305. **Symboles étendus** : `SymbolIndex` indexe désormais les constantes
  globales et de classe, les propriétés déclarées et les cas d’énumération,
  avec les types `constant`, `property`, `case`. Le scanner token détecte les
  déclarations `const` multiples et évite les paramètres de méthode via un
  drapeau de signature ; le repli ligne à ligne couvre les mêmes familles.
  La recherche `Ctrl+T` les affiche avec les libellés correspondants.

306. **Paramètres par référence** : `Param` porte un drapeau `byRef`, le parser
  accepte `Type &$x` pour les fonctions et méthodes, et `FunctionInfo` expose
  `byRefParams`. L’analyse exige une variable simple, le même type (ou un
  pointeur vers sa forme nullable) et une signature identique lors d’une
  surcharge ou d’une implémentation d’interface. Le backend C déclare le
  paramètre en pointeur et `variable()` le déréférence, donc les écritures sont
  partagées sans copie de retour. Les closures (`&$x` en paramètre ou capture
  par référence d’un paramètre), les retours par référence et
  `foreach ($a as &$v)` restent refusés explicitement.

307. **Navigateur multi-racines** : `FileBrowser` accepte une liste de racines
  (`string|array`), les déduplique et les affiche en tête de liste avec un
  marqueur `●`/`○`. `selectRoot()` et un clic sur une racine changent le
  répertoire actif ; `root()` retourne la racine active et `roots()` la liste.
  L’IDE découvre la solution du projet courant, ne garde que les projets
  existants et passe toutes les racines au navigateur. La recherche, les
  symboles, la compilation et le débogage restent sur le projet principal.

308. **Version 0.4.0** : `VERSION`, `Version::FALLBACK`, le workflow de build,
  l’AppStream, le manifeste Flathub (`v0.4.0`), le README, le guide de packaging
  et la checklist de release passent à `0.4.0`. Le changelog clôt la section
  Unreleased avec les erreurs runtime, les tables entières, les finitions IDE,
  les références et le multi-racines.

309. **Matrice de compatibilité desktop** : `spec/compatibility.json` décrit
  les extensions, modules natifs et bibliothèques du profil bureau Linux avec
  un statut (`compiled`, `partial`, `interpreted`, `absent`, `untested`).
  `bin/cyonima-compat` exécute les sondes de `tests/compat/probes/` : compilation
  et exécution native pour `compiled`/`partial`, exécution PHP pour
  `interpreted`, échec de compilation attendu pour `absent`. Le rapport Markdown
  `docs/compatibility.md` est généré et la CI vérifie qu’il reste à jour. Cette
  première tranche mesure `json`, `mbstring`, `spl`, `pdo`, `zip` et le module
  `sqlite` ; les extensions ne sont pas encore portées en C.

310. **`mbstring` UTF-8 partiel** : le runtime C fournit `cy_mb_strlen`,
  `cy_mb_substr`, `cy_mb_strtolower`, `cy_mb_strtoupper`, `cy_mb_strpos`,
  `cy_mb_check_encoding` et `cy_mb_str_split`. Le compilateur accepte les
  paramètres d’encodage optionnels mais les ignore (UTF-8 uniquement) ; les
  bornes négatives de `mb_substr` et la position en caractères de `mb_strpos`
  suivent PHP. La casse couvre ASCII et latin-1 ; les tables Unicode complètes
  et `mb_convert_encoding` restent absentes. La sonde de compatibilité passe de
  `interprété` à `partiel`.

311. **SPL — `Countable`** : l’analyse injecte une déclaration d’interface
  native `Countable { count(): int; }` quand l’utilisateur ne la déclare pas.
  Les classes qui l’implémentent passent par la table d’interface habituelle.
  `count($objet)` est abaissé en `MethodCallInstruction` vers `count`, ce qui
  couvre les objets concrets et les paramètres typés `Countable`. La sonde SPL
  passe de `interprété` à `partiel` ; `ArrayObject`, `ArrayAccess` et
  `Iterator` restent à faire.

312. **SPL — `Stringable`** : une interface native
  `Stringable { __toString(): string; }` est injectée comme `Countable`.
  `echo`, la concaténation `.` et les paramètres typés `Stringable` appellent
  `__toString` via la table d’interface ou la vtable concrète. Les valeurs
  nullables restent refusées pour éviter un appel sur `null`.

313. **Profil natif strict** : le profil compilé n’introduit pas de type
  `mixed` ni de tableaux hétérogènes. `ArrayObject`, `ArrayAccess`,
  `Iterator`/`Traversable` et les bibliothèques qui en dépendent (PDO
  générique, Doctrine, Twig, PhpSpreadsheet) restent exécutés par
  l’interpréteur PHP. La matrice `spec/compatibility.json` expose cette
  frontière (`boundary`) et `docs/compatibility.md` la rend visible. Les
  efforts se concentrent sur les API natives utiles au bureau, pas sur la
  parité complète avec les bibliothèques PHP.

314. **Dialogues fichiers natifs** : `FilePicker` encapsule `GtkFileDialog` et
  expose `open`, `save` et `selectFolder`, avec titre, dossier initial et nom
  initial pour l’enregistrement. Les callbacks restent asynchrones ; les
  handles GTK et la closure C sont conservés jusqu’à la réponse. L’IDE ajoute
  « Ouvrir un fichier… » (`Ctrl+O`), « Enregistrer sous… » (`Ctrl+Shift+S`) et
  migre l’onglet courant vers le nouveau chemin (document, LSP, index de
  symboles, Git, récupération de session).

315. **Presse-papiers natif** : `Clipboard` encapsule `GdkClipboard` via
  `gdk_display_get_clipboard`. L’écriture est synchrone (`setText`), la
  lecture passe par `gdk_clipboard_read_text_async` et une callback conservée
  jusqu’à la réponse. L’IDE expose « Copier le chemin du fichier » et
  « Ouvrir le chemin du presse-papiers » dans le menu Édition et la palette.

316. **Notifications système** : `Notification` envoie une `GNotification` via
  `g_application_send_notification` sur le `GApplication` d’`AdwApplication`.
  L’IDE notifie la fin d’un export (succès ou échec) et propose une action de
  test dans le menu Aide et la palette. Les applications compilées n’ont pas
  encore de `GApplication` : l’API `ui_notify` reste à ajouter avec ce support.

317. **Export PDF** : `PdfDocument` écrit un PDF A4 via `cairo_pdf_surface_create`
  (libcairo, déjà présent avec GTK). Il gère texte UTF-8, titres, filets,
  sauts de page, retour à la ligne et un rendu Markdown simple (titres, listes,
  citations, blocs de code, liens aplatis). L’IDE ajoute « Exporter le document
  en PDF… » dans le menu Fichier et la palette, puis notifie la fin de
  l’export. L’impression native (`GtkPrintOperation`) reste à faire.

318. **Briques bureau dans le runtime compilé** : `cyonima_ui.h` expose
  `cy_ui_open_file`, `cy_ui_save_file`, `cy_ui_select_folder`,
  `cy_ui_clipboard_set`, `cy_ui_clipboard_get`, `cy_ui_notify` et
  `cy_ui_export_pdf`, reliés aux builtins `ui_*`. Les dialogues et la lecture
  du presse-papiers sont asynchrones ; les closures sont enracinées jusqu’à la
  réponse. `ui_init` crée un `GApplication` non unique et l’enregistre pour les
  notifications. `ui_export_pdf` écrit un PDF texte A4 avec cairo et retourne
  `false` si la surface est invalide. `ui_print` ouvre le dialogue
  `GtkPrintOperation`, dessine le texte via Cairo et retourne `true` si le
  travail est appliqué. L’impression pagine par blocs de 46 lignes ; la
  pagination reste approximative (pas de mesure Cairo par ligne). Les
  callbacks de fichiers/presse-papiers sont validés en
  `callable(string):void` par l’analyse sémantique.

319. **Glisser-déposer de fichiers** : `DropTarget` attache un `GtkDropTarget`
  de type `GDK_TYPE_FILE_LIST` au widget cible et transmet chaque chemin à la
  callback. Côté compilé, `cy_ui_on_drop` attache le contrôleur à la première
  fenêtre et appelle la closure `callable(string):void` pour chaque fichier.
  L’IDE ouvre le fichier déposé ; un dossier est signalé par un toast sans
  changement de racine.

320. **Filtres de dialogues fichiers** : `FilePicker` accepte un tableau
  `nom => motifs` et construit un `GtkFileFilter` + `GListStore` pour
  `gtk_file_dialog_set_filters`/`set_default_filter`. L’IDE propose PHP,
  Markdown, PDF, images/vidéos et « Tous les fichiers ». Côté compilé,
  `ui_open_file_filtered` et `ui_save_file_filtered` reçoivent un nom et une
  liste de motifs séparés par `;` ou `,`.

321. **Fichiers récents** : `RecentFiles` conserve jusqu’à 15 chemins dans
  `recent-files.json`, dédoublonnés, du plus récent au plus ancien, avec
  écriture atomique. Les chemins disparus sont filtrés à la lecture. L’IDE
  enregistre chaque ouverture et expose « Fichiers récents… » (QuickPick) et
  « Effacer les fichiers récents » dans le menu Fichier et la palette.

322. **Version 0.5.0** : `VERSION`, `Version::FALLBACK`, le workflow,
  l’AppStream, le manifeste Flathub (`v0.5.0`), le README, le guide de
  packaging et la checklist passent à `0.5.0`. Le changelog clôt Unreleased
  avec la matrice de compatibilité, `mbstring`/SPL partiels et les briques
  bureau natives.

323. **Fil d’Ariane** : `Breadcrumbs::fromCode()` tokenise le fichier, suit les
  accolades et retourne l’espace de noms, la classe et la fonction/méthode dont
  la plage contient la ligne du curseur. La barre `breadcrumb` au-dessus de
  l’éditeur est reconstruite à chaque déplacement du curseur ; les segments
  précédents sont des boutons qui repositionnent l’éditeur. Les closures sont
  ignorées et ne masquent pas la méthode englobante.

324. **Plan du document** : `SymbolIndex::scanSource()` expose l’analyse du
  buffer courant. `OutlinePanel` liste les symboles avec indentation et
  couleurs par type ; chaque ligne ouvre le fichier à sa ligne. Le panneau
  `PLAN` est accessible depuis la barre d’activité, le menu Affichage et la
  palette ; il est rafraîchi au changement de document et par le bouton
  Rafraîchir.

325. **Historique par document** : `CodeEditor` peut créer des buffers
  GtkSourceView indépendants (`newBuffer`), en activer un (`useBuffer`) et
  charger un contenu sans entrée d’annulation (`loadBuffer`). Chaque document
  conserve son buffer, son langage et sa pile undo/redo ; `replaceText` sert
  aux remplacements annulables (formatage). Les handlers `onChanged` sont
  reconnectés une seule fois par buffer, et les tags de recherche sont
  installés à la création.

326. **Éditeur scindé** : `CodeEditor::splitView()` crée une seconde vue qui
  partage le buffer courant (texte, undo/redo, tags de recherche) tout en
  gardant son propre curseur et défilement. Le panneau vertical est masqué par
  défaut ; `Ctrl+\` et le menu Affichage le basculent. La vue secondaire suit
  le buffer actif lors des changements d’onglet, des fermetures et des
  « Enregistrer sous ».

327. **Remplacement sélectif** : `ProjectSearch::replaceOne()` vérifie que le
  motif commence exactement à la ligne/colonne demandée avant de réécrire une
  seule occurrence. `SearchPanel` ajoute un bouton par résultat, relance la
  recherche et notifie `onReplaced`. La recherche listant une occurrence par
  ligne, les occurrences suivantes d’une même ligne apparaissent après
  rafraîchissement.

328. **Recherche multi-racines** : `SearchPanel` accepte une liste de racines,
  crée un `ProjectSearchIndex` par racine et fusionne les résultats (200 max)
  en préfixant l’affichage par le nom de la racine. Les résultats stockent le
  chemin absolu ; l’ouverture et le remplacement unitaire fonctionnent donc
  dans n’importe quelle racine. `replaceAll` et `previewAll` bouclent sur les
  racines et fusionnent les rapports ; `ProjectSearch` ajoute `absolute` aux
  fichiers concernés. L’IDE passe les racines de la solution au panneau.

329. **Git par hunk et blame** : `GitRepository::diffHunks()` parse les en-têtes
  et hunks d’un diff de fichier ; `stageHunk()`/`unstageHunk()` écrivent un
  patch temporaire et l’appliquent avec `git apply --cached` (et `--reverse`
  pour désindexer). `blame()` parse `git blame --line-porcelain`, et
  `blameText()` produit une vue texte. GitPanel ajoute les boutons **Hunks**
  (sélecteur QuickPick dans l’IDE) et **Blame** (panneau Sortie).

330. **Édition inline du diff** : `DiffPanel` conserve le chemin et le diff
  affiché. **Éditer** charge la version courante du fichier dans un
  `CodeEditor` éditable, surligne avec le tag `cyonima-diff-add` les lignes
  ajoutées déduites des hunks, puis **Enregistrer** réécrit le fichier et
  notifie l’IDE (rafraîchissement Git, rechargement de l’onglet si propre).
  **Annuler** restaure la vue de diff.

331. **Conflits à trois volets** : `ConflictFile` parse les marqueurs
  `<<<<<<<`, `|||||||`, `=======`, `>>>>>>>` en blocs texte/conflit et résout
  par choix (`ours`, `base`, `theirs`, `both`) en conservant la fin de fichier.
  `ConflictPanel` affiche Mien/Base/Leur côte à côte, reconstruit l’aperçu et
  enregistre le fichier. GitPanel ajoute un bouton **Conflits** ; l’IDE expose
  l’onglet **CONFLITS** et indexe le fichier résolu (`git add`).

332. **Symboles multi-racines** : `SymbolSearch` accepte une liste de racines,
  maintient un `SymbolIndex` par racine et fusionne les résultats. En mode
  multi-racines, les chemins sont absolus et l’affichage est préfixé par le
  nom de la racine ; en mono-racine, le comportement relatif existant est
  conservé. `invalidate()` et `cachedFileCount()` parcourent tous les index.
  L’IDE passe les racines de la solution et ouvre les chemins absolus.

333. **Version 0.6.0** : `VERSION`, `Version::FALLBACK`, le workflow,
  l’AppStream, le manifeste Flathub (`v0.6.0`), le README, le guide de
  packaging et la checklist passent à `0.6.0`. Le changelog clôt Unreleased
  avec le fil d’Ariane, le plan, l’historique par document, l’éditeur scindé,
  le remplacement sélectif, les recherches multi-racines et l’outillage Git
  hunk/blame/conflits.

334. **Lanceur de tests** : `TestRunner` détecte `vendor/bin/phpunit` (avec
  configuration) ou `tests/run.php`, découvre les `*Test.php` et lance le
  sous-processus dans la racine du projet (`Process::start` accepte un `cwd`).
  `parse()` normalise les résumés PHPUnit et Cyonima, et extrait les échecs
  localisés. `TestPanel` expose l’onglet **TESTS**, les boutons tous/fichier
  courant et des résultats cliquables. Les icônes de marge restent à ajouter.

335. **Diagnostics inline** : `CodeEditor::diagnosticLines()` applique un tag
  d’erreur/avertissement par ligne ; `GtkText::installDiagnosticTags()` crée
  les tags sur chaque buffer. Les erreurs `CompilerException` (`ligne N`) et
  `php -l` (`on line N`) mettent à jour `Diagnostics`, rafraîchissent le
  panneau Problèmes et surlignent la ligne dans le fichier courant. Un lint
  réussi efface le surlignage.

336. **Formatage et lint à l’enregistrement** : `Preferences` ajoute
  `formatOnSave` et `lintOnSave` (désactivés par défaut), exposés dans la
  fenêtre Préférences. Après une sauvegarde PHP, l’IDE enchaîne le formateur
  disponible puis `php -l` dans des processus séparés avec le répertoire du
  projet. Le fichier formaté est rechargé si le buffer est propre ; un lint en
  échec réutilise les diagnostics inline.

337. **Pliage de code** : `FoldRegions::fromCode()` apparie les accolades via
  le tokenizer (en ignorant l’interpolation de chaînes) et retourne des plages
  de lignes 0-based. `CodeEditor::foldLineRange()` applique le tag invisible
  `cyonima-fold` ; `unfoldAll()` le retire partout. `Ctrl+Shift+[` replie le
  bloc englobant le curseur, `Ctrl+Shift+]` déplie tout. Les chevrons de marge
  restent à ajouter.

338. **Vue secondaire deux fichiers** : chaque document conserve son propre
  `RawBuffer` ; `CodeEditor::useBuffer()` rebranche les handlers de changement
  sur le buffer courant et `connectHandlers()` mémorise les connexions par
  buffer. La vue secondaire utilise un buffer vide par défaut, un sélecteur
  `QuickPick` liste les documents ouverts, et fermer un document affiché en
  secondaire réinitialise la vue. Les deux vues restent synchronisées quand
  elles partagent le même buffer.

339. **Concepteur — multi-sélection et alignement** : `DesignerWindow` garde
  une liste `selectionIds` et une sélection primaire ; `Ctrl+clic` bascule,
  `Maj+clic` ajoute. Les gestes de glissement déplacent tout le groupe avec un
  delta borné au canevas, les flèches et Suppr s’appliquent au groupe.
  `SelectionLayout::align()` calcule les positions pures (gauche, centre,
  droite, haut, centre vertical, bas, répartition) et le bouton **Aligner…**
  les expose via `QuickPick`. Les modificateurs du clic viennent de
  `gtk_event_controller_get_current_event_state()`, chargé par un `FFI::cdef`
  local (les liaisons brutes générées ne sont pas modifiées).

340. **Défilement collant** : `StickyHeaders::fromCode()` apparie les accolades
  et étend les déclarations `class`, `interface`, `trait`, `enum` et
  `function` (les `::class` et interpolations sont ignorés). `headersAt()`
  retourne au plus trois en-têtes englobant la ligne visible.
  `GtkText::lineAtY()` convertit la position de défilement en ligne ;
  `updateStickyHeaders()` reconstruit une barre de boutons cliquables
  au-dessus de l’éditeur à chaque défilement ou déplacement du curseur.
  `GtkText::fromBuffer()` lit désormais le texte avec les lignes masquées
  (`include_hidden = 1`) : un bloc replié reste présent à l’enregistrement, au
  lint et dans les échanges LSP.

341. **Icônes de diagnostic** : `GtkSourceMarks` crée des `GtkSourceMark` par
  ligne (catégories `cyonima-diagnostic-error` / `-warning`) et installe leurs
  attributs sur la vue (`dialog-error-symbolic` / `dialog-warning-symbolic`).
  Les marques portent un nom déterministe et sont supprimées par nom, ce qui
  évite de conserver des pointeurs vers des buffers détruits.
  `CodeEditor::diagnosticLines()` et `clearDiagnostics()` pilotent à la fois le
  surlignage et les marques de marge.

342. **Chevrons de pliage** : `CodeEditor` crée une marque
  `cyonima-fold-open`/`-closed` par région (`go-down-symbolic` /
  `go-next-symbolic`). `toggleFoldAtLine()` choisit la région englobante la
  plus interne, `foldLineRange()`/`unfoldLineRange()` appliquent le tag
  invisible, et l’état replié est conservé par buffer. Un `GtkGestureClick`
  posé sur `GtkSourceGutter` (colonne gauche, 24 px) replie ou déplie la ligne
  cliquée.

343. **Tokenizer embarqué** : `FoldRegions` et `StickyHeaders` utilisent
  `token_get_all()`. Le PHP de l’AppImage et celui du Flatpak activent donc
  `--enable-tokenizer` ; sans cela, l’éditeur échoue au démarrage dans les
  paquets autonomes alors qu’il fonctionne avec le PHP de l’hôte.

344. **Catch multi-types** : `TokenType::Pipe` et `CatchClause::$types`
  représentent `catch (A | B $e)`. L’analyse vérifie chaque type
  (`Throwable` ou classe/interface d’exception), interdit le mélange avec
  `string`, et type la variable en `Throwable` quand il y a plusieurs types.
  L’IR émet un `ExceptionMatchInstruction` par type suivi d’un saut commun ;
  le backend C réutilise `cy_exception_matches()` sans nouvelle instruction.

345. **Performance de l’éditeur** : `CodeEditor::contentVersion()` est incrémenté
  par chaque signal `changed`. Le pliage met à jour ses chevrons après 250 ms
  d’inactivité (`Loop::after`, annulé/remplacé à chaque frappe) et ne retokenise
  que si le couple buffer/version change. Les sticky headers comparent buffer,
  version et ligne avant tout travail ; le tokenizer n’est relancé qu’après la
  même pause, et les déplacements de curseur sans édition ne lisent plus le
  buffer.

346. **Tests des extensions embarquées** : `packaging/test-appimage.sh` lance
  le PHP extrait avec `LD_LIBRARY_PATH` vers `usr/lib` et
  `packaging/test-flatpak.sh` lance `flatpak run --command=php … -m`. Les deux
  exigent `ffi`, `tokenizer`, `mbstring`, `sqlite3` et `curl`. Un test statique
  de `tests/run.php` vérifie aussi les options `configure` des deux paquets,
  pour détecter une régression dès la CI et non au moment du tag.

347. **Nullsafe `?->`** : le lexer reconnaît `?->` comme jeton de trois
  caractères ; `PropertyAccessExpr` et `MethodCallExpr` portent un drapeau
  `nullsafe`. L’analyse rend le résultat nullable. L’IR évalue l’objet, saute
  sur `null` (`JumpIfNullInstruction`) vers une valeur initialisée à `null`,
  puis n’évalue les arguments et l’accès que sur le chemin non nul. Une
  affectation via `?->` est refusée. Limite : un maillon `->` après un `?->`
  ne propage pas le court-circuit sur toute la chaîne.

348. **Navigation des problèmes** : `ProblemsPanel::next()` et `previous()`
  déplacent un curseur interne avec bouclage et activent la ligne
  correspondante. `F8` / `Maj+F8` ouvrent le panneau Problèmes puis naviguent ;
  les deux actions sont aussi dans le menu Affichage et la palette.

349. **Arguments nommés** : le parseur partagé `parseArgumentList()` conserve
  les noms (`list<null|string>`) à côté des expressions. Les nœuds d’appel
  exposent `argumentNames` et des arguments mutables. L’analyse sémantique
  réordonne les valeurs selon `array<string,string> $params` avant le contrôle
  de types ; noms inconnus, doublons et positionnels après un nommé sont
  refusés. Les builtins et les closures sans noms de paramètres refusent les
  arguments nommés. Les valeurs par défaut restant hors périmètre, tous les
  paramètres doivent être fournis.

350. **Valeurs par défaut des paramètres** : `Param` porte `hasDefault`,
  `defaultValue` et `defaultType`, évalués par `evaluateConstantExpression()`
  au parsing (scalaires et `null`). `paramMetadata()` valide l’ordre (requis
  avant optionnel), le type et le `null` nullable, puis remplit
  `FunctionInfo::$paramDefaults` et `$requiredParams`. Les appels réordonnent
  les arguments nommés, insèrent des littéraux pour les paramètres omis et
  conservent les contrôles de type/par référence existants. Les closures
  refusent les valeurs par défaut.

351. **Traits** : `TokenType::TraitKeyword`, `TraitDecl` et `ClassDecl::$traits`
  représentent `trait` et `use A, B;`. `mergeTraitMembers()` fusionne
  récursivement propriétés, méthodes et constantes, détecte les traits
  inconnus, les cycles et les conflits entre traits. La classe consommatrice
  garde la priorité sur un membre de trait. Les traits ne génèrent pas de type
  C ; l’instanciation d’un trait est refusée. Le parseur réutilise le corps de
  classe pour les traits.

352. **Enums unitaires** : `EnumDecl`/`EnumCaseDecl` collectent les cases ;
  `collectEnums()` attribue un ordinal et expose les métadonnées dans
  `Analysis::$enums`. `Enum::Case` est résolu comme constante typée enum,
  `->name` passe par `EnumNameInstruction`, et le backend génère une fonction
  `cy_enum_name_<Enum>` par enum. Le type C d’un enum est `cy_int` ; `===` et
  `!==` comparent les ordinaux. Backed enums, méthodes et `match` restent hors
  périmètre.

353. **Enums backed** : `EnumCaseDecl` conserve le type et la valeur de case.
  `collectEnums()` valide le backing (`int`/`string`), l’unicité des valeurs et
  leur type. `->value` utilise `EnumValueInstruction`, `from`/`tryFrom`
  utilisent `EnumFromInstruction` ; le backend génère
  `cy_enum_value_<Enum>`, `cy_enum_from_<Enum>` et
  `cy_enum_try_from_<Enum>`. Un enum nullable est représenté par `cy_int` avec
  `-1` comme sentinelle de `null` (comparaisons, sauts et valeurs par défaut
  adaptés).

354. **Méthodes et constantes d’enum** : les méthodes d’instance sont
  analysées avec `$this` typé enum et compilées comme fonctions
  `Enum__méthode` recevant l’ordinal en premier paramètre ; `$this->name`,
  `$this->value`, `self::Case`, les appels de méthodes et les arguments
  nommés fonctionnent. Les constantes d’enum scalaires sont résolues via
  `ClassConstantExpr`, avec contrôle de visibilité. Les méthodes statiques,
  propriétés et `match` restent hors périmètre, ainsi que les constantes
  référençant une case.

355. **Match sur enum** : l’analyse accepte un sujet enum et des résultats
  scalaires ou enum ; les conditions restent des constantes `Enum::Case` et
  sont comparées par ordinal (`===`). L’IR réutilise `MatchExpr` : la valeur
  par défaut d’un enum (`0`) complète le chemin d’exception. Une valeur sans
  branche lève l’exception existante. Aucune vérification d’exhaustivité
  n’est imposée.

356. **Méthodes statiques d’enum** : le parseur accepte `static` dans un enum.
  `FunctionInfo::isStatic` sépare l’analyse du corps (sans `$this`,
  `currentStatic = true`). `Enum::méthode()` et `self::méthode()` passent par
  `StaticCallExpr` : l’analyse résout le propriétaire enum et l’IR émet un
  `CallInstruction` vers `Enum__méthode` sans paramètre `this`. `from` et
  `tryFrom` restent réservés ; une méthode statique appelée via `->` est
  refusée.

357. **Traits dans les enums** : `EnumDecl::$traits`, `use A, B;` dans le
  corps de l’enum et `mergeTraitMembers()` réutilisé par `collectEnums()`.
  Les méthodes (instance ou statiques) et constantes de trait sont fusionnées
  avant les membres propres à l’enum, qui gardent la priorité. Une propriété
  de trait est refusée. Les traits sont résolus avant la collecte des classes,
  via une table temporaire `nom => TraitDecl`.

358. **Constantes d’enum référençant une case** : lors du parsing, chaque case
  est enregistrée dans `classConstantValues` (`type` = enum, `value` = ordinal),
  ce qui permet `const Fallback = self::Hearts;`. Une constante homonyme d’une
  case est refusée. La constante conserve le type enum et s’utilise comme une
  case (`Suit::Fallback->name`, comparaisons, `match`).

359. **Enums nullables dédiés** : `?Enum` n’utilise plus `-1` comme sentinelle.
  `isNullableScalarType()` reconnaît les enums nullables et les mappe sur
  `CyOptInt` (`has`/`value`), comme `?int`. `tryFrom` génère directement un
  `CyOptInt`, les littéraux `null`, comparaisons, sauts et valeurs par défaut
  passent par `.has`. L’IR déballe un enum nullable (`UnwrapNullableInstruction`)
  avant `->name`, `->value` ou un appel de méthode d’enum.

360. **Opérateur ternaire** : `TernaryExpr` et `parseTernary()` s’insèrent
  entre `??` et l’affectation. La condition doit être un booléen ; les branches
  sont fusionnées (même type, numérique, `null` + nullable) via
  `mergeTernaryTypes()`. L’IR émet `JumpIfFalseInstruction` avec un temporaire
  commun ; la forme courte `?:` réutilise l’opérande de condition. Limite : la
  non-associativité PHP 8 n’est pas encore imposée.

361. **Propriétés readonly** : `PropertyDecl::isReadonly`, jeton `readonly` et
  `ClassInfo::$readonlyProperties` (héritage inclus). L’analyse refuse les
  valeurs par défaut, les propriétés statiques readonly, l’écriture hors du
  `__construct` déclarant, et les mutations `+=`/`++` ciblant une propriété
  readonly. Le suivi repose sur `currentClass`/`currentMethod`. Le backend ne
  pose pas de garde runtime : l’immutabilité est garantie par le compilateur.

362. **Affectation `??=`** : jeton `??=` (trois caractères), `CoalesceAssignExpr`,
  cibles variable/propriété/propriété statique/index. L’analyse vérifie la
  cible, le readonly et le type de la valeur (type interne si nullable). L’IR
  lit la cible, saute l’affectation si non nulle, sinon écrit la valeur et
  retourne l’opérande. Pour les cibles propriété/index, la base est réévaluée
  à l’écriture (limite documentée).

363. **Évaluation unique de `??=`** : `lowerCoalesceRead()` mémorise les
  opérandes de base (objet, tableau/index, propriétaire statique) et
  `lowerCoalesceWrite()` les réutilise. Un appel de fonction comme base n’est
  donc plus exécuté deux fois. Limite restante : une clé absente lève
  l’exception d’index avant l’affectation, contrairement à PHP.

364. **`??=` sur clé absente** : pour une cible index, l’IR utilise
  `HasIndexInstruction` puis saute directement à l’affectation quand la clé
  n’existe pas ; sinon il lit la valeur et applique la logique nullable
  habituelle. Cartes et listes sont couvertes, l’écriture réutilise les
  opérandes tableau/index déjà évalués.

365. **Destructuration** : `DestructureAssignExpr`, détection par balayage
  `[` … `]` suivi de `=` (`looksLikeDestructuring`). Le parseur accepte
  positions, cases vides et clés littérales. L’analyse vérifie le type du
  tableau (liste ou table), les clés et affecte chaque variable ; l’IR émet
  `IndexInstruction`/`MapIndexInstruction` par entrée. Limites : pas de
  destructuration imbriquée ni de références, clé absente = exception.

366. **Ternaire non associatif** : `Expr::$parenthesized` est posé par les
  parenthèses (primaire et conditions). `parseTernary()` rejette une branche
  `TernaryExpr` non parenthésée, alignant le compilateur sur PHP 8 ; les
  chaînes explicites restent acceptées.

368. **Destructuration : défauts et clés absentes** : une cible peut porter
  `= expression`. L’IR vérifie la présence de la clé/index
  (`HasIndexInstruction`) ; absent, elle affecte le défaut, ou `null` si
  l’élément est nullable, sinon l’exception d’index reste levée pour un type
  non nullable. Présent, la valeur réelle est utilisée même si elle est
  `null`.

369. **Adaptations de traits** : `TraitAdaptation` et blocs
  `use A, B { … }`. `insteadof` exclut la méthode des traits ciblés ;
  `as alias` clone le `MethodDecl` sous un autre nom. Les alias avec visibilité
  restent refusés. Erreurs explicites pour trait non utilisé, cible inconnue,
  méthode inconnue et alias en conflit.

370. **Court-circuit `?->` sur la chaîne** : `Expr::$nullsafeChain` est propagé
  depuis le premier maillon `?->` aux accès/appels suivants. L’analyse rend le
  résultat nullable et l’IR traite chaque maillon de la chaîne comme nullsafe
  (`JumpIfNull` vers un résultat nul), au lieu de lever l’exception d’accès sur
  `null`. Les accès nullables hors chaîne conservent leur garde runtime.

371. **Classes readonly** : `ClassDecl::$isReadonly` et `readonly`/`final
  readonly` au niveau classe. Toutes les propriétés d’instance deviennent
  readonly (y compris issues de traits), les propriétés statiques et valeurs
  par défaut sont refusées, et l’héritage exige que parent et enfant soient
  tous deux readonly ou non. `abstract readonly` est rejeté.

372. **Constantes typées** : `ClassConstantDecl::$declaredType` et parsing
  `const <type> NOM = valeur;` pour classes, interfaces et enums (type optionnel
  pour compatibilité). L’analyse vérifie la valeur avec `requireType` ; `int`
  vers `float` et `null` vers nullable restent acceptés.

373. **Fonctions natives tableaux/chaînes** : `str_ends_with`, `str_repeat`,
  `array_keys`, `array_values` et `in_array`. Les retours de `array_keys` /
  `array_values` sont typés dynamiquement selon la liste ou la table ;
  `in_array` vérifie la compatibilité aiguille/élément (numérique croisé
  accepté) et parcourt les valeurs, y compris dans les tables. Égalité
  d’`in_array` non stricte, numérique croisée.

374. **Promotion de constructeur et `never`** : `Param::$visibility` et
  `Param::$isReadonly` portent la promotion. Le parser matérialise les
  propriétés promues dans la classe ou le trait déclarant le constructeur
  (donc fusionnées par les traits), l’IR émet l’affectation `$this->x = $x`
  avant le corps, et les valeurs par défaut restent des paramètres. `never`
  est un type de retour généré en `void`, avec `return` interdit et contrôle
  de terminaison par `throw`. Les virgules finales de paramètres sont
  acceptées.

375. **Enums et interfaces** : `EnumDecl::$interfaces`, enregistrement des
  interfaces (ancêtres inclus) dans `Analysis::$enums`, contrôle des
  signatures avec refus des retours covariants. Les enums restent des
  `cy_int` ; le passage vers une interface les boxe dans `CyEnumBox_<Enum>`
  avec une enveloppe `CyObjectHeader`, des vtables `cy_enum_iface_*` et des
  adaptateurs `cy_enum_adapter_*` qui déballent la valeur avant d’appeler la
  méthode d’enum. `instanceof` non nullable est résolu à la compilation. Les
  conversions de tableaux complets enum vers interface restent refusées.

376. **Itérateurs SPL** : interfaces intégrées `Traversable`, `Iterator`
  (`current`/`key` en `mixed`, `next`/`rewind` en `void`, `valid` en `bool`)
  et `IteratorAggregate` (`getIterator(): Traversable`). La validation accepte
  un retour concret pour `current`/`key` (covariance sur `mixed`) et
  `validateOverride` ignore la covariance quand le parent retourne `mixed`.
  `foreach` sur une classe concrète appelle directement `rewind`, `valid`,
  `current`, `key`, `next` via la vtable ; `IteratorAggregate` appelle
  `getIterator` et exige une classe concrète `Iterator`. Les valeurs typées
  interface et `ArrayAccess`/`ArrayObject` restent refusées explicitement
  (mixed dynamique ou type d’élément perdu).

377. **Types union** : les unions sont stockées en `CyValue` (tag + valeur,
  racine GC `CY_ROOT_VALUE`) et limitées aux scalaires, classes, interfaces
  et `null`. Les membres sont convertis à l’entrée (`cy_value_*`) et extraits
  par `UnionGetInstruction` après rétrécissement. `Scope` sépare désormais le
  type de stockage (`variables`) du type de flux (`narrowed`) : le
  rétrécissement ne modifie pas la déclaration C, et les affectations
  rouvrent le type de stockage si nécessaire. Rétrécissement pris en charge
  dans les `if` (`is_*`, `instanceof`, comparaison à `null`, `!`, `&&`, `||`,
  retours anticipés). Les tableaux d’union, les membres `array`/`callable`/
  `mixed`/`void`/`enum`/`?T`, les propriétés statiques union et `echo` direct
  sont refusés explicitement.

378. **Défauts `[]` et type `object`** : le parser accepte un tableau vide
  comme expression constante (`['array', []]`) et `object` comme type. Les
  défauts de paramètres vides prennent le type de collection déclaré ; les
  propriétés et propriétés statiques vides sont initialisées en liste ou
  table selon l’annotation. `object` est représenté par `CyObjectHeader *`,
  accepte toute classe/interface/callable, et sert de cible à `instanceof`
  avec rétrécissement vers la classe testée. Les annotations de docblock
  préservent désormais les valeurs par défaut des paramètres.

379. **Coalescence sur index absent** : `NullCoalesceExpr` dont la gauche est
  un `IndexExpr` teste la présence avec `HasIndexInstruction` avant lecture,
  puis applique le fallback si la clé/index est absent ou si la valeur est
  `null` (`JumpIfNullInstruction`, union incluse). Le type résultat fusionne
  l’élément non nul et le fallback : égalité, assignabilité, `float` pour
  `int|float`, ou union typée (`T|null` si fallback `null`). Les types
  incompatibles (tableau, callable, enum, etc.) sont refusés explicitement.

380. **Tableaux d’union** : les éléments de liste et valeurs de table peuvent
  être des unions ; `arrayElementSuffix` renvoie `value` et le backend utilise
  les helpers `CyValue` (`cy_array_*_value`, `cy_map_*_value_<clé>`, plus
  `cy_map_value_value`). Les littéraux hétérogènes fusionnent via
  `mergeElementType` + `unionType` ; les éléments array/callable/enum restent
  refusés. La détection d’union ignore les `|` imbriqués dans `array<…>` et
  les signatures `callable(...)`.

381. **Menu contextuel de l’explorateur** : clic droit par `GtkGestureClick`
  avec `set_button(3)` (bindings `GestureSingle` ajoutés à la spec) et popover
  dynamique par ligne. `ProjectFiles` gagne `duplicate` (copie récursive,
  suffixe `-copie[-N]`) et `deleteDirectory` (dossiers vides uniquement). Le
  renommage/suppression refuse les fichiers ouverts modifiés et un dossier
  contenant des fichiers ouverts.

382. **Terminaux multiples** : `TerminalTabs` gère une liste ordonnée
  d’onglets VTE (id, nom, terminal, barre d’onglet) avec un seul popover de
  renommage ancré au groupe. `newTab()` spawne la commande shell configurée
  dans le cwd du projet ; `closeTab()` refuse le dernier onglet. `spawn()` et
  `write()` délèguent au terminal actif ; `onChildExited()` est attaché aux
  onglets existants et nouveaux. Les onglets sont activés par clic, renommés
  par double-clic ou commande, et fermés par le bouton ×.

383. **Presse-papiers de fichiers** : `ProjectFiles::copyTo` et `move`
  copient/déplacent une entrée vers un dossier (nom conservé ou explicite),
  refusent les collisions et les descendants. L’IDE garde un presse-papiers
  interne `{mode: copy|cut, path}` ; le menu contextuel expose Couper, Copier
  et Coller ici (avec `canPaste`). Un déplacement réutilise `$relocateEntry`
  (état onglets/LSP/récents/index) partagé avec le renommage.

384. **Filtre de l’explorateur** : `FileBrowser::setFilter` conserve la requête
  et reconstruit les lignes en mode filtré récursif ; les chemins relatifs sont
  comparés sans casse, les dossiers exclus et cachés ignorés, le total borné à
  500. `entryPaths()` expose les chemins visibles pour les tests. Un dossier
  activé en mode filtré devient le répertoire courant et vide le filtre via
  `onFilterReset`, permettant à l’IDE de réinitialiser le champ.

385. **Fichiers ouverts** : `OpenEditorsPanel` reconstruit une ligne par
  document (nom, dossier relatif, point modifié, bouton fermer) avec boutons
  conservés pour l’activation/fermeture programmatique. L’IDE expose un hook
  `$openEditorsRefresh` appelé par `renderTabs` et `updateTab`, qui lit l’ordre
  des onglets et les chemins relatifs à la racine. Le panneau est une entrée du
  panneau latéral (`open`), du menu Affichage et de la palette.

386. **Enregistrement et fermeture groupés** : `$saveDocument` factorise
  l’écriture d’un document ouvert (buffer éditeur pour le courant, contenu
  mémorisé sinon) ; `$save` et `$saveAll` s’appuient dessus. Fermer les autres
  / tous les onglets vérifie d’abord `EditorSession::dirtyPaths` et refuse en
  cas de document modifié. Le `close-request` de la fenêtre retourne `true` et
  ouvre un `ConfirmPopover` si des documents sont modifiés ; la confirmation
  pose `$allowWindowClose` puis referme, laissant le nettoyage (watcher, scroll
  sync, session) s’exécuter.

387. **Images externes du concepteur** : `relativeAsset` développe `~`,
  canonicalise via `realpath` et renvoie un chemin relatif seulement sous la
  racine du projet, sinon un chemin absolu. `FormDocument::pathExpression`
  génère `(getenv('HOME') ?: '') . '…'` pour les chemins `~`. Le sélecteur
  système est différé d’un tour de boucle après fermeture du popover, les
  filtres ajoutent les variantes majuscules des motifs `*.ext`, et les champs
  de propriétés appliquent sur `Entrée`. Le nom public de l’application est
  `Cyonima-PHP-IDE`.

388. **Grille de propriétés du concepteur** : `Cyonima\UI\PropertyGrid` étend
  `Widget` autour d’un `GtkBox` vertical (filtre + tri, corps défilant, volet
  de description). Les propriétés sont déclarées avec un objet (`form` ou
  `control`), une catégorie et une description ; `setObject()` filtre l’objet
  courant, `setFilter()` compare identifiant/libellé/catégorie/description sans
  casse, et les catégories se replient sauf pendant une recherche active.
  `DesignerWindow` expose `propertyGrid()` et répartit les champs existants :
  le formulaire affiche nom, dimensions et application de la taille ; le
  contrôle affiche Général, Disposition et Événements. Le libellé du texte et
  la visibilité de l’image du bouton ou des événements suivent le type.

389. **Boîte à outils du concepteur** : `Cyonima\UI\Toolbox` est un
  `GtkBox` vertical avec champ de filtre, corps de groupes repliables par
  catégorie et sélection visuelle de l’outil. `setFilter()` compare type, nom,
  description et catégorie sans casse ; les catégories repliées se déplient
  pendant un filtre actif et un libellé vide signale l’absence de résultat.
  Chaque ligne combine un `GtkGestureClick` interne (simple clic = sélection,
  `presses >= 2` = `activateItem()`) et un `GtkGestureDrag` attaché par
  `DesignerWindow` pour le dépôt sur le canevas ; le simple clic n’ajoute plus
  de contrôle, l’insertion passe par le double-clic ou le glisser-déposer.
  `DesignerWindow` expose `toolbox()` et branche l’activation sur `addWidget()`
  en cascade.

390. **Liste d’erreurs à la Visual Studio** : `Diagnostics` conserve le champ
  `code` (chaîne ou entier LSP, vide sinon) et `ProblemsPanel` passe d’une
  étiquette unique à des lignes en colonnes Code, Description, Fichier et
  Ligne. `rowValues()` applique le repli code → source → tiret et formate
  ligne:colonne en base 1. La barre d’outils ajoute une recherche texte
  insensible à la casse, un `Select` de sévérité et un `Select` de source
  reconstruit dynamiquement (entrées sans source : « Sans source »). Les
  filtres se combinent ; `filteredEntries()`, `visibleCount()` et le résumé
  exposent le résultat filtré, tandis que `count()` et `entries()` gardent le
  total. `next()` / `previous()` bouclent sur les seules lignes visibles. Cette
  décision complète la limitation de filtres notée en 94.

391. **Arborescence de solution** : `FileBrowser` conserve son mode plat par
  défaut et gagne un mode arborescent activé par `setTreeMode(true)`. Le modèle
  reste une liste de rows plates avec un `depth`, un état `expanded` et un
  drapeau `pinned` par entrée ; les dossiers dépliés sont mémorisés dans une
  map de chemins et les enfants sont reconstruits à chaque `refresh()`. Les
  épingles sont affichées en tête sous `ÉPINGLÉS`, sans persistance disque pour
  l’instant. `revealPath()` déplie les ancêtres et sélectionne la cible.
  `RawEventControllerKey` ajoute la navigation ↑↓/←/→, Espace, Entrée, F2 et
  Suppr ; les méthodes publiques `selectIndex`, `moveSelection`,
  `activateSelected`, `toggleSelectedDirectory`, `expandSelected` et
  `collapseSelected` exposent les mêmes actions aux tests. En mode filtré, la
  liste reste plate et un dossier résultat révèle son chemin dans l’arbre.

392. **Barre d’outils contextuelle** : `EditorToolbar` regroupe six boutons
  (Enregistrer, Exécuter, Compiler, Déboguer, Point d’arrêt, Exporter) et un
  libellé de contexte. `setContext()` active chaque action et marque
  visuellement les états `breakpointActive` et `debugging` ; `execute()`
  refuse une action désactivée et sert aux tests comme aux commandes. L’IDE
  l’insère sous la barre de menus via un emplacement dans le contenu, à la
  place des icônes de la barre de titre. `F5`, `F7` et `F9` sont traités par
  l’éditeur. `Breakpoints` stocke les lignes par fichier en base 1 ;
  `GtkSourceMarks` ajoute la catégorie `cyonima-breakpoint` (icône
  `media-record-symbolic`) et `CodeEditor::breakpointLines()` rafraîchit les
  marques de marge. À la connexion Xdebug, tous les points d’arrêt configurés
  sont envoyés, avec la ligne du curseur comme repli s’il n’y en a aucun.

## Références de version (machine de développement)

| Composant | Version |
|---|---|
| PHP CLI | 8.3.6 |
| GTK | 4.14.5 |
| libadwaita | 1.5.0 |
| GtkSourceView | 5.12.0 |
| VTE (GTK4) | 0.76.0 |
| GObject Introspection | 1.80 (typelib lus via `libgirepository-1.0`) |
| PyGObject (référence de différentiation) | 3.48.2 |

Les sources de vérité des bindings sont les `.typelib` de
`/usr/lib/x86_64-linux-gnu/girepository-1.0/`, lisibles sans paquet `-dev`.
