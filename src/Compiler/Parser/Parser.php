<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Parser;

use Cyonima\Compiler\Ast\AppendExpr;
use Cyonima\Compiler\Ast\ArrayExpr;
use Cyonima\Compiler\Ast\ArrayItem;
use Cyonima\Compiler\Ast\AssignExpr;
use Cyonima\Compiler\Ast\BinaryExpr;
use Cyonima\Compiler\Ast\Block;
use Cyonima\Compiler\Ast\ContinueStmt;
use Cyonima\Compiler\Ast\BreakStmt;
use Cyonima\Compiler\Ast\CallableCallExpr;
use Cyonima\Compiler\Ast\CallExpr;
use Cyonima\Compiler\Ast\CatchClause;
use Cyonima\Compiler\Ast\ClassDecl;
use Cyonima\Compiler\Ast\ClassConstantDecl;
use Cyonima\Compiler\Ast\ClassConstantExpr;
use Cyonima\Compiler\Ast\CloneExpr;
use Cyonima\Compiler\Ast\CoalesceAssignExpr;
use Cyonima\Compiler\Ast\CompoundAssignExpr;
use Cyonima\Compiler\Ast\ClosureExpr;
use Cyonima\Compiler\Ast\ConstantExpr;
use Cyonima\Compiler\Ast\DestructureAssignExpr;
use Cyonima\Compiler\Ast\EchoStmt;
use Cyonima\Compiler\Ast\Expr;
use Cyonima\Compiler\Ast\ExpressionStmt;
use Cyonima\Compiler\Ast\ForStmt;
use Cyonima\Compiler\Ast\ForeachStmt;
use Cyonima\Compiler\Ast\FunctionDecl;
use Cyonima\Compiler\Ast\IfStmt;
use Cyonima\Compiler\Ast\IncludeStmt;
use Cyonima\Compiler\Ast\IndexAssignExpr;
use Cyonima\Compiler\Ast\IndexExpr;
use Cyonima\Compiler\Ast\InstanceofExpr;
use Cyonima\Compiler\Ast\InterfaceDecl;
use Cyonima\Compiler\Ast\Literal;
use Cyonima\Compiler\Ast\MatchArm;
use Cyonima\Compiler\Ast\MatchExpr;
use Cyonima\Compiler\Ast\MethodCallExpr;
use Cyonima\Compiler\Ast\MethodDecl;
use Cyonima\Compiler\Ast\NewExpr;
use Cyonima\Compiler\Ast\NullCoalesceExpr;
use Cyonima\Compiler\Ast\Param;
use Cyonima\Compiler\Ast\ParentCallExpr;
use Cyonima\Compiler\Ast\Program;
use Cyonima\Compiler\Ast\PropertyAccessExpr;
use Cyonima\Compiler\Ast\PropertyAssignExpr;
use Cyonima\Compiler\Ast\PropertyDecl;
use Cyonima\Compiler\Ast\ReturnStmt;
use Cyonima\Compiler\Ast\StaticCallExpr;
use Cyonima\Compiler\Ast\StaticPropertyAssignExpr;
use Cyonima\Compiler\Ast\EnumCaseDecl;
use Cyonima\Compiler\Ast\EnumDecl;
use Cyonima\Compiler\Ast\TraitAdaptation;
use Cyonima\Compiler\Ast\TraitDecl;
use Cyonima\Compiler\Ast\StaticPropertyExpr;
use Cyonima\Compiler\Ast\Stmt;
use Cyonima\Compiler\Ast\SwitchCase;
use Cyonima\Compiler\Ast\SwitchStmt;
use Cyonima\Compiler\Ast\TernaryExpr;
use Cyonima\Compiler\Ast\ThrowStmt;
use Cyonima\Compiler\Ast\TryStmt;
use Cyonima\Compiler\Ast\UnaryExpr;
use Cyonima\Compiler\Ast\UpdateExpr;
use Cyonima\Compiler\Ast\VariableExpr;
use Cyonima\Compiler\Ast\WhileStmt;
use Cyonima\Compiler\CompilerException;
use Cyonima\Compiler\Lexer\Lexer;
use Cyonima\Compiler\Lexer\Token;
use Cyonima\Compiler\Lexer\TokenType;

/**
 * Parser descendant récursif du sous-ensemble PHP.
 *
 * La grammaire est volontairement fermée : les constructions reconnues par le
 * lexer mais hors périmètre produisent une erreur de compilation explicite.
 */
final class Parser
{
    private int $current = 0;

    private ?string $namespace = null;

    /** @var array<string, string> */
    private array $imports = [];

    /** @var array<string, string> */
    private array $functionImports = [];

    /** @var array<string, string> */
    private array $constImports = [];

    /** @var array<string, array{type: string, value: mixed}> */
    private array $constants = [];

    /** @var array<string, array{type: string, value: mixed}> */
    private array $classConstantValues = [];

    private ?string $currentClassName = null;

    /** @param list<Token> $tokens */
    public function __construct(private readonly array $tokens)
    {
    }

    public function parse(): Program
    {
        $functions = [];
        $classes = [];
        $interfaces = [];
        $traits = [];
        $enums = [];
        $statements = [];

        $this->parseTopLevel($functions, $classes, $interfaces, $statements, false, $traits, $enums);

        return new Program($functions, $classes, $interfaces, $statements, 1, $this->constants, $traits, $enums);
    }

    /**
     * @param list<FunctionDecl> $functions
     * @param list<ClassDecl> $classes
     * @param list<InterfaceDecl> $interfaces
     * @param list<Stmt> $statements
     * @param list<TraitDecl> $traits
     * @param list<EnumDecl> $enums
     */
    private function parseTopLevel(
        array &$functions,
        array &$classes,
        array &$interfaces,
        array &$statements,
        bool $braced,
        array &$traits = [],
        array &$enums = [],
    ): void {
        $declarationsStarted = false;

        while (!$this->check(TokenType::Eof)) {
            if ($braced && $this->check(TokenType::RightBrace)) {
                return;
            }

            if ($this->match(TokenType::Declare)) {
                $this->parseDeclareRemainder();
                continue;
            }

            if ($this->match(TokenType::NamespaceKeyword)) {
                if ($braced) {
                    throw new CompilerException(
                        "ligne {$this->previous()->line} : namespace imbriqué non supporté",
                    );
                }

                $line = $this->previous()->line;
                $name = null;

                if (!$this->check(TokenType::LeftBrace)) {
                    [$name, $absolute] = $this->parseQualifiedName();

                    if ($absolute) {
                        throw new CompilerException(
                            "ligne {$line} : namespace ne peut pas être absolu",
                        );
                    }
                }

                if ($this->match(TokenType::LeftBrace)) {
                    $savedNamespace = $this->namespace;
                    $savedImports = $this->imports;
                    $savedFunctionImports = $this->functionImports;
                    $savedConstImports = $this->constImports;
                    $this->namespace = $name;
                    $this->imports = [];
                    $this->functionImports = [];
                    $this->constImports = [];
                    $this->parseTopLevel(
                        $functions,
                        $classes,
                        $interfaces,
                        $statements,
                        true,
                        $traits,
                        $enums,
                    );

                    if (!$this->match(TokenType::RightBrace)) {
                        throw new CompilerException(
                            "ligne {$line} : namespace non fermé",
                        );
                    }

                    $this->namespace = $savedNamespace;
                    $this->imports = $savedImports;
                    $this->functionImports = $savedFunctionImports;
                    $this->constImports = $savedConstImports;
                    $declarationsStarted = false;
                    continue;
                }

                $this->consume(TokenType::Semicolon, 'attendu : ; après namespace');
                $this->namespace = $name;
                $this->imports = [];
                $this->functionImports = [];
                $this->constImports = [];
                $declarationsStarted = false;
                continue;
            }

            if ($this->match(TokenType::UseKeyword)) {
                if ($declarationsStarted) {
                    throw new CompilerException(
                        "ligne {$this->previous()->line} : use doit précéder les déclarations",
                    );
                }

                $this->parseUseImport();
                continue;
            }

            $declarationsStarted = true;

            if ($this->check(TokenType::Identifier)
                && strtolower((string) $this->peek()->literal) === 'const') {
                $this->parseConstDeclaration();
                continue;
            }

            if ($this->match(TokenType::Function)) {
                $functions[] = $this->parseFunctionAfterKeyword($this->previous());
                continue;
            }

            if ($this->match(TokenType::AbstractKeyword)) {
                $abstract = $this->previous();

                if ($this->check(TokenType::ReadonlyKeyword)) {
                    throw new CompilerException(
                        "ligne {$abstract->line} : une classe readonly ne peut pas être abstract",
                    );
                }

                $this->consume(TokenType::ClassKeyword, 'attendu : class après abstract');
                $classes[] = $this->parseClassAfterKeyword($abstract, true);
                continue;
            }

            if ($this->match(TokenType::FinalKeyword)) {
                $final = $this->previous();
                $readonly = $this->match(TokenType::ReadonlyKeyword);
                $this->consume(TokenType::ClassKeyword, 'attendu : class après final');
                $classes[] = $this->parseClassAfterKeyword($final, false, true, $readonly);
                continue;
            }

            if ($this->match(TokenType::ReadonlyKeyword)) {
                $readonly = $this->previous();
                $final = $this->match(TokenType::FinalKeyword);
                $this->consume(TokenType::ClassKeyword, 'attendu : class après readonly');
                $classes[] = $this->parseClassAfterKeyword($readonly, false, $final, true);
                continue;
            }

            if ($this->match(TokenType::ClassKeyword)) {
                $classes[] = $this->parseClassAfterKeyword($this->previous(), false);
                continue;
            }

            if ($this->match(TokenType::InterfaceKeyword)) {
                $interfaces[] = $this->parseInterfaceAfterKeyword($this->previous());
                continue;
            }

            if ($this->match(TokenType::TraitKeyword)) {
                $traits[] = $this->parseTraitAfterKeyword($this->previous());
                continue;
            }

            if ($this->match(TokenType::EnumKeyword)) {
                $enums[] = $this->parseEnumAfterKeyword($this->previous());
                continue;
            }

            $statements[] = $this->parseStatement();
        }

        if ($braced) {
            throw new CompilerException('namespace non fermé');
        }
    }

    /** @return array{0: string, 1: bool} */
    private function parseQualifiedName(): array
    {
        $absolute = $this->match(TokenType::Backslash);
        $first = $this->consume(TokenType::Identifier, 'attendu : nom');
        $name = (string) $first->literal;

        while ($this->match(TokenType::Backslash)) {
            $part = $this->consume(
                TokenType::Identifier,
                'attendu : segment de nom après \\',
            );
            $name .= '\\' . $part->literal;
        }

        return [$name, $absolute];
    }

    private function parseUseImport(): void
    {
        $use = $this->previous();
        $mode = 'class';

        if ($this->match(TokenType::Function)) {
            $mode = 'function';
        } elseif ($this->check(TokenType::Identifier)
            && strtolower((string) $this->peek()->literal) === 'const') {
            $this->advance();
            $mode = 'const';
        }

        $this->match(TokenType::Backslash);
        $first = $this->consume(TokenType::Identifier, 'attendu : nom après use');
        $name = (string) $first->literal;
        $grouped = false;

        while ($this->check(TokenType::Backslash)) {
            $this->advance();

            if ($this->check(TokenType::LeftBrace)) {
                $grouped = true;
                $this->advance();
                break;
            }

            $part = $this->consume(
                TokenType::Identifier,
                'attendu : segment de nom après \\',
            );
            $name .= '\\' . $part->literal;
        }

        if ($grouped) {
            while (!$this->check(TokenType::RightBrace)
                && !$this->check(TokenType::Eof)
            ) {
                $this->match(TokenType::Backslash);
                $member = $this->consume(
                    TokenType::Identifier,
                    'attendu : nom dans le groupe use',
                );
                $memberName = $name . '\\' . $member->literal;

                while ($this->match(TokenType::Backslash)) {
                    $part = $this->consume(
                        TokenType::Identifier,
                        'attendu : segment dans le groupe use',
                    );
                    $memberName .= '\\' . $part->literal;
                }

                $segments = explode('\\', $memberName);
                $alias = (string) end($segments);

                if ($this->match(TokenType::As)) {
                    $aliasToken = $this->consume(
                        TokenType::Identifier,
                        'attendu : alias après as',
                    );
                    $alias = (string) $aliasToken->literal;
                }

                $this->registerImport($mode, $memberName, $alias, $use->line);

                if (!$this->match(TokenType::Comma)) {
                    break;
                }
            }

            $this->consume(TokenType::RightBrace, 'attendu : } après le groupe use');
            $this->consume(TokenType::Semicolon, 'attendu : ; après use');

            return;
        }

        $segments = explode('\\', $name);
        $alias = (string) end($segments);

        if ($this->match(TokenType::As)) {
            $aliasToken = $this->consume(
                TokenType::Identifier,
                'attendu : alias après as',
            );
            $alias = (string) $aliasToken->literal;
        }

        $this->consume(TokenType::Semicolon, 'attendu : ; après use');
        $this->registerImport($mode, $name, $alias, $use->line);
    }

    private function registerImport(
        string $mode,
        string $name,
        string $alias,
        int $line,
    ): void {
        $key = strtolower($alias);

        if ($mode === 'function') {
            if (isset($this->functionImports[$key])) {
                throw new CompilerException(
                    "ligne {$line} : alias de fonction dupliqué : {$alias}",
                );
            }

            $this->functionImports[$key] = $name;

            return;
        }

        if ($mode === 'const') {
            if (isset($this->constImports[$alias])) {
                throw new CompilerException(
                    "ligne {$line} : alias de constante dupliqué : {$alias}",
                );
            }

            $this->constImports[$alias] = $name;

            return;
        }

        if (isset($this->imports[$key])) {
            throw new CompilerException(
                "ligne {$line} : alias dupliqué : {$alias}",
            );
        }

        $this->imports[$key] = $name;
    }

    private function resolveClassName(string $name, bool $absolute): string
    {
        if ($absolute) {
            return $name;
        }

        if (in_array(strtolower($name), ['self', 'parent', 'static', 'this'], true)) {
            return $name;
        }

        $segments = explode('\\', $name);
        $first = strtolower($segments[0]);

        if (isset($this->imports[$first])) {
            $segments[0] = $this->imports[$first];

            return implode('\\', $segments);
        }

        if ($this->namespace !== null && $this->namespace !== '') {
            return $this->namespace . '\\' . $name;
        }

        return $name;
    }

    private function qualifyDeclarationName(string $name): string
    {
        if ($this->namespace === null || $this->namespace === '') {
            return $name;
        }

        return $this->namespace . '\\' . $name;
    }

    /** @return array{0: string, 1: ?string} */
    private function resolveFunctionName(string $name, bool $absolute): array
    {
        if ($absolute) {
            return [$name, null];
        }

        if (!str_contains($name, '\\')) {
            $key = strtolower($name);

            if (isset($this->functionImports[$key])) {
                return [$this->functionImports[$key], null];
            }
        }

        if (str_contains($name, '\\')) {
            return [$this->resolveClassName($name, false), null];
        }

        return [$name, $this->namespace];
    }

    private function resolveAnnotationArrayType(string $type): string
    {
        if (preg_match('/^array<([^,<>]+)>$/', $type, $matches) === 1) {
            $element = $matches[1];

            if (!in_array($element, ['int', 'float', 'bool', 'string'], true)
                && $element !== 'callable') {
                $element = $this->resolveClassName(ltrim($element, '\\'), str_starts_with($element, '\\'));
            }

            return 'array<' . $element . '>';
        }

        if (preg_match('/^array<(string|int),([^,<>]+)>$/', $type, $matches) === 1) {
            $key = $matches[1];
            $element = $matches[2];

            if (!in_array($element, ['int', 'float', 'bool', 'string'], true)
                && $element !== 'callable') {
                $element = $this->resolveClassName(ltrim($element, '\\'), str_starts_with($element, '\\'));
            }

            return 'array<' . $key . ',' . $element . '>';
        }

        return $type;
    }

    private function parseDeclareRemainder(): void
    {
        $line = $this->previous()->line;
        $this->consume(TokenType::LeftParen, 'attendu : ( après declare');
        $name = $this->consume(TokenType::Identifier, 'attendu : nom de directive après declare(');
        $this->consume(TokenType::Assign, 'attendu : = dans declare()');
        $value = $this->consume(TokenType::Integer, 'attendu : valeur entière dans declare()');
        $this->consume(TokenType::RightParen, 'attendu : ) après declare()');
        $this->consume(TokenType::Semicolon, 'attendu : ; après declare()');

        if (strtolower((string) $name->literal) !== 'strict_types' || $value->literal !== 1) {
            throw new CompilerException(
                "ligne {$line} : seule la directive declare(strict_types=1) est supportée",
            );
        }
    }

    private function parseFunctionAfterKeyword(Token $keyword): FunctionDecl
    {
        if ($this->check(TokenType::Ampersand)) {
            throw new CompilerException(
                "ligne {$this->peek()->line} : retour par référence non supporté",
            );
        }

        $name = $this->consume(TokenType::Identifier, 'attendu : nom de fonction après function');
        $this->consume(TokenType::LeftParen, 'attendu : ( après le nom de fonction');
        $params = $this->parseParameters();
        $this->consume(TokenType::RightParen, 'attendu : ) après les paramètres');
        $returnType = 'void';

        if ($this->match(TokenType::Colon)) {
            $returnType = $this->parseType();
        }

        $doc = $keyword->docComment;
        $params = $this->applyParamDocblock($params, $doc);
        $returnType = $this->applyReturnDocblock($returnType, $doc);

        $this->consume(TokenType::LeftBrace, 'attendu : { pour le corps de la fonction');
        $body = $this->parseBlockAfterBrace($keyword->line);

        return new FunctionDecl(
            $this->qualifyDeclarationName((string) $name->literal),
            $params,
            $returnType,
            $body,
            $keyword->line,
        );
    }

    private function parseClassAfterKeyword(
        Token $keyword,
        bool $isAbstract,
        bool $isFinal = false,
        bool $isReadonly = false,
    ): ClassDecl {
        $name = $this->consume(TokenType::Identifier, 'attendu : nom de classe après class');
        $declarationName = $this->qualifyDeclarationName((string) $name->literal);
        $parentName = null;

        if ($this->match(TokenType::ExtendsKeyword)) {
            [$parent, $absolute] = $this->parseQualifiedName();
            $parentName = $this->resolveClassName($parent, $absolute);
        }

        $interfaces = [];

        if ($this->match(TokenType::ImplementsKeyword)) {
            do {
                [$interface, $absolute] = $this->parseQualifiedName();
                $interfaces[] = $this->resolveClassName($interface, $absolute);
            } while ($this->match(TokenType::Comma));
        }

        $this->consume(TokenType::LeftBrace, 'attendu : { après le nom de classe');
        $properties = [];
        $methods = [];
        $constants = [];
        $traits = [];
        $traitAdaptations = [];
        $savedClassConstants = $this->classConstantValues;
        $savedClassName = $this->currentClassName;
        $this->classConstantValues = [];
        $this->currentClassName = $declarationName;

        while (!$this->check(TokenType::RightBrace) && !$this->check(TokenType::Eof)) {
            $line = $this->peek()->line;
            $doc = $this->peek()->docComment;
            $memberAbstract = false;
            $memberStatic = false;
            $memberFinal = false;
            $memberReadonly = false;
            $memberVisibility = 'public';

            if ($this->match(TokenType::UseKeyword)) {
                $used = [];

                do {
                    [$trait, $absolute] = $this->parseQualifiedName();
                    $used[] = $this->resolveClassName($trait, $absolute);
                } while ($this->match(TokenType::Comma));

                $traits = array_merge($traits, $used);

                if ($this->match(TokenType::LeftBrace)) {
                    $traitAdaptations = array_merge(
                        $traitAdaptations,
                        $this->parseTraitAdaptations($used),
                    );
                    $this->match(TokenType::Semicolon);
                } else {
                    $this->consume(TokenType::Semicolon, 'attendu : ; après use de trait');
                }

                continue;
            }

            while (true) {
                if ($this->match(TokenType::AbstractKeyword)) {
                    $memberAbstract = true;
                    continue;
                }

                if ($this->match(TokenType::StaticKeyword)) {
                    $memberStatic = true;
                    continue;
                }

                if ($this->match(TokenType::FinalKeyword)) {
                    $memberFinal = true;
                    continue;
                }

                if ($this->match(TokenType::ReadonlyKeyword)) {
                    $memberReadonly = true;
                    continue;
                }

                if ($this->match(
                    TokenType::PublicKeyword,
                    TokenType::PrivateKeyword,
                    TokenType::ProtectedKeyword,
                )) {
                    $memberVisibility = match ($this->previous()->type) {
                        TokenType::PrivateKeyword => 'private',
                        TokenType::ProtectedKeyword => 'protected',
                        default => 'public',
                    };
                    continue;
                }

                break;
            }

            if ($this->check(TokenType::Identifier)
                && strtolower((string) $this->peek()->literal) === 'const') {
                if ($memberStatic) {
                    throw new CompilerException(
                        "ligne {$line} : une constante de classe ne peut pas être static",
                    );
                }

                if ($memberAbstract) {
                    throw new CompilerException(
                        "ligne {$line} : abstract doit précéder une méthode",
                    );
                }

                if ($memberReadonly) {
                    throw new CompilerException(
                        "ligne {$line} : readonly doit précéder une propriété",
                    );
                }

                $this->advance();

                do {
                    $declaredType = null;

                    if (!($this->check(TokenType::Identifier)
                        && $this->peekAt(1)->type === TokenType::Assign)) {
                        $declaredType = $this->parseType();
                    }

                    $constantName = $this->consume(
                        TokenType::Identifier,
                        'attendu : nom de constante après const',
                    );
                    $this->consume(
                        TokenType::Assign,
                        'attendu : = après le nom de constante',
                    );
                    [$type, $value] = $this->evaluateConstantExpression(
                        $this->parseExpression(),
                    );
                    $constants[] = new ClassConstantDecl(
                        (string) $constantName->literal,
                        $type,
                        $value,
                        $memberVisibility,
                        $constantName->line,
                        $declaredType,
                    );
                    $this->classConstantValues[(string) $constantName->literal] = [
                        'type' => $type,
                        'value' => $value,
                    ];
                } while ($this->match(TokenType::Comma));

                $this->consume(TokenType::Semicolon, 'attendu : ; après const');
                continue;
            }

            if ($this->match(TokenType::Function)) {
                if ($memberStatic && $memberAbstract) {
                    throw new CompilerException(
                        "ligne {$line} : méthode static abstraite non supportée",
                    );
                }

                if ($memberReadonly) {
                    throw new CompilerException(
                        "ligne {$line} : readonly doit précéder une propriété",
                    );
                }

                $methods[] = $this->parseMethodAfterFunctionKeyword(
                    $this->previous(),
                    $memberAbstract,
                    $memberStatic,
                    $doc,
                    $memberVisibility,
                    $memberFinal,
                );
                continue;
            }

            if ($memberAbstract) {
                throw new CompilerException(
                    "ligne {$line} : abstract doit précéder une méthode",
                );
            }

            $type = $this->applyPropertyDocblock($this->parseType(), $doc);

            if ($type === 'void') {
                throw new CompilerException(
                    "ligne {$line} : une propriété ne peut pas être de type void",
                );
            }

            $variable = $this->consume(TokenType::Variable, 'attendu : nom de propriété $nom');
            $hasDefault = false;
            $defaultValue = null;
            $defaultType = null;

            if ($this->match(TokenType::Assign)) {
                [$defaultType, $defaultValue] = $this->evaluateConstantExpression(
                    $this->parseExpression(),
                );
                $hasDefault = true;
            }

            $this->consume(TokenType::Semicolon, 'attendu : ; après la propriété');
            $properties[] = new PropertyDecl(
                $type,
                (string) $variable->literal,
                $memberStatic,
                $line,
                $memberVisibility,
                $hasDefault,
                $defaultValue,
                $defaultType,
                $memberReadonly,
            );
        }

        $this->consume(TokenType::RightBrace, 'attendu : } après la classe');
        $this->classConstantValues = $savedClassConstants;
        $this->currentClassName = $savedClassName;

        $properties = $this->materializePromotedProperties(
            $methods,
            $properties,
            $declarationName,
        );

        return new ClassDecl(
            $declarationName,
            $parentName,
            $interfaces,
            $isAbstract,
            $properties,
            $methods,
            $constants,
            $keyword->line,
            $isFinal,
            $traits,
            $traitAdaptations,
            $isReadonly,
        );
    }

    /**
     * @param list<MethodDecl> $methods
     * @param list<PropertyDecl> $properties
     * @return list<PropertyDecl>
     */
    private function materializePromotedProperties(
        array $methods,
        array $properties,
        string $className,
    ): array {
        $names = [];

        foreach ($properties as $property) {
            $names[$property->name] = true;
        }

        foreach ($methods as $method) {
            if ($method->name !== '__construct') {
                continue;
            }

            foreach ($method->params as $param) {
                if (!$param->isPromoted()) {
                    continue;
                }

                if (isset($names[$param->name])) {
                    throw new CompilerException(
                        "ligne {$param->line} : propriété promue dupliquée {$className}::\${$param->name}",
                    );
                }

                $names[$param->name] = true;
                $properties[] = new PropertyDecl(
                    $param->type,
                    $param->name,
                    false,
                    $param->line,
                    (string) $param->visibility,
                    false,
                    null,
                    null,
                    $param->isReadonly,
                );
            }
        }

        return $properties;
    }

    /**
     * @param list<string> $usedTraits
     * @return list<TraitAdaptation>
     */
    private function parseTraitAdaptations(array $usedTraits): array
    {
        $adaptations = [];

        while (!$this->check(TokenType::RightBrace) && !$this->check(TokenType::Eof)) {
            [$trait, $absolute] = $this->parseQualifiedName();
            $trait = $this->resolveClassName($trait, $absolute);

            if (!in_array($trait, $usedTraits, true)) {
                throw new CompilerException(
                    "ligne {$method->line} : trait non utilisé dans cette adaptation : {$trait}",
                );
            }
            $this->consume(TokenType::DoubleColon, 'attendu : :: dans une adaptation de trait');
            $method = $this->consume(
                TokenType::Identifier,
                'attendu : nom de méthode dans une adaptation de trait',
            );

            if ($this->match(TokenType::As)) {
                if ($this->check(TokenType::PublicKeyword)
                    || $this->check(TokenType::PrivateKeyword)
                    || $this->check(TokenType::ProtectedKeyword)) {
                    throw new CompilerException(
                        "ligne {$method->line} : alias de trait avec visibilité non supporté",
                    );
                }

                $alias = $this->consume(
                    TokenType::Identifier,
                    'attendu : alias après as dans une adaptation de trait',
                );
                $this->consume(TokenType::Semicolon, 'attendu : ; après l’alias de trait');
                $adaptations[] = new TraitAdaptation(
                    'alias',
                    $trait,
                    (string) $method->literal,
                    $method->line,
                    [],
                    (string) $alias->literal,
                );
                continue;
            }

            if (!$this->check(TokenType::Identifier)
                || strtolower((string) $this->peek()->literal) !== 'insteadof') {
                throw new CompilerException(
                    "ligne {$method->line} : attendu : as ou insteadof dans une adaptation de trait",
                );
            }

            $this->advance();
            $targets = [];

            do {
                [$target, $targetAbsolute] = $this->parseQualifiedName();
                $targets[] = $this->resolveClassName($target, $targetAbsolute);
            } while ($this->match(TokenType::Comma));

            $this->consume(TokenType::Semicolon, 'attendu : ; après insteadof');
            $adaptations[] = new TraitAdaptation(
                'insteadof',
                $trait,
                (string) $method->literal,
                $method->line,
                $targets,
            );
        }

        $this->consume(TokenType::RightBrace, 'attendu : } après les adaptations de trait');

        return $adaptations;
    }

    private function parseTraitAfterKeyword(Token $keyword): TraitDecl
    {
        $class = $this->parseClassAfterKeyword($keyword, false);

        return new TraitDecl(
            $class->name,
            $class->properties,
            $class->methods,
            $class->constants,
            $keyword->line,
            $class->traits,
            $class->traitAdaptations,
        );
    }

    private function parseEnumAfterKeyword(Token $keyword): EnumDecl
    {
        $name = $this->consume(TokenType::Identifier, 'attendu : nom d’enum après enum');
        $declarationName = $this->qualifyDeclarationName((string) $name->literal);
        $backingType = null;

        if ($this->match(TokenType::Colon)) {
            $backingType = $this->parseType();
        }

        $interfaces = [];

        if ($this->match(TokenType::ImplementsKeyword)) {
            do {
                [$interface, $absolute] = $this->parseQualifiedName();
                $interfaces[] = $this->resolveClassName($interface, $absolute);
            } while ($this->match(TokenType::Comma));
        }

        $this->consume(TokenType::LeftBrace, 'attendu : { après le nom d’enum');
        $cases = [];
        $methods = [];
        $constants = [];
        $traits = [];
        $traitAdaptations = [];
        $savedClassConstants = $this->classConstantValues;
        $savedClassName = $this->currentClassName;
        $this->classConstantValues = [];
        $this->currentClassName = $declarationName;

        while (!$this->check(TokenType::RightBrace) && !$this->check(TokenType::Eof)) {
            $line = $this->peek()->line;
            $doc = $this->peek()->docComment;
            $memberVisibility = 'public';
            $memberStatic = false;
            $memberAbstract = false;
            $memberFinal = false;
            $memberReadonly = false;

            if ($this->match(TokenType::UseKeyword)) {
                $used = [];

                do {
                    [$trait, $absolute] = $this->parseQualifiedName();
                    $used[] = $this->resolveClassName($trait, $absolute);
                } while ($this->match(TokenType::Comma));

                $traits = array_merge($traits, $used);

                if ($this->match(TokenType::LeftBrace)) {
                    $traitAdaptations = array_merge(
                        $traitAdaptations,
                        $this->parseTraitAdaptations($used),
                    );
                    $this->match(TokenType::Semicolon);
                } else {
                    $this->consume(TokenType::Semicolon, 'attendu : ; après use de trait');
                }

                continue;
            }

            while (true) {
                if ($this->match(TokenType::AbstractKeyword)) {
                    $memberAbstract = true;
                    continue;
                }

                if ($this->match(TokenType::StaticKeyword)) {
                    $memberStatic = true;
                    continue;
                }

                if ($this->match(TokenType::FinalKeyword)) {
                    $memberFinal = true;
                    continue;
                }

                if ($this->match(TokenType::ReadonlyKeyword)) {
                    $memberReadonly = true;
                    continue;
                }

                if ($this->match(
                    TokenType::PublicKeyword,
                    TokenType::PrivateKeyword,
                    TokenType::ProtectedKeyword,
                )) {
                    $memberVisibility = match ($this->previous()->type) {
                        TokenType::PrivateKeyword => 'private',
                        TokenType::ProtectedKeyword => 'protected',
                        default => 'public',
                    };
                    continue;
                }

                break;
            }

            if ($this->match(TokenType::Case)) {
                if ($memberStatic || $memberAbstract || $memberFinal || $memberReadonly) {
                    throw new CompilerException(
                        "ligne {$line} : modificateur interdit sur une case d’enum",
                    );
                }

                $case = $this->previous();
                $caseName = $this->consume(
                    TokenType::Identifier,
                    'attendu : nom de case après case',
                );
                $valueType = null;
                $value = null;

                if ($this->match(TokenType::Assign)) {
                    [$valueType, $value] = $this->evaluateConstantExpression(
                        $this->parseExpression(),
                    );
                }

                $this->consume(TokenType::Semicolon, 'attendu : ; après la case d’enum');
                $cases[] = new EnumCaseDecl(
                    (string) $caseName->literal,
                    $case->line,
                    $valueType,
                    $value,
                );
                $this->classConstantValues[(string) $caseName->literal] = [
                    'type' => $declarationName,
                    'value' => count($cases) - 1,
                ];
                continue;
            }

            if ($this->check(TokenType::Identifier)
                && strtolower((string) $this->peek()->literal) === 'const') {
                if ($memberStatic || $memberAbstract || $memberReadonly) {
                    throw new CompilerException(
                        "ligne {$line} : constante d’enum avec modificateur interdit",
                    );
                }

                $this->advance();

                do {
                    $declaredType = null;

                    if (!($this->check(TokenType::Identifier)
                        && $this->peekAt(1)->type === TokenType::Assign)) {
                        $declaredType = $this->parseType();
                    }

                    $constantName = $this->consume(
                        TokenType::Identifier,
                        'attendu : nom de constante après const',
                    );
                    $this->consume(
                        TokenType::Assign,
                        'attendu : = après le nom de constante',
                    );
                    [$type, $value] = $this->evaluateConstantExpression(
                        $this->parseExpression(),
                    );
                    $constants[] = new ClassConstantDecl(
                        (string) $constantName->literal,
                        $type,
                        $value,
                        $memberVisibility,
                        $constantName->line,
                        $declaredType,
                    );
                    $this->classConstantValues[(string) $constantName->literal] = [
                        'type' => $type,
                        'value' => $value,
                    ];
                } while ($this->match(TokenType::Comma));

                $this->consume(TokenType::Semicolon, 'attendu : ; après const');
                continue;
            }

            if ($this->match(TokenType::Function)) {
                if ($memberAbstract || $memberFinal || $memberReadonly) {
                    throw new CompilerException(
                        "ligne {$line} : abstract/final/readonly interdits sur une méthode d’enum",
                    );
                }

                $methods[] = $this->parseMethodAfterFunctionKeyword(
                    $this->previous(),
                    false,
                    $memberStatic,
                    $doc,
                    $memberVisibility,
                    false,
                );
                continue;
            }

            throw new CompilerException(
                "ligne {$line} : attendu : case, const ou méthode dans un enum",
            );
        }

        $this->consume(TokenType::RightBrace, 'attendu : } après l’enum');
        $this->classConstantValues = $savedClassConstants;
        $this->currentClassName = $savedClassName;

        return new EnumDecl(
            $declarationName,
            $cases,
            $keyword->line,
            $backingType,
            $methods,
            $constants,
            $traits,
            $traitAdaptations,
            $interfaces,
        );
    }

    private function parseInterfaceAfterKeyword(Token $keyword): InterfaceDecl
    {
        $name = $this->consume(TokenType::Identifier, 'attendu : nom d’interface');
        $declarationName = $this->qualifyDeclarationName((string) $name->literal);
        $parents = [];

        if ($this->match(TokenType::ExtendsKeyword)) {
            do {
                [$parent, $absolute] = $this->parseQualifiedName();
                $parents[] = $this->resolveClassName($parent, $absolute);
            } while ($this->match(TokenType::Comma));
        }

        $this->consume(TokenType::LeftBrace, 'attendu : { après le nom d’interface');
        $methods = [];
        $constants = [];
        $savedClassConstants = $this->classConstantValues;
        $savedClassName = $this->currentClassName;
        $this->classConstantValues = [];
        $this->currentClassName = $declarationName;

        while (!$this->check(TokenType::RightBrace) && !$this->check(TokenType::Eof)) {
            $line = $this->peek()->line;
            $doc = $this->peek()->docComment;
            $visibility = 'public';

            while (true) {
                if ($this->match(TokenType::AbstractKeyword)) {
                    continue;
                }

                if ($this->match(
                    TokenType::PublicKeyword,
                    TokenType::PrivateKeyword,
                    TokenType::ProtectedKeyword,
                )) {
                    $visibility = match ($this->previous()->type) {
                        TokenType::PrivateKeyword => 'private',
                        TokenType::ProtectedKeyword => 'protected',
                        default => 'public',
                    };
                    continue;
                }

                break;
            }

            if ($this->match(TokenType::StaticKeyword)) {
                throw new CompilerException(
                    "ligne {$line} : membre static interdit dans une interface",
                );
            }

            if ($this->check(TokenType::Identifier)
                && strtolower((string) $this->peek()->literal) === 'const') {
                if ($visibility !== 'public') {
                    throw new CompilerException(
                        "ligne {$line} : une constante d’interface doit être public",
                    );
                }

                $this->advance();

                do {
                    $declaredType = null;

                    if (!($this->check(TokenType::Identifier)
                        && $this->peekAt(1)->type === TokenType::Assign)) {
                        $declaredType = $this->parseType();
                    }

                    $constantName = $this->consume(
                        TokenType::Identifier,
                        'attendu : nom de constante après const',
                    );
                    $this->consume(
                        TokenType::Assign,
                        'attendu : = après le nom de constante',
                    );
                    [$type, $value] = $this->evaluateConstantExpression(
                        $this->parseExpression(),
                    );
                    $constants[] = new ClassConstantDecl(
                        (string) $constantName->literal,
                        $type,
                        $value,
                        'public',
                        $constantName->line,
                        $declaredType,
                    );
                    $this->classConstantValues[(string) $constantName->literal] = [
                        'type' => $type,
                        'value' => $value,
                    ];
                } while ($this->match(TokenType::Comma));

                $this->consume(TokenType::Semicolon, 'attendu : ; après const');
                continue;
            }

            if (!$this->match(TokenType::Function)) {
                throw new CompilerException(
                    "ligne {$line} : une interface ne peut contenir que des méthodes et des constantes",
                );
            }

            $methods[] = $this->parseMethodAfterFunctionKeyword(
                $this->previous(),
                true,
                false,
                $doc,
            );
        }

        $this->consume(TokenType::RightBrace, 'attendu : } après l’interface');
        $this->classConstantValues = $savedClassConstants;
        $this->currentClassName = $savedClassName;

        return new InterfaceDecl(
            $declarationName,
            $parents,
            $methods,
            $constants,
            $keyword->line,
        );
    }

    private function parseMethodAfterFunctionKeyword(
        Token $keyword,
        bool $isAbstract,
        bool $isStatic = false,
        ?string $doc = null,
        string $visibility = 'public',
        bool $isFinal = false,
    ): MethodDecl {
        if ($this->check(TokenType::Ampersand)) {
            throw new CompilerException(
                "ligne {$this->peek()->line} : retour par référence non supporté",
            );
        }

        $name = $this->consume(TokenType::Identifier, 'attendu : nom de méthode après function');

        if ($isStatic && $name->literal === '__construct') {
            throw new CompilerException(
                "ligne {$name->line} : __construct ne peut pas être static",
            );
        }

        $this->consume(TokenType::LeftParen, 'attendu : ( après le nom de méthode');
        $params = $this->parseParameters(true, true, true);
        $this->consume(TokenType::RightParen, 'attendu : ) après les paramètres');

        foreach ($params as $param) {
            if (!$param->isPromoted()) {
                continue;
            }

            if ($name->literal !== '__construct') {
                throw new CompilerException(
                    "ligne {$param->line} : promotion de propriété réservée à __construct",
                );
            }

            if ($isAbstract) {
                throw new CompilerException(
                    "ligne {$param->line} : promotion de propriété interdite dans un constructeur abstrait",
                );
            }
        }

        $returnType = 'void';

        if ($this->match(TokenType::Colon)) {
            $returnType = $this->parseType();
        }

        $doc = $keyword->docComment ?? $doc;
        $params = $this->applyParamDocblock($params, $doc);
        $returnType = $this->applyReturnDocblock($returnType, $doc);

        $body = null;

        if ($this->match(TokenType::Semicolon)) {
            if (!$isAbstract) {
                throw new CompilerException(
                    "ligne {$keyword->line} : méthode sans corps : ajoutez abstract",
                );
            }
        } else {
            if ($isAbstract) {
                throw new CompilerException(
                    "ligne {$keyword->line} : une méthode abstraite ne peut pas avoir de corps",
                );
            }

            $this->consume(TokenType::LeftBrace, 'attendu : { pour le corps de la méthode');
            $body = $this->parseBlockAfterBrace($keyword->line);
        }

        return new MethodDecl(
            (string) $name->literal,
            $params,
            $returnType,
            $body,
            $isAbstract,
            $isStatic,
            $keyword->line,
            $visibility,
            $isFinal,
        );
    }

    private function parseStatement(): Stmt
    {
        $token = $this->peek();

        if ($this->match(TokenType::LeftBrace)) {
            return $this->parseBlockAfterBrace($token->line);
        }

        if ($this->match(TokenType::RequireKeyword, TokenType::IncludeKeyword)) {
            $keyword = $this->previous();
            $path = $this->peek();
            $literal = null;

            if ($path->type === TokenType::String) {
                $literal = (string) $path->literal;
            } elseif ($path->type === TokenType::InterpolatedString
                && is_array($path->literal)) {
                $parts = [];

                foreach ($path->literal as $part) {
                    if (($part['kind'] ?? null) !== 'literal') {
                        $parts = null;
                        break;
                    }

                    $parts[] = (string) $part['value'];
                }

                if ($parts !== null) {
                    $literal = implode('', $parts);
                }
            }

            if ($literal === null) {
                throw new CompilerException(
                    "ligne {$keyword->line} : include/require attend un chemin littéral",
                );
            }

            $this->advance();
            $this->consume(TokenType::Semicolon, 'attendu : ; après include/require');

            return new IncludeStmt(
                $literal,
                $keyword->type === TokenType::RequireKeyword,
                $keyword->line,
            );
        }

        if ($this->match(TokenType::If)) {
            return $this->parseIfAfterKeyword($token);
        }

        if ($this->match(TokenType::While)) {
            return $this->parseWhileAfterKeyword($token);
        }

        if ($this->match(TokenType::For)) {
            return $this->parseForAfterKeyword($token);
        }

        if ($this->match(TokenType::ForEach)) {
            return $this->parseForeachAfterKeyword($token);
        }

        if ($this->match(TokenType::Switch)) {
            return $this->parseSwitchAfterKeyword($token);
        }

        if ($this->match(TokenType::Break)) {
            $this->consume(TokenType::Semicolon, 'attendu : ; après break');

            return new BreakStmt($token->line);
        }

        if ($this->match(TokenType::Continue)) {
            $this->consume(TokenType::Semicolon, 'attendu : ; après continue');

            return new ContinueStmt($token->line);
        }

        if ($this->match(TokenType::Try)) {
            return $this->parseTryAfterKeyword($token);
        }

        if ($this->match(TokenType::Throw)) {
            $value = $this->parseExpression();
            $this->consume(TokenType::Semicolon, 'attendu : ; après throw');

            return new ThrowStmt($value, $token->line);
        }

        if ($this->match(TokenType::Finally)) {
            throw new CompilerException(
                "ligne {$token->line} : finally doit suivre try/catch",
            );
        }

        if ($this->match(TokenType::Case, TokenType::Default)) {
            throw new CompilerException(
                "ligne {$token->line} : {$this->previous()->lexeme} hors switch",
            );
        }

        if ($this->match(TokenType::Return)) {
            return $this->parseReturnAfterKeyword($token);
        }

        if ($this->match(TokenType::Echo)) {
            return $this->parseEchoAfterKeyword($token);
        }

        if ($this->match(TokenType::Function)) {
            throw new CompilerException(
                "ligne {$token->line} : fonction imbriquée non supportée",
            );
        }

        return $this->parseExpressionStatement();
    }

    private function parseBlockAfterBrace(int $line): Block
    {
        $statements = [];

        while (!$this->check(TokenType::RightBrace) && !$this->check(TokenType::Eof)) {
            $statements[] = $this->parseStatement();
        }

        $this->consume(TokenType::RightBrace, 'attendu : } pour fermer le bloc');

        return new Block($statements, $line);
    }

    private function parseIfAfterKeyword(Token $keyword): IfStmt
    {
        $condition = $this->parseParenthesizedExpression();
        $then = $this->parseStatement();
        $root = new IfStmt($condition, $then, $keyword->line);
        $current = $root;

        while ($this->match(TokenType::ElseIf)) {
            $elseIf = $this->previous();
            $condition = $this->parseParenthesizedExpression();
            $body = $this->parseStatement();
            $next = new IfStmt($condition, $body, $elseIf->line);
            $current->else = $next;
            $current = $next;
        }

        if ($this->match(TokenType::Else)) {
            $current->else = $this->parseStatement();
        }

        return $root;
    }

    private function parseWhileAfterKeyword(Token $keyword): WhileStmt
    {
        $condition = $this->parseParenthesizedExpression();
        $body = $this->parseStatement();

        return new WhileStmt($condition, $body, $keyword->line);
    }

    private function parseForAfterKeyword(Token $keyword): ForStmt
    {
        $this->consume(TokenType::LeftParen, 'attendu : ( après for');

        $init = $this->check(TokenType::Semicolon) ? null : $this->parseExpression();
        $this->consume(TokenType::Semicolon, 'attendu : ; après l’initialisation de for');

        $condition = $this->check(TokenType::Semicolon) ? null : $this->parseExpression();
        $this->consume(TokenType::Semicolon, 'attendu : ; après la condition de for');

        $step = $this->check(TokenType::RightParen) ? null : $this->parseExpression();
        $this->consume(TokenType::RightParen, 'attendu : ) après for');

        $body = $this->parseStatement();

        return new ForStmt($init, $condition, $step, $body, $keyword->line);
    }

    private function parseForeachAfterKeyword(Token $keyword): ForeachStmt
    {
        $this->consume(TokenType::LeftParen, 'attendu : ( après foreach');
        $iterable = $this->parseExpression();
        $this->consume(TokenType::As, 'attendu : as dans foreach');

        if ($this->check(TokenType::Ampersand)) {
            throw new CompilerException(
                "ligne {$this->peek()->line} : foreach par référence non supporté",
            );
        }

        $first = $this->consume(TokenType::Variable, 'attendu : variable après foreach ... as');
        $keyName = null;
        $value = $first;

        if ($this->match(TokenType::Arrow)) {
            $keyName = (string) $first->literal;

            if ($this->check(TokenType::Ampersand)) {
                throw new CompilerException(
                    "ligne {$this->peek()->line} : foreach par référence non supporté",
                );
            }

            $value = $this->consume(TokenType::Variable, 'attendu : variable de valeur après =>');
        }

        $this->consume(TokenType::RightParen, 'attendu : ) après foreach');
        $body = $this->parseStatement();

        return new ForeachStmt(
            $iterable,
            $keyName,
            (string) $value->literal,
            $body,
            $keyword->line,
        );
    }

    private function parseSwitchAfterKeyword(Token $keyword): SwitchStmt
    {
        $this->consume(TokenType::LeftParen, 'attendu : ( après switch');
        $subject = $this->parseExpression();
        $this->consume(TokenType::RightParen, 'attendu : ) après switch');
        $this->consume(TokenType::LeftBrace, 'attendu : { après switch');
        $cases = [];

        while (!$this->check(TokenType::RightBrace) && !$this->check(TokenType::Eof)) {
            $line = $this->peek()->line;

            if ($this->match(TokenType::Case)) {
                $condition = $this->parseExpression();
                $this->consume(TokenType::Colon, 'attendu : : après case');
                $cases[] = new SwitchCase(
                    $condition,
                    $this->parseCaseStatements(),
                    $line,
                );
                continue;
            }

            if ($this->match(TokenType::Default)) {
                $this->consume(TokenType::Colon, 'attendu : : après default');
                $cases[] = new SwitchCase(
                    null,
                    $this->parseCaseStatements(),
                    $line,
                );
                continue;
            }

            throw new CompilerException(
                "ligne {$line} : case ou default attendu dans switch",
            );
        }

        $this->consume(TokenType::RightBrace, 'attendu : } après switch');

        return new SwitchStmt($subject, $cases, $keyword->line);
    }

    /** @return list<Stmt> */
    private function parseCaseStatements(): array
    {
        $statements = [];

        while (!$this->check(TokenType::Case)
            && !$this->check(TokenType::Default)
            && !$this->check(TokenType::RightBrace)
            && !$this->check(TokenType::Eof)) {
            $statements[] = $this->parseStatement();
        }

        return $statements;
    }

    private function parseTryAfterKeyword(Token $keyword): TryStmt
    {
        $this->consume(TokenType::LeftBrace, 'attendu : { après try');
        $body = $this->parseBlockAfterBrace($keyword->line);
        $catches = [];

        while ($this->match(TokenType::Catch)) {
            $catch = $this->previous();
            $this->consume(TokenType::LeftParen, 'attendu : ( après catch');
            $types = [$this->parseAtomicType()];

            while ($this->match(TokenType::Pipe)) {
                $types[] = $this->parseAtomicType();
            }

            $variable = $this->consume(
                TokenType::Variable,
                'attendu : variable après le type de catch',
            );
            $this->consume(TokenType::RightParen, 'attendu : ) après catch');
            $this->consume(TokenType::LeftBrace, 'attendu : { après catch');
            $catchBody = $this->parseBlockAfterBrace($catch->line);
            $catches[] = new CatchClause(
                $types,
                (string) $variable->literal,
                $catchBody,
                $catch->line,
            );
        }

        $finally = null;

        if ($this->match(TokenType::Finally)) {
            $this->consume(TokenType::LeftBrace, 'attendu : { après finally');
            $finally = $this->parseBlockAfterBrace($keyword->line);
        }

        if ($catches === [] && $finally === null) {
            throw new CompilerException(
                "ligne {$keyword->line} : try doit avoir au moins un catch ou un finally",
            );
        }

        return new TryStmt($body, $catches, $finally, $keyword->line);
    }

    private function parseReturnAfterKeyword(Token $keyword): ReturnStmt
    {
        if ($this->match(TokenType::Semicolon)) {
            return new ReturnStmt(null, $keyword->line);
        }

        $value = $this->parseExpression();
        $this->consume(TokenType::Semicolon, 'attendu : ; après return');

        return new ReturnStmt($value, $keyword->line);
    }

    private function parseEchoAfterKeyword(Token $keyword): EchoStmt
    {
        $expressions = [$this->parseExpression()];

        while ($this->match(TokenType::Comma)) {
            $expressions[] = $this->parseExpression();
        }

        $this->consume(TokenType::Semicolon, 'attendu : ; après echo');

        return new EchoStmt($expressions, $keyword->line);
    }

    private function parseExpressionStatement(): ExpressionStmt
    {
        $line = $this->peek()->line;
        $expression = $this->parseExpression();
        $this->consume(TokenType::Semicolon, 'attendu : ; après l’expression');

        return new ExpressionStmt($expression, $line);
    }

    private function parseParenthesizedExpression(): Expr
    {
        $this->consume(TokenType::LeftParen, 'attendu : (');
        $expression = $this->parseExpression();
        $this->consume(TokenType::RightParen, 'attendu : )');
        $expression->parenthesized = true;

        return $expression;
    }

    private function parseExpression(): Expr
    {
        return $this->parseAssignment();
    }

    private function parseAssignment(): Expr
    {
        if ($this->check(TokenType::LeftBracket) && $this->looksLikeDestructuring()) {
            $line = $this->peek()->line;
            $entries = $this->parseDestructuringPattern();
            $this->consume(TokenType::Assign, 'attendu : = après la destructuration');
            $value = $this->parseAssignment();

            return new DestructureAssignExpr($entries, $value, $line);
        }

        $expression = $this->parseTernary();
        if ($this->match(TokenType::CoalesceAssign)) {
            $operator = $this->previous();

            return new CoalesceAssignExpr(
                $expression,
                $this->parseAssignment(),
                $operator->line,
            );
        }

        $compound = match ($this->peek()->type) {
            TokenType::PlusAssign => '+',
            TokenType::MinusAssign => '-',
            TokenType::StarAssign => '*',
            TokenType::SlashAssign => '/',
            TokenType::PercentAssign => '%',
            TokenType::DotAssign => '.',
            default => null,
        };

        if ($compound !== null) {
            $operator = $this->advance();

            return new CompoundAssignExpr(
                $compound,
                $expression,
                $this->parseAssignment(),
                $operator->line,
            );
        }

        if ($this->match(TokenType::Assign)) {
            $operator = $this->previous();
            $value = $this->parseAssignment();

            if ($expression instanceof VariableExpr) {
                return new AssignExpr($expression->name, $value, $operator->line);
            }

            if ($expression instanceof PropertyAccessExpr) {
                if ($expression->nullsafe) {
                    throw new CompilerException(
                        "ligne {$operator->line} : affectation via ?-> non supportée",
                    );
                }

                return new PropertyAssignExpr(
                    $expression->object,
                    $expression->property,
                    $value,
                    $operator->line,
                );
            }

            if ($expression instanceof StaticPropertyExpr) {
                return new StaticPropertyAssignExpr(
                    $expression->className,
                    $expression->property,
                    $value,
                    $operator->line,
                );
            }

            if ($expression instanceof IndexExpr) {
                if ($expression->index === null) {
                    return new AppendExpr($expression->array, $value, $operator->line);
                }

                return new IndexAssignExpr(
                    $expression->array,
                    $expression->index,
                    $value,
                    $operator->line,
                );
            }

            throw new CompilerException(
                "ligne {$operator->line} : cible d’affectation non supportée",
            );
        }

        return $expression;
    }

    private function looksLikeDestructuring(): bool
    {
        $depth = 0;
        $count = count($this->tokens);

        for ($index = $this->current; $index < $count; $index++) {
            $type = $this->tokens[$index]->type;

            if ($type === TokenType::LeftBracket) {
                $depth++;
                continue;
            }

            if ($type === TokenType::RightBracket) {
                $depth--;

                if ($depth === 0) {
                    return ($this->tokens[$index + 1]->type ?? TokenType::Eof)
                        === TokenType::Assign;
                }

                continue;
            }

            if ($type === TokenType::Semicolon || $type === TokenType::Eof) {
                return false;
            }
        }

        return false;
    }

    /** @return list<array{key: null|Literal, variable: null|VariableExpr, default: null|Expr}> */
    private function parseDestructuringPattern(): array
    {
        $this->consume(TokenType::LeftBracket, 'attendu : [ pour la destructuration');
        $entries = [];

        while (!$this->check(TokenType::RightBracket)) {
            if ($this->match(TokenType::Comma)) {
                $entries[] = ['key' => null, 'variable' => null, 'default' => null];
                continue;
            }

            $first = $this->parseCoalesce();

            if ($this->match(TokenType::Arrow)) {
                if (!$first instanceof Literal
                    || !in_array($first->literalType, ['int', 'string'], true)) {
                    throw new CompilerException(
                        "ligne {$first->line} : clé de destructuration littérale attendue",
                    );
                }

                $variable = $this->consume(
                    TokenType::Variable,
                    'attendu : variable après la clé de destructuration',
                );
                $target = new VariableExpr((string) $variable->literal, $variable->line);
                $default = null;

                if ($this->match(TokenType::Assign)) {
                    $default = $this->parseExpression();
                }

                $entries[] = [
                    'key' => $first,
                    'variable' => $target,
                    'default' => $default,
                ];
            } else {
                if (!$first instanceof VariableExpr) {
                    throw new CompilerException(
                        "ligne {$first->line} : variable attendue dans la destructuration",
                    );
                }

                $default = null;

                if ($this->match(TokenType::Assign)) {
                    $default = $this->parseExpression();
                }

                $entries[] = [
                    'key' => null,
                    'variable' => $first,
                    'default' => $default,
                ];
            }

            if (!$this->match(TokenType::Comma)) {
                break;
            }
        }

        $this->consume(TokenType::RightBracket, 'attendu : ] après la destructuration');

        return $entries;
    }

    private function parseTernary(): Expr
    {
        $condition = $this->parseCoalesce();

        if (!$this->match(TokenType::Question)) {
            return $condition;
        }

        $operator = $this->previous();
        $then = null;

        if ($this->match(TokenType::Colon)) {
            $otherwise = $this->parseAssignment();
        } else {
            $then = $this->parseAssignment();

            if ($then instanceof TernaryExpr && !$then->parenthesized) {
                throw new CompilerException(
                    "ligne {$operator->line} : ternaire non associatif, utilisez des parenthèses",
                );
            }

            $this->consume(TokenType::Colon, 'attendu : : dans une expression ternaire');
            $otherwise = $this->parseAssignment();
        }

        if ($otherwise instanceof TernaryExpr && !$otherwise->parenthesized) {
            throw new CompilerException(
                "ligne {$operator->line} : ternaire non associatif, utilisez des parenthèses",
            );
        }

        return new TernaryExpr($condition, $then, $otherwise, $operator->line);
    }

    private function parseCoalesce(): Expr
    {
        $expression = $this->parseOr();

        if ($this->match(TokenType::Coalesce)) {
            $operator = $this->previous();

            return new NullCoalesceExpr(
                $expression,
                $this->parseCoalesce(),
                $operator->line,
            );
        }

        return $expression;
    }

    private function parseOr(): Expr
    {
        $expression = $this->parseAnd();

        while ($this->match(TokenType::OrOr)) {
            $operator = $this->previous();
            $expression = new BinaryExpr('||', $expression, $this->parseAnd(), $operator->line);
        }

        return $expression;
    }

    private function parseAnd(): Expr
    {
        $expression = $this->parseEquality();

        while ($this->match(TokenType::AndAnd)) {
            $operator = $this->previous();
            $expression = new BinaryExpr('&&', $expression, $this->parseEquality(), $operator->line);
        }

        return $expression;
    }

    private function parseEquality(): Expr
    {
        $expression = $this->parseComparison();

        while ($this->match(
            TokenType::Equal,
            TokenType::NotEqual,
            TokenType::Identical,
            TokenType::NotIdentical,
        )) {
            $operator = $this->previous();
            $expression = new BinaryExpr(
                $operator->lexeme,
                $expression,
                $this->parseComparison(),
                $operator->line,
            );
        }

        return $expression;
    }

    private function parseComparison(): Expr
    {
        $expression = $this->parseTerm();

        if ($this->match(TokenType::InstanceofKeyword)) {
            $operator = $this->previous();
            [$className, $absolute] = $this->parseQualifiedName();
            $expression = new InstanceofExpr(
                $expression,
                $this->resolveClassName($className, $absolute),
                $operator->line,
            );
        }

        while ($this->match(
            TokenType::Less,
            TokenType::LessEqual,
            TokenType::Greater,
            TokenType::GreaterEqual,
        )) {
            $operator = $this->previous();
            $expression = new BinaryExpr(
                $operator->lexeme,
                $expression,
                $this->parseTerm(),
                $operator->line,
            );
        }

        return $expression;
    }

    private function parseTerm(): Expr
    {
        $expression = $this->parseFactor();

        while ($this->match(TokenType::Plus, TokenType::Minus, TokenType::Dot)) {
            $operator = $this->previous();
            $expression = new BinaryExpr(
                $operator->lexeme,
                $expression,
                $this->parseFactor(),
                $operator->line,
            );
        }

        return $expression;
    }

    private function parseFactor(): Expr
    {
        $expression = $this->parseUnary();

        while ($this->match(TokenType::Star, TokenType::Slash, TokenType::Percent)) {
            $operator = $this->previous();
            $expression = new BinaryExpr(
                $operator->lexeme,
                $expression,
                $this->parseUnary(),
                $operator->line,
            );
        }

        return $expression;
    }

    private function parseUnary(): Expr
    {
        if ($this->match(TokenType::CloneKeyword)) {
            $operator = $this->previous();

            return new CloneExpr($this->parseUnary(), $operator->line);
        }

        if ($this->match(TokenType::PlusPlus, TokenType::MinusMinus)) {
            $operator = $this->previous();

            return new UpdateExpr(
                $operator->type === TokenType::PlusPlus ? '++' : '--',
                true,
                $this->parseUnary(),
                $operator->line,
            );
        }

        if ($this->match(TokenType::Bang, TokenType::Minus, TokenType::Plus)) {
            $operator = $this->previous();

            return new UnaryExpr($operator->lexeme, $this->parseUnary(), $operator->line);
        }

        return $this->parsePostfix();
    }

    private function parsePostfix(): Expr
    {
        $expression = $this->parsePrimary();

        while (true) {
            if ($this->match(TokenType::LeftBracket)) {
                $line = $this->previous()->line;

                if (!$expression instanceof VariableExpr
                    && !$expression instanceof PropertyAccessExpr
                    && !$expression instanceof IndexExpr
                ) {
                    throw new CompilerException(
                        "ligne {$line} : index imbriqué ou appel indexé non supporté",
                    );
                }

                $index = null;

                if (!$this->check(TokenType::RightBracket)) {
                    $index = $this->parseExpression();
                }

                $this->consume(TokenType::RightBracket, 'attendu : ] après l’index');
                $expression = new IndexExpr($expression, $index, $line);
                continue;
            }

            $objectArrow = $this->match(TokenType::ObjectArrow);
            $nullsafeArrow = !$objectArrow && $this->match(TokenType::NullsafeArrow);

            if ($objectArrow || $nullsafeArrow) {
                $line = $this->previous()->line;
                $nullsafeChain = $nullsafeArrow || $expression->nullsafeChain;
                $name = $this->consume(
                    TokenType::Identifier,
                    $nullsafeArrow
                        ? 'attendu : nom de propriété ou méthode après ?->'
                        : 'attendu : nom de propriété ou méthode après ->',
                );

                if ($this->match(TokenType::LeftParen)) {
                    [$arguments, $argumentNames] = $this->parseArgumentList(
                        'attendu : ) après les arguments',
                    );
                    $expression = new MethodCallExpr(
                        $expression,
                        (string) $name->literal,
                        $arguments,
                        $line,
                        $nullsafeArrow,
                    );
                    $expression->argumentNames = $argumentNames;
                    $expression->nullsafeChain = $nullsafeChain;
                    continue;
                }

                $expression = new PropertyAccessExpr(
                    $expression,
                    (string) $name->literal,
                    $line,
                    $nullsafeArrow,
                );
                $expression->nullsafeChain = $nullsafeChain;
                continue;
            }

            if ($this->match(TokenType::LeftParen)) {
                $line = $this->previous()->line;

                if (!$expression instanceof VariableExpr) {
                    throw new CompilerException(
                        "ligne {$line} : seul un appel de closure via variable est supporté",
                    );
                }

                [$arguments, $argumentNames] = $this->parseArgumentList(
                    'attendu : ) après les arguments',
                );
                $expression = new CallableCallExpr(
                    $expression,
                    $arguments,
                    $line,
                );
                $expression->argumentNames = $argumentNames;
                continue;
            }

            break;
        }

        if ($this->match(TokenType::PlusPlus, TokenType::MinusMinus)) {
            $operator = $this->previous();

            return new UpdateExpr(
                $operator->type === TokenType::PlusPlus ? '++' : '--',
                false,
                $expression,
                $operator->line,
            );
        }

        return $expression;
    }

    private static function parseExpressionFragment(string $source, int $line): Expr
    {
        $tokens = (new Lexer('<?php ' . $source))->tokenize();
        $parser = new self($tokens);

        try {
            $expression = $parser->parseExpression();
        } catch (CompilerException $exception) {
            throw new CompilerException(
                "ligne {$line} : expression d’interpolation invalide : "
                . $exception->getMessage(),
            );
        }

        if (!$parser->check(TokenType::Eof)) {
            throw new CompilerException(
                "ligne {$line} : expression d’interpolation invalide",
            );
        }

        return $expression;
    }

    private function parsePrimary(): Expr
    {
        if ($this->match(TokenType::Function)) {
            return $this->parseAnonymousFunctionAfterKeyword($this->previous());
        }

        if ($this->match(TokenType::FnKeyword)) {
            return $this->parseArrowFunctionAfterKeyword($this->previous());
        }

        if ($this->match(TokenType::Integer, TokenType::Float, TokenType::String)) {
            $token = $this->previous();
            $type = match ($token->type) {
                TokenType::Integer => 'int',
                TokenType::Float => 'float',
                default => 'string',
            };

            return new Literal($token->literal, $type, $token->line);
        }

        if ($this->match(TokenType::InterpolatedString)) {
            $token = $this->previous();
            $parts = $token->literal;

            if ($parts === []) {
                return new Literal('', 'string', $token->line);
            }

            if (count($parts) === 1 && $parts[0]['kind'] === 'literal') {
                return new Literal((string) $parts[0]['value'], 'string', $token->line);
            }

            $expression = new Literal('', 'string', $token->line);

            foreach ($parts as $part) {
                $partExpression = match ($part['kind']) {
                    'variable' => new VariableExpr((string) $part['value'], $token->line),
                    'code' => self::parseExpressionFragment(
                        (string) $part['value'],
                        $token->line,
                    ),
                    default => new Literal((string) $part['value'], 'string', $token->line),
                };
                $expression = new BinaryExpr('.', $expression, $partExpression, $token->line);
            }

            return $expression;
        }

        if ($this->match(TokenType::LeftBracket)) {
            $line = $this->previous()->line;

            return new ArrayExpr($this->parseArrayElements(TokenType::RightBracket), $line);
        }

        if ($this->match(TokenType::Match)) {
            return $this->parseMatchAfterKeyword($this->previous());
        }

        if ($this->match(TokenType::NewKeyword)) {
            $token = $this->previous();
            [$rawName, $absolute] = $this->parseQualifiedName();
            $className = $this->resolveClassName($rawName, $absolute);
            $this->consume(TokenType::LeftParen, 'attendu : ( après le nom de classe');
            [$arguments, $argumentNames] = $this->parseArgumentList(
                'attendu : ) après les arguments de new',
            );
            $expression = new NewExpr($className, $arguments, $token->line);
            $expression->argumentNames = $argumentNames;

            return $expression;
        }

        if ($this->match(TokenType::ParentKeyword)) {
            $token = $this->previous();
            $this->consume(TokenType::DoubleColon, 'attendu : :: après parent');
            $method = $this->consume(TokenType::Identifier, 'attendu : nom de méthode après parent::');

            if (!$this->check(TokenType::LeftParen)) {
                return new ClassConstantExpr(
                    'parent',
                    (string) $method->literal,
                    $token->line,
                );
            }

            $this->consume(TokenType::LeftParen, 'attendu : ( après parent::');
            [$arguments, $argumentNames] = $this->parseArgumentList('attendu : ) après parent::');
            $expression = new ParentCallExpr((string) $method->literal, $arguments, $token->line);
            $expression->argumentNames = $argumentNames;

            return $expression;
        }

        if ($this->match(TokenType::StaticKeyword)) {
            $token = $this->previous();

            if ($this->check(TokenType::DoubleColon)) {
                return $this->parseStaticAccess($token->line, 'static');
            }

            throw new CompilerException(
                "ligne {$token->line} : static utilisé hors d’une déclaration de membre",
            );
        }

        if ($this->match(TokenType::True, TokenType::False)) {
            $token = $this->previous();

            return new Literal($token->type === TokenType::True, 'bool', $token->line);
        }

        if ($this->match(TokenType::Null)) {
            return new Literal(null, 'null', $this->previous()->line);
        }

        if ($this->match(TokenType::Variable)) {
            $token = $this->previous();

            return new VariableExpr((string) $token->literal, $token->line);
        }

        if ($this->match(TokenType::Backslash)) {
            $token = $this->previous();
            $first = $this->consume(
                TokenType::Identifier,
                'attendu : nom après \\',
            );
            $name = (string) $first->literal;

            while ($this->match(TokenType::Backslash)) {
                $part = $this->consume(
                    TokenType::Identifier,
                    'attendu : segment de nom après \\',
                );
                $name .= '\\' . $part->literal;
            }

            return $this->parseNamedExpression($name, true, $token->line);
        }

        if ($this->match(TokenType::Identifier)) {
            $token = $this->previous();
            $name = (string) $token->literal;

            while ($this->match(TokenType::Backslash)) {
                $part = $this->consume(
                    TokenType::Identifier,
                    'attendu : segment de nom après \\',
                );
                $name .= '\\' . $part->literal;
            }

            return $this->parseNamedExpression($name, false, $token->line);
        }

        if ($this->match(TokenType::LeftParen)) {
            $expression = $this->parseExpression();
            $this->consume(TokenType::RightParen, 'attendu : )');
            $expression->parenthesized = true;

            return $expression;
        }

        $token = $this->peek();
        throw new CompilerException(
            "ligne {$token->line} : expression attendue, trouvé {$token->description()}",
        );
    }

    private function parseNamedExpression(string $name, bool $absolute, int $line): Expr
    {
        if (!$absolute
            && !str_contains($name, '\\')
            && strtolower($name) === 'array'
            && $this->check(TokenType::LeftParen)) {
            $this->advance();

            return new ArrayExpr(
                $this->parseArrayElements(TokenType::RightParen),
                $line,
            );
        }

        if ($this->check(TokenType::DoubleColon)) {
            return $this->parseStaticAccess(
                $line,
                $this->resolveClassName($name, $absolute),
            );
        }

        if (!$this->check(TokenType::LeftParen)) {
            return $this->constantReference($name, $absolute, $line);
        }

        [$resolvedName, $namespace] = $this->resolveFunctionName($name, $absolute);
        $this->consume(TokenType::LeftParen, 'attendu : ( après le nom de fonction');
        [$arguments, $argumentNames] = $this->parseArgumentList(
            'attendu : ) après les arguments',
        );
        $expression = new CallExpr($resolvedName, $arguments, $line, $namespace);
        $expression->argumentNames = $argumentNames;

        return $expression;
    }

    private function parseConstDeclaration(): void
    {
        $this->advance();

        do {
            $name = $this->consume(
                TokenType::Identifier,
                'attendu : nom de constante après const',
            );
            $this->consume(TokenType::Assign, 'attendu : = après le nom de constante');
            $value = $this->parseExpression();
            [$type, $resolved] = $this->evaluateConstantExpression($value);
            $qualified = $this->namespace !== null && $this->namespace !== ''
                ? $this->namespace . '\\' . $name->literal
                : (string) $name->literal;

            if (isset($this->constants[$qualified])) {
                throw new CompilerException(
                    "ligne {$name->line} : constante déjà définie : {$qualified}",
                );
            }

            $this->constants[$qualified] = ['type' => $type, 'value' => $resolved];
        } while ($this->match(TokenType::Comma));

        $this->consume(TokenType::Semicolon, 'attendu : ; après const');
    }

    /** @return array{0: string, 1: mixed} */
    private function evaluateConstantExpression(Expr $expression): array
    {
        if ($expression instanceof ArrayExpr && $expression->elements === []) {
            return ['array', []];
        }

        if ($expression instanceof Literal) {
            if ($expression->literalType === 'null') {
                return ['null', null];
            }

            return [$expression->literalType, $expression->value];
        }

        if ($expression instanceof UnaryExpr) {
            [$type, $value] = $this->evaluateConstantExpression($expression->operand);

            if ($expression->operator === '-' && ($type === 'int' || $type === 'float')) {
                return [$type, -$value];
            }

            if ($expression->operator === '+' && ($type === 'int' || $type === 'float')) {
                return [$type, $value];
            }

            if ($expression->operator === '!' && $type === 'bool') {
                return ['bool', !$value];
            }

            throw new CompilerException(
                "ligne {$expression->line} : opérateur constant invalide : "
                . $expression->operator . $type,
            );
        }

        if ($expression instanceof BinaryExpr) {
            return $this->evaluateConstantBinary($expression);
        }

        if ($expression instanceof ConstantExpr) {
            if (isset($this->constants[$expression->name])) {
                $constant = $this->constants[$expression->name];
            } elseif ($expression->fallback !== null
                && isset($this->constants[$expression->fallback])) {
                $constant = $this->constants[$expression->fallback];
            } else {
                throw new CompilerException(
                    "ligne {$expression->line} : constante inconnue : {$expression->name}",
                );
            }

            return [$constant['type'], $constant['value']];
        }

        if ($expression instanceof ClassConstantExpr) {
            $className = strtolower($expression->className);
            $current = $this->currentClassName;

            if (($className === 'self' || $className === 'static'
                    || ($current !== null && $className === strtolower($current)))
                && isset($this->classConstantValues[$expression->name])) {
                $constant = $this->classConstantValues[$expression->name];

                return [$constant['type'], $constant['value']];
            }

            throw new CompilerException(
                "ligne {$expression->line} : constante de classe non résoluble à la compilation",
            );
        }

        throw new CompilerException(
            "ligne {$expression->line} : valeur de constante non littérale",
        );
    }

    /** @return array{0: string, 1: mixed} */
    private function evaluateConstantBinary(BinaryExpr $expression): array
    {
        [$leftType, $left] = $this->evaluateConstantExpression($expression->left);
        [$rightType, $right] = $this->evaluateConstantExpression($expression->right);
        $operator = $expression->operator;
        $numeric = in_array($leftType, ['int', 'float'], true)
            && in_array($rightType, ['int', 'float'], true);

        if (in_array($operator, ['+', '-', '*', '/', '%'], true)) {
            if (!$numeric) {
                throw new CompilerException(
                    "ligne {$expression->line} : opérateur constant {$operator} sur "
                    . $leftType . ' et ' . $rightType,
                );
            }

            if (($operator === '/' || $operator === '%') && $right == 0) {
                throw new CompilerException(
                    "ligne {$expression->line} : division par zéro dans une constante",
                );
            }

            if ($operator === '/') {
                return ['float', (float) $left / (float) $right];
            }

            if ($operator === '%' && ($leftType !== 'int' || $rightType !== 'int')) {
                throw new CompilerException(
                    "ligne {$expression->line} : opérateur constant % attend deux entiers",
                );
            }

            $result = match ($operator) {
                '+' => $left + $right,
                '-' => $left - $right,
                '*' => $left * $right,
                default => $left % $right,
            };
            $type = is_float($result)
                ? 'float'
                : ($leftType === 'float' || $rightType === 'float' ? 'float' : 'int');

            return [$type, $result];
        }

        if ($operator === '.') {
            foreach ([$leftType, $rightType] as $type) {
                if (!in_array($type, ['int', 'float', 'bool', 'string'], true)) {
                    throw new CompilerException(
                        "ligne {$expression->line} : concaténation constante invalide : {$type}",
                    );
                }
            }

            return [
                'string',
                $this->constantToString($leftType, $left)
                    . $this->constantToString($rightType, $right),
            ];
        }

        if (in_array($operator, ['<', '<=', '>', '>='], true)) {
            if (!$numeric) {
                throw new CompilerException(
                    "ligne {$expression->line} : comparaison constante {$operator} sur "
                    . $leftType . ' et ' . $rightType,
                );
            }

            $result = match ($operator) {
                '<' => $left < $right,
                '<=' => $left <= $right,
                '>' => $left > $right,
                default => $left >= $right,
            };

            return ['bool', $result];
        }

        if (in_array($operator, ['==', '!=', '===', '!=='], true)) {
            $strict = $operator === '===' || $operator === '!==';

            if ($strict && $leftType !== $rightType) {
                throw new CompilerException(
                    "ligne {$expression->line} : {$operator} constant attend deux types identiques, reçu "
                    . $leftType . ' et ' . $rightType,
                );
            }

            if (!$strict
                && $leftType !== $rightType
                && !$numeric) {
                throw new CompilerException(
                    "ligne {$expression->line} : {$operator} constant attend des types compatibles, reçu "
                    . $leftType . ' et ' . $rightType,
                );
            }

            $equal = $strict
                ? $left === $right
                : ($numeric ? $left == $right : $left === $right);

            return ['bool', $operator === '==' || $operator === '===' ? $equal : !$equal];
        }

        if ($operator === '&&' || $operator === '||') {
            if ($leftType !== 'bool' || $rightType !== 'bool') {
                throw new CompilerException(
                    "ligne {$expression->line} : opérateur constant {$operator} attend deux booléens",
                );
            }

            return ['bool', $operator === '&&' ? ($left && $right) : ($left || $right)];
        }

        throw new CompilerException(
            "ligne {$expression->line} : opérateur constant non supporté : {$operator}",
        );
    }

    private function constantToString(string $type, mixed $value): string
    {
        if ($type === 'bool') {
            return $value ? '1' : '';
        }

        if ($type === 'float') {
            return sprintf('%.14g', (float) $value);
        }

        return (string) $value;
    }

    private function constantReference(string $name, bool $absolute, int $line): ConstantExpr
    {
        if ($absolute) {
            return new ConstantExpr($name, $line);
        }

        if (!str_contains($name, '\\')) {
            if (isset($this->constImports[$name])) {
                return new ConstantExpr($this->constImports[$name], $line);
            }
        }

        if (str_contains($name, '\\')) {
            return new ConstantExpr($this->resolveClassName($name, false), $line);
        }

        if ($this->namespace !== null && $this->namespace !== '') {
            return new ConstantExpr(
                $this->namespace . '\\' . $name,
                $line,
                $name,
            );
        }

        return new ConstantExpr($name, $line);
    }

    private function parseStaticAccess(int $line, string $className): Expr
    {
        $this->consume(TokenType::DoubleColon, 'attendu : ::');

        if ($this->match(TokenType::Variable)) {
            $property = $this->previous();

            return new StaticPropertyExpr(
                $className,
                (string) $property->literal,
                $line,
            );
        }

        $member = $this->consume(
            TokenType::Identifier,
            'attendu : nom de méthode, $propriété ou constante après ::',
        );

        if (!$this->check(TokenType::LeftParen)) {
            return new ClassConstantExpr($className, (string) $member->literal, $line);
        }

        $this->consume(TokenType::LeftParen, 'attendu : ( après ::');
        [$arguments, $argumentNames] = $this->parseArgumentList(
            'attendu : ) après les arguments',
        );
        $expression = new StaticCallExpr(
            $className,
            (string) $member->literal,
            $arguments,
            $line,
        );
        $expression->argumentNames = $argumentNames;

        return $expression;
    }

    /** @return array{0: list<Expr>, 1: list<?string>} */
    private function parseArgumentList(string $closingMessage): array
    {
        $arguments = [];
        $names = [];

        if (!$this->check(TokenType::RightParen)) {
            do {
                $name = null;
                $token = $this->peek();

                if ($this->peekAt(1)->type === TokenType::Colon
                    && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $token->lexeme) === 1) {
                    $name = (string) $this->advance()->lexeme;
                    $this->consume(TokenType::Colon, 'attendu : : après le nom d’argument');
                }

                $names[] = $name;
                $arguments[] = $this->parseExpression();
            } while ($this->match(TokenType::Comma));
        }

        $this->consume(TokenType::RightParen, $closingMessage);

        return [$arguments, $names];
    }

    /** @return list<Expr> */
    private function parseArrayElements(TokenType $closing): array
    {
        $elements = [];

        while (!$this->check($closing)) {
            $line = $this->peek()->line;
            $first = $this->parseExpression();

            if ($this->match(TokenType::Arrow)) {
                $value = $this->parseExpression();
                $elements[] = new ArrayItem($first, $value, $line);
            } else {
                $elements[] = new ArrayItem(null, $first, $line);
            }

            if (!$this->match(TokenType::Comma)) {
                break;
            }
        }

        $this->consume(
            $closing,
            'attendu : ' . ($closing === TokenType::RightBracket ? ']' : ')') . ' après le tableau',
        );

        return $elements;
    }

    /** @return list<Param> */
    private function parseParameters(
        bool $allowByRef = true,
        bool $allowDefaults = true,
        bool $allowPromotion = false,
    ): array {
        $params = [];

        if (!$this->check(TokenType::RightParen)) {
            do {
                $visibility = null;
                $promotedReadonly = false;

                if ($allowPromotion) {
                    while (true) {
                        if ($this->match(TokenType::ReadonlyKeyword)) {
                            $promotedReadonly = true;
                            continue;
                        }

                        if ($this->match(
                            TokenType::PublicKeyword,
                            TokenType::PrivateKeyword,
                            TokenType::ProtectedKeyword,
                        )) {
                            $visibility = match ($this->previous()->type) {
                                TokenType::PrivateKeyword => 'private',
                                TokenType::ProtectedKeyword => 'protected',
                                default => 'public',
                            };
                            continue;
                        }

                        break;
                    }

                    if ($promotedReadonly && $visibility === null) {
                        $visibility = 'public';
                    }
                }

                $type = $this->parseType();
                $byRef = $this->match(TokenType::Ampersand);

                if ($byRef && !$allowByRef) {
                    throw new CompilerException(
                        'paramètre par référence non supporté dans une closure',
                    );
                }

                $variable = $this->consume(
                    TokenType::Variable,
                    'attendu : paramètre $nom après son type',
                );
                $hasDefault = false;
                $defaultType = null;
                $defaultValue = null;

                if ($this->match(TokenType::Assign)) {
                    if (!$allowDefaults) {
                        throw new CompilerException(
                            'valeur par défaut non supportée dans une closure',
                        );
                    }

                    [$defaultType, $defaultValue] = $this->evaluateConstantExpression(
                        $this->parseExpression(),
                    );
                    $hasDefault = true;
                }

                $params[] = new Param(
                    (string) $variable->literal,
                    $type,
                    $variable->line,
                    $byRef,
                    $hasDefault,
                    $defaultValue,
                    $defaultType,
                    $visibility,
                    $promotedReadonly,
                );
            } while ($this->match(TokenType::Comma)
                && !$this->check(TokenType::RightParen));
        }

        return $params;
    }

    private function parseAnonymousFunctionAfterKeyword(Token $keyword): ClosureExpr
    {
        if ($this->check(TokenType::Ampersand)) {
            throw new CompilerException(
                "ligne {$this->peek()->line} : retour par référence non supporté",
            );
        }

        $this->consume(TokenType::LeftParen, 'attendu : ( après function anonyme');
        $params = $this->parseParameters(false, false);
        $this->consume(TokenType::RightParen, 'attendu : ) après les paramètres');
        $use = [];
        $useByRef = [];

        if ($this->match(TokenType::UseKeyword)) {
            $this->consume(TokenType::LeftParen, 'attendu : ( après use');

            if (!$this->check(TokenType::RightParen)) {
                do {
                    $byRef = $this->match(TokenType::Ampersand);
                    $variable = $this->consume(
                        TokenType::Variable,
                        'attendu : variable capturée par use',
                    );

                    if ($byRef) {
                        $useByRef[] = (string) $variable->literal;
                    } else {
                        $use[] = (string) $variable->literal;
                    }
                } while ($this->match(TokenType::Comma));
            }

            $this->consume(TokenType::RightParen, 'attendu : ) après use');
        }

        $returnType = null;

        if ($this->match(TokenType::Colon)) {
            $returnType = $this->parseType();
        }

        $this->consume(TokenType::LeftBrace, 'attendu : { pour la closure');
        $body = $this->parseBlockAfterBrace($keyword->line);

        return new ClosureExpr(
            false,
            $params,
            $returnType,
            $body,
            null,
            $use,
            $useByRef,
            $keyword->line,
        );
    }

    private function parseArrowFunctionAfterKeyword(Token $keyword): ClosureExpr
    {
        $this->consume(TokenType::LeftParen, 'attendu : ( après fn');
        $params = $this->parseParameters(false, false);
        $this->consume(TokenType::RightParen, 'attendu : ) après les paramètres');
        $returnType = null;

        if ($this->match(TokenType::Colon)) {
            $returnType = $this->parseType();
        }

        $this->consume(TokenType::Arrow, 'attendu : => après fn');
        $expression = $this->parseExpression();

        return new ClosureExpr(
            true,
            $params,
            $returnType,
            null,
            $expression,
            [],
            [],
            $keyword->line,
        );
    }

    private function parseMatchAfterKeyword(Token $keyword): MatchExpr
    {
        $this->consume(TokenType::LeftParen, 'attendu : ( après match');
        $subject = $this->parseExpression();
        $this->consume(TokenType::RightParen, 'attendu : ) après match');
        $this->consume(TokenType::LeftBrace, 'attendu : { après match');
        $arms = [];

        while (!$this->check(TokenType::RightBrace) && !$this->check(TokenType::Eof)) {
            $line = $this->peek()->line;
            $conditions = [];

            if ($this->match(TokenType::Default)) {
                // Arm par défaut.
            } else {
                $conditions[] = $this->parseExpression();

                while ($this->match(TokenType::Comma)) {
                    if ($this->check(TokenType::Arrow)) {
                        break;
                    }

                    $conditions[] = $this->parseExpression();
                }
            }

            $this->consume(TokenType::Arrow, 'attendu : => dans match');
            $body = $this->parseExpression();
            $arms[] = new MatchArm($conditions, $body, $line);

            if (!$this->match(TokenType::Comma)) {
                break;
            }
        }

        $this->consume(TokenType::RightBrace, 'attendu : } après match');

        return new MatchExpr($subject, $arms, $keyword->line);
    }

    private function parseType(): string
    {
        $members = [$this->parseAtomicType()];

        while ($this->match(TokenType::Pipe)) {
            $members[] = $this->parseAtomicType();
        }

        if (count($members) === 1) {
            return $members[0];
        }

        $unique = [];

        foreach ($members as $member) {
            if (!in_array($member, $unique, true)) {
                $unique[] = $member;
            }
        }

        if (count($unique) === 1) {
            return $unique[0];
        }

        sort($unique, SORT_STRING);

        return implode('|', $unique);
    }

    private function parseAtomicType(): string
    {
        $token = $this->peek();

        if ($this->match(TokenType::Question)) {
            $question = $this->previous();
            $inner = $this->parseType();

            if ($inner === 'void'
                || $inner === 'never'
                || str_starts_with($inner, '?')) {
                throw new CompilerException(
                    "ligne {$question->line} : type nullable invalide : ?{$inner}",
                );
            }

            return '?' . $inner;
        }

        if ($token->type === TokenType::Identifier
            && strtolower((string) $token->literal) === 'callable') {
            $this->advance();

            if ($this->match(TokenType::LeftParen)) {
                $params = [];

                if (!$this->check(TokenType::RightParen)) {
                    do {
                        $param = $this->parseType();

                        if ($param === 'void'
                            || str_starts_with($param, 'callable')) {
                            throw new CompilerException(
                                "ligne {$token->line} : paramètre callable non supporté : {$param}",
                            );
                        }

                        $params[] = $param;
                    } while ($this->match(TokenType::Comma));
                }

                $this->consume(TokenType::RightParen, 'attendu : ) dans la signature callable');
                $this->consume(TokenType::Colon, 'attendu : : dans la signature callable');
                $return = $this->parseType();

                if ($return === 'array'
                    || str_starts_with($return, 'callable')) {
                    throw new CompilerException(
                        "ligne {$token->line} : retour callable non supporté : {$return}",
                    );
                }

                return 'callable(' . implode(',', $params) . '):' . $return;
            }

            return 'callable';
        }

        if ($this->check(TokenType::Backslash)) {
            [$name, $absolute] = $this->parseQualifiedName();

            return $this->resolveClassName($name, $absolute);
        }

        if ($token->type === TokenType::Identifier) {
            $this->advance();
            $name = (string) $token->literal;

            while ($this->match(TokenType::Backslash)) {
                $part = $this->consume(
                    TokenType::Identifier,
                    'attendu : segment de type après \\',
                );
                $name .= '\\' . $part->literal;
            }

            if (strtolower($name) === 'array') {
                if ($this->check(TokenType::Less)) {
                    return $this->parseArrayType($token);
                }

                return 'array';
            }

            if (strtolower($name) === 'never') {
                return 'never';
            }

            if (strtolower($name) === 'object') {
                return 'object';
            }

            return $this->resolveClassName($name, false);
        }

        $type = match ($token->type) {
            TokenType::IntType => 'int',
            TokenType::FloatType => 'float',
            TokenType::BoolType => 'bool',
            TokenType::StringType => 'string',
            TokenType::VoidType => 'void',
            TokenType::Null => 'null',
            default => null,
        };

        if ($type === null) {
            throw new CompilerException(
                "ligne {$token->line} : type attendu (int, float, bool, string, void), trouvé {$token->description()}",
            );
        }

        $this->advance();

        return $type;
    }

    private function parseArrayType(Token $token): string
    {
        $this->consume(TokenType::Less, 'attendu : < après array');

        if ($this->match(TokenType::StringType)) {
            if ($this->match(TokenType::Comma)) {
                $value = $this->parseArrayElementType($token);
                $this->consume(
                    TokenType::Greater,
                    'attendu : > après le type de tableau associatif',
                );

                return 'array<string,' . $value . '>';
            }

            $this->consume(TokenType::Greater, 'attendu : > après le type de tableau');

            return 'array<string>';
        }

        if ($this->check(TokenType::IntType)
            && $this->peekAt(1)->type === TokenType::Comma) {
            $this->advance();
            $this->advance();
            $value = $this->parseArrayElementType($token);
            $this->consume(
                TokenType::Greater,
                'attendu : > après le type de tableau associatif',
            );

            return 'array<int,' . $value . '>';
        }

        $element = $this->parseArrayElementType($token);
        $this->consume(TokenType::Greater, 'attendu : > après le type de tableau');

        return 'array<' . $element . '>';
    }

    private function parseArrayElementType(Token $token): string
    {
        if ($this->match(TokenType::Question)) {
            return '?' . $this->parseArrayElementType($token);
        }

        if ($this->check(TokenType::Identifier)
            && strtolower((string) $this->peek()->literal) === 'array'
        ) {
            $this->advance();

            if (!$this->check(TokenType::Less)) {
                throw new CompilerException(
                    "ligne {$token->line} : type d’élément array incomplet",
                );
            }

            return $this->parseArrayType($token);
        }

        if ($this->peek()->type === TokenType::Identifier
            || $this->peek()->type === TokenType::Backslash
        ) {
            [$name, $absolute] = $this->parseQualifiedName();
            $lower = strtolower($name);

            if ($lower === 'array' || $lower === 'callable') {
                throw new CompilerException(
                    "ligne {$token->line} : tableau imbriqué non supporté",
                );
            }

            return $this->resolveClassName($name, $absolute);
        }

        $element = match ($this->peek()->type) {
            TokenType::IntType => 'int',
            TokenType::FloatType => 'float',
            TokenType::BoolType => 'bool',
            TokenType::StringType => 'string',
            default => null,
        };

        if ($element === null) {
            throw new CompilerException(
                "ligne {$token->line} : élément de tableau attendu (scalaire ou classe)",
            );
        }

        $this->advance();

        return $element;
    }

    /**
     * @param list<Param> $params
     * @return list<Param>
     */
    private function applyParamDocblock(array $params, ?string $doc): array
    {
        $annotations = $this->parseDocblock($doc);

        if ($annotations['params'] === []) {
            return $params;
        }

        $result = [];

        foreach ($params as $param) {
            $type = $param->type;

            if ($type === 'array' && isset($annotations['params'][$param->name])) {
                $type = $this->resolveAnnotationArrayType(
                    $annotations['params'][$param->name],
                );
            }

            $result[] = $type === $param->type
                ? $param
                : new Param(
                    $param->name,
                    $type,
                    $param->line,
                    $param->byRef,
                    $param->hasDefault,
                    $param->defaultValue,
                    $param->defaultType,
                    $param->visibility,
                    $param->isReadonly,
                );
        }

        return $result;
    }

    private function applyReturnDocblock(string $returnType, ?string $doc): string
    {
        if ($returnType !== 'array') {
            return $returnType;
        }

        $annotations = $this->parseDocblock($doc);

        return isset($annotations['return'])
            ? $this->resolveAnnotationArrayType($annotations['return'])
            : $returnType;
    }

    private function applyPropertyDocblock(string $type, ?string $doc): string
    {
        if ($type !== 'array') {
            return $type;
        }

        $annotations = $this->parseDocblock($doc);

        return isset($annotations['var'])
            ? $this->resolveAnnotationArrayType($annotations['var'])
            : $type;
    }

    /**
     * @return array{params: array<string, string>, return: ?string, var: ?string}
     */
    private function parseDocblock(?string $doc): array
    {
        $annotations = ['params' => [], 'return' => null, 'var' => null];

        if ($doc === null) {
            return $annotations;
        }

        foreach (preg_split('/\R/', $doc) ?: [] as $line) {
            $line = ltrim(trim($line), "*/ \t");

            if ($line === '') {
                continue;
            }

            if (preg_match(
                '/^@param\s+(.+?)\s+\$([A-Za-z_][A-Za-z0-9_]*)/',
                $line,
                $matches,
            ) === 1) {
                $type = $this->docblockArrayType($matches[1]);

                if ($type !== null) {
                    $annotations['params'][$matches[2]] = $type;
                }

                continue;
            }

            if (preg_match(
                '/^@return\s+(array<[^>]+>|[^\s]+)/',
                $line,
                $matches,
            ) === 1) {
                $type = $this->docblockArrayType($matches[1]);

                if ($type !== null) {
                    $annotations['return'] = $type;
                }

                continue;
            }

            if (preg_match(
                '/^@var\s+(array<[^>]+>|[^\s]+)/',
                $line,
                $matches,
            ) === 1) {
                $type = $this->docblockArrayType($matches[1]);

                if ($type !== null) {
                    $annotations['var'] = $type;
                }
            }
        }

        return $annotations;
    }

    private function docblockArrayType(string $type): ?string
    {
        $type = str_replace([' ', "\t"], '', $type);

        if (preg_match('/^array<([^,<>]+)>$/', $type) === 1
            || preg_match('/^array<(?:string|int),([^,<>]+)>$/', $type) === 1) {
            return $type;
        }

        return null;
    }

    private function match(TokenType ...$types): bool
    {
        foreach ($types as $type) {
            if ($this->check($type)) {
                $this->advance();
                return true;
            }
        }

        return false;
    }

    private function check(TokenType $type): bool
    {
        return $this->peek()->type === $type;
    }

    private function advance(): Token
    {
        if (!$this->check(TokenType::Eof)) {
            $this->current++;
        }

        return $this->previous();
    }

    private function peek(): Token
    {
        return $this->tokens[$this->current] ?? $this->tokens[count($this->tokens) - 1];
    }

    private function peekAt(int $offset): Token
    {
        return $this->tokens[$this->current + $offset]
            ?? $this->tokens[count($this->tokens) - 1];
    }

    private function previous(): Token
    {
        return $this->tokens[max(0, $this->current - 1)];
    }

    private function consume(TokenType $type, string $message): Token
    {
        if ($this->check($type)) {
            return $this->advance();
        }

        $token = $this->peek();
        throw new CompilerException("ligne {$token->line} : {$message}, trouvé {$token->description()}");
    }
}
