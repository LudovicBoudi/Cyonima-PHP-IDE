# Compilateur natif

Cyonima-PHP-IDE conserve son runtime PHP interprété, mais ajoute une chaîne de
compilation native. L’objectif n’est pas de compiler tout PHP 8 : le
compilateur couvre d’abord un **sous-ensemble strict**, et toute construction
hors périmètre doit échouer explicitement plutôt que produire un binaire
approximatif.

## Chaîne cible

```text
source PHP / formulaire .form.json
        │
        ▼
      AST
        │
        ▼
  analyse sémantique
        │
        ▼
       IR
        │
        ▼
   backend C11
        │
        ▼
 runtime natif + GTK4 / Adw
        │
        ▼
 ELF · AppImage · Flatpak
```

Le runtime PHP interprété reste la référence de compatibilité. Un projet qui
utilise une construction non compilable continue de fonctionner avec
l’interpréteur.

## Phase 1 — formulaires natifs

La première cible est le modèle produit par le concepteur d’interface :

```text
.cyonima/forms/<nom>.form.json
        │
        ▼
 FormDocument
        │
        ▼
    CGenerator
        │
        ▼
   C11 + GTK4
        │
        ▼
      ELF
```

Le code généré ne dépend ni de PHP, ni de la couche FFI, ni du runtime
Cyonima. Il appelle directement l’API C de GTK4.

### Contrôles pris en charge

| Type | Widget GTK |
|---|---|
| `label` | `GtkLabel` |
| `button` | `GtkButton`, éventuellement `GtkBox` + `GtkImage` + `GtkLabel` |
| `entry` | `GtkEntry` |
| `switch` | `GtkSwitch` + libellé |
| `image` | `GtkImage` |
| `video` | `GtkVideo` |
| `separator` | `GtkSeparator` |

Les contrôles sont placés dans un `GtkFixed` aux coordonnées du concepteur,
avec la taille demandée.

### Événements

Les événements déclarés dans le formulaire deviennent des fonctions C vides
avec la bonne signature GTK :

| Événement | Connexion générée |
|---|---|
| `click` sur un bouton | signal `clicked` |
| `changed` sur une entrée | signal `changed` |
| `activate` sur une entrée | signal `activate` |
| `changed` sur un interrupteur | signal `notify::active` |
| `click` / `double-click` générique | `GtkGestureClick` |

Les corps des handlers sont des stubs commentés. Ils constituent le point
d’entrée pour la phase 3, qui reliera le code généré aux actions du projet.

## Phase 2 — sous-ensemble PHP

La phase 2 ajoute le frontend PHP et un backend C autonome :

```text
fichier .php
    │
    ▼
 Lexer → Parser → AST
    │
    ▼
 SemanticAnalyzer (portée + types)
    │
    ▼
 IrBuilder (trois adresses)
    │
    ▼
 PhpCGenerator (C11)
    │
    ▼
   gcc → ELF
```

Le binaire produit est autonome : il ne dépend ni de PHP, ni de GTK.

### Constructions supportées

| Famille | Support |
|---|---|
| Balise | `<?php`, fichiers `.php` |
| Types | `int`, `float`, `bool`, `string`, `void`, `array` annoté, `?string`, `?int`, `?float`, `?bool`, `?Classe`, `?Interface`, `?callable` |
| Namespaces | `namespace`, `use`, alias, résolution des noms, multi-fichiers |
| Variables | `$nom`, affectation simple, `++`/`--`, affectations combinées |
| Littéraux | entiers, flottants, chaînes, `true`, `false`, `null` |
| Chaînes | concaténation `.`, interpolation `"Bonjour $nom"`, `"{$nom}"` et expressions `"{$matrix[0][1]}"` |
| Tableaux indexés | homogènes scalaires ou objets, `[...]`, `array(...)`, `$a[i]`, `$a[]`, `count` |
| Tableaux associatifs | `['clé' => valeur]`, `$a['clé']`, `foreach` clé/valeur, `count` |
| Signatures de tableaux | `array<T>`, `array<int,T>`, `array<string,T>`, `T` scalaire, union, `object` ou classe/interface |
| Types union | `int|string`, `string|Stringable`, `object|string`, `A|B|null`, rétrécissement `is_int`, `is_string`, `is_float`, `is_bool`, `is_object`, `is_null`, `instanceof`, `=== null` |
| Opérateurs | `+ - * / % .`, comparaisons, `===`, `!==`, `&&`, `\|\|`, `!`, `??`, `++`/`--`, `+= -= *= /= %= .=` |
| Contrôle | `if`, `elseif`, `else`, `while`, `for`, `foreach`, `switch` (fall-through, `break`), `match`, `break`/`continue` dans les boucles |
| Ternaire | `$condition ? $a : $b`, forme courte `$condition ?: $b` (condition booléenne) |
| Affectation | `=`, `+=`, `-=`, `*=`, `/=`, `%=`, `.=`, `??=` sur variable, propriété, propriété statique ou index |
| Destructuration | `[$a, $b] = …`, `[, $b]`, `['clé' => $a] = …`, valeurs par défaut `[$a = 1]` |
| Vérification | `isset($a[$clé], …)` |
| Coalescence | `$a ?? $b`, `$tableau[$clé] ?? $défaut` (clé ou index absent sans exception) |
| Itération | `foreach` sur `Iterator` et `IteratorAggregate` (classe concrète), `Traversable` |
| Exceptions | hiérarchie `Exception`, `catch` multiple, `finally`, propagation |
| Classes | `class`, `readonly class`, propriétés typées (dont `readonly`) et défaut `[]`, promotion de constructeur, constantes typées, `new`, `$this`, méthodes, `__construct` |
| Traits | `trait`, `use A, B;`, `insteadof`, `as alias`, composition de traits, override par la classe |
| Enums | `enum`, cases unitaires ou backed, `->name`, `->value`, `from`, `tryFrom`, méthodes, constantes, traits, `implements` d’interfaces, `match` |
| Héritage | `class X extends Y`, propriétés/méthodes héritées, override, dispatch dynamique, retours covariants |
| Interfaces | `interface`, `implements`, `extends` multiple, dispatch via table d’interfaces |
| Abstrait | `abstract class`, `abstract function`, classes non instanciables |
| Parent | `parent::__construct(...)`, `parent::méthode(...)` |
| Statique | `static` propriétés/méthodes, `Classe::méthode()`, `Classe::$propriété`, `self::`, `static::` |
| Objets | objets en paramètres, retours et propriétés |
| Closures | `function (...) use (...)` / `use (&$x)` et `fn (...) => ...`, appels `$fn(...)` |
| Fonctions | déclaration typée, paramètres (dont `&$x`) avec valeurs par défaut scalaires, `null` ou `[]`, virgule finale, retour dont `never`, appels, arguments nommés |
| Sortie | `echo` multi-arguments |
| Fonctions natives | `strlen`, `str_contains`, `str_starts_with`, `str_ends_with`, `str_repeat`, `explode`, `implode`, `array_keys`, `array_values`, `in_array`, `is_int`, `is_string`, `is_float`, `is_bool`, `is_object`, `is_null`, `intval`, `floatval`, `strval`, `abs`, `count`, JSON typé, CLI/chaînes, `mbstring` UTF-8 partiel |
| Console | `Cyonima\Console\Application`, `Command`, `Input`, `Output` |
| Base de données | `Cyonima\Database\Connection`, `Repository`, `Migration`, `Migrator` |
| ORM léger | `Cyonima\Database\Entity`, `Table`, `BelongsTo`, `HasMany`, `Repository::store()`, transactions |
| Validation | `Cyonima\Validation\Validator`, règles typées |
| Finance | `Cyonima\Math\Finance` (PMT, FV, PV, NPER, NPV, IRR, MIRR, XNPV, XIRR, RATE, intérêts) |
| Montants exacts | `Cyonima\Math\Decimal`, `Cyonima\Math\Money` (échelle fixe, devises, allocation) |
| Dates financières | `Cyonima\Math\FinancialDate`, `BusinessCalendar`, `DayCount`, `Schedule` |
| UI native | `Application`, `Window`, `Box`, `Label`, `Button`, `Entry`, `CheckButton`, `ProgressBar`, `Separator`, `Popover`, `MenuButton`, `Menu`, `MenuBar`, `Image`, `ScrolledWindow`, `StringList`, `ObjectList`, `Listable`, `DropDown`, `ListBox`, `ListView`, `Binding`, CSS |
| Templates | `.ui` compilés en `Cyonima\Templates\<Nom>::build()` |
| Modules natifs | SQLite, fichiers, mathématiques, TA-Lib, Ops, libcurl et libssh2 (`sqlite_*`, `fs_*`, `pow`, `ta_*`, `shell_escape`, `ssh2_*`, `curl_*`) |
| Packaging natif | `--package=appimage\|flatpak` |
| Analyse | types, portée, affectation définie sur tous les chemins, retours exhaustifs |

Les types sont vérifiés : une variable ne change pas de type, un `int` peut
alimenter un `float`, les signatures et les arguments sont contrôlés. Une
variable utilisée après un `if` sans `else` doit avoir été affectée avant ou
dans les deux branches. Une fonction non `void` doit retourner sur tous les
chemins.

L’opérateur ternaire est supporté : `$condition ? $a : $b` et la forme courte
`$condition ?: $b`. La condition doit être un booléen ; les branches doivent
avoir un type compatible (même type, numérique, ou `null` avec un type
nullable). Comme en PHP 8, le ternaire est non associatif : les chaînes
doivent être parenthésées (`$a ? $b : ($c ? $d : $e)`).

Les propriétés `readonly` sont supportées : initialisation autorisée
uniquement dans le `__construct` de la classe qui déclare la propriété, refus
des valeurs par défaut, des propriétés statiques readonly et de toute écriture
ultérieure (méthode, extérieur, `+=`, `++`). Le contrôle est effectué à la
compilation.

`readonly class` rend toutes les propriétés d’instance readonly, interdit les
propriétés statiques et les valeurs par défaut, et exige un héritage entre
classes readonly (ou non readonly) cohérent. `abstract readonly class` est
refusé.

La promotion de propriétés dans le constructeur est supportée :
`__construct(public readonly int $x, private string $label = "x")`. La
visibilité et `readonly` sont acceptés, la valeur par défaut reste celle du
paramètre et la propriété est affectée avant le corps du constructeur. Une
promotion hors `__construct`, dans un constructeur abstrait ou avec un nom de
propriété déjà déclaré produit une erreur. Les paramètres acceptent une
virgule finale.

Le type de retour `never` est supporté pour les fonctions, méthodes et
méthodes d’enum : le corps doit se terminer par `throw` sur tous les chemins,
`return` est interdit et le type est généré en `void` C. `never` ne peut pas
être utilisé pour un paramètre, une propriété ou un type nullable.

Les constantes de classe, d’interface et d’enum peuvent déclarer un type :
`const int MAX = 10;`, `const ?string NAME = null;`. La valeur est contrôlée
contre le type déclaré (`int` vers `float` accepté).

`??` accepte un index de liste ou une clé de table : si la clé ou l’index est
absent, le fallback est évalué sans lever d’exception. Le type du résultat est
le type de l’élément quand il est présent, fusionné avec le type du fallback
(`float` pour `int|float`, union typée sinon, `T|null` si le fallback est
`null`). Une valeur d’élément `null` déclenche aussi le fallback, comme
`isset()`.

`??=` affecte une valeur uniquement si la cible est `null` ou absente : variables,
propriétés, propriétés statiques et index de tableaux. Le type de la valeur
doit correspondre au type interne de la cible nullable. La base d’une
propriété ou d’un index est évaluée une seule fois (lecture et écriture
partagent les mêmes opérandes). Une clé ou un index absent est traité comme
`null` et l’affectation crée l’entrée.

La destructuration est supportée : `[$a, $b] = $liste`, cases vides
(`[, $b]`), `['clé' => $a] = $table`, et valeurs par défaut
(`['clé' => $a = 10]`, `[$a, $b = 0]`). Les listes exigent des positions,
les tables des clés littérales `int`/`string`. Une clé absente utilise la
valeur par défaut, sinon `null` si le type d’élément est nullable, sinon
l’exception d’index. Limites : pas de destructuration imbriquée ni de
références.

Les `trait` sont supportés : une classe (ou un trait) importe des membres avec
`use A, B;`. Propriétés, méthodes et constantes sont fusionnées dans la classe
consommatrice ; la classe peut redéfinir un membre de trait. Les adaptations
`A::méthode insteadof B;` et `B::méthode as alias;` sont supportées. Deux
traits apportant le même membre sans adaptation, un trait inconnu, un cycle de
traits ou l’instanciation d’un trait produisent une erreur explicite.

Limites : alias avec changement de visibilité non supporté, pas de traits
déclarés dans un autre fichier du projet, et une constante de trait ne peut
pas référencer une constante de la classe consommatrice.

Les enums unitaires sont supportés : `enum Suit { case Hearts; }`, accès
`Suit::Hearts`, propriété `->name`, types de paramètre/retour/propriété et
comparaisons `===`/`!==`. Les valeurs sont compilées en entiers ordinaux et
les noms sont résolus par une fonction C générée par enum.

Les enums backed sont aussi supportés : `enum Status: string { case Active =
"active"; }` et `enum Priority: int { case Low = 1; }`, avec `->value`,
`Status::from($valeur)` (lève une exception si absente) et
`Status::tryFrom($valeur)` qui renvoie `?Status` (`null` si absente). Les
valeurs doivent toutes être présentes, uniques, et du type du backing.

Limites : pas encore de propriétés d’enum. Un enum nullable est représenté par
`CyOptInt` (`has`/`value`), sans sentinelle numérique.

Les enums acceptent des méthodes d’instance et statiques ainsi que des
constantes : `public function label(): string { return $this->name; }`,
`public static function first(): Suit { return self::Hearts; }`, avec
`$this`, `self::Case`/`self::méthode()`, `$this->value`, appels de méthodes
et arguments nommés. Les appels sont compilés en fonctions C directes, sans
allocation d’objet.

`match` accepte un sujet enum et des conditions `Enum::Case` ; le résultat
peut être scalaire ou un autre enum. Une valeur sans branche correspondante
lève l’exception habituelle « match sans valeur correspondante ».

Les enums peuvent importer des traits (`use Labels;`) : méthodes d’instance
ou statiques et constantes sont fusionnées ; une propriété de trait est
refusée, la classe d’enum gardant la priorité sur un membre homonyme.

Une constante d’enum peut référencer une case ou une constante précédente :
`const Fallback = self::Hearts;`. La constante prend alors le type enum et
peut être utilisée comme une case (`Suit::Fallback->name`).

Les enums peuvent implémenter des interfaces : `enum Suit implements
HasLabel, Countable`. Les signatures sont contrôlées comme pour une classe,
les interfaces parentes sont incluses et un retour covariant est refusé pour
les interfaces d’enum. Une valeur d’enum passée à un paramètre, un retour, une
propriété ou un élément de tableau typé par une interface est **boxée** dans
une enveloppe objet portant les vtables des interfaces ; l’appel de méthode
passe ensuite par le dispatch d’interface habituel. Les conversions
nullable (`?Enum` vers `?Interface`) et les arguments `Countable`/`Stringable`
fonctionnent. `instanceof` sur un enum non nullable est résolu à la
compilation vers `true` ou `false`.

Limites du boxage : la conversion d’un tableau complet
`array<Enum>` vers `array<Interface>` est refusée (l’ajout élément par élément
`$items[] = Enum::Case` reste supporté), `instanceof` est refusé sur un enum
nullable, et les comparaisons `===`/`!==` d’une valeur boxée restent soumises
aux limites générales des objets.

Les types union sont supportés pour les paramètres, retours, propriétés et
promotions de constructeur : `int|string`, `string|Stringable`,
`object|string`, `A|B|null`. Chaque membre peut être un scalaire (`int`,
`float`, `bool`, `string`), `object`, une classe ou une interface, ou `null`. La valeur est transportée dans un `CyValue`
taggé et enregistré auprès du GC. Une valeur membre est convertie
automatiquement vers l’union ; lire l’union exige un rétrécissement de type
dans un `if` : `is_int($x)`, `is_string($x)`, `is_float($x)`, `is_bool($x)`,
`is_null($x)`, `$x instanceof Classe`, `$x === null`/`$x !== null`, combinés
avec `!`, `&&` et `||`. Les branches `else` et les retours anticipés
(`if (...) { return; }`) rétrécissent aussi le reste du bloc. `is_object($x)`
est disponible comme test booléen. La covariance union vers union et
`?T` vers `T|null` sont acceptées.

Limites des unions : pas de membre `array`, `callable`, `mixed`, `void`,
`enum` ou `?T` ; pas de tableau d’union ; pas de propriété statique union ;
pas d’affichage direct (`echo`) ni d’opérateur avant rétrécissement ; le
rétrécissement n’est appliqué que dans les conditions `if`.

Le type `object` désigne n’importe quelle instance de classe ou interface. Il
peut être utilisé en paramètre, retour, propriété ou membre d’union ; les
opérations autorisées sont `instanceof` et le passage vers une classe après
rétrécissement. Il ne peut pas être instancié ni utilisé directement pour
appeler une méthode.

Les valeurs par défaut de paramètres et de propriétés peuvent être un tableau
vide `[]` : le type de collection déclaré (`array<int>`, `array<string,T>`)
guide la création d’une liste ou d’une table vide. Les autres valeurs de
tableau restent refusées comme valeurs par défaut.

Les éléments de liste et les valeurs de table peuvent être des unions :
`array<int|string>`, `array<string,A|B|null>`. Les littéraux hétérogènes
compatibles sont fusionnés automatiquement (`[1, "x"]` devient
`array<int|string>`), tandis que les éléments `array`, `callable` ou `enum`
hétérogènes restent refusés. Les valeurs sont stockées en `CyValue` ; lecture,
écriture, `foreach`, `in_array`, `??` et rétrécissement fonctionnent comme pour
une valeur union. Les clés de table restent `int` ou `string`.

Les classes concrètes peuvent implémenter `Iterator` et `IteratorAggregate`
(interfaces `Traversable` incluses). `foreach` sur un `Iterator` appelle
`rewind`, `valid`, `current`, `key` et `next` ; `current()` et `key()` peuvent
déclarer un type concret (`int`, `string`, objet) grâce à la covariance sur le
`mixed` des interfaces SPL. Pour `IteratorAggregate`, `getIterator()` doit
retourner une classe concrète implémentant `Iterator`. Les valeurs `current()`
et `key()` alimentent les variables de `foreach` avec leurs types réels.

Limites : `foreach` sur une valeur typée `Iterator`/`IteratorAggregate` (et non
une classe concrète) est refusé, car le type des éléments serait perdu ; de
même pour un `getIterator()` qui retourne une interface. `ArrayAccess` et
`ArrayObject` restent hors profil à cause des paramètres `mixed`.

Les appels de fonctions, méthodes, constructeurs, méthodes statiques et
`parent::` acceptent les arguments nommés (`f(factor: 3, value: 4)`). Les noms
sont résolus vers les paramètres déclarés, un nom inconnu ou en double est
refusé, et un argument positionnel ne peut pas suivre un argument nommé. Les
paramètres peuvent avoir une valeur par défaut scalaire ou `null`
(`function f(int $a, int $b = 10)`) ; les paramètres requis doivent précéder
les paramètres optionnels. Un appel peut omettre les paramètres optionnels de
fin, ou en nommer certains, et les valeurs par défaut sont insérées avant la
génération. Les fonctions natives et les closures sans noms de paramètres
refusent les arguments nommés.

`++` et `--` sont supportés en préfixe et postfixe, sur variables, propriétés,
index de tableau et propriétés statiques. Le postfixe renvoie l’ancienne
valeur, le préfixe la nouvelle. Les affectations combinées `+=`, `-=`, `*=`,
`/=`, `%=` et `.=` appliquent l’opérateur correspondant puis réécrivent la
cible ; les types sont vérifiés et une variable peut s’élargir de `int` à
`float`.

### Exemple compilé

```php
<?php
function factorial(int $n): int {
    $result = 1;
    while ($n > 1) {
        $result = $result * $n;
        $n = $n - 1;
    }
    return $result;
}

echo factorial(5), "\n";
```

```bash
bin/cyonima-compile \
  --project=./mon-projet \
  --php=src/factorial.php \
  --emit=elf

./mon-projet/dist/factorial
# 120
```

Un exemple complet et exécutable est fourni dans
[`examples/native-hello.php`](../examples/native-hello.php).

### Chaînes UTF-8 (`mbstring` partiel)

Le runtime natif fournit un sous-ensemble de `mbstring` sans dépendance
externe :

- `mb_strlen`, `mb_substr` (début et longueur en caractères, début négatif,
  longueur négative) ;
- `mb_strtolower`, `mb_strtoupper` pour l’ASCII et le latin-1 ;
- `mb_strpos` (position en caractères), `mb_check_encoding` (validation UTF-8
  de base) ;
- `mb_str_split` (découpage en caractères).

Les paramètres d’encodage optionnels sont acceptés mais ignorés : le runtime
travaille en UTF-8. `mb_convert_encoding` et les tables de casse Unicode
complètes restent hors du sous-ensemble.

```php
<?php
echo mb_strlen('héllo'), "\n";       // 5
echo mb_substr('héllo', 1, 3), "\n"; // éll
echo mb_strtoupper('héllo'), "\n";   // HÉLLO
```

Les tableaux associatifs utilisent des clés `string` et des valeurs
homogènes :

```php
<?php
$ages = ['alice' => 30, 'bob' => 25];
$ages['carol'] = 40;

$total = 0;
foreach ($ages as $name => $age) {
    echo $name, ' : ', $age, "\n";
    $total = $total + $age;
}
```

Un exemple complet est fourni dans
[`examples/native-maps.php`](../examples/native-maps.php).

### switch, match et isset

`switch` est compilé en chaîne de comparaisons et sauts, avec fall-through et
`break` :

```php
switch ($value) {
    case 1:
    case 2:
        echo 'petit';
        break;
    default:
        echo 'autre';
}
```

`match` est une expression, avec comparaison stricte ; `default` est optionnel
et une valeur sans branche correspondante lève une exception `string` :

```php
$label = match ($value) {
    1, 2 => 'petit',
    3 => 'trois',
    default => 'autre',
};

$low = match ($value) {
    1, 2 => 'petit',
};
```

`isset` accepte un ou plusieurs accès indexés et renvoie `true` seulement si
tous sont présents :

```php
if (isset($ages['alice'], $ages['bob'])) {
    echo 'deux entrées';
}
```

`switch` utilise la comparaison `==` du sous-ensemble (types identiques ou
numériques). `match` exige des conditions du même type que le sujet. Les
branches `match` doivent produire des types compatibles.

### Exceptions

```php
class AppException extends RuntimeException {
}

try {
    throw new AppException('chargement impossible');
} catch (AppException $error) {
    echo 'app: ', $error->getMessage();
} catch (RuntimeException $error) {
    echo 'runtime: ', $error->getMessage();
} finally {
    echo "cleanup\n";
}
```

Hiérarchie intégrée :

```text
Throwable (interface)
├── Exception
│   ├── RuntimeException
│   ├── LogicException
│   ├── InvalidArgumentException
│   └── DomainException
└── Error
```

- `throw` accepte une chaîne ou une instance de `Throwable` ;
- `new MonException(...)` avec `class MonException extends Exception` ;
- `$e->getMessage()` et la propriété publique `message` sont disponibles ;
- plusieurs `catch`, évalués dans l’ordre ;
- `catch (A | B $e)` capture les exceptions des deux types (classe, interface
  ou `Throwable`) ; `string` ne peut pas être combiné ;
- un `catch` par classe parente capture les sous-classes ;
- `catch (Exception $e)` capture toutes les exceptions objets ;
- `catch (Throwable $e)` capture exceptions **et** `Error` via l’interface ;
- un `catch` d’une autre interface n’est accepté que si elle étend
  `Throwable` ;
- `finally` s’exécute après le `try`/`catch`, y compris avant un `return` ;
- `finally` s’exécute aussi lors d’une propagation non capturée ;
- `try { ... } finally { ... }` sans `catch` est supporté ;
- les exceptions chaînes historiques (`throw 'message'`, `catch (string $e)`)
  restent supportées, mais ne se mélangent pas avec les objets dans un même
  `try` ;
- propagation automatique entre fonctions via le drapeau global ;
- un index hors limites ou une clé absente lève une exception `string`
  capturable (`index 5 hors limites (taille 2)`, `clé absente...`) ; non
  capturée, elle termine avec le code `1` ;
- l’objet exception et son message sont des racines GC ;
- une exception non capturée écrit sur `stderr` et termine avec le code `1`.

Limites actuelles :

- `break` dans un `try`/`catch` avec `finally` est refusé ;
- le code de `finally` est dupliqué dans les chemins normal et exceptionnel,
  ce qui reste sans effet observable hors retour/exception.

Un exemple complet est fourni dans
[`examples/native-exception-classes.php`](../examples/native-exception-classes.php).
L’exemple historique reste [`examples/native-exceptions.php`](../examples/native-exceptions.php).

### Classes et objets

```php
class Point {
    public int $x;
    public int $y;

    public function __construct(int $x, int $y)
    {
        $this->x = $x;
        $this->y = $y;
    }

    public function sum(): int {
        return $this->x + $this->y;
    }
}

$p = new Point(1, 2);
echo $p->sum();
$p->x = 10;
```

- propriétés typées `int`, `float`, `bool`, `string`, callable ou classe,
  initialisées à `0` / `false` / `""` / `NULL` ;
- valeurs par défaut déclarées `public int $n = 5;`, `public ?int $n = null;`,
  statiques comprises ; expressions constantes acceptées ;
- `clone` copie superficielle d’un objet non nullable, puis appelle
  `__clone(): void` s’il existe ; les propriétés scalaires sont indépendantes,
  les tableaux/objets restent partagés comme en PHP ;
- visibilité `public`, `protected`, `private` appliquée aux propriétés
  instance et statiques : un accès externe à `protected`/`private` est refusé
  à la compilation, `protected` reste accessible dans la classe et ses
  sous-classes, `private` uniquement dans la classe déclarante ;
- constantes de classe `const NOM = valeur;` avec visibilité, accès
  `Classe::NOM`, `self::NOM`, `static::NOM` et `parent::NOM` ; valeurs
  littérales ou expressions constantes (`self::A * 2`), hérédité et surcharge
  dans une sous-classe ;
- constructeur `__construct` optionnel, appelé par `new Class(...)` ; un
  constructeur peut être hérité ;
- méthodes compilées en fonctions C avec un paramètre `$this` ;
- accès et affectation `$objet->propriété`, appels `$objet->méthode()` ;
- objets en paramètres, retours et propriétés ;
- affectation d’objet = partage de référence, comme en PHP ;
- GC : une fonction de marquage par classe protège les propriétés chaîne,
  tableau/table, objet et closure.

### Héritage

```php
class Animal {
    public string $name;

    public function __construct(string $name) {
        $this->name = $name;
    }

    public function speak(): string {
        return '...';
    }
}

class Dog extends Animal {
    public function speak(): string {
        return 'Woof';
    }
}

function describe(Animal $animal): string {
    return $animal->name . ': ' . $animal->speak();
}

echo describe(new Dog('Rex')); // Rex: Woof
```

- propriétés et méthodes héritées ;
- `final class` non extensible et méthode `final` non surchargeable ;
  `final abstract` est refusé ;
- surcharge de méthode avec paramètres identiques ;
- **retour covariant** : une méthode enfant peut retourner une sous-classe ou
  une classe implémentant l’interface déclarée par le parent ;
- les types scalaires et callables restent invariants ;
- dispatch dynamique via une vtable par classe ;
- un enfant est assignable à un paramètre/retour du parent ;
- `$this` garde le type statique de la classe où la méthode est déclarée ;
- `instanceof` teste une classe concrète ou une interface, y compris
  `self`, `parent` et `static` ; une valeur nullable vaut `false` si elle est
  nulle ; une valeur non objet est refusée à la compilation ;
- `parent::__construct(...)` et `parent::méthode(...)` appellent
  l’implémentation parente directe, y compris pour les méthodes statiques.

### Interfaces et classes abstraites

```php
interface Speaker {
    public function speak(): string;
}

interface Named extends Speaker {
    public function name(): string;
}

abstract class Shape implements Speaker {
    public abstract function area(): float;

    public function speak(): string {
        return 'shape';
    }
}

class Square extends Shape {
    public float $side;

    public function __construct(float $side) {
        $this->side = $side;
    }

    public function area(): float {
        return $this->side * $this->side;
    }
}

function talk(Speaker $speaker): string {
    return $speaker->speak();
}
```

- `interface` + `implements`, plusieurs interfaces possibles ;
- `interface B extends A` et `interface C extends A, B`, avec héritage
  transitif ;
- une classe qui implémente une interface enfant est aussi dispatchable via
  toutes ses interfaces parentes ;
- les méthodes héritées doivent être implémentées par les classes concrètes ;
- une interface peut redéclarer une méthode héritée avec les mêmes paramètres
  et un retour covariant ; un retour plus large est refusé ;
- les collisions entre deux interfaces parentes sont refusées, sauf si un
  retour est un sous-type de l’autre : le type le plus précis est conservé,
  quel que soit l’ordre des parents ;
- méthodes d’interface sans corps ;
- constantes d’interface `const NOM = valeur;` (implicitement `public`),
  accessibles via `Interface::NOM`, héritées par `extends` et par les classes
  qui implémentent l’interface ; une classe peut les redéfinir ;
- `abstract class` non instanciable ;
- `abstract function` sans corps, obligatoirement implémentée par une classe
  concrète ;
- une classe abstraite peut laisser des méthodes d’interface non implémentées ;
- dispatch d’interface via `CyObjectHeader` et la table `cy_ifaces` ;
- `Countable` est une interface native : `implements Countable` exige
  `count(): int`, et `count($objet)` appelle la méthode via la table
  d’interface ;
- `Stringable` est une interface native : `implements Stringable` exige
  `__toString(): string`, et `echo $objet`, la concaténation `.` et les
  paramètres typés `Stringable` utilisent cette méthode ;
- `new` sur une interface ou une classe abstraite est refusé.

### Membres statiques

```php
class Counter {
    public static int $count;
    public static string $label;

    public static function increment(): int {
        self::$count = self::$count + 1;
        return self::$count;
    }
}

Counter::$label = 'n';
echo Counter::increment(); // 1
echo Counter::$count;      // 1
```

- propriétés `static` typées, stockées dans une globale C par classe
  propriétaire ;
- méthodes `static` compilées sans paramètre `$this` ;
- appels `Classe::méthode(...)`, `self::méthode(...)` ;
- accès et affectation `Classe::$propriété`, `self::$propriété` ;
- une propriété statique héritée est partagée avec la classe qui la déclare ;
- la visibilité des propriétés statiques est contrôlée comme celle des
  propriétés d’instance ;
- une méthode statique héritée peut être surchargée ; `Classe::méthode()`
  appelle l’implémentation de cette classe, `self::` reste lié à la classe
  d’écriture ;
- `$this` est refusé dans une méthode statique ;
- les propriétés statiques objet, chaîne, tableau/table et closure sont
  enregistrées comme racines GC permanentes ;
- les méthodes statiques ne figurent pas dans les vtables d’instance ;
- `parent::méthode(...)` appelle la méthode parente, statique ou d’instance ;
  une méthode statique ne peut pas appeler une méthode d’instance parente,
  et la visibilité parente est contrôlée ;
- refus explicites : méthode statique abstraite, membre statique
  d’interface, appel statique d’une méthode d’instance et appel via `->`
  d’une méthode statique.
- `static::` est accepté et résolu comme `self::` (pas de late static binding).

Un exemple complet est fourni dans
[`examples/native-static.php`](../examples/native-static.php).

Un exemple des interfaces, de leur héritage et des classes abstraites est
fourni dans [`examples/native-interfaces.php`](../examples/native-interfaces.php).

### Closures et callbacks

```php
$factor = 3;

$multiply = function (int $x) use ($factor): int {
    return $x * $factor;
};

$add = fn (int $x): int => $x + $factor;

echo $multiply(4), ' ', $add(4);
```

- `function (...) use (...)` capture explicitement des variables par valeur ;
- `function (...) use (&$x)` capture par **référence** : la closure et le
  scope extérieur partagent la même variable ;
- `fn (...) => ...` capture automatiquement les variables libres par valeur ;
- type interne `callable(int):int`, `callable():void`,
  `callable(array<int>):array<string,int>`, `callable(Todo):string`, etc. ;
- les callables acceptent des objets, des classes/interfaces, des tableaux
  annotés et des nullables (`?Todo`, `?string`, `?int`, `?float`, `?bool`) ;
- les paramètres tableaux d’une closure sont copiés à l’appel ; un tableau
  retourné est copié vers l’appelant ;
- appels via `$fn(...)` ;
- captures scalaires, chaînes, tableaux, tables associatives, objets et
  closures ; les captures par valeur de tableaux et tables sont copiées à la
  création ;
- une capture par référence utilise une **cellule GC** : les écritures de la
  closure sont visibles à l’extérieur et réciproquement, y compris après
  retour de la fonction ou entre deux callbacks GTK ;
- l’état capturé persiste entre les appels d’une même closure ;
- codegen : structure `CyClosureData_N`, fonction `cy_closure_N`, champ
  `invoke`, champ pointeur pour chaque capture par référence et fonction de
  marquage GC des captures et cellules.

Une closure anonyme doit déclarer son type de retour. Une arrow function peut
l’omettre : il est inféré depuis l’expression.

Un exemple complet est fourni dans
[`examples/native-closures.php`](../examples/native-closures.php).


### Paramètres par référence

Les fonctions, méthodes d’instance et méthodes statiques acceptent des
paramètres `&$x` :

```php
function increment(int &$value): void {
    $value = $value + 1;
}

$count = 1;
increment($count);
echo $count; // 2
```

- l’argument doit être une **variable simple** ; une expression, un littéral,
  un accès `$objet->propriété` ou `$tableau[$clé]` est refusé ;
- le type de la variable doit correspondre exactement au type du paramètre ;
  seuls les pointeurs (`string`, objets, tableaux, callables) acceptent la
  forme nullable (`?string`, `?Classe`) ;
- les écritures du callee sont immédiatement visibles chez l’appelant ;
- `parent::méthode($x)` et les constructeurs transmettent aussi les
  références ;
- une méthode qui surcharge une méthode parente ou implémente une interface
  doit déclarer les mêmes paramètres par référence ;
- un paramètre par référence ne peut pas être capturé par référence dans une
  closure ; les paramètres de closure eux-mêmes ne peuvent pas être `&$x` ;
- codegen : le paramètre C devient un pointeur (`cy_int * v_value`) et les
  accès sont déréférencés (`(*v_value)`), ce qui partage l’emplacement de
  l’appelant sans copie ni écriture de retour.

Les paramètres par référence des closures, les retours par référence et
`foreach ($a as &$v)` restent hors du sous-ensemble.

### Modules natifs

Un module natif fournit des fonctions C liées au binaire, avec une signature
PHP typée. Dix modules sont disponibles : `sqlite`, `fs`, `math`, `talib`,
`ops`, `audio`, `gamepad`, `gl`, `curl` et `ssh2`.

- activation automatique dès qu’une fonction du module est appelée ;
- activation explicite via `--module=sqlite`, `--module=fs`, `--module=math`,
  `--module=talib`, `--module=ops`, `--module=audio`, `--module=gamepad`,
  `--module=gl`, `--module=curl`, `--module=ssh2` (répétable) ;
- handles opaques de type `int`, `0` en cas d’échec ;
- résultats texte copiés dans le tas managé ;
- conflit avec une fonction utilisateur refusé ;
- module indisponible → erreur explicite ;
- options de liaison via `pkg-config`, affichées en `--emit=c`
  (`Link : ...`).

#### SQLite

```php
$db = sqlite_open(':memory:');

if ($db === 0) {
    throw 'ouverture impossible';
}

sqlite_exec($db, 'CREATE TABLE items (id INTEGER PRIMARY KEY, name TEXT)');
sqlite_exec($db, "INSERT INTO items (name) VALUES ('alpha')");

echo sqlite_query_int($db, 'SELECT count(*) FROM items');
echo sqlite_query_string($db, 'SELECT name FROM items WHERE id = 1');

sqlite_close($db);
```

Fonctions : `sqlite_open`, `sqlite_data_path`, `sqlite_close`, `sqlite_exec`,
`sqlite_error`, `sqlite_last_id`, `sqlite_changes`, `sqlite_query_int`,
`sqlite_query_float`, `sqlite_query_string`, `sqlite_query_bool`.
Liaison : `pkg-config sqlite3`.

#### Base intégrée par défaut

`Cyonima\Database\Database` fournit une ouverture prête à l’emploi :

```php
use Cyonima\Database\Database;

$db = Database::open();
Database::migrate(
    $db,
    '001_create_users',
    'CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT);'
);
$db->exec("INSERT INTO users (name) VALUES ('Alice')");
echo $db->queryString('SELECT name FROM users WHERE id = 1');
$db->close();
```

`Database::open()` crée `data/app.sqlite` si nécessaire, active
`foreign_keys`, `journal_mode=WAL` et `busy_timeout=5000`, puis crée la table
`cyonima_migrations`. `Database::migrate()` applique une migration une seule
fois et l’enregistre. `Database::openFile('autre.sqlite')` et
`Database::pathFor('autre.sqlite')` permettent de choisir un autre fichier.
La variable d’environnement `CYONIMA_DATA_DIR` remplace le dossier `data/`
(utile pour les paquets et les tests).

#### Runner de migrations

`Database::migrateDirectory($db, 'migrations')` applique dans l’ordre
alphabétique les fichiers `*.sql` d’un dossier et renvoie le nombre de
migrations appliquées :

```php
$db = Database::open();
$applied = Database::migrateDirectory($db, 'migrations');
echo $applied, " migration(s) appliquée(s)\n";
```

Chaque fichier est identifié par son nom (`001_create_users.sql`) et n’est
exécuté qu’une seule fois. Les fichiers non `.sql` sont ignorés. Le listage
passe par le module natif `fs` (`fs_list`, `fs_read`, `fs_exists`), activé
automatiquement avec la base de données. Une migration est exécutée dans une
transaction ; en cas d’erreur, elle est annulée et n’est pas enregistrée.

#### Commandes IDE

Les mêmes migrations sont pilotables depuis le terminal de l’IDE ou en ligne
de commande :

```bash
cyonima db:status   --project=./mon-projet
cyonima db:migrate  --project=./mon-projet
cyonima db:rollback --project=./mon-projet [--steps=N]
```

Les alias `status`, `migrate` et `rollback` sont acceptés. `--database=PATH`
permet de viser un autre fichier SQLite et `--json` produit une sortie
exploitable par un outil. Le menu **Base de données** et la palette de
commandes de l’IDE envoient ces commandes au terminal.

Un rollback optionnel se déclare dans `migrations/down/<même-nom>.sql`. Le
runner IDE utilise `Cyonima\Runtime\MigrationRunner` et un pont FFI vers
`libsqlite3.so.0`, ce qui évite d’exiger `pdo_sqlite` dans le PHP local. Il
partage la table `cyonima_migrations` et les noms de version avec le runtime
compilé.

Les nouveaux projets contiennent un dossier `data/` et un dossier
`migrations/`, et ignorent les fichiers SQLite dans Git. Le module Flatpak
embarque explicitement `libsqlite3.so.0`.

#### libcurl

```php
$curl = curl_init('https://example.com');
curl_set_method($curl, 'GET');
curl_set_header($curl, 'Accept: text/html');

if (curl_perform($curl)) {
    echo curl_status($curl);
    echo curl_body($curl);
} else {
    echo curl_error($curl);
}

curl_close($curl);
```

Fonctions : `curl_init`, `curl_set_method`, `curl_set_body`,
`curl_set_header`, `curl_perform`, `curl_status`, `curl_body`, `curl_error`,
`curl_close`. Méthodes `GET`, `POST` et méthodes personnalisées. Liaison :
`pkg-config libcurl`.

#### libssh2

```php
$ssh = ssh2_connect('example.org', 22);

if ($ssh === 0) {
    echo ssh2_error(0);
} else {
    if (ssh2_auth_password($ssh, 'demo', 'secret')) {
        echo ssh2_exec($ssh, 'uname -a');
        echo ssh2_exit_status($ssh);
    } else {
        echo ssh2_error($ssh);
    }

    ssh2_disconnect($ssh);
}
```

Fonctions : `ssh2_connect`, `ssh2_auth_password`, `ssh2_exec`,
`ssh2_exit_status`, `ssh2_error`, `ssh2_disconnect`. Liaison :
`pkg-config libssh2`.

L’architecture `Cyonima\Compiler\Native\NativeModule` reste extensible : un
module déclare ses signatures, ses includes, son code C et ses options de
liaison.

Exemples complets : [`examples/native-sqlite.php`](../examples/native-sqlite.php),
[`examples/native-curl.php`](../examples/native-curl.php),
[`examples/native-ssh.php`](../examples/native-ssh.php).

### Packaging direct

Le compilateur peut produire directement une application autonome :

```bash
# AppImage native
bin/cyonima-compile --project=./mon-projet \
  --php=src/main.php --package=appimage

# Flatpak natif
bin/cyonima-compile --project=./mon-projet \
  --php=src/main.php --package=flatpak
```

- métadonnées lues dans `.cyonima/project.json` (`name`, `appId`, `version`) ;
- sortie `dist/<slug>-<version>-x86_64.AppImage` ou `.flatpak` ;
- `--output=PATH` remplace le chemin du paquet ;
- l’AppImage embarque le binaire, ses bibliothèques non système et GTK4/Adw
  lorsqu’il en dépend, avec schémas GSettings, loaders GdkPixbuf et icônes ;
- le Flatpak utilise `org.gnome.Platform//49` et embarque les bibliothèques
  absentes du runtime, comme `libssh2` ;
- aucun interpréteur PHP n’est embarqué : le binaire est déjà natif ;
- scripts : `packaging/appimage/build-native-project.sh` et
  `packaging/flatpak/build-native-project-flatpak.sh`.

Vérifications effectuées :

```text
hello native
native package
packaged
native flatpak
clicked
```

Les deux formats ont aussi été validés avec une application GTK4 native.

### Limites explicites

Les constructions suivantes sont refusées avec un message et un numéro de
ligne :

- type `mixed` ; éléments de tableau `array`, `callable` ou `enum` hétérogènes ;
- `ArrayObject` et `ArrayAccess` (mixed dynamique requis) ; les bibliothèques
  qui en dépendent (PDO générique, Doctrine, Twig, PhpSpreadsheet) restent
  exécutées par l’interpréteur PHP, pas par le profil compilé ;
- héritage multiple de classes (la visibilité des propriétés et des méthodes
  est contrôlée) ;
- méthodes statiques abstraites ou d’interface ;
- `json_encode` d’objets/closures et `json_decode` non typé ;
- appel explicite à `__construct` hors `parent::`, contravariance des
  paramètres ;
- capture de `$this`, closures `static`, paramètres `&$x` des closures ;
- closures en paramètres, retours, propriétés ou éléments de tableau,
  invocation immédiate `(function () {})()` ;
- `eval`, réflexion, autoload ;
- retours par référence et `foreach ($a as &$v)` ;
- `break` dans un `try`/`catch` avec `finally` ;
- générateurs, fibres.

Les tableaux indexés sont **homogènes** (`int`, `float`, `bool`, `string` ou
une classe/interface). Les tables associatives utilisent des clés `string` ou
`int` homogènes et des valeurs homogènes. Une affectation de tableau ou de table
associative crée une copie, comme en PHP pour les affectations par valeur.

Un tableau vide `[]` est raffiné par le contexte lorsqu’il est affecté à une
variable annotée, passé à un paramètre typé ou retourné par une fonction
typée. Sinon, il doit être raffiné par un premier ajout indexé (`$a[] =`) ou
une première clé (`$a['clé'] =`) avant tout autre usage : sa nature (indexée
ou associative) et son type de valeur doivent être connus à la compilation.

### Tableaux en signatures

Le code source reste du PHP valide : le type PHP est `array`, et le type des
éléments est précisé par une annotation PHPDoc.

```php
/**
 * @param array<int> $values
 */
function total(array $values): int {
    $sum = 0;
    foreach ($values as $value) {
        $sum = $sum + $value;
    }
    return $sum;
}

/**
 * @param array<string,int> $table
 */
function lookup(array $table, string $key): int {
    return $table[$key];
}

/**
 * @return array<int>
 */
function build(): array {
    return [1, 2, 3];
}
```

```php
class Bag {
    /** @var array<int> */
    public array $items;
}
```

`T` peut aussi être une classe ou une interface :

```php
class User {
    public string $name;
}

/**
 * @param array<User> $users
 * @return array<string,User>
 */
function indexByName(array $users): array {
    $table = [];

    foreach ($users as $user) {
        $table[$user->name] = $user;
    }

    return $table;
}
```

- `array<T>` : tableau indexé homogène (`T` scalaire, classe ou interface) ;
- `array<string,T>` : table associative `string => T` ;
- `array<int,T>` : table associative `int => T` ;
- indexation et ajout directs sur une propriété tableau :
  `$this->items[$i]`, `$this->items[] = $v`, `$this->map[$key] = $v` ;
- indexation et ajout chaînés : `$matrix[0][1]`, `$matrix[0][1] = 9`,
  `$table['a'][] = 5`, y compris sur une propriété tableau ou une table de
  listes ; la copie reste déclenchée lors d’une affectation à une variable,
  un paramètre ou un retour ;
- éléments nullables : `array<?int>`, `array<?string>`, `array<?User>`,
  `array<string,?int>` ; `[1, null]` infère `array<?int>` et
  `$x = [1]; $x[] = null;` élargit la variable à `array<?int>` ; les scalaires
  nullables sont stockés comme `null`/valeur dans les `CyValue` existantes ;
- annotations acceptées : `@param`, `@return`, `@var` ;
- l’annotation est obligatoire dans une signature : `array` seul est refusé ;
- une annotation ne raffine que le type PHP `array` ;
- affectation, passage en argument et retour créent une **copie** : une
  mutation dans la fonction ne modifie pas le tableau de l’appelant ;
- une propriété tableau est initialisée à un tableau vide par `new` ;
- les collections d’objets sont marquées par le GC, y compris dans les
  propriétés, propriétés statiques et closures ;
- `array<Enfant>` est assignable à `array<Parent>` ou `array<Interface>` ;
- les tableaux de tableaux restent refusés, ainsi que les éléments
  `callable` et les annotations dans les closures et les callables.

Un exemple complet est fourni dans
[`examples/native-object-collections.php`](../examples/native-object-collections.php).

### Types nullables

Les types représentés par un pointeur peuvent être nullables :

```php
function find(bool $present): ?User {
    if (!$present) {
        return null;
    }

    return new User('alice');
}

function greet(?string $name): string {
    if ($name === null) {
        return 'nobody';
    }

    return 'hello ' . $name;
}
```

- supportés : `?string`, `?int`, `?float`, `?bool`, `?array<T>`,
  `?array<string,T>`, `?array<int,T>`, `?Classe`, `?Interface`, `?callable(signature)` ;
- utilisables en paramètres, retours, propriétés instance/statiques et
  captures de closures ;
- `null` est assignable/retournable/passable vers un type nullable ;
- comparaisons `=== null`, `!== null`, `== null`, `!= null` ;
- comparaison de chaîne nullable avec une chaîne (`===`, `!==`, `==`, `!=`)
  avec contrôle de null ;
- concaténation et `echo` d’une chaîne nullable : `null` devient vide ;
- `?int`, `?float` et `?bool` sont représentés par
  `CyOptInt`/`CyOptFloat`/`CyOptBool` (`has` + valeur) ; `echo`, `strval`,
  `intval`, `floatval`, `json_encode` et la concaténation traitent l’absence
  comme vide, `0` ou `null` selon le contexte ;
- l’arithmétique et l’extraction implicite vers le type non nullable sont
  refusées : tester `=== null` puis convertir avec `intval`/`floatval`/`strval` ;
- `??` (coalescence) : `$x ?? défaut` renvoie la valeur non nulle de `$x` ou
  l’alternative ; le type résultat est le type interne du nullable (ou le type
  compatible de l’alternative), et l’alternative n’est pas évaluée quand `$x`
  est présent ; chaînage associatif à droite ;
- retour covariant : `Dog` → `?Animal`, `?Dog` → `?Animal` ;
- une valeur non nullable ne peut pas être affectée à un nullable sans
  contrôle ; un nullable ne peut pas être affecté à un non-nullable ;
- l’accès à une propriété, l’appel de méthode ou l’invocation d’une closure
  nullable compile avec une **garde runtime** : si la valeur est `null`, une
  exception `string` est levée et peut être capturée ;
- `?->` (nullsafe) court-circuite l’accès ou l’appel : si l’objet est `null`,
  l’expression vaut `null` sans lever d’exception et les arguments ne sont pas
  évalués ; le court-circuit se propage aux maillons suivants
  (`$a?->b->c`, `$a?->b()->c`) ; le résultat devient nullable ; une affectation
  via `?->` est refusée ;
- les propriétés nullables sont initialisées à `NULL`, comme les variables
  locales et les racines GC.

Limites actuelles :

- `array<?T>` (éléments nullables d’un type scalaire, chaîne, classe ou
  interface) et `array<string,?T>` ; les éléments absents sont stockés comme
  `null` dans le `CyValue` du tableau/table ;
- un tableau nullable doit être testé (`=== null`) avant `count`, `foreach` ou
  indexation directe ;
- une variable locale doit provenir d’une expression nullable typée : on ne
  peut pas encore écrire `$x = null` puis l’affecter plus tard sans type
  préalable.

Un exemple complet est fourni dans
[`examples/native-nullable.php`](../examples/native-nullable.php).

### Constantes

```php
namespace Lib;

const RATE = 3;
const NAME = 'lib';

namespace App;

use const Lib\RATE;
use const Lib\NAME as LIB_NAME;
use const Lib\{OTHER};

const BASE = 5;
const CHAIN = BASE;
const NEGATIVE = -4;

echo RATE, ' ', LIB_NAME, "\n";
```

- déclarations `const NOM = valeur;` au niveau global ou dans un namespace,
  y compris plusieurs par ligne (`const A = 1, B = 2;`) ;
- valeurs littérales `int`, `float`, `bool`, `string`, `null`, négation
  unaire et référence à une constante déjà déclarée **dans le même fichier** ;
- expressions constantes calculées : `+ - * / %`, concaténation `.`,
  comparaisons, `===`/`!==`, `==`/`!=`, `&&`, `\|\|`, `!`, parenthèses ;
- constantes de classe référencées dans une autre constante de la même
  classe via `self::`, `static::` ou `Classe::` ;
- `use const`, alias `as` et groupes `use const A\{B, C as D}` ;
- un nom non qualifié cherche d’abord le namespace courant puis la constante
  globale (même règle que PHP) ;
- les constantes sont résolues à la compilation et substituées par leur
  valeur, y compris entre fichiers du projet ;
- une constante inconnue, dupliquée ou une valeur non littérale produit une
  erreur de compilation explicite.

Limites actuelles :

- une déclaration ne peut référencer qu’une constante déjà connue du même
  fichier (les constantes globales d’autres fichiers ne sont pas résolues
  dans une expression constante) ;

### Namespaces et multi-fichiers

```php
<?php
namespace App\Models;

use App\Contracts\Named;

class User implements Named {
    public function name(): string {
        return 'alice';
    }
}
```

- une seule déclaration `namespace` par fichier, avant les `use` et les
  déclarations ;
- `use App\Models\User;`, `use App\Models\User as Member;` ;
- noms qualifiés `App\Models\User`, noms absolus `\App\Models\User` ;
- résolution relative au namespace courant et aux imports ;
- un nom de fonction non qualifié essaie d’abord le namespace courant, puis
  le global (`strlen`, fonctions natives, modules) ;
- `\strlen()` force la fonction globale ; une fonction locale peut masquer un
  builtin ;
- `self`, `parent`, `static` restent réservés ;
- les classes de la façade UI sont globales : `use Application;`,
  `use Window;`, `use Box;`, etc. ;
- les noms C encodent le namespace : `App\Models\User` →
  `CyObj_App__Models__User`.

#### Compilation multi-fichiers

```json
// .cyonima/compiler.json
{
  "autoload": true,
  "sources": ["src/Contracts", "src/Models", "src/Services"]
}
```

```bash
bin/cyonima-compile --project=./mon-projet \
  --php=src/main.php --emit=elf

# ou explicitement
bin/cyonima-compile --project=./mon-projet \
  --php=src/main.php --sources=src/Models --sources=src/Services --emit=elf
```

- les entrées de `sources` peuvent être des fichiers ou des dossiers ;
- les dossiers sont scannés récursivement (`*.php`), en ignorant `vendor`,
  `dist`, `build`, `.git`, `.cyonima`, `node_modules` ;
- le fichier d’entrée est toujours compilé ; il peut aussi être listé ;
- les fichiers non-entry doivent contenir **uniquement des déclarations** ;
  du code exécutable non-entry est refusé ;
- les déclarations de tous les fichiers sont fusionnées avant l’analyse ;
- les doublons de classes/fonctions/interfaces/constantes sont refusés ;
- `"autoload": true` ajoute les chemins `autoload.psr-4`,
  `autoload-dev.psr-4` et `autoload.classmap` de `composer.json` (relatifs à
  la racine du projet) ; l’autoload est **statique** : les fichiers sont
  découverts et fusionnés à la compilation, sans `vendor/autoload.php` ;
- l’autoload est opt-in pour ne pas aspirer les sources d’un projet hôte ;
  `vendor` n’est jamais scanné ;
- il n’y a pas d’autoload à l’exécution : la découverte est statique à la
  compilation ;
- `require`, `require_once`, `include` et `include_once` acceptent un chemin
  littéral ; le fichier est ajouté aux sources à la compilation et doit
  contenir uniquement des déclarations. Les includes sont résolus
  récursivement et relativement au fichier courant.

Limites actuelles :

- plusieurs namespaces par fichier, sous forme `namespace X;` ou
  `namespace X { ... }`, y compris `namespace { ... }` global ; un namespace
  imbriqué est refusé ;
- `use function`, `use const` et `use` groupé (`use A\{B, C as D}`)
  supportés ;
- pas de `vendor/autoload.php` ; l’autoload Composer est statique et opt-in
  (`autoload: true`) ;
- les gestionnaires UI passés sous forme de chaîne ne sont pas résolus dans
  un namespace ; préférer les closures.

Un exemple complet est fourni dans
[`examples/native-namespaces/`](../examples/native-namespaces).

### JSON natif

L’encodage est dispatché à la compilation selon le type statique :

```php
echo json_encode(42);                       // 42
echo json_encode("a\"b");                   // "a\"b"
echo json_encode([1, 2, 3]);                // [1,2,3]
echo json_encode(["a" => 1, "b" => 2]);     // {"a":1,"b":2}
echo json_encode(null);                     // null
```

Le décodage est typé, car le compilateur n’a pas de type `mixed` :

```php
$n = json_decode_int('42');
$f = json_decode_float('2.5');
$b = json_decode_bool('true');
$s = json_decode_string('"hello"');

$list = json_decode_array_int('[1, 2, 3]');
$table = json_decode_map_string('{"a": "x"}');
$matrix = json_decode_array_array_int('[[1, 2], [3, 4]]');
$rows = json_decode_map_array_string('{"a": ["x", "y"]}');
```

Fonctions :

```text
json_encode
json_decode_int / float / bool / string
json_decode_array_int / float / bool / string
json_decode_map_int / float / bool / string
json_decode_array_array_int / float / bool / string
json_decode_map_array_int / float / bool / string
```

- `json_encode` accepte scalaires, `?string`, `?int`, `?float`, `?bool`,
  tableaux/tables de scalaires, **tableaux/tables d’éléments nullables**,
  **tableaux de tableaux et tables de tableaux**, tableau vide et `null` ;
- les chaînes sont échappées (`\"`, `\\`, `\n`, `\t`, Unicode) ;
- le décodage supporte les échappements JSON et `\uXXXX` (y compris les
  paires de substitution) ;
- un JSON invalide ou un type inattendu lève une exception `string` ;
- tableaux/tables vides décodés en conteneurs vides ;
- les valeurs texte décodées sont copiées dans le tas managé.

Limites actuelles :

- `json_encode` refuse les objets et closures ; le décodage reste limité aux
  scalaires, tableaux, tables et à **deux niveaux** (liste de listes, table de
  listes) ;
- pas de `json_decode` non typé ni de `mixed` ;
- les scalaires nullables sont encodés (`null` si absent) mais le décodage
  reste typé vers des types non nullables.

Un exemple complet est fourni dans
[`examples/native-json.php`](../examples/native-json.php).

### Console native

Une mini-console inspirée de Symfony Console est injectée dès qu’un programme
référence `Cyonima\Console` :

```php
namespace App;

use Cyonima\Console\Application;
use Cyonima\Console\Command;
use Cyonima\Console\Input;
use Cyonima\Console\Output;

final class GreetCommand extends Command {
    protected function configure(): void {
        $this->setName('greet');
        $this->setDescription('Salue une personne');
        $this->addArgument('name', true, 'Nom à saluer');
        $this->addOption('shout', 's', false, 'Exclamation');
    }

    public function run(Input $input, Output $output): int {
        $name = $input->argument('name', 'world');
        $message = 'Hello ' . $name;

        if ($input->hasOption('shout')) {
            $message = $message . '!';
        }

        $output->writeln($message);

        return 0;
    }
}

$app = new Application('cyonima-demo', '1.0.0');
$app->add(new GreetCommand());

return $app->run(cli_args());
```

- `cli_args()` retourne `array<string>` (nom du programme inclus) ;
- `Command::configure()` déclare nom, description, arguments et options ;
- arguments positionnels, options longues/courtes, options à valeur ;
- `Input::argument`, `Input::option`, `Input::hasOption` ;
- `Output::write`, `writeln`, `error` (`stderr_write`) ;
- commandes intégrées : aucune commande, `list`, `help <commande>`, `--help`,
  `--version` ;
- erreurs d’argument/option/commande → message sur `stderr`, code `1` ;
- les exceptions objets des commandes sont capturées et affichées ;
- code de sortie du binaire = valeur retournée par `run()`.

Nouvelles primitives utiles :

```text
str_starts_with, str_contains, strpos, substr, substr_len,
explode, implode, stderr_write, cli_args
```

Limites actuelles :

- options au format `--name value` ou `-s`, pas `--name=value` ;
- pas de sous-commandes, pas d’interaction, pas de couleurs ANSI ;
- les valeurs par défaut d’arguments sont passées explicitement à
  `argument()`/`option()`.

Un exemple complet est fourni dans
[`examples/native-console.php`](../examples/native-console.php).

### Base de données native

`Cyonima\Database` encapsule SQLite et injecte automatiquement le module natif
`sqlite` :

```php
use Cyonima\Database\Connection;
use Cyonima\Database\Migration;
use Cyonima\Database\Migrator;
use Cyonima\Database\Repository;

final class CreateUsers extends Migration {
    public function version(): int {
        return 1;
    }

    public function up(Connection $connection): void {
        $connection->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
    }
}

final class UserRepository extends Repository {
    public function __construct(Connection $connection) {
        parent::__construct($connection, 'users');
    }

    public function create(string $name): User {
        $this->execute(
            'INSERT INTO users (name) VALUES (' . $this->connection->quote($name) . ')'
        );

        return new User($this->lastId(), $name);
    }

    public function find(int $id): ?User {
        $row = $this->row('SELECT id, name FROM users WHERE id = ' . strval($id));

        if (count($row) === 0) {
            return null;
        }

        return new User(intval($row['id']), $row['name']);
    }
}

$db = new Connection(':memory:');
$migrator = new Migrator($db);
$migrator->add(new CreateUsers());
echo $migrator->run();
```

`Connection` :

```text
exec, queryInt, queryFloat, queryBool, queryString, row, columnInt
quote, lastInsertId, changes, error
begin, commit, rollback, transaction(callable), prepare(sql), close
```

### Requêtes préparées

```php
$insert = $db->prepare(
    'INSERT INTO users (name, score) VALUES (?, ?)'
);
$insert->bindString(1, "O'Reilly");
$insert->bindInt(2, 42);
$insert->execute();
$insert->finalize();

$select = $db->prepare('SELECT * FROM users WHERE id = ?');
$select->bindInt(1, 1);

if ($select->step() === 1) {
    $name = $select->columnString(1);
    $row = $select->row();
}

$select->finalize();
```

`Statement` :

```text
bindInt, bindFloat, bindString, bindBool, bindNull
step() → 1 ligne, 0 terminé, -1 erreur
execute() → bool
reset(), finalize()
columnInt, columnFloat, columnString, columnBool
row() → array<string,string>
error()
```

Les index de bind sont 1-based. `Connection::prepare()` lève une
`RuntimeException` si la requête est invalide. `finalize()` est explicite ; un
statement non finalisé reste ouvert jusqu’à la fin du processus.

`Repository` :

```text
tableName, count, exists(id), delete(id), row, execute, lastId, changes, store
```

`Migrator` :

- crée `cyonima_migrations (version INTEGER PRIMARY KEY, applied_at TEXT)` ;
- exécute chaque migration une seule fois ;
- transaction par migration ;
- rollback et propagation si `up()` échoue ;
- retourne le nombre de migrations appliquées.

Nouvelles fonctions du module SQLite :

```text
sqlite_query_row_string          → array<string,string>
sqlite_query_column_int          → array<int>
sqlite_quote                     → échappement SQL (%Q)
sqlite_prepare, sqlite_step, sqlite_reset, sqlite_finalize
sqlite_bind_int/float/string/bool/null
sqlite_column_int/float/string/bool
sqlite_statement_row_string, sqlite_statement_error
```

Limites actuelles :

- helpers `exists`/`delete` supposent une clé primaire entière `id` ;
- les helpers ORM utilisent encore `quote()` plutôt que les statements
  préparés ;
- les row maps sont des `array<string,string>` (caster avec `intval`,
  `floatval`, etc.) ;
- pas de jointures typées ni de migrations descendantes.

Un exemple complet est fourni dans
[`examples/native-database.php`](../examples/native-database.php) et
[`examples/native-prepared.php`](../examples/native-prepared.php).

### ORM léger

`Cyonima\Database` fournit une couche « data mapper » explicite : aucune
réflexion, le mapping est écrit dans l’entité.

```php
use Cyonima\Database\Entity;

final class Todo extends Entity
{
    public string $title;
    public bool $done;

    public function __construct(string $title, bool $done)
    {
        parent::__construct();
        $this->title = $title;
        $this->done = $done;
    }

    public function table(): string
    {
        return 'todos';
    }

    /** @return array<string,string> */
    public function values(): array
    {
        $values = [];
        $values['title'] = $this->title;

        if ($this->done) {
            $values['done'] = '1';
        } else {
            $values['done'] = '0';
        }

        return $values;
    }

    /** @param array<string,string> $row */
    public function hydrate(array $row): void
    {
        $this->id = intval($row['id']);
        $this->title = $row['title'];
        $this->done = $row['done'] === '1';
    }
}
```

`Entity` :

```text
id (int, 0 = non persisté)
isNew(), assignId(id)
table(), values(), hydrate(row)
save(connection) → id
delete(connection) → bool
```

`save()` insère quand `id === 0`, sinon met à jour. `delete()` repasse `id` à
0. Le repository typé reste explicite :

```php
final class TodoRepository extends Repository
{
    public function __construct(Connection $connection)
    {
        parent::__construct($connection, 'todos');
    }

    public function findOrFail(int $id): Todo
    {
        $row = $this->store()->find($id);

        if (count($row) === 0) {
            throw new RuntimeException('todo introuvable : ' . strval($id));
        }

        $todo = new Todo('', false);
        $todo->hydrate($row);

        return $todo;
    }

    /** @return array<Todo> */
    public function all(): array
    {
        $todos = [];
        $ids = $this->store()->ids();

        foreach ($ids as $id) {
            $row = $this->store()->find($id);

            if (count($row) > 0) {
                $todo = new Todo('', false);
                $todo->hydrate($row);
                $todos[] = $todo;
            }
        }

        return $todos;
    }
}
```

`Table`, accessible via `Repository::store()` :

```text
insert(array<string,string>) → id
update(id, array<string,string>) → bool
find(id) / findWhere(column, value) → array<string,string>
findMany(array<int>) → Statement
whereIn(column, array<int>) → Statement
delete(id), exists(id), count(), ids() → array<int>
belongsTo(table, id) → BelongsTo
hasMany(table, foreignKey, id) → HasMany
query() → QueryBuilder
```

Relations explicites :

```php
$owner = $todos->belongsTo('users', $todo->userId);
$row = $owner->row();

if ($owner->exists()) {
    $user = new User('');
    $user->hydrate($row);
}

$relation = $users->hasMany('todos', 'user_id', $user->id);
echo $relation->count();
$ids = $relation->ids();
```

- `BelongsTo` expose `row()`, `exists()`, `id()` ;
- `HasMany` expose `ids()`, `count()`, `exists()`, `statement()` ;
- les identifiants de table et de clé étrangère sont validés ;
- l’hydratation des objets reste explicite.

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

$statement = $users->hasMany('todos', 'user_id', $user->id)->statement();

while ($statement->step() === 1) {
    $row = $statement->row();
    // hydratation
}

$statement->finalize();
```

`findMany()` et `whereIn()` exécutent une seule requête préparée pour N
identifiants, au lieu de N appels à `find()`. Le statement est à finaliser.

Query builder typé :

```php
$statement = $users->query()
    ->whereString('name', 'LIKE', 'A%')
    ->orderBy('id', false)
    ->limit(10)
    ->offset(0)
    ->get();

while ($statement->step() === 1) {
    $row = $statement->row();
}

$statement->finalize();

$count = $users->query()->whereBool('active', '=', true)->count();

$statement = $users->query()
    ->join('tasks', 'tasks.user_id', 'users.id')
    ->selectAs('users.name', 'user_name')
    ->selectAs('tasks.title', 'task_title')
    ->orderBy('users.id', false)
    ->get();
```

Méthodes :

```text
select(array<string>)
selectAs(column, alias)
join(table, left, right)
leftJoin(table, left, right)
whereString(column, operator, value)
whereInt / whereFloat / whereBool
whereNull(column) / whereNotNull(column)
orderBy(column, descending)
limit(n) / offset(n)
get() → Statement
count() / exists()
```

Opérateurs autorisés : `=`, `!=`, `<`, `<=`, `>`, `>=`, `LIKE`.
Les colonnes et références (`users.name`, `tasks.user_id`) sont validées, les
valeurs liées par requête préparée. Les alias évitent les collisions de noms
dans les row maps.

Transactions :

```php
$db->transaction(function () use ($todos): void {
    $todos->save(new Todo('Nouvelle tâche', false));
});
```

`transaction()` exécute `BEGIN`, `COMMIT`, et `ROLLBACK` avec propagation de
l’exception.

Les noms de tables et de colonnes passés à `Table` sont validés : espaces,
quotes, `;`, `--`, parenthèses, virgules, `*` et `=` sont refusés.

Limites de l’ORM :

- mapping et hydratation écrits à la main, sans réflexion ;
- clé primaire entière `id` et `lastInsertId()` (rowid SQLite) ;
- relations explicites `BelongsTo` / `HasMany`, sans lazy loading, identity
  map ni cascade ;
- eager loading simple via `findMany` / `whereIn` / `HasMany::statement`, mais
  pas de graphe d’objets automatique ;
- les helpers ORM utilisent des requêtes préparées pour les valeurs ;
- query builder : `SELECT` avec jointures `INNER`/`LEFT`, mais pas d’agrégats
  personnalisés, de `GROUP BY`/`HAVING` ni de sous-requêtes ;
- pas de timestamps automatiques, de soft delete ni de transactions imbriquées.

Un exemple complet est fourni dans
[`examples/native-orm.php`](../examples/native-orm.php) et
[`examples/native-relations.php`](../examples/native-relations.php) et
[`examples/native-eager.php`](../examples/native-eager.php).

### Validation typée

```php
use Cyonima\Validation\Email;
use Cyonima\Validation\MinLength;
use Cyonima\Validation\Required;
use Cyonima\Validation\ValidationException;
use Cyonima\Validation\Validator;

$validator = new Validator();
$validator->add('name', new Required());
$validator->add('name', new MinLength(3));
$validator->add('email', new Email());

$errors = $validator->validate([
    'name' => 'Al',
    'email' => 'bad',
]);

foreach ($errors as $field => $message) {
    echo $field, ': ', $message, "\n";
}
```

Règles fournies :

```text
Required, MinLength, MaxLength, Email
Integer, Numeric, MinValue, MaxValue, In
```

- `Validator::add(string $field, Rule $rule)` ;
- `Validator::validate(array<string,string>): array<string,string>` ;
- une seule erreur par champ (la première règle en échec) ;
- `Validator::validateOrFail()` lève `ValidationException` ;
- `ValidationException::getErrors()` retourne la table des erreurs ;
- `ValidationException::getMessage()` retourne un résumé `; `.

Helpers ajoutés :

```text
trim, is_numeric, is_integer
```

Limites actuelles :

- validation de chaînes uniquement (`array<string,string>`) ;
- pas de validation d’objets, de tableaux imbriqués ni de messages
  personnalisés par règle ;
- pas de regex ; `Email` est une vérification simple `@` + `.`.

Un exemple complet est fourni dans
[`examples/native-validation.php`](../examples/native-validation.php).

### Calculs financiers natifs

`Cyonima\Math\Finance` fournit les fonctions des tableurs, sans dépendance
externe :

```php
use Cyonima\Math\Finance;

$rate = 0.035 / 12.0;
$months = 360;
$loan = 265000.0;

$payment = Finance::pmt($rate, $months, $loan);
echo $payment;                                  // -1189.97
echo Finance::totalInterest($rate, $months, $loan);
echo Finance::ipmt($rate, 1, $months, $loan);
echo Finance::ppmt($rate, 1, $months, $loan);

$flows = [-1000.0, 300.0, 400.0, 500.0];
echo Finance::npv(0.10, $flows);
echo Finance::irr($flows);
echo Finance::mirr($flows, 0.05, 0.10);

$days = [0.0, 180.0, 365.0, 730.0];
echo Finance::xnpv(0.10, $flows, $days);
echo Finance::xirr($flows, $days);
```

Fonctions disponibles :

```text
pmt, pmtFull, fv, fvFull, pv, pvFull, nper, nperFull,
ipmt, ipmtFull, ppmt, ppmtFull, npv, irr, irrWithGuess,
mirr, xnpv, xirr, xirrWithGuess, rate, rateFull,
compound, effectiveRate, nominalRate, totalPayment, totalInterest
```

Les variantes `Full` prennent la valeur future et le mode début/fin de
période. Le sous-ensemble ne supportant pas les paramètres par défaut, les
variantes simples existent pour les cas courants.

Le module natif `math` ajoute `pow`, `sqrt`, `sin`, `cos`, `tan`, `atan2`,
`deg_to_rad`, `rad_to_deg`, `log`, `log10`, `exp`, `floor`,
`ceil`, `round`, `round_to`, `fmod`, `intdiv`, `fmin`, `fmax`, `is_nan` et
`math_pi`. Il est activé automatiquement dès qu’une de ces fonctions est
appelée.

Limites : les calculs utilisent des `float` ; pour des montants exacts,
utiliser des centimes entiers ou une couche décimale dédiée. Les tableaux de
flux sont typés `array<float>` : écrivez `-1000.0` plutôt que `-1000`.
`IRR` et `XIRR` recherchent une racine réelle et lèvent une exception si
aucune n’est trouvée.

Un exemple complet est fourni dans
[`examples/native-finance.php`](../examples/native-finance.php).

### Montants exacts : Decimal et Money

Les calculs monétaires ne doivent pas utiliser `float`. `Decimal` stocke une
valeur exacte sous la forme `units / 10^scale` avec des entiers 64 bits :

```php
use Cyonima\Math\Decimal;

$price = Decimal::fromString('19.99');
$quantity = Decimal::fromInt(3);
$total = $price->multiply($quantity);

echo $total->toString();          // 59.97
echo $total->round(2)->toString();
echo Decimal::fromInt(10)->divide(Decimal::fromInt(3), 4)->toString(); // 3.3333
```

`Money` ajoute une devise et une échelle :

```php
use Cyonima\Math\Decimal;
use Cyonima\Math\Money;

$unit = Money::of('19.99', 'EUR', 2);
$total = $unit->multiply(Decimal::fromInt(3), 2);
echo $total->format();            // 59.97 EUR

$shares = Money::of('100.00', 'EUR', 2)->allocate([2, 1, 1]);
foreach ($shares as $share) {
    echo $share->format(), "\n";  // 50.00, 25.00, 25.00 EUR
}
```

API principale :

```text
Decimal : fromString, fromInt, zero, add, subtract, multiply,
          divide, negate, abs, round, compare, equals, toString, toFloat
Money   : of, fromMinor, amount, add, subtract, multiply, percentage,
          allocate, compare, equals, format
```

Règles :

- arrondi demi-supérieur (hors de zéro) ;
- `Money::add()`/`subtract()` exigent la même devise ;
- l’échelle est explicite (`2` pour EUR/USD, `0` pour JPY, `3` pour certains
  barèmes) ; aucune table de devises n’est embarquée ;
- `Decimal::fromString()` refuse la notation scientifique, les séparateurs de
  milliers et les caractères non numériques ;
- les unités sont des entiers 64 bits : les dépassements lèvent une exception
  explicite. Pour une précision arbitraire, GMP ou libmpdec pourront remplacer
  le stockage interne sans changer l’API.

Un exemple complet est fourni dans
[`examples/native-decimal.php`](../examples/native-decimal.php).

### Dates financières

`FinancialDate` manipule des dates civiles pures, sans fuseau ni locale :

```php
use Cyonima\Math\FinancialDate;
use Cyonima\Math\Schedule;

$start = FinancialDate::fromString('2024-01-31');

echo $start->addDays(1)->toString();      // 2024-02-01
echo $start->addMonths(1)->toString();    // 2024-02-29 (jour borné)
echo $start->dayOfWeek();                 // 3 (mercredi, 1 = lundi)
echo $start->daysBetween(FinancialDate::fromString('2024-03-31'));

foreach (Schedule::monthly($start, 3) as $date) {
    echo $date->toString(), "\n";
}
```

`BusinessCalendar` ajoute les jours fériés et les jours ouvrés :

```php
use Cyonima\Math\BusinessCalendar;
use Cyonima\Math\FinancialDate;

$calendar = new BusinessCalendar([
    FinancialDate::fromString('2024-05-01'),
]);

$calendar->addBusinessDays(FinancialDate::fromString('2024-04-30'), 1);
$calendar->businessDaysBetween(
    FinancialDate::fromString('2024-05-01'),
    FinancialDate::fromString('2024-06-01')
);
```

`DayCount` fournit les bases de décompte :

```php
use Cyonima\Math\DayCount;

DayCount::thirty360US($start, $end);
DayCount::thirty360European($start, $end);
DayCount::actual365($start, $end);
DayCount::actual360($start, $end);
DayCount::yearFraction('ACT/365', $start, $end);
```

Bases acceptées : `30/360`, `30E/360`, `ACT/365`, `ACT/360`.

`Schedule::loan()` construit un échéancier avec `Money` et `Decimal` :

```php
$payments = Schedule::loan(
    FinancialDate::fromString('2024-01-31'),
    12,
    1,
    Money::of('88.85', 'EUR', 2),
    Money::of('1000.00', 'EUR', 2),
    Decimal::fromString('0.01')
);

foreach ($payments as $entry) {
    echo $entry->date()->toString(), ' ',
        $entry->interest()->format(), ' ',
        $entry->principal()->format(), ' ',
        $entry->balance()->format(), "\n";
}
```

Conventions :

- dates ISO `YYYY-MM-DD`, années 1 à 9999 ;
- semaine ISO : `1` = lundi, `7` = dimanche ;
- jours ouvrés = lundi-vendredi hors fériés fournis ; aucun calendrier de
  fériés n’est embarqué ;
- `addMonths()` borne le jour au dernier jour du mois cible ;
- `30/360` américain et `30E/360` européen sont les variantes simples ;
- l’échéancier s’arrête si le solde est remboursé avant la dernière période ;
- la dernière échéance est ajustée pour solder exactement le capital.

Limites : pas de fuseau horaire, pas de conventions `ACT/ACT` ISDA ni de
calendriers boursiers, pas de règle de fin de mois avancée pour `30/360`.

Un exemple complet est fourni dans
[`examples/native-dates.php`](../examples/native-dates.php).

### Indicateurs techniques : TA-Lib

Le module `talib` expose une sélection d’indicateurs TA-Lib, avec des entrées
`array<float>` et des sorties `array<float>` :

```php
$sma = ta_sma($close, 5);
$ema = ta_ema($close, 5);
$rsi = ta_rsi($close, 14);
$macd = ta_macd($close, 12, 26, 9);
$signal = ta_macd_signal($close, 12, 26, 9);
$hist = ta_macd_hist($close, 12, 26, 9);
$upper = ta_bbands_upper($close, 5, 2.0);
$middle = ta_bbands_middle($close, 5, 2.0);
$lower = ta_bbands_lower($close, 5, 2.0);
$atr = ta_atr($high, $low, $close, 14);
$k = ta_stoch_k($high, $low, $close, 5, 3, 3);
$d = ta_stoch_d($high, $low, $close, 5, 3, 3);
$obv = ta_obv($close, $volume);
```

Les sorties ne contiennent que les valeurs valides : les `lookback` premières
valeurs sont omises. Les fonctions de réalignement sont :

```text
ta_sma_lookback, ta_ema_lookback, ta_rsi_lookback, ta_macd_lookback,
ta_bbands_lookback, ta_atr_lookback, ta_stoch_lookback, ta_obv_lookback
```

Exemple :

```php
$sma = ta_sma($close, 5);
$offset = ta_sma_lookback(5);
// $sma[$i] correspond à $close[$i + $offset]
```

TA-Lib est détecté via `pkg-config ta-lib` et lié avec `-lta-lib`. En Flatpak,
`libta-lib.so.1` est déclarée dans `flatpakLibraries()` pour être embarquée
dans les projets natifs. Ubuntu ne fournit pas de paquet TA-Lib : compiler la
version 0.4.0 depuis les sources officielles, par exemple
`./configure --prefix=/usr/local && make && sudo make install` avec
`PKG_CONFIG_PATH=/usr/local/lib/pkgconfig`. La CI GitHub le fait avant les
tests.

Limites : seuls SMA, EMA, RSI, MACD, Bollinger, ATR, Stochastic et OBV sont
exposés pour l’instant ; les sorties multiples sont obtenues par des fonctions
séparées qui recalculent l’indicateur.

Un exemple complet est fourni dans
[`examples/native-talib.php`](../examples/native-talib.php).

### Ops — gestion système distante

Le prélude `Cyonima\Ops` porte la partie système de la bibliothèque
`Cyonima.ops.php.lib` en natif. Les classes `Network`, cloud, Docker,
Kubernetes, bases de données et serveurs web ne sont pas incluses.

```php
use Cyonima\Ops\UbuntuOps;

$ops = (new UbuntuOps())
    ->setHost('192.0.2.10')
    ->setSshPort(22)
    ->setCredentials('deploy', 'secret');

$ops->openConnection();

$output = $ops->installPackageWithPrivilegeNoPwd('nginx');
echo $output->getStdout();

$ops->closeConnection();
```

Classes fournies :

```text
Linux : UbuntuOps, DebianOps, LinuxMintOps, ZorinOps,
        RedhatOps, CentosOps, RockyOps, FedoraOps, SuseOps
BSD   : FreeBsdOps, OpenBsdOps
macOS : MacOsOps
Système : SystemOps
```

Gestion disponible :

- fichiers : `readFile`, `writeFile`, `copyFile`, `moveFile`, `removeFile`,
  `makeDirectory`, `changePermissions`, `changeOwner` ;
- processus : `listProcesses`, `listProcessesFiltered`, `killProcess`,
  `killProcessByName`, `getTopProcesses` ;
- logs : `readLogFile`, `readJournalLog` ;
- services : `systemctl` (démarrer, arrêter, redémarrer, activer, désactiver) ;
- utilisateurs : `addUser`, `addUserInGroup`, `deleteUser`, `changePassword` ;
- réseau : interfaces, routes, `addNetworkRoute` ;
- pare-feu : `getFirewallStatus`, `enableFirewall`, `disableFirewall`,
  `addFirewallRule` (ufw/firewalld) ;
- SELinux et AppArmor ;
- inventaire : CPU, mémoire, disque, OS, noyau, uptime, services, paquets,
  connexions, DNS, processus, ports, partitions, load average.

BSD (`FreeBsdOps`, `OpenBsdOps`) :

- paquets `pkg` (FreeBSD) ou `pkg_add`/`pkg_delete` (OpenBSD) ;
- services via `service` ;
- fichiers (`UnixFileTrait` aplati) ;
- utilisateurs via `pw` ou `useradd` ;
- réseau avec `ifconfig`, `netstat`, `route` ;
- pare-feu `pfctl`.

macOS (`MacOsOps`) :

- version avec `sw_vers` ;
- paquets et services Homebrew (`brew`, `brew services`) ;
- utilisateurs avec `sysadminctl` et `dscl`.

Windows (`WindowsOps`) :

- PowerShell-over-SSH avec `powershell -NoProfile -NonInteractive
  -ExecutionPolicy Bypass -Command` ;
- version, services, utilisateurs locaux, fichiers, processus, journaux
  d’événements, réseau, pare-feu, winget/Chocolatey ;
- Active Directory : jonction de domaine, utilisateurs AD, groupes, OU ;
- échappement PowerShell dédié (`powershell_escape`).

Notes :

- les variantes `WithPrivilege` prennent un mot de passe sudo et passent par un
  fichier temporaire `chmod 400` ; les variantes `WithPrivilegeNoPwd` utilisent
  `sudo -n` ;
- `ssh2_exec_result()` renvoie `stdout`, `stderr` et `exit_code` ;
- l’authentification par mot de passe et par clé RSA est disponible ;
- `shell_escape` reproduit `escapeshellarg` pour construire les commandes ;
- `strtolower` est fourni par le module `ops` pour normaliser les actions ;
- les classes sont dans `Cyonima\Ops` (pas `Cyonima\Ops\Linux\...`) pour cette
  version native ;
- les transferts SCP/SFTP et WinRM ne sont pas encore portés ;
- Windows utilise PowerShell-over-SSH ; WinRM natif reste à faire.

Limite : `ssh2_exec_result()` lit stdout puis stderr ; une commande produisant
un très gros stderr avant la fin de stdout peut bloquer. Les commandes
d’administration usuelles restent en dessous de cette limite.

Exemples complets :
[`examples/native-ops.php`](../examples/native-ops.php),
[`examples/native-ops-unix.php`](../examples/native-ops-unix.php) et
[`examples/native-ops-windows.php`](../examples/native-ops-windows.php).

### Jeu 2D — GTK4 DrawingArea + Cairo

`Cyonima\Game` ajoute une couche de jeu 2D native, sans dépendance externe :

```php
use Cyonima\Game\Canvas;
use Cyonima\Game\Color;
use Cyonima\Game\Game;
use Cyonima\Game\Input;
use Cyonima\Game\Vector2;

$game = new Game('com.cyonima.game-demo', 'Cyonima Game', 800, 600);
$position = new Vector2(400.0, 300.0);

$game->onUpdate(function (float $dt) use (&$position): void {
    if (Input::keyDown('Left')) {
        $position->x = $position->x - 260.0 * $dt;
    }
});

$game->onDraw(function (Canvas $canvas) use (&$position): void {
    $canvas->clear(new Color(0.04, 0.05, 0.08, 1.0));
    $canvas->circle($position->x, $position->y, 24.0, Color::white(), true);
});

$game->run();
```

Classes :

```text
Game      : fenêtre, boucle à ~60 Hz, onUpdate(float $dt), onDraw(Canvas), run, stop
Canvas    : clear, rect, outline, circle, line, text, push/pop,
            translate, scale, rotate, image, imagePart
Color     : rgb, rgba, white, black
Vector2   : add, subtract, multiply, length, normalized
Rect      : contains, intersects
Input     : keyDown, mouseX, mouseY, mouseDown
GameArea  : DrawingArea native
Texture   : chargement et dimensions d’une image PNG/JPEG
Sprite    : texture + position + taille + visibilité + setOpacity
Audio     : init, play, loop, music, stop, pause, resume,
            setVolume, setMasterVolume, isPlaying
Gamepad   : init, connected, name, button, axis, rumble,
            south/east/west/north, shoulders, sticks, start/select/mode,
            dpadUp/Down/Left/Right, leftX/Y, rightX/Y, triggers
Tilemap   : fromRows, filled, at, set, isSolid, draw, drawWithOpacity, rectCollides
Animation : update, frame, play, stop, reset, setOpacity, opacity, draw
AnimatedSprite : update, draw, bounds, setOpacity
Tween     : opacity, of, then, thenEased, with, withEased, setEasing, setCurve,
            delay, pause, resume, repeat, progress, update, value,
            valueWith, easedValue, easeInValue, easeOutValue, isComplete,
            reset, reverse
Easing    : cubicBezier, linear, ease, easeIn, easeOut, easeInOut, apply
Vector2Tween : between, update, value, easedValue, isComplete, reset, reverse
ColorTween : between, setEasing, update, value, easedValue, isComplete, reset,
             reverse
Collision : aabb, pointInRect, circleRect, circleCircle, resolveAabb
Game3D    : fenêtre GLArea, onUpdate(float $dt), onDraw(Canvas3D), run, stop
Canvas3D  : clear, camera, light, blend, cube, cubeNode, cubeRotated,
            texturedCube, queueCube, flushCubes,
            line, lineBetween, grid, width, height, error
Node3D    : addChild, removeChild, detach, childCount, childAt, depth,
            translate, worldPosition
ObjModel  : load, vertexCount, faceCount, drawWireframe
Vector3   : add, subtract, multiply, length, distanceTo
Aabb3D    : contains, intersects, center
Collision3D : aabb, sphereAabb, distance, resolveAabb
```

Exemple sprite :

```php
use Cyonima\Game\Sprite;
use Cyonima\Game\Texture;

$texture = new Texture('assets/sprite.png');
$sprite = new Sprite($texture, 368.0, 268.0, 64.0, 64.0);

$sprite->position->x = $sprite->position->x + 120.0 * $dt;
$sprite->draw($canvas);
```

`Canvas::imagePart()` permet de dessiner une sous-région d’une planche de
sprites.

Audio (miniaudio, WAV/MP3/FLAC) :

```php
use Cyonima\Game\Audio;

$shot = Audio::play('assets/laser.wav', 0.7);
$music = Audio::music('assets/theme.mp3', 0.4);
Audio::setMasterVolume(0.8);
Audio::stop($shot);
```

`Audio::play()` décode le son en mémoire (effets courts) ; `Audio::music()`
utilise le streaming et boucle. `Audio::loop()` boucle un effet décodé.

Manettes (libmanette, Linux) :

```php
use Cyonima\Game\Gamepad;

if (Gamepad::connected()) {
    echo Gamepad::name();

    $x = $x + Gamepad::leftX() * 200.0 * $dt;
    $y = $y + Gamepad::leftY() * 200.0 * $dt;

    if (Gamepad::south()) {
        Gamepad::rumble(200, 100, 80);
    }
}
```

Boutons nommés : `south`, `east`, `west`, `north`, `leftShoulder`,
`rightShoulder`, `leftTriggerButton`, `rightTriggerButton`, `leftStick`,
`rightStick`, `start`, `select`, `mode`, `dpadUp/Down/Left/Right`.
Axes : `leftX`, `leftY`, `rightX`, `rightY`, `leftTrigger`, `rightTrigger`.

Tilemap, animation et collisions :

```php
use Cyonima\Game\AnimatedSprite;
use Cyonima\Game\Animation;
use Cyonima\Game\Collision;
use Cyonima\Game\Rect;
use Cyonima\Game\Tilemap;

$map = Tilemap::fromRows([
    '000000',
    '011110',
    '010010',
    '011110',
], 32, 32);

$animation = new Animation($sheet, 32, 32, 4, 0.12, true);
$player = new AnimatedSprite($animation, 64.0, 64.0, 32.0, 32.0);
$solid = [1];

if (!$map->rectCollides(new Rect($x, $y, 32.0, 32.0), $solid, 1.0)) {
    $player->position->x = $x;
}

$push = Collision::resolveAabb($player->bounds(), $wall);
```

`Tilemap::fromRows()` accepte des lignes hexadécimales `0-9`/`a-f` (un chiffre
par tuile, 16 tuiles). `Tilemap::draw()` découpe un tileset via `imagePart()`.
`Collision::resolveAabb()` retourne le vecteur de séparation minimal.

Conventions :

- le `Canvas` n’est valide que pendant le callback `onDraw` ;
- la boucle est pilotée par un timer GTK de 16 ms avec delta time borné ;
- les noms de touches sont ceux de `gdk_keyval_name` : `Left`, `Right`, `Up`,
  `Down`, `space`, `a`, `Escape`, etc. ;
- les couleurs sont des composantes `float` entre 0 et 1 ;
- le rendu est du Cairo 2D vectoriel ;
- les textures sont chargées via GdkPixbuf et mises en cache par chemin.

### Jeu 3D — GtkGLArea + OpenGL 3.3

`Cyonima\Game\Game3D` ouvre une fenêtre contenant un `GtkGLArea` et une
boucle de rendu à ~60 Hz. `Canvas3D` expose un rendu immédiat minimal :

```php
use Cyonima\Game\Canvas3D;
use Cyonima\Game\Color;
use Cyonima\Game\Game3D;

$game = new Game3D('com.cyonima.game-3d', 'Cyonima 3D', 800, 600);
$angle = 0.0;

$game->onUpdate(function (float $delta) use (&$angle): void {
    $angle = $angle + ($delta * 0.8);
});

$game->onDraw(function (Canvas3D $canvas) use (&$angle): void {
    $canvas->clear(new Color(0.03, 0.04, 0.07, 1.0));
    $canvas->camera(7.0, 5.0, 10.0, 0.0, 1.0, 0.0, 55.0, 0.1, 200.0);
    $canvas->grid(0.0, 8.0, 1.0, new Color(0.2, 0.25, 0.35, 1.0));
    $canvas->cube(0.0, 1.0, 0.0, 1.8, new Color(0.24, 0.86, 0.59, 1.0));
    $canvas->cubeRotated(
        -2.5, 0.9, 1.5, 1.2,
        $angle, $angle * 0.7, 0.0,
        new Color(1.0, 0.55, 0.25, 1.0)
    );
});

$game->run();
```

Détails d’implémentation :

- module natif `gl` : `GtkGLArea`, contexte OpenGL 3.3 core, libepoxy ;
- shaders intégrés (position + couleur uniforme), VAO/VBO dynamiques ;
- matrices perspective, lookAt et modèle calculées côté CPU ;
- test de profondeur actif, fond et taille gérés par `GtkGLArea` ;
- `cube()` dessine un cube unitaire centré, `cubeRotated()` ajoute les
  rotations X/Y/Z en radians, `line()` et `grid()` utilisent `GL_LINES` ;
- `camera()` prend œil, cible, focale verticale, plans near/far ;
- `light(x, y, z, ambient)` règle la direction de la lumière et l’ambiance
  (0–1) ; les cubes utilisent leurs normales (facteur diffus), les lignes et
  grilles restent non éclairées ;
- `error()` retourne le diagnostic de compilation des shaders ou du contexte ;
- `Collision3D` fournit `aabb`, `sphereAabb`, `distance` et `resolveAabb`
  (vecteur de résolution minimale sur l’axe le moins pénétré) ;
- `Aabb3D` et `Vector3` servent de types de collision et de position ;
- `Node3D` forme un graphe parent/enfant (liste liée) avec position locale,
  `worldPosition()`, `depth()`, `childCount()` et `childAt()` ;
  `Canvas3D::cubeNode()` et `lineBetween()` dessinent aux positions monde ;
- `ObjModel::load()` lit un fichier OBJ (sommets `v`, faces triangulaires `f`,
  indices `a/b/c`), expose `vertexCount()` / `faceCount()` et
  `drawWireframe()` ; les polygones sont ramenés à leur premier triangle et
  les indices négatifs ne sont pas gérés ;
- `Canvas3D::texturedCube()` charge une image PNG (cache par canvas,
  `GdkPixbuf` + `glTexImage2D`) et applique la texture avec les UV du cube ;
- `Canvas3D::blend(true)` active le blending alpha et désactive l’écriture de
  profondeur ; `queueCube()` et `flushCubes()` trient les cubes du plus
  éloigné au plus proche de la caméra avant de les dessiner.

Compilation requiert `libepoxy` de développement (`pkg-config epoxy`) en plus de
GTK4. Dans le SDK GNOME et les runtimes Flatpak GNOME, libepoxy est déjà
présent.

Limites actuelles : moteur 3D immédiat (textures limitées aux cubes
texturés), graphe de scène
limité aux translations, modèles OBJ en fil de fer (pas de glTF).
Les animations 2D restent
horizontales, les tilemaps limitées aux tuiles `0-9`/`A-F` et les collisions
AABB/cercles sans moteur physique. Pour un jeu empaqueté en Flatpak avec
audio, ajouter `--socket=pulseaudio` ; pour les manettes, `--device=all`.
libmanette est Linux-only.

Exemples complets :
[`examples/native-game.php`](../examples/native-game.php),
[`examples/native-game-sprite.php`](../examples/native-game-sprite.php),
[`examples/native-game-audio.php`](../examples/native-game-audio.php),
[`examples/native-game-gamepad.php`](../examples/native-game-gamepad.php),
[`examples/native-game-tilemap.php`](../examples/native-game-tilemap.php) et
[`examples/native-game-3d.php`](../examples/native-game-3d.php).

### Éditeur de scènes

L’IDE embarque un éditeur de scènes 2D (`Cyonima\App\SceneEditorWindow`).
Le modèle `Cyonima\Runtime\SceneDocument` est indépendant de GTK :

```text
scenes/<slug>.scene.json   source de vérité
scenes/<slug>.php          export PHP généré, compilable en natif
```

Types d’entités : `sprite`, `rect`, `text`, `tilemap`. Chaque entité porte
`id`, `name`, `x`, `y`, `width`, `height`, `texture`, `text`, `color`,
`fontSize`, `tileSize`, `tileColumns`, `visible`, `locked`, `opacity`, un
bloc `collision` (`shape`, `width`, `height`, `radius`, `offsetX`, `offsetY`),
un bloc `animation` pour les sprites (`enabled`, `frameWidth`, `frameHeight`,
`frames`, `fps`, `loop`),
une liste `tweens` optionnelle (le champ `tween` reste le miroir de la
première piste pour la compatibilité) et, pour
les tilemaps, `layers` (calques avec `name`, `rows`, `visible`, `locked`,
`opacity`). `tiles` reste le miroir du premier calque pour la compatibilité.

Au niveau de la scène, un bloc `logic` (`enabled`, `player`, `speed`,
`collide`) sélectionne l’entité joueur, la vitesse en pixels/seconde et
l’activation des collisions.

L’aperçu de l’éditeur est un `GtkFixed` : rectangles colorés, images,
textes et grilles de tuiles. Il ne dépend ni de Cairo ni du compilateur, ce
qui permet de l’utiliser dans l’IDE interprété. Le canevas supporte un zoom
réel de 50 à 150 % (positions, tailles, tuiles et textes), une grille visuelle
et un magnétisme de 16 px pour les déplacements et les propriétés.

La liste des scènes affiche une miniature colorée par type d’entité et se
parcourt avec les flèches haut/bas. Le mode
multi-sélection permet de déplacer plusieurs entités, de les aligner, de les
répartir régulièrement et de les dupliquer en ligne/colonne ; les
entités peuvent être masquées, verrouillées et réordonnées (devant/derrière,
premier/arrière-plan) ;
cet ordre est celui du rendu et de l’export. Les tilemaps se peignent
directement dans l’aperçu : sélectionnez la tilemap,
choisissez une tuile `0-9`/`A-F` dans la palette puis cliquez les cases. La palette
et le canevas affichent les vraies tuiles découpées dans le tileset
(`GdkPixbuf`), avec repli sur les index colorés si l’image est absente. La
tuile `0` est vide et **Remplir avec la tuile** applique le pinceau à toute la
grille. Les tilemaps peuvent contenir plusieurs calques : ajout, duplication,
renommage, ordre, visibilité, verrouillage et opacité par calque. La peinture
ne modifie que le calque actif ; un calque verrouillé bloque la peinture.
`SceneDocument::setTile()` et `fillTile()` valident les bornes, la plage `0-15`
et le calque ciblé.

À l’export, chaque entité possède une opacité : rectangles et textes modulent
l’alpha de leur couleur, les sprites passent par `Canvas::imagePartAlpha()`,
et les tilemaps multiplient opacité d’entité et de calque dans
`Tilemap::drawWithOpacity()`.

Une entité peut aussi porter une liste `tweens` : chaque piste a une
`property` (`opacity`, `x`, `y`,
`width`, `height`, `color`, `rotation`, `fontSize`, `radius`),
`from`, `to`, `duration`, `delay`, `easing` (`linear`, `smooth`, `in`, `out`,
`quad`, `cubic`, `quart`, `back`, `bounce`, `elastic`, `elastic-in`,
`elastic-out`) et `mode` (`once`, `loop`, `yoyo`). L’export crée un `Tween`
dans le préambule, l’anime dans `onUpdate($delta)` et lit `value()` dans le
rendu. Une propriété `color` passe par `ColorTween::between()` et fournit un
`Color` au rendu des rectangles et textes ; les sprites texturés conservent
leur image. Une propriété `rotation` (en degrés) entoure le rendu de
`push/translate/rotate/translate/pop` autour du centre de l’entité. Une
propriété `fontSize` module la taille et la ligne de base des textes. Une
propriété `radius` anime le rayon de collision et dessine un cercle de debug
autour du centre (`Canvas::circle`, couleur jaune translucide).

Si `logic.enabled` est vrai et que `logic.player` désigne une entité visible,
l’export crée `$playerPosition` (`Vector2`), un `Rect` par entité solide et un
`onUpdate` qui lit `Input::keyDown('Left'|'Right'|'Up'|'Down')`, déplace le
joueur axe par axe et annule le déplacement en cas de collision AABB
(`Collision::aabb`).

Un sprite avec `animation.enabled` est exporté en `Animation` :
`new Animation($texture, largeur, hauteur, frames, 1/fps, loop)`, mise à jour
dans `onUpdate` et rendu via `drawWithOpacity()` ; l’opacité de l’entité et ses
tweens s’y appliquent. `loop` réinitialise le tween à la fin, `yoyo` l’inverse avec
`reverse()`. `SceneDocument::setTween()`, `tween()` et `clearTween()` gèrent
ces blocs avec validation et bornage.

Le panneau **ANIMATION** de l’éditeur reprend ces champs pour l’entité
sélectionnée : case d’activation, sélecteur de **piste**, boutons
ajouter/dupliquer/supprimer et monter/descendre, propriété, valeurs de départ
et d’arrivée, durée, délai, courbe et mode. **Appliquer l’animation** écrit la
piste courante ; décocher la case la retire.
`SceneEditorWindow::setSelectionTween()` et `clearSelectionTween()` exposent
les mêmes opérations au code et aux scénarios de démonstration.
**Appliquer à la sélection** recopie les champs d’animation sur toutes les
entités sélectionnées non verrouillées ; la case décochée retire l’animation
de chacune.

**Lire l’aperçu** évalue les tweens du document avec
`Cyonima\Runtime\SceneTween` (mêmes courbes que le runtime natif) et anime le
canevas à chaque tick de 16 ms : opacité via un fournisseur CSS prioritaire,
positions via `Fixed::move`. Le document n’est pas modifié ; **Arrêter
l’aperçu** recharge le rendu statique.

La section **TIMELINE** liste les pistes animées (`nom · piste · propriété ·
fin`), affiche la durée totale et fournit un curseur `TimelineScale` de 0 à la
fenêtre choisie (5, 15 ou 60 s). Déplacer le curseur applique l’état des tweens
à cet instant sans lancer la lecture ; cliquer une ligne sélectionne la piste.
Les champs **Début (s)** et **Durée (s)** ajustent directement la piste active.

Export :

```bash
# depuis l’IDE : bouton « Exporter en PHP »
scenes/niveau-un.php
bin/cyonima-compile --project=. --php=scenes/niveau-un.php --emit=elf
```

`SceneCompiler` produit un fichier autonome : `Game`, `Canvas`, `Color`,
`Texture`, `Tilemap`, `Tween`, un `onDraw` avec le fond, les rectangles, les
sprites, les textes et les tilemaps, plus un `onUpdate` si des tweens sont
définis. Les textures et tilemaps partagées sont
mutualisées dans le préambule et capturées par les closures.

Limites : la logique se
limite aux déplacements aux flèches et aux collisions AABB avec les entités
visibles ; plusieurs pistes peuvent viser la même propriété (la dernière
l’emporte), et un fichier modifié
hors de l’IDE n’est pas rechargé automatiquement.

### Modèle mémoire

Le runtime natif (`runtime/native/cyonima_runtime.h`) centralise toutes les
allocations :

- `cy_alloc` / `cy_free` remplacent `malloc` et `realloc` dans le code généré ;
- chaque fonction pousse une **frame de racines** contenant ses variables et
  temporaires de type chaîne, tableau ou table associative ;
- une **GC mark-sweep** est déclenchée aux retours de boucle lorsque le seuil
  d’allocations ou d’octets est atteint ;
- `cy_runtime_shutdown` libère le reste à la sortie du programme via `atexit`.

Les chaînes littérales restent statiques. Les chaînes et tableaux alloués sont
marqués depuis les frames de racines ; les objets non marqués sont libérés. La
GC est volontairement simple (pas de refcount, pas de compaction) mais elle
borne la mémoire des boucles longues et constitue la base du runtime natif.

## Phase 3 — runtime UI natif GTK4

Une première couche UI native relie le sous-ensemble PHP à GTK4 sans FFI.
Le compilateur génère les appels GTK et les wrappers de callbacks :

```text
PHP ui_*  →  IR  →  C11 + cyonima_ui.h  →  GTK4  →  ELF
```

Le runtime `runtime/native/cyonima_ui.h` maintient une table dynamique de
widgets référencés par des handles `int` (1..N). Il initialise GTK avec
`gtk_init`, crée des `GtkWindow`, les boîtes et les contrôles, puis lance une
`GMainLoop`. Il relie les signaux GTK aux fonctions ou closures PHP compilées.

### Fonctions UI

| Fonction | Rôle |
|---|---|
| `ui_init(string $appId)` | initialise GTK et la boucle |
| `ui_window(string $title, int $w, int $h): int` | fenêtre |
| `ui_box(bool $vertical, int $spacing): int` | boîte de disposition |
| `ui_label(string $text): int` | libellé |
| `ui_button(string $text): int` | bouton |
| `ui_entry(string $placeholder): int` | champ de saisie |
| `ui_append(int $box, int $child)` | ajoute un enfant à une boîte |
| `ui_set_child(int $window, int $child)` | contenu d’une fenêtre |
| `ui_present(int $window)` | affiche la fenêtre |
| `ui_set_text(int $label, string $text)` | met à jour un libellé |
| `ui_entry_text(int $entry): string` | lit la saisie |
| `ui_set_visible(int $widget, bool $visible)` | visibilité |
| `ui_on_click(int $button, string $handler, int $data = 0)` | clic (nom de fonction) |
| `ui_on_activate(int $entry, string $handler, int $data = 0)` | validation d’entrée |
| `ui_after(int $ms, string $handler, int $data = 0)` | timer unique |
| `ui_on_click_closure(int $button, callable():void $cb)` | clic (closure) |
| `ui_on_activate_closure(int $entry, callable():void $cb)` | validation (closure) |
| `ui_after_closure(int $ms, callable():void $cb)` | timer (closure) |
| `ui_open_file(string $title, callable(string):void $cb)` | dialogue d’ouverture de fichier |
| `ui_open_file_filtered(string $title, string $filterName, string $patterns, callable(string):void $cb)` | ouverture avec filtre (`*.php;*.phtml`) |
| `ui_save_file(string $title, string $defaultName, callable(string):void $cb)` | dialogue d’enregistrement |
| `ui_save_file_filtered(string $title, string $defaultName, string $filterName, string $patterns, callable(string):void $cb)` | enregistrement avec filtre |
| `ui_select_folder(string $title, callable(string):void $cb)` | sélection de dossier |
| `ui_clipboard_set(string $text)` | écrit dans le presse-papiers |
| `ui_clipboard_get(callable(string):void $cb)` | lit le presse-papiers |
| `ui_notify(string $title, string $body)` | notification système |
| `ui_export_pdf(string $path, string $text): bool` | export PDF texte via Cairo |
| `ui_print(string $text): bool` | impression native (`GtkPrintOperation`) |
| `ui_on_drop(callable(string):void $cb)` | glisser-déposer de fichiers sur la fenêtre |
| `ui_click(int $button)` | émet un clic (tests/démo) |
| `ui_quit()` | arrête la boucle GTK |
| `ui_run(): int` | lance la boucle GTK |

Les dialogues et la lecture du presse-papiers sont asynchrones : la closure
est conservée jusqu’à la réponse. Les notifications utilisent le
`GApplication` créé par `ui_init()` ; si l’enregistrement D-Bus échoue,
l’appel est silencieux.

### Gestionnaires

Un gestionnaire est une fonction PHP compilée, désignée par une **chaîne
littérale** :

```php
function show(int $label): void {
    ui_set_text($label, 'Cliqué !');
}

function quit(): void {
    ui_quit();
}
```

Deux signatures sont acceptées :

- `function handler(): void` ;
- `function handler(int $handle): void`, où `$handle` reçoit le troisième
  argument de `ui_on_click`, `ui_on_activate` ou `ui_after`.

Le compilateur génère un wrapper C qui convertit le `gpointer` GTK en handle
entier et appelle la fonction compilée.

### Exemple complet

```php
<?php
function show(int $label): void {
    ui_set_text($label, 'Cliqué !');
}

function quit(): void {
    ui_quit();
}

ui_init('com.cyonima.nativeui');
$window = ui_window('Cyonima natif', 400, 200);
$box = ui_box(true, 12);
$label = ui_label('Bonjour');
$button = ui_button('Cliquer');
$quitButton = ui_button('Quitter');
ui_append($box, $label);
ui_append($box, $button);
ui_append($box, $quitButton);
ui_set_child($window, $box);
ui_on_click($button, 'show', $label);
ui_on_click($quitButton, 'quit');
ui_present($window);
ui_run();
```

Un exemple prêt à compiler est fourni dans
[`examples/native-ui.php`](../examples/native-ui.php).

### Façade objet

La façade `Application` / `Window` / `Box` / `Label` / `Button` / `Entry` /
`CheckButton` / `ProgressBar` / `Separator` / `Popover` / `MenuButton` /
`Menu` / `MenuBar` / `Image` / `ScrolledWindow` / `StringList` /
`ObjectList` / `DropDown` / `ListBox` / `ListView` / `Binding` est injectée
automatiquement lorsqu’un programme utilise `new` sur l’une de ces classes.
Elle encapsule les handles et les appels `ui_*`.

`Application` doit être instanciée avant tout widget GTK, y compris
`DropDown`, `ListBox` et les modèles.

```php
$app = new Application('com.cyonima.nativeui.object');
$app->loadCss('.title { font-weight: bold; } .primary { background: #238636; }');

$window = new Window('Cyonima objet', 400, 240);
$box = new Box(true, 12);
$box->setName('panel');
$label = new Label('Bonjour');
$label->addClass('title');
$check = new CheckButton('Activer', true);
$progress = new ProgressBar();
$progress->setFraction(0.5);
$separator = new Separator(false);
$image = new Image('assets/logo.png');
$image->setSize(48, 48);
$scrolled = new ScrolledWindow();
$scrolled->setSize(-1, 160);
$button = new Button('Cliquer');

$box->append($label);
$box->append($check);
$box->append($progress);
$box->append($separator);
$box->append($image);
$box->append($scrolled);
$box->append($button);
$window->setChild($box);

$button->onClicked(fn () => $label->setText('Cliqué !'));
$check->onToggled(fn (bool $active) => $progress->setFraction(0.75));

$window->present();
$app->run();
```

- `Widget` est la classe de base des widgets, avec le handle,
  `setVisible(bool)`, `setName(string)`, `setSize(int, int)`,
  `addClass(string)`, `setTooltip(string)` et `setSensitive(bool)` ;
- `Application::loadCss(string)` charge une feuille CSS globale via un
  `GtkCssProvider` ; `Window::loadCss(string)` fait de même depuis un
  template ;
- `CheckButton` expose `active()`, `setActive(bool)`, `onToggled(callable)` ;
- `ProgressBar` expose `fraction()` et `setFraction(float)` ;
- `Entry` expose `text()`, `setText(string)`, `activate()`,
  `onActivate(callable)` et `onChanged(callable)` ;
- `Label::text()` retourne le texte courant ;
- `StringList(array<string>)` expose `append(string)`, `count()`,
  `item(int)`, `onChanged(callable():void)` et
  `onIndexChanged(callable(int):void)` ;
- `Listable` impose `listLabel(): string` ; `ObjectList(array<Listable>)`
  expose `add`, `count`, `item`, `labels()` ;
- `DropDown(StringList $model, int $selected)` expose `selectedIndex()`,
  `selectedText()`, `setSelected(int)`, `selectText(string)` et
  `onChanged(callable)` ;
  `DropDown::fromObjects(ObjectList, int)` et `selectedObject(): ?Listable`
  branchent un modèle métier ;
- `ListBox` expose `append(Widget)`, `appendObject(Listable)`,
  `appendObjects(ObjectList)`, `selectedIndex()`, `selectIndex(int)`,
  `setSelectionMode('single'|'none'|'multiple')`, `activate(int)` et
  `onRowActivated(callable)` ;
- `ListView(StringList $model, int $selected)` expose `selectedIndex()`,
  `selectedText()`, `selectIndex(int)`, `selectText(string)`,
  `selectedObject()`, `setSingleClick(bool)`, `activate(int)` et
  `onActivated(callable)` ; `ListView::fromObjects` accepte un `ObjectList` ;
- `Binding` expose `refresh()` et les fabriques `entry`, `label`, `check`,
  `dropIndex`, `dropText`, `listIndex`, `viewIndex`, `viewText` ; les
  bindings `drop*` et `view*` s’abonnent aux changements du `StringList` ;
- `Separator(bool $vertical)`, `Image(string $path)`,
  `ScrolledWindow::setChild(Widget)` ;
- `Popover` expose `setChild(Widget)` ; `MenuButton(string $label)` expose
  `setLabel`, `setPopover`, `popup()` et `popdown()` ;
- `Menu` expose `addItem(string, callable)`,
  `addStyledItem(string, string, string, callable)`,
  `addCheckItem(string, bool, string, string, callable)`,
  `addRadioItem(string, string, string, bool, string, string, callable)`,
  `addSeparator()`, `addSubmenu(string, Menu)`, `setChecked(int, bool)`,
  `setEnabled(int, bool)`, `isEnabled(int)`, `setRadio(int)`, `activate(int)` ;
- `MenuBar` expose `add(string $label, Menu $menu)` ;
- `Window::shortcut(string $accelerator, callable)` enregistre un raccourci
  clavier de fenêtre (syntaxe GTK : `<Control>q`, `F5`, etc.) ;
- `onToggled` accepte `callable():void` ou `callable(bool):void` ;
  `onActivate` accepte `callable():void` ou `callable(string):void` ;
- le registre de widgets est dynamique : la limite de 256 a disparu ;
- fermer la fenêtre arrête la boucle ;
- un exemple complet est fourni dans
  [`examples/native-ui-object.php`](../examples/native-ui-object.php) et
  [`examples/native-widgets.php`](../examples/native-widgets.php).

### Templates `.ui` compilés

Un template déclaratif `.ui` est compilé en une classe PHP du namespace
`Cyonima\Templates`, puis avec le reste du programme : aucun moteur de
template n’est embarqué à l’exécution.

```html
@params(array<App\Todo> $todos, string $title, callable():void $onAdd)

<window title="{{ $title }}" width="440" height="520">
    <box vertical="true" spacing="10">
        <label text="{{ $title }}" />

        @if (count($todos) === 0)
            <label>Aucune tâche.</label>
        @endif

        @foreach ($todos as $todo)
            <box vertical="false" spacing="8">
                <label>{{ $todo->title }}</label>
                <label>{{ $todo->status }}</label>
            </box>
        @endforeach

        <entry placeholder="Nouvelle tâche" />
        <button text="Ajouter" on-click="{{ $onAdd }}" />
    </box>
</window>
```

Le fichier `templates/todo-list.ui` produit :

```php
namespace Cyonima\Templates;

final class TodoList
{
    /** @param array<\App\Todo> $todos */
    public static function build(array $todos, string $title, callable():void $onAdd): Window
    {
        // construction des widgets GTK
    }
}
```

Appel :

```php
use Application;
use Cyonima\Templates\TodoList;

$application = new Application('com.cyonima.templates.demo');
$window = TodoList::build($todos, 'Tâches', $onAdd);
$window->present();
$application->run();
```

L’`Application` doit être créée avant `build()`.

#### Découverte

Les templates sont cherchés dans :

```text
templates/
.cyonima/templates/
```

puis dans la clé `templates` de `.cyonima/compiler.json`, puis dans chaque
option `--templates=PATH` (fichier `.ui` ou dossier).

```json
{
  "sources": ["src"],
  "templates": ["templates", "ui/partials"]
}
```

Le nom de classe est dérivé du nom de fichier : `todo-list.ui` → `TodoList`.
Deux fichiers produisant la même classe sont refusés.

#### Syntaxe

| Élément | Rôle |
|---|---|
| `@params(types $noms)` | signature de `build()` |
| `<window title width height>` | fenêtre racine, unique |
| `<box vertical spacing>` | conteneur horizontal ou vertical |
| `<label text>` | libellé ; texte direct accepté |
| `<button text on-click>` | bouton et callback |
| `<entry placeholder on-activate>` | champ de saisie |
| `<check-button label active on-toggled>` | case à cocher |
| `<progress-bar fraction>` | barre de progression |
| `<separator vertical>` | séparateur |
| `<image src width height>` | image depuis un fichier |
| `<scrolled vertical spacing height>` | conteneur défilant |
| `<menu-button label vertical spacing>` | bouton et menu popover |
| `<menu-bar>` | barre de menus native |
| `<menu label>` | menu ou sous-menu |
| `<item label on-click>` | entrée de menu |
| `<shortcut key on-activate>` | raccourci clavier de fenêtre |
| `<widget value="{{ $widget }}" />` | insère un widget préconstruit |
| `<drop-down options model items selected on-change>` | sélecteur lié à un modèle |
| `<list-box selection items on-row-activated>` | liste de lignes sélectionnables |
| `<list-view options model items selected single-click on-activate>` | vue de liste GTK |
| `<include file params>` | fragment `.ui` inclus |
| `<style>` | CSS appliqué par `Window::loadCss` |
| `id` / `class` / `tooltip` / `sensitive` | attributs communs à tous les widgets |
| `{{ expression }}` | interpolation dans un texte ou un attribut |
| `@if` / `@elseif` / `@else` / `@endif` | conditions |
| `@foreach` / `@endforeach` | boucles |
| `{{-- ... --}}` | commentaire |

Les types de `@params` suivent la syntaxe du compilateur : scalaires,
`array<T>`, `array<string,T>`, `array<int,T>`, `?T`, `callable():void`,
`callable(bool):void`, `callable(string):void`. Les classes doivent être
nommées de façon absolue, par exemple `App\Todo` ou `\App\Todo`.

Attributs :

- `width`, `height`, `spacing` : entiers ou `{{ expression }}` ;
- `fraction` : nombre ou `{{ expression }}` ;
- `vertical`, `active`, `sensitive` : `true`, `false` ou `{{ expression }}` ;
- `title`, `text`, `label`, `placeholder`, `tooltip` : texte avec
  interpolation ;
- `id` : nom du widget, utilisable en CSS avec `#nom` ;
- `class` : une ou plusieurs classes séparées par des espaces, ou
  `{{ expression }}` pour une classe dynamique ;
- `on-click`, `on-activate`, `on-toggled` : obligatoirement
  `{{ $callable }}`. `on-toggled` peut recevoir un `bool`, `on-activate` une
  `string`.

Un exemple complet est fourni dans
[`examples/native-templates.php`](../examples/native-templates.php) et
[`examples/native-todo-list.ui`](../examples/native-todo-list.ui).

Les erreurs de syntaxe et de sémantique sont localisées dans le fichier `.ui` :

```text
templates/page.ui : template ligne 12 : balise inconnue <frame>
templates/page.ui : template ligne 8 : fonction inconnue : App\inconnue
```

Les lignes générées portent un marqueur interne, ce qui permet de remapper les
erreurs du parseur et de l’analyse sémantique vers le template d’origine.

#### Fragments et includes

Un fichier `.ui` sans `<window>` est un **fragment**. Il produit une classe
`Cyonima\Templates\<Nom>` dont `build()` retourne une `Box` :

```html
@params(App\Todo $todo, callable(bool):void $toggle)

<box vertical="false" spacing="8" class="task-row">
    <check-button
        label="{{ $todo->title }}"
        active="{{ $todo->done }}"
        on-toggled="{{ $toggle }}"
    />
    <label class="status">{{ $todo->status }}</label>
</box>
```

Un fragment s’inclut par nom de paramètre :

```html
@foreach ($todos as $todo)
    <include file="partials/todo-row.ui" todo="{{ $todo }}" toggle="{{ $onToggle }}" />
@endforeach
```

- `file` est résolu relativement au template qui inclut ;
- les paramètres suivent l’ordre de `@params` du fragment ;
- les types scalaires autorisent une valeur statique (`true`, `42`, `"texte"`) ;
- les objets, tableaux et callables exigent `{{ expression }}` ;
- un include manquant, un paramètre absent, inconnu ou mal typé échoue à la
  compilation ;
- inclure un template de page (avec `<window>`) est refusé ;
- l’auto-inclusion directe est refusée ; les cycles indirects ne sont pas
  détectés.

Un fragment peut contenir son propre `<style>` ; il est compilé en
`ui_add_css()` puisqu’il ne possède pas de `Window`.

#### Listes et modèles de chaînes

`StringList` encapsule un `GtkStringList` natif :

```php
$model = new StringList(['Tous', 'Ouverts', 'Fermés']);
$model->append('Archivés');
echo $model->count(), ' ', $model->item(1), "\n";

$drop = new DropDown($model, 0);
$drop->onChanged(function (string $text): void {
    echo 'texte ', $text, "\n";
});
// ou : function (int $index): void { ... }
```

`ListBox` transforme automatiquement chaque widget ajouté en `GtkListBoxRow` :

```php
$list = new ListBox();
$list->setSelectionMode('single');
$list->append(new Label('Premier'));
$list->append(new Label('Second'));
$list->selectIndex(1);
echo $list->selectedIndex(), "\n";

$list->onRowActivated(function (int $index): void {
    echo 'ligne ', $index, "\n";
});
$list->activate(0);
```

Templates :

```html
<drop-down options="{{ $options }}" selected="0" on-change="{{ $onSelect }}" />
<drop-down options="Rouge,Vert,Bleu" selected="2" />

<list-box selection="single" on-row-activated="{{ $onSelect }}">
    @foreach ($options as $option)
        <label>{{ $option }}</label>
    @endforeach
</list-box>
```

- `options` construit un `StringList` à partir d’un `array<string>` ou d’une
  liste statique séparée par des virgules ;
- `model` accepte une variable `StringList` (`model="{{ $model }}"`) ;
- `on-change` reçoit l’index (`int`) ou le texte (`string`) selon la signature ;
- `on-row-activated` reçoit l’index de la ligne (`int`) ;
- les modèles sont conservés pour la durée du processus, sans API de
  destruction.

#### Modèle métier typé

Une entité implémente `Listable` pour fournir son libellé :

```php
use Listable;
use ObjectList;

final class Todo implements Listable
{
    public string $title;

    public function listLabel(): string
    {
        return $this->title;
    }
}

$todos = [];
$todos[] = new Todo('Compiler');
$todos[] = new Todo('Tester');

$objects = new ObjectList($todos);
$drop = DropDown::fromObjects($objects, 0);
$selected = $drop->selectedObject();

if ($selected !== null) {
    echo $selected->listLabel(), "\n";
}

$list = new ListBox();
$list->appendObjects($objects);
```

Templates :

```html
<drop-down items="{{ $objects }}" selected="0" on-change="{{ $onSelect }}" />
<list-box items="{{ $objects }}" selection="single" on-row-activated="{{ $onSelect }}" />
```

- `items` exige un `ObjectList` ;
- `DropDown::fromObjects()` construit le modèle de chaînes à partir des
  libellés et conserve l’objet sélectionné ;
- `appendObjects()` crée une ligne par objet ;
- `options`, `model` et `items` sont mutuellement exclusifs.

#### GtkListView

`ListView` encapsule un `GtkListView` avec `GtkSingleSelection` et une factory
de libellés :

```php
$model = new StringList(['Premier', 'Deuxième', 'Troisième']);
$view = new ListView($model, 0);

$view->selectedIndex();
$view->selectedText();
$view->selectIndex(1);
$view->selectText('Troisième');
$view->onActivated(function (int $index): void {
    echo 'activation ', $index, "\n";
});

$model->append('Quatrième'); // la vue suit le GtkStringList
```

Avec un modèle métier :

```php
$view = ListView::fromObjects($objects, 0);
$selected = $view->selectedObject();
```

Template :

```html
<list-view
    options="{{ $options }}"
    selected="0"
    single-click="true"
    on-activate="{{ $onActivate }}"
/>
```

- `options` (liste statique ou `array<string>`), `model="{{ $list }}"` ou
  `items="{{ $objects }}"` sont exclusifs ;
- `on-activate` reçoit l’index (`int`) ou aucun argument ;
- `setSingleClick(false)` exige un double-clic ;
- les lignes sont des `GtkLabel` avec la classe CSS `list-row` ;
- un `StringList` modifié après création met la vue à jour.

Bindings : `Binding::viewIndex` et `Binding::viewText`.

Limites : lignes limitées à des libellés, pas de factory personnalisée, pas de
sélection multiple.

#### Widgets préconstruits

Un template peut insérer un widget créé dans le code PHP :

```html
<widget value="{{ $entry }}" />
```

```php
@params(Widget $entry, Widget $list, callable():void $onQuit)
```

- le paramètre doit être un `Widget` ou une sous-classe ;
- le widget est ajouté au conteneur courant ;
- pratique pour combiner code impératif et template ;
- les callbacks, bindings et modèles restent gérés dans le code PHP.

L’application [`examples/native-demo`](../examples/native-demo/) combine ce
mécanisme avec SQLite, ORM, relations, validation, menus, raccourcis et
`ListView`.

#### Menus popover

`MenuButton` ouvre un `Popover` dont le contenu est un widget ordinaire :

```php
$menu = new MenuButton('Actions');
$popover = new Popover();
$content = new Box(true, 4);

$open = new Button('Ouvrir');
$open->onClicked(function (): void {
    echo "ouvert\n";
});

$content->append($open);
$content->append(new Separator(false));
$content->append(new Button('Quitter'));
$popover->setChild($content);
$menu->setPopover($popover);

$window->setChild($menu);
$window->present();

// facultatif, une fois le menu attaché à une fenêtre :
$menu->popup();
$menu->popdown();
```

Template :

```html
<menu-button label="Fichier">
    <button text="Ouvrir" on-click="{{ $onOpen }}" />
    <separator />
    <button text="Quitter" on-click="{{ $onQuit }}" />
</menu-button>
```

Le contenu du `<menu-button>` est automatiquement enveloppé dans un
`Popover` et une `Box` (`vertical`, `spacing`). Les boutons peuvent recevoir
tous les attributs habituels. `popup()` exige un menu déjà attaché à une
fenêtre.

Un exemple complet est fourni dans
[`examples/native-menu.php`](../examples/native-menu.php).

#### Barre de menus native

`Menu` produit un `GMenu` et `MenuBar` un `GtkPopoverMenuBar` ; les entrées
sont reliées à des `GSimpleAction`.

```php
$file = new Menu();
$file->addItem('Ouvrir', function (): void {
    echo "ouvert\n";
});
$file->addSeparator();
$file->addItem('Quitter', function () use ($application): void {
    $application->quit();
});

$help = new Menu();
$help->addItem('À propos', function (): void {
    echo "Cyonima\n";
});

$bar = new MenuBar();
$bar->add('Fichier', $file);
$bar->add('Aide', $help);
$box->append($bar);
```

Template :

```html
<menu-bar>
    <menu label="Fichier">
        <item label="Ouvrir" on-click="{{ $onOpen }}" />
        <separator />
        <item label="Quitter" on-click="{{ $onQuit }}" />
    </menu>
    <menu label="Aide">
        <menu label="Plus">
            <item label="À propos" on-click="{{ $onAbout }}" />
        </menu>
    </menu>
</menu-bar>
```

- les `item` exigent `label` et `on-click` ;
- `separator` crée une entrée de séparation ;
- un `menu` imbriqué crée un sous-menu ;
- les callbacks sont sans argument, sauf `on-toggle` qui peut recevoir un
  `bool` ;
- `Menu::activate(int)` permet d’activer une entrée par programme.

Un `<item>` accepte aussi :

```html
<item
    label="Ouvrir"
    accel="<Control>o"
    icon="document-open"
    on-click="{{ $onOpen }}"
/>

<item
    label="Mode compact"
    checkable="true"
    checked="true"
    on-toggle="{{ $onToggle }}"
/>

<item
    label="Gauche"
    radio="align"
    value="left"
    checked="true"
    on-select="{{ $onAlign }}"
/>
<item label="Centre" radio="align" value="center" on-select="{{ $onAlign }}" />

<item
    label="Ouvrir"
    enabled="{{ $menuEnabled }}"
    on-click="{{ $onOpen }}"
/>
```

- `accel` affiche l’accélérateur dans le menu ;
- `icon` accepte un nom d’icône thème (`document-open`, `help-about`) ;
- `checkable` crée un élément à cocher ; `checked` fixe l’état initial ;
- `on-toggle` reçoit `bool` (ou aucun argument) ;
- `radio` définit un groupe ; `value` identifie l’option ;
- `on-select` reçoit la valeur sélectionnée (`string`) ou aucun argument ;
- `enabled` active ou désactive une entrée ;
- `on-click`, `on-toggle` et `on-select` sont exclusifs.

API correspondante :

```php
$menu->addStyledItem('Ouvrir', '<Control>o', 'document-open', $onOpen);
$menu->addCheckItem('Mode compact', true, '', '', $onToggle);
$menu->addRadioItem('align', 'Gauche', 'left', true, '', '', $onAlign);
$menu->setChecked(0, false);
$menu->setRadio(2);
$menu->setEnabled(1, false);
$menu->isEnabled(1);
```

Un exemple complet est fourni dans
[`examples/native-menubar.php`](../examples/native-menubar.php).

#### Raccourcis clavier

```php
$window->shortcut('<Control>q', function () use ($application): void {
    $application->quit();
});

$window->shortcut('F5', function (): void {
    echo "rafraîchir\n";
});
```

Template :

```html
<window title="Raccourcis" width="420" height="320">
    <shortcut key="<Control>o" on-activate="{{ $onOpen }}" />
    <shortcut key="<Control>q" on-activate="{{ $onQuit }}" />
    <box>...</box>
</window>
```

- syntaxe des accélérateurs GTK : `<Control>q`, `<Primary>s`, `<Shift>F5`,
  `F5`, etc. ;
- callbacks sans argument ;
- portée limitée à la fenêtre ;
- un `<shortcut>` dans un fragment est refusé ;
- un accélérateur invalide produit une erreur explicite à l’exécution.

Un exemple complet est fourni dans
[`examples/native-shortcuts.php`](../examples/native-shortcuts.php).

#### Binding bidirectionnel

Les bindings relient un widget à un état applicatif via des callables :

```php
$name = 'Cyonima';
$entry = new Entry('Nom');

$binding = Binding::entry(
    $entry,
    function () use (&$name): string {
        return $name;
    },
    function (string $value) use (&$name): void {
        $name = $value;
    }
);
```

- widget → état : mise à jour immédiate sur `changed` / `toggled` / `selected` ;
- état → widget : appel explicite à `$binding->refresh()` ;
- l’état initial est appliqué à la création du binding.

Fabriques disponibles :

```text
Binding::entry(Entry, getter():string, setter(string))
Binding::label(Label, getter():string)
Binding::check(CheckButton, getter():bool, setter(bool))
Binding::dropIndex(DropDown, getter():int, setter(int))
Binding::dropText(DropDown, getter():string, setter(string))
Binding::listIndex(ListBox, getter():int, setter(int))
Binding::viewIndex(ListView, getter():int, setter(int))
Binding::viewText(ListView, getter():string, setter(string))
```

Notifs de modèle :

```php
$model->onChanged(function (): void {
    echo "modèle modifié\n";
});

$model->onIndexChanged(function (int $position): void {
    echo 'position ', $position, "\n";
});
```

Les bindings `drop*` et `view*` se réabonnent au `StringList` et rejouent
`refresh()` quand le modèle change. Pour l’état applicatif ordinaire, il
n’existe pas encore de notifications de propriétés : appeler `refresh()`
après une mutation.

Un exemple complet est fourni dans
[`examples/native-binding.php`](../examples/native-binding.php).

Le thème peut être chargé par l’application ou déclaré dans le template :

```html
<style>
    #task-window { background: #101418; color: #e6edf3; }
    .task-panel { padding: 16px; }
    .title { font-size: 22px; font-weight: bold; }
</style>
```

```php
$application->loadCss('.task-panel { padding: 16px; }');
```

Le `<style>` d’un template est statique et compilé en `Window::loadCss()`.

Limites :

- une seule `<window>` par template de page ; les includes ne peuvent viser
  que des fragments ;
- `<label>` et `<button>` n’acceptent pas de balises imbriquées ;
- CSS toujours global à l’affichage, mais déclarable dans un template et
  ciblable via `#id` ou `.classe` ;
- listes GTK : `StringList`, `ObjectList`, `DropDown`, `ListBox`,
  `ListView` ; lignes de `ListView` limitées à des libellés et sélection
  simple ;
- menus natifs `GMenu`/`GAction` et popovers de widgets ; éléments cochables,
  radio, icônes, accélérateurs affichés et activation dynamique ; pas de
  sous-groupes radio imbriqués ni de valeurs non scalaires ;
- bindings explicites ; notifications `StringList` automatiques pour
  `DropDown`/`ListView`, mais pas de notifications de propriétés arbitraires ;
- pas de cache de templates : ils sont recompilés à chaque compilation ;
- cycles d’includes indirects non détectés ;
- les expressions restent du PHP du sous-ensemble, analysé statiquement.

Un fragment d’exemple est fourni dans
[`examples/partials/todo-row.ui`](../examples/partials/todo-row.ui).

### Limites de cette première couche

- façade objet et composition par objets disponibles ; widgets limités à la
  fenêtre, la boîte, le libellé, le bouton, l’entrée, la case à cocher, la
  barre de progression, le séparateur, l’image, le conteneur défilant, le
  sélecteur et la liste ;
- callbacks UI acceptant `callable():void`, `callable(bool):void`,
  `callable(string):void` ou `callable(int):void` selon le widget ;
- une seule boucle GTK par programme ; registres dynamiques pour les widgets
  et les modèles de chaînes ;
- CSS global : menus natifs, popovers, raccourcis clavier et bindings
  explicites disponibles ; notifications automatiques limitées aux modèles
  `StringList` ;
- la compilation ELF d’une application UI exige `libgtk-4-dev`.

La façade objet `Cyonima\UI` (`new Button(...)`, `onClicked(...)`) sera
construite au-dessus de cette couche dans une étape ultérieure.

## Utilisation

```bash
# Formulaire : binaire ELF GTK4 (GTK4 de développement requis)
bin/cyonima-compile \
  --project=/chemin/du/projet \
  --form=main-form \
  --emit=elf

# Formulaire : code C seulement
bin/cyonima-compile \
  --project=/chemin/du/projet \
  --form=main-form \
  --emit=c

# PHP du sous-ensemble supporté : binaire autonome
bin/cyonima-compile \
  --project=/chemin/du/projet \
  --php=src/programme.php \
  --emit=elf

# Application GTK4 native : active automatiquement pkg-config gtk4
bin/cyonima-compile \
  --project=/chemin/du/projet \
  --php=examples/native-ui.php \
  --emit=elf

# Template .ui compilé avec l’application
bin/cyonima-compile \
  --project=. \
  --php=examples/native-templates.php \
  --templates=examples/native-todo-list.ui \
  --emit=elf
```

Options :

| Option | Rôle |
|---|---|
| `--project=DIR` | projet contenant `.cyonima/forms/` et `dist/` |
| `--form=NAME` | nom logique du formulaire, `main-form` par défaut |
| `--php=FILE` | fichier PHP du sous-ensemble compilable |
| `--emit=c\|elf` | code C seul, ou binaire natif |
| `--output=PATH` | sortie du binaire |
| `--module=NAME` | active un module natif (`sqlite`, `fs`, `math`, `talib`, `ops`, `audio`, `gamepad`, `gl`, `curl`, `ssh2`), répétable |
| `--sources=PATH` | fichier ou dossier source supplémentaire, répétable |
| `--templates=PATH` | fichier `.ui` ou dossier de templates, répétable |
| `--package=appimage\|flatpak` | compile puis empaquette directement l’application |
| `--help` | aide |

Sorties pour un formulaire :

```text
projet/
└── dist/
    ├── main-form          # binaire ELF (--emit=elf)
    └── native/
        └── main-form.c    # code C généré
```

Sorties pour un fichier PHP :

```text
projet/
└── dist/
    ├── programme          # binaire ELF
    └── native/
        └── programme.php.c
```

Le binaire d’un formulaire dépend de GTK4 à l’exécution. Un programme PHP sans
`ui_*` est autonome ; un programme avec `ui_*` dépend de GTK4 à l’exécution.
La génération C ne requiert que PHP.

## Prérequis

Le compilateur lui-même s’exécute avec PHP 8.3+ et l’extension `ctype`
(fournie par les runtimes AppImage et Flatpak de Cyonima).

Pour `--emit=elf` d’un formulaire ou d’un programme avec `ui_*` :

- `gcc` ou un compilateur C11 ;
- `pkg-config` ;
- les en-têtes GTK4 (`libgtk-4-dev` sur Debian/Ubuntu).

Pour `--emit=elf` d’un fichier PHP sans `ui_*` :

- `gcc` ou un compilateur C11 ;
- `libm` (fournie par la libc).

Sans ces prérequis, `--emit=c` reste disponible. L’IDE signale le manque de
GTK4 de développement et bascule sur la génération C pour les formulaires.

## Depuis l’IDE

Le concepteur d’interface expose le bouton **Compiler en natif**. Il sauvegarde
le formulaire courant, génère le C, puis tente l’ELF. En l’absence de chaîne
GTK4 de développement, le code C est tout de même produit et le message
indique le chemin du fichier.

Le menu **Exécuter → Compiler le fichier en natif** applique le compilateur PHP
au fichier ouvert. En l’absence de `gcc`, le C est généré et le message indique
le chemin.

## API PHP

```php
use Cyonima\Compiler\FormCompiler;
use Cyonima\Compiler\PhpCompiler;

$forms = new FormCompiler('/chemin/du/projet');
$form = $forms->compile('main-form', null, 'c');
echo $form['cPath'];

$php = new PhpCompiler('/chemin/du/projet');
$result = $php->compile('/chemin/du/projet/src/programme.php', null, 'elf');
echo $result['binaryPath'];
```

`compile()` lève `Cyonima\Compiler\CompilerException` lorsque la cible est
introuvable, lorsque la sortie demandée est inconnue, lorsqu’une construction
est hors périmètre, ou lorsque la compilation C échoue. Aucun binaire partiel
n’est présenté comme valide.

## Tests

La suite couvre :

- la génération C des formulaires (`#include <gtk/gtk.h>`) ;
- le placement des contrôles (`gtk_fixed_put`) ;
- les signatures et connexions d’événements ;
- le lexer, le parser et les erreurs de syntaxe du sous-ensemble PHP ;
- l’analyse sémantique (variable inconnue, type incompatible, arguments) ;
- l’IR (labels, sauts, temporaires) ;
- les tableaux indexés, `for`, `foreach` et l’interpolation de chaînes ;
- les tableaux associatifs `string => valeur` et leur copie ;
- `switch`, `match` et `isset` ;
- les exceptions `throw` / `try` / `catch` et leur propagation ;
- les classes, objets, propriétés, constructeurs et méthodes ;
- l’héritage, la covariance des retours, les vtables, les objets en
  paramètres/retours et propriétés ;
- les interfaces, leur héritage multiple, les classes abstraites et appels
  `parent::` ;
- les closures, captures par valeur et arrow functions ;
- l’analyse de flux (affectation définie, retours exhaustifs) ;
- le runtime mémoire (racines, GC mark-sweep, libération à l’arrêt) ;
- la compilation ELF et l’exécution de programmes PHP natifs ;
- la génération et l’exécution d’une application GTK4 via `ui_*` ;
- la compilation ELF des formulaires quand `pkg-config gtk4` est disponible.

Les tests ELF de formulaire et d’UI sont ignorés sur une machine sans en-têtes
GTK4 ; la CI installe `libgtk-4-dev` pour les exécuter sous Xvfb.

## Feuille de route

| Phase | Contenu | État |
|---|---|---|
| 1 | formulaires `.form.json → C GTK4 → ELF` | livré |
| 2 | lexer, parser, AST, IR et backend C du sous-ensemble PHP | livré |
| 3 | runtime natif : mémoire, UI GTK4 | livré, façade objet incluse |
| 4 | modules natifs : SQLite, `libcurl`, `libssh2` | livré |
| 5 | packaging : `--package=appimage` et `--package=flatpak` | livré |
| 6 | templates `.ui` compilés vers la façade GTK | livré |
| 7 | ORM léger : entités, table gateway, transactions | livré |
| 8 | widgets enrichis, CSS global et templates | livré |
| 9 | réduction des limites UI : ids, styles, images, scroll, callbacks d’état | livré |
| 10 | fragments de templates et includes paramétrés | livré |
| 11 | listes GTK, DropDown et modèles de chaînes | livré |
| 12 | modèle métier typé : `Listable` et `ObjectList` | livré |
| 13 | menus popover GTK : `MenuButton` et `Popover` | livré |
| 14 | barre de menus native `GMenu` / `GAction` | livré |
| 15 | raccourcis clavier GTK | livré |
| 16 | items de menu cochables, icônes et accélérateurs | livré |
| 17 | items radio et états dynamiques des menus | livré |
| 18 | binding bidirectionnel widget ↔ état | livré |
| 19 | GtkListView et sélection typée | livré |
| 20 | callables typés avec objets | livré |
| 21 | notifications de modèle et bindings réactifs | livré |
| 22 | relations ORM `BelongsTo` / `HasMany` | livré |
| 23 | composition de widgets et application de démonstration | livré |
| 24 | requêtes préparées SQLite | livré |
| 25 | ORM branché sur les requêtes préparées | livré |
| 26 | eager loading simple | livré |
| 27 | query builder typé | livré |
| 28 | jointures typées `INNER` / `LEFT` | livré |

La façade objet
`Cyonima\UI` repose sur l’héritage, les interfaces, les membres statiques et la
composition par objets. Le
compilateur reste extensible : nouveaux types, nouveaux contrôles et nouvelles
constructions s’ajoutent derrière l’AST et l’IR, sans réécrire le backend C.
