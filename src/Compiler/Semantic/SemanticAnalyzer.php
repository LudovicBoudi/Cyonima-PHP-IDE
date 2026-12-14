<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Semantic;

use Cyonima\Compiler\Ast\AppendExpr;
use Cyonima\Compiler\Ast\ArrayExpr;
use Cyonima\Compiler\Ast\AssignExpr;
use Cyonima\Compiler\Ast\BinaryExpr;
use Cyonima\Compiler\Ast\Block;
use Cyonima\Compiler\Ast\ContinueStmt;
use Cyonima\Compiler\Ast\BreakStmt;
use Cyonima\Compiler\Ast\CallableCallExpr;
use Cyonima\Compiler\Ast\CallExpr;
use Cyonima\Compiler\Ast\ClassDecl;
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
use Cyonima\Compiler\Ast\InterfaceDecl;
use Cyonima\Compiler\Ast\IndexExpr;
use Cyonima\Compiler\Ast\InstanceofExpr;
use Cyonima\Compiler\Ast\Literal;
use Cyonima\Compiler\Ast\MatchExpr;
use Cyonima\Compiler\Ast\MethodCallExpr;
use Cyonima\Compiler\Ast\MethodDecl;
use Cyonima\Compiler\Ast\NewExpr;
use Cyonima\Compiler\Ast\NullCoalesceExpr;
use Cyonima\Compiler\Ast\ParentCallExpr;
use Cyonima\Compiler\Ast\Program;
use Cyonima\Compiler\Ast\PropertyAccessExpr;
use Cyonima\Compiler\Ast\PropertyAssignExpr;
use Cyonima\Compiler\Ast\StaticCallExpr;
use Cyonima\Compiler\Ast\StaticPropertyAssignExpr;
use Cyonima\Compiler\Ast\StaticPropertyExpr;
use Cyonima\Compiler\Ast\ReturnStmt;
use Cyonima\Compiler\Ast\Stmt;
use Cyonima\Compiler\Ast\SwitchStmt;
use Cyonima\Compiler\Ast\TernaryExpr;
use Cyonima\Compiler\Ast\ThrowStmt;
use Cyonima\Compiler\Ast\TryStmt;
use Cyonima\Compiler\Ast\UnaryExpr;
use Cyonima\Compiler\Ast\UpdateExpr;
use Cyonima\Compiler\Ast\ClassConstantDecl;
use Cyonima\Compiler\Ast\PropertyDecl;
use Cyonima\Compiler\Ast\TraitDecl;
use Cyonima\Compiler\Ast\VariableExpr;
use Cyonima\Compiler\Ast\WhileStmt;
use Cyonima\Compiler\CallableType;
use Cyonima\Compiler\CompilerException;

/**
 * Vérification de types et de portée du sous-ensemble PHP.
 *
 * Les variables sont à portée de fonction, comme en PHP. Les types doivent
 * rester cohérents : une variable `float` accepte un entier, l’inverse est
 * refusé. Toute expression non typable échoue à la compilation.
 */
final class SemanticAnalyzer
{
    private int $breakDepth = 0;
    private int $loopDepth = 0;

    /** @var array<string, ClassInfo> */
    private array $classes = [];

    /**
     * Hiérarchie brute des types déclarés, utilisée pendant la résolution pour
     * vérifier la covariance avant que tous les ClassInfo soient construits.
     *
     * @var array<string, array{kind: 'class'|'interface'|'trait'|'enum', parent: ?string, interfaces: list<string>}>
     */
    private array $rawTypes = [];

    /** @var array<string, true> */
    private array $traitNames = [];

    /** @var array<string, array{cases: array<string, int>, order: list<string>, line: int}> */
    private array $enums = [];

    private ?string $currentClass = null;

    private ?string $currentMethod = null;

    private bool $currentStatic = false;

    /** @var array<string, array{type: string, value: mixed}> */
    private array $constants = [];

    /** @param array<string, FunctionInfo> $nativeFunctions */
    public function __construct(private readonly array $nativeFunctions = [])
    {
    }

    /**
     * @param array<string, FunctionInfo> $functions
     */
    public function analyze(Program $program): Analysis
    {
        $this->constants = $this->collectConstants($program);
        $traitDecls = [];

        foreach ($program->traits as $trait) {
            $traitDecls[$trait->name] = $trait;
        }

        $this->enums = $this->collectEnums($program, $traitDecls);
        $functions = $this->collectFunctions($program);

        foreach ($this->nativeFunctions as $name => $info) {
            if (isset($functions[$name]) || $this->builtin($name) !== null) {
                throw new CompilerException(
                    "ligne {$program->line} : conflit de fonction native : {$name}",
                );
            }

            $functions[$name] = $info;
        }
        $classes = $this->collectClasses($program);
        $this->classes = $classes;

        foreach ($program->functions as $function) {
            foreach ($function->params as $param) {
                $this->validateDeclaredType(
                    $param->type,
                    $param->line,
                    "paramètre de {$function->name}",
                    false,
                );
            }

            $this->validateDeclaredType(
                $function->returnType,
                $function->line,
                "retour de {$function->name}",
                true,
            );
        }

        foreach ($program->functions as $function) {
            $info = $functions[$function->name];
            $scope = new Scope($info->params);
            $this->analyzeStatements($function->body->statements, $scope, $info->returnType, $functions);
            $info->variables = $scope->variables;

            $assigned = array_fill_keys(array_keys($info->params), true);
            [, $returns] = $this->flowStatements($function->body->statements, $assigned);

            if ($info->returnType === 'never') {
                if (!$returns) {
                    throw new CompilerException(
                        "ligne {$function->line} : la fonction {$function->name} de type never doit se terminer par throw",
                    );
                }
            } elseif ($info->returnType !== 'void' && !$returns) {
                throw new CompilerException(
                    "ligne {$function->line} : la fonction {$function->name} ne retourne pas sur tous les chemins",
                );
            }
        }

        foreach ($classes as $class) {
            foreach ($class->declaredMethods as $methodName => $method) {
                $declaration = $class->methodDeclarations[$methodName]
                    ?? throw new CompilerException(
                        "méthode absente de l’AST : {$class->name}::{$methodName}",
                    );

                if ($method->isAbstract || $declaration->body === null) {
                    continue;
                }

                $scope = new Scope(
                    $method->isStatic
                        ? $method->params
                        : ['this' => $class->name] + $method->params,
                );
                $this->currentClass = $class->name;
                $this->currentStatic = $method->isStatic;
                $this->currentMethod = $methodName;
                $this->analyzeStatements(
                    $declaration->body->statements,
                    $scope,
                    $method->returnType,
                    $functions,
                );
                $this->currentClass = null;
                $this->currentStatic = false;
                $this->currentMethod = null;
                $method->variables = $scope->variables;

                $assigned = $method->isStatic ? [] : ['this' => true];

                foreach ($method->params as $name => $_type) {
                    $assigned[$name] = true;
                }

                [, $returns] = $this->flowStatements($declaration->body->statements, $assigned);

                if ($method->returnType === 'never') {
                    if (!$returns) {
                        throw new CompilerException(
                            "ligne {$declaration->line} : la méthode {$class->name}::{$method->name} de type never doit se terminer par throw",
                        );
                    }
                } elseif ($method->returnType !== 'void' && !$returns) {
                    throw new CompilerException(
                        "ligne {$declaration->line} : la méthode {$class->name}::{$method->name} ne retourne pas sur tous les chemins",
                    );
                }
            }
        }

        foreach ($program->enums as $enumDeclaration) {
            $enum = $this->enums[$enumDeclaration->name];

            foreach ($enum['methods'] as $methodName => $method) {
                $declaration = $enum['declarations'][$methodName];

                foreach ($declaration->params as $param) {
                    $this->validateDeclaredType(
                        $param->type,
                        $param->line,
                        "paramètre de {$enumDeclaration->name}::{$methodName}",
                        false,
                    );
                }

                $this->validateDeclaredType(
                    $declaration->returnType,
                    $declaration->line,
                    "retour de {$enumDeclaration->name}::{$methodName}",
                    true,
                );

                $scope = new Scope(
                    $method->isStatic
                        ? $method->params
                        : ['this' => $enumDeclaration->name] + $method->params,
                );
                $this->currentClass = $enumDeclaration->name;
                $this->currentStatic = $method->isStatic;
                $this->analyzeStatements(
                    $declaration->body->statements,
                    $scope,
                    $method->returnType,
                    $functions,
                );
                $this->currentClass = null;
                $this->currentStatic = false;
                $method->variables = $scope->variables;

                $assigned = $method->isStatic ? [] : ['this' => true];

                foreach ($method->params as $name => $_type) {
                    $assigned[$name] = true;
                }

                [, $returns] = $this->flowStatements(
                    $declaration->body->statements,
                    $assigned,
                );

                if ($method->returnType === 'never') {
                    if (!$returns) {
                        throw new CompilerException(
                            "ligne {$declaration->line} : la méthode {$enumDeclaration->name}::{$methodName} de type never doit se terminer par throw",
                        );
                    }
                } elseif ($method->returnType !== 'void' && !$returns) {
                    throw new CompilerException(
                        "ligne {$declaration->line} : la méthode {$enumDeclaration->name}::{$methodName} ne retourne pas sur tous les chemins",
                    );
                }
            }
        }

        $mainScope = new Scope();
        $this->analyzeStatements($program->statements, $mainScope, 'int', $functions);
        $this->flowStatements($program->statements, []);

        return new Analysis($functions, $classes, $mainScope->variables, $this->constants, $this->enums);
    }

    /**
     * @return array<string, array{cases: array<string, int>, order: list<string>, line: int}>
     */
    private function collectEnums(Program $program, array $traitDecls): array
    {
        $reserved = ['array', 'int', 'float', 'bool', 'string', 'void', 'this', 'callable', 'parent', 'self', 'static'];
        $enums = [];

        foreach ($program->enums as $declaration) {
            $name = $declaration->name;

            if (in_array(strtolower($name), $reserved, true)) {
                throw new CompilerException(
                    "ligne {$declaration->line} : nom d’enum réservé : {$name}",
                );
            }

            if (isset($enums[$name])) {
                throw new CompilerException(
                    "ligne {$declaration->line} : type déjà défini : {$name}",
                );
            }

            if ($declaration->backingType !== null
                && !in_array($declaration->backingType, ['int', 'string'], true)) {
                throw new CompilerException(
                    "ligne {$declaration->line} : type de backing d’enum non supporté : {$declaration->backingType}",
                );
            }

            $backing = $declaration->backingType;
            $merged = $this->mergeTraitMembers(
                $declaration->traits,
                $traitDecls,
                $declaration->line,
                $name,
                [],
                $declaration->traitAdaptations,
            );

            if ($merged['properties'] !== []) {
                throw new CompilerException(
                    "ligne {$declaration->line} : propriété de trait interdite dans l’enum {$name}",
                );
            }

            $cases = [];
            $values = [];
            $seenValues = [];

            foreach ($declaration->cases as $case) {
                if (isset($cases[$case->name])) {
                    throw new CompilerException(
                        "ligne {$case->line} : case d’enum dupliquée {$name}::{$case->name}",
                    );
                }

                if ($backing === null) {
                    if ($case->valueType !== null) {
                        throw new CompilerException(
                            "ligne {$case->line} : valeur interdite dans un enum non backed {$name}::{$case->name}",
                        );
                    }
                } else {
                    if ($case->valueType === null) {
                        throw new CompilerException(
                            "ligne {$case->line} : case sans valeur dans un enum backed {$name}::{$case->name}",
                        );
                    }

                    if ($case->valueType !== $backing) {
                        throw new CompilerException(
                            "ligne {$case->line} : valeur {$case->valueType} pour un backing {$backing} dans {$name}::{$case->name}",
                        );
                    }

                    $key = $backing . ':' . (string) $case->value;

                    if (isset($seenValues[$key])) {
                        throw new CompilerException(
                            "ligne {$case->line} : valeur dupliquée dans l’enum {$name} : {$case->value}",
                        );
                    }

                    $seenValues[$key] = true;
                    $values[$case->name] = $case->value;
                }

                $cases[$case->name] = count($cases);
            }

            $constants = [];
            $ownConstants = [];

            foreach ($declaration->constants as $constant) {
                if (isset($ownConstants[$constant->name])) {
                    throw new CompilerException(
                        "ligne {$constant->line} : constante d’enum dupliquée {$name}::{$constant->name}",
                    );
                }

                if (isset($cases[$constant->name])) {
                    throw new CompilerException(
                        "ligne {$constant->line} : constante d’enum en conflit avec une case {$name}::{$constant->name}",
                    );
                }

                $ownConstants[$constant->name] = $constant;
            }

            $constantDecls = array_replace($merged['constants'], $ownConstants);

            foreach (array_values($constantDecls) as $constant) {
                if (isset($constants[$constant->name])) {
                    throw new CompilerException(
                        "ligne {$constant->line} : constante d’enum dupliquée {$name}::{$constant->name}",
                    );
                }

                if ($constant->declaredType !== null) {
                    $this->requireType(
                        $constant->type,
                        $constant->declaredType,
                        $constant->line,
                        $name . '::' . $constant->name,
                    );
                }

                $constants[$constant->name] = [
                    'type' => $constant->type,
                    'value' => $constant->value,
                    'visibility' => $constant->visibility,
                    'owner' => $name,
                ];
            }

            $methods = [];
            $methodDeclarations = [];
            $ownMethods = [];

            foreach ($declaration->methods as $method) {
                if (isset($ownMethods[$method->name])) {
                    throw new CompilerException(
                        "ligne {$method->line} : méthode d’enum dupliquée {$name}::{$method->name}",
                    );
                }

                $ownMethods[$method->name] = $method;
            }

            $methodDecls = array_replace($merged['methods'], $ownMethods);

            foreach (array_values($methodDecls) as $method) {

                if ($method->name === '__construct' || $method->name === '__destruct') {
                    throw new CompilerException(
                        "ligne {$method->line} : méthode réservée interdite dans l’enum {$name}",
                    );
                }

                if ($method->isStatic
                    && in_array($method->name, ['from', 'tryFrom'], true)) {
                    throw new CompilerException(
                        "ligne {$method->line} : méthode statique réservée dans l’enum {$name}",
                    );
                }

                $params = $this->collectMethodParams($method);
                $info = new FunctionInfo($method->name, $params, $method->returnType);
                $info->isStatic = $method->isStatic;
                $info->byRefParams = $this->collectMethodByRef($method);
                $metadata = $this->paramMetadata(
                    $method->params,
                    $method->line,
                    $name . '::' . $method->name,
                );
                $info->paramDefaults = $metadata['defaults'];
                $info->requiredParams = $metadata['required'];
                $methods[$method->name] = $info;
                $methodDeclarations[$method->name] = $method;
            }

            $enums[$name] = [
                'cases' => $cases,
                'order' => array_keys($cases),
                'line' => $declaration->line,
                'backing' => $backing,
                'values' => $values,
                'constants' => $constants,
                'methods' => $methods,
                'declarations' => $methodDeclarations,
                'interfaces' => [],
            ];
        }

        return $enums;
    }

    /**
     * @return array<string, array{type: string, value: mixed}>
     */
    private function collectConstants(Program $program): array
    {
        $constants = [];

        foreach ($program->constants as $name => $constant) {
            if (!in_array($constant['type'], ['int', 'float', 'bool', 'string', 'null'], true)) {
                throw new CompilerException(
                    "ligne {$program->line} : type de constante non supporté : {$name}",
                );
            }

            $constants[$name] = $constant;
        }

        return $constants;
    }

    /**
     * @return array<string, FunctionInfo>
     */
    private function collectFunctions(Program $program): array
    {
        $functions = [];

        foreach ($program->functions as $function) {
            if (isset($functions[$function->name]) || $this->builtin($function->name) !== null) {
                throw new CompilerException(
                    "ligne {$function->line} : fonction déjà définie : {$function->name}",
                );
            }

            $params = [];
            $byRefParams = [];

            foreach ($function->params as $param) {
                if ($param->type === 'void') {
                    throw new CompilerException(
                        "ligne {$param->line} : un paramètre ne peut pas être de type void",
                    );
                }

                if ($param->name === 'this') {
                    throw new CompilerException(
                        "ligne {$param->line} : \$this est réservé aux méthodes",
                    );
                }

                if (isset($params[$param->name])) {
                    throw new CompilerException(
                        "ligne {$param->line} : paramètre dupliqué \${$param->name}",
                    );
                }

                $params[$param->name] = $param->type;

                if ($param->byRef) {
                    $byRefParams[$param->name] = true;
                }
            }

            $info = new FunctionInfo(
                $function->name,
                $params,
                $function->returnType,
            );
            $info->byRefParams = $byRefParams;
            $metadata = $this->paramMetadata(
                $function->params,
                $function->line,
                $function->name,
            );
            $info->paramDefaults = $metadata['defaults'];
            $info->requiredParams = $metadata['required'];
            $functions[$function->name] = $info;
        }

        return $functions;
    }

    /** @return list<InterfaceDecl> */
    private function builtinInterfaceDeclarations(int $line): array
    {
        return [
            new InterfaceDecl('Countable', [], [
                new MethodDecl('count', [], 'int', null, true, false, $line),
            ], [], $line),
            new InterfaceDecl('Stringable', [], [
                new MethodDecl('__toString', [], 'string', null, true, false, $line),
            ], [], $line),
            new InterfaceDecl('Traversable', [], [], [], $line),
            new InterfaceDecl('Iterator', ['Traversable'], [
                new MethodDecl('current', [], 'mixed', null, true, false, $line),
                new MethodDecl('key', [], 'mixed', null, true, false, $line),
                new MethodDecl('next', [], 'void', null, true, false, $line),
                new MethodDecl('rewind', [], 'void', null, true, false, $line),
                new MethodDecl('valid', [], 'bool', null, true, false, $line),
            ], [], $line),
            new InterfaceDecl('IteratorAggregate', ['Traversable'], [
                new MethodDecl('getIterator', [], 'Traversable', null, true, false, $line),
            ], [], $line),
        ];
    }

    /**
     * @return array<string, ClassInfo>
     */
    private function collectClasses(Program $program): array
    {
        $rawClasses = [];
        $rawInterfaces = [];
        $this->rawTypes = [];
        $this->traitNames = [];

        foreach ($program->enums as $enumDeclaration) {
            $this->rawTypes[$enumDeclaration->name] = [
                'kind' => 'enum',
                'parent' => null,
                'interfaces' => $enumDeclaration->interfaces,
            ];
        }

        $reserved = ['array', 'int', 'float', 'bool', 'string', 'void', 'this', 'callable', 'parent', 'self', 'static'];
        $traitDecls = [];

        foreach ($program->traits as $trait) {
            $name = $trait->name;

            if (in_array(strtolower($name), $reserved, true)) {
                throw new CompilerException(
                    "ligne {$trait->line} : nom de trait réservé : {$name}",
                );
            }

            if (isset($traitDecls[$name]) || isset($this->enums[$name])) {
                throw new CompilerException(
                    "ligne {$trait->line} : type déjà défini : {$name}",
                );
            }
            $traitDecls[$name] = $trait;
            $this->traitNames[$name] = true;
            $this->rawTypes[$name] = [
                'kind' => 'trait',
                'parent' => null,
                'interfaces' => [],
            ];
        }

        $interfaces = $program->interfaces;
        $declaredInterfaces = array_map(
            static fn (InterfaceDecl $declaration): string => $declaration->name,
            $interfaces,
        );

        foreach ($this->builtinInterfaceDeclarations($program->line) as $builtin) {
            if (!in_array($builtin->name, $declaredInterfaces, true)) {
                $interfaces[] = $builtin;
            }
        }

        foreach ($interfaces as $declaration) {
            $name = $declaration->name;

            if (in_array(strtolower($name), $reserved, true)) {
                throw new CompilerException(
                    "ligne {$declaration->line} : nom d’interface réservé : {$name}",
                );
            }

            if (isset($rawClasses[$name]) || isset($rawInterfaces[$name]) || isset($traitDecls[$name]) || isset($this->enums[$name])) {
                throw new CompilerException(
                    "ligne {$declaration->line} : type déjà défini : {$name}",
                );
            }

            $methods = [];
            $methodDeclarations = [];

            foreach ($declaration->methods as $method) {
                if (isset($methods[$method->name])) {
                    throw new CompilerException(
                        "ligne {$method->line} : méthode dupliquée {$name}::{$method->name}",
                    );
                }

                if ($method->name === '__construct') {
                    throw new CompilerException(
                        "ligne {$method->line} : constructeur d’interface non supporté",
                    );
                }

                $params = $this->collectMethodParams($method);
                $info = new FunctionInfo($method->name, $params, $method->returnType);
                $info->isAbstract = true;
                $info->byRefParams = $this->collectMethodByRef($method);
                $metadata = $this->paramMetadata(
                    $method->params,
                    $method->line,
                    $name . '::' . $method->name,
                );
                $info->paramDefaults = $metadata['defaults'];
                $info->requiredParams = $metadata['required'];
                $methods[$method->name] = $info;
                $methodDeclarations[$method->name] = $method;
            }

            $interfaceConstants = [];

            foreach ($declaration->constants as $constant) {
                if (isset($interfaceConstants[$constant->name])) {
                    throw new CompilerException(
                        "ligne {$constant->line} : constante d’interface dupliquée "
                        . $name . '::' . $constant->name,
                    );
                }

                if ($constant->declaredType !== null) {
                    $this->requireType(
                        $constant->type,
                        $constant->declaredType,
                        $constant->line,
                        $name . '::' . $constant->name,
                    );
                }

                $interfaceConstants[$constant->name] = [
                    'type' => $constant->type,
                    'value' => $constant->value,
                    'visibility' => 'public',
                    'owner' => $name,
                ];
            }

            $rawInterfaces[$name] = [
                'parents' => $declaration->parents,
                'methods' => $methods,
                'declarations' => $methodDeclarations,
                'classConstants' => $interfaceConstants,
                'line' => $declaration->line,
            ];
            $this->rawTypes[$name] = [
                'kind' => 'interface',
                'parent' => null,
                'interfaces' => $declaration->parents,
            ];
        }

        foreach ($program->classes as $declaration) {
            $name = $declaration->name;

            if (in_array(strtolower($name), $reserved, true)) {
                throw new CompilerException(
                    "ligne {$declaration->line} : nom de classe réservé : {$name}",
                );
            }

            if (isset($rawClasses[$name]) || isset($rawInterfaces[$name]) || isset($traitDecls[$name]) || isset($this->enums[$name])) {
                throw new CompilerException(
                    "ligne {$declaration->line} : type déjà défini : {$name}",
                );
            }

            $properties = [];
            $propertyVisibilities = [];
            $propertyDefaults = [];
            $staticProperties = [];
            $staticPropertyVisibilities = [];
            $staticPropertyDefaults = [];
            $propertyNames = [];
            $readonlyProperties = [];

            $mergedMembers = $this->mergeTraitMembers(
                $declaration->traits,
                $traitDecls,
                $declaration->line,
                $name,
                [],
                $declaration->traitAdaptations,
            );
            $classProperties = [];

            foreach ($declaration->properties as $property) {
                if (isset($classProperties[$property->name])) {
                    throw new CompilerException(
                        "ligne {$property->line} : propriété dupliquée \${$property->name}",
                    );
                }

                $classProperties[$property->name] = $property;
            }

            $mergedMembers['properties'] = array_replace(
                $mergedMembers['properties'],
                $classProperties,
            );
            $classMethods = [];

            foreach ($declaration->methods as $method) {
                if (isset($classMethods[$method->name])) {
                    throw new CompilerException(
                        "ligne {$method->line} : méthode dupliquée {$name}::{$method->name}",
                    );
                }

                $classMethods[$method->name] = $method;
            }

            $mergedMembers['methods'] = array_replace(
                $mergedMembers['methods'],
                $classMethods,
            );
            $classConstants = [];

            foreach ($declaration->constants as $constant) {
                if (isset($classConstants[$constant->name])) {
                    throw new CompilerException(
                        "ligne {$constant->line} : constante de classe dupliquée {$name}::{$constant->name}",
                    );
                }

                $classConstants[$constant->name] = $constant;
            }

            $mergedMembers['constants'] = array_replace(
                $mergedMembers['constants'],
                $classConstants,
            );

            foreach (array_values($mergedMembers['properties']) as $property) {
                if (isset($propertyNames[$property->name])) {
                    throw new CompilerException(
                        "ligne {$property->line} : propriété dupliquée \${$property->name}",
                    );
                }

                $propertyNames[$property->name] = true;

                if ($property->isStatic) {
                    if ($this->isUnionType($property->type)) {
                        throw new CompilerException(
                            "ligne {$property->line} : propriété statique union non supportée \${$property->name}",
                        );
                    }

                    if ($property->isReadonly || $declaration->isReadonly) {
                        throw new CompilerException(
                            "ligne {$property->line} : propriété readonly static interdite \${$property->name}",
                        );
                    }

                    $staticProperties[$property->name] = $property->type;
                    $staticPropertyVisibilities[$property->name] = $property->visibility;

                    if ($property->hasDefault) {
                        $staticPropertyDefaults[$property->name] = [
                            'type' => (string) $property->defaultType,
                            'value' => $property->defaultValue,
                        ];
                    }
                } else {
                    $readonlyProperty = $declaration->isReadonly || $property->isReadonly;

                    if ($readonlyProperty) {
                        if ($property->hasDefault) {
                            throw new CompilerException(
                                "ligne {$property->line} : propriété readonly avec valeur par défaut \${$property->name}",
                            );
                        }

                        $readonlyProperties[$property->name] = true;
                    }

                    $properties[$property->name] = $property->type;
                    $propertyVisibilities[$property->name] = $property->visibility;

                    if ($property->hasDefault) {
                        $propertyDefaults[$property->name] = [
                            'type' => (string) $property->defaultType,
                            'value' => $property->defaultValue,
                        ];
                    }
                }
            }

            $classConstants = [];

            foreach (array_values($mergedMembers['constants']) as $constant) {
                if (isset($classConstants[$constant->name])) {
                    throw new CompilerException(
                        "ligne {$constant->line} : constante de classe dupliquée {$name}::{$constant->name}",
                    );
                }

                if ($constant->declaredType !== null) {
                    $this->requireType(
                        $constant->type,
                        $constant->declaredType,
                        $constant->line,
                        $name . '::' . $constant->name,
                    );
                }

                $classConstants[$constant->name] = [
                    'type' => $constant->type,
                    'value' => $constant->value,
                    'visibility' => $constant->visibility,
                    'owner' => $name,
                ];
            }

            $methods = [];
            $methodDeclarations = [];
            $constructor = null;

            foreach (array_values($mergedMembers['methods']) as $method) {
                if (isset($methods[$method->name])) {
                    throw new CompilerException(
                        "ligne {$method->line} : méthode dupliquée {$name}::{$method->name}",
                    );
                }

                $params = $this->collectMethodParams($method);
                $isAbstract = $method->isAbstract || $method->body === null;

                if ($method->name === '__construct') {
                    if ($isAbstract) {
                        throw new CompilerException(
                            "ligne {$method->line} : constructeur abstrait non supporté",
                        );
                    }

                    if ($method->returnType !== 'void') {
                        throw new CompilerException(
                            "ligne {$method->line} : __construct doit retourner void",
                        );
                    }

                    $constructor = $method->name;
                }

                if ($method->isFinal && $isAbstract) {
                    throw new CompilerException(
                        "ligne {$method->line} : une méthode finale ne peut pas être abstraite",
                    );
                }

                if ($method->name === '__clone') {
                    if ($isAbstract || $method->isStatic) {
                        throw new CompilerException(
                            "ligne {$method->line} : __clone doit être une méthode d’instance concrète",
                        );
                    }

                    if ($method->returnType !== 'void' || $method->params !== []) {
                        throw new CompilerException(
                            "ligne {$method->line} : __clone doit être sans paramètre et retourner void",
                        );
                    }
                }

                if ($method->isStatic && $isAbstract) {
                    throw new CompilerException(
                        "ligne {$method->line} : méthode static abstraite non supportée",
                    );
                }

                if ($method->isStatic && $method->name === '__construct') {
                    throw new CompilerException(
                        "ligne {$method->line} : __construct ne peut pas être static",
                    );
                }

                $info = new FunctionInfo($method->name, $params, $method->returnType);
                $info->isAbstract = $isAbstract;
                $info->isStatic = $method->isStatic;
                $info->isFinal = $method->isFinal;
                $info->byRefParams = $this->collectMethodByRef($method);
                $metadata = $this->paramMetadata(
                    $method->params,
                    $method->line,
                    $name . '::' . $method->name,
                );
                $info->paramDefaults = $metadata['defaults'];
                $info->requiredParams = $metadata['required'];
                $methods[$method->name] = $info;
                $methodDeclarations[$method->name] = $method;
            }

            if (!$declaration->isAbstract) {
                foreach ($methods as $methodName => $methodInfo) {
                    if ($methodInfo->isAbstract) {
                        throw new CompilerException(
                            "ligne {$declaration->line} : classe concrète {$name} avec méthode abstraite {$methodName}",
                        );
                    }
                }
            }

            $rawClasses[$name] = [
                'parent' => $declaration->parentName,
                'interfaces' => $declaration->interfaces,
                'isAbstract' => $declaration->isAbstract,
                'isFinal' => $declaration->isFinal,
                'isReadonly' => $declaration->isReadonly,
                'properties' => $properties,
                'propertyVisibilities' => $propertyVisibilities,
                'propertyDefaults' => $propertyDefaults,
                'readonlyProperties' => $readonlyProperties,
                'staticProperties' => $staticProperties,
                'staticPropertyVisibilities' => $staticPropertyVisibilities,
                'staticPropertyDefaults' => $staticPropertyDefaults,
                'classConstants' => $classConstants,
                'methods' => $methods,
                'declarations' => $methodDeclarations,
                'constructor' => $constructor,
                'line' => $declaration->line,
            ];
            $this->rawTypes[$name] = [
                'kind' => 'class',
                'parent' => $declaration->parentName,
                'interfaces' => $declaration->interfaces,
            ];
        }

        $interfaceIds = [];

        foreach (array_keys($rawInterfaces) as $index => $name) {
            $interfaceIds[$name] = $index;
        }

        $resolved = [];
        $resolving = [];

        $resolveInterface = function (string $name) use (
            &$resolveInterface,
            &$rawInterfaces,
            &$rawClasses,
            &$resolved,
            &$resolving,
            $interfaceIds,
        ): ClassInfo {
            if (isset($resolved[$name])) {
                return $resolved[$name];
            }

            if (isset($resolving[$name])) {
                throw new CompilerException(
                    "ligne {$rawInterfaces[$name]['line']} : cycle d’héritage d’interface autour de {$name}",
                );
            }

            if (!isset($rawInterfaces[$name])) {
                throw new CompilerException("interface inconnue : {$name}");
            }

            $resolving[$name] = true;
            $data = $rawInterfaces[$name];
            $methods = [];
            $owners = [];
            $declarations = [];
            $parents = [];
            $classConstants = [];

            foreach ($data['parents'] as $parentName) {
                if (!isset($rawInterfaces[$parentName])) {
                    if (isset($rawClasses[$parentName])) {
                        throw new CompilerException(
                            "ligne {$data['line']} : une interface ne peut pas hériter d’une classe : {$parentName}",
                        );
                    }

                    throw new CompilerException(
                        "ligne {$data['line']} : interface parente inconnue : {$parentName}",
                    );
                }

                $parent = $resolveInterface($parentName);

                if (!in_array($parentName, $parents, true)) {
                    $parents[] = $parentName;
                }

                foreach ($parent->interfaces as $ancestor) {
                    if (!in_array($ancestor, $parents, true)) {
                        $parents[] = $ancestor;
                    }
                }

                foreach ($parent->classConstants as $constantName => $constant) {
                    if (!isset($classConstants[$constantName])) {
                        $classConstants[$constantName] = $constant;
                    }
                }

                foreach ($parent->methods as $methodName => $methodInfo) {
                    if (isset($methods[$methodName])) {
                        $merged = $this->mergeInterfaceMethod(
                            $methods[$methodName],
                            $methodInfo,
                            $data['line'],
                            $name . '::' . $methodName,
                        );
                        $methods[$methodName] = $merged;

                        if ($merged === $methodInfo) {
                            $owners[$methodName] = $parent->methodOwners[$methodName]
                                ?? $parentName;
                            $declarations[$methodName] = $parent->methodDeclarations[$methodName];
                        }

                        continue;
                    }

                    $methods[$methodName] = $methodInfo;
                    $owners[$methodName] = $parent->methodOwners[$methodName]
                        ?? $parentName;
                    $declarations[$methodName] = $parent->methodDeclarations[$methodName];
                }
            }

            foreach ($data['methods'] as $methodName => $methodInfo) {
                if (isset($methods[$methodName])) {
                    $this->validateOverride(
                        $methods[$methodName],
                        $methodInfo,
                        $data['line'],
                        $name . '::' . $methodName,
                    );
                }

                $methods[$methodName] = $methodInfo;
                $owners[$methodName] = $name;
                $declarations[$methodName] = $data['declarations'][$methodName];
            }

            $vtable = [];
            $vtableSlots = [];

            foreach ($methods as $methodName => $methodInfo) {
                if ($methodInfo->isStatic) {
                    continue;
                }

                $vtableSlots[$methodName] = count($vtable);
                $vtable[] = [$owners[$methodName], $methodName];
            }

            foreach ($data['classConstants'] as $constantName => $constant) {
                $classConstants[$constantName] = $constant;
            }

            $info = new ClassInfo(
                $name,
                null,
                true,
                true,
                false,
                $parents,
                [],
                [],
                [],
                [],
                [],
                [],
                [],
                [],
                $classConstants,
                $methods,
                $data['methods'],
                $declarations,
                $owners,
                null,
                null,
                $vtable,
                $vtableSlots,
                [],
                $interfaceIds[$name],
            );
            unset($resolving[$name]);
            $resolved[$name] = $info;

            return $info;
        };

        foreach (array_keys($rawInterfaces) as $name) {
            $resolveInterface($name);
        }

        foreach ($program->enums as $enumDeclaration) {
            $name = $enumDeclaration->name;
            $line = $this->enums[$name]['line'];
            $interfaces = [];

            foreach ($enumDeclaration->interfaces as $interfaceName) {
                if (!isset($rawInterfaces[$interfaceName])) {
                    if (isset($rawClasses[$interfaceName])) {
                        throw new CompilerException(
                            "ligne {$line} : un enum ne peut pas implémenter une classe : {$interfaceName}",
                        );
                    }

                    if (in_array($interfaceName, ['ArrayAccess', 'ArrayObject', 'ArrayIterator'], true)) {
                        throw new CompilerException(
                            "ligne {$line} : {$interfaceName} non supporté par le compilateur natif (mixed dynamique requis)",
                        );
                    }

                    throw new CompilerException(
                        "ligne {$line} : interface inconnue pour l’enum {$name} : {$interfaceName}",
                    );
                }

                $interface = $resolved[$interfaceName]
                    ?? $resolveInterface($interfaceName);

                if (!in_array($interfaceName, $interfaces, true)) {
                    $interfaces[] = $interfaceName;
                }

                foreach ($interface->interfaces as $ancestor) {
                    if (!in_array($ancestor, $interfaces, true)) {
                        $interfaces[] = $ancestor;
                    }
                }
            }

            $this->enums[$name]['interfaces'] = $interfaces;

            foreach ($interfaces as $interfaceName) {
                $interface = $resolved[$interfaceName];

                foreach ($interface->methods as $methodName => $interfaceMethod) {
                    $implementation = $this->enums[$name]['methods'][$methodName] ?? null;

                    if ($implementation === null) {
                        throw new CompilerException(
                            "ligne {$line} : l’enum {$name} doit implémenter {$interfaceName}::{$methodName}",
                        );
                    }

                    $this->validateOverride(
                        $interfaceMethod,
                        $implementation,
                        $line,
                        $name . '::' . $methodName,
                    );

                    if ($implementation->returnType !== $interfaceMethod->returnType) {
                        throw new CompilerException(
                            "ligne {$line} : retour covariant non supporté pour l’interface d’enum "
                            . $name . '::' . $methodName,
                        );
                    }
                }
            }
        }

        $resolveClass = function (string $name) use (
            &$resolveClass,
            &$resolveInterface,
            &$rawClasses,
            &$rawInterfaces,
            &$resolved,
            &$resolving,
            $interfaceIds,
        ): ClassInfo {
            if (isset($resolved[$name])) {
                return $resolved[$name];
            }

            if (isset($resolving[$name])) {
                throw new CompilerException(
                    "ligne {$rawClasses[$name]['line']} : cycle d’héritage autour de {$name}",
                );
            }

            if (!isset($rawClasses[$name])) {
                throw new CompilerException("classe inconnue : {$name}");
            }

            $resolving[$name] = true;
            $data = $rawClasses[$name];
            $parent = null;

            if ($data['parent'] !== null) {
                if (!isset($rawClasses[$data['parent']])) {
                    if (isset($rawInterfaces[$data['parent']])) {
                        throw new CompilerException(
                            "ligne {$data['line']} : une classe ne peut pas hériter d’une interface : {$data['parent']}",
                        );
                    }

                    throw new CompilerException(
                        "ligne {$data['line']} : classe parente inconnue : {$data['parent']}",
                    );
                }

                $parent = $resolveClass($data['parent']);

                if ($parent->isFinal) {
                    throw new CompilerException(
                        "ligne {$data['line']} : la classe finale {$parent->name} ne peut pas être étendue par {$name}",
                    );
                }

                if ($data['isReadonly'] !== $parent->isReadonly) {
                    throw new CompilerException(
                        "ligne {$data['line']} : readonly incompatible entre {$name} et {$parent->name}",
                    );
                }
            }

            $properties = $parent?->properties ?? [];
            $propertyOwners = $parent?->propertyOwners ?? [];
            $propertyVisibilities = $parent?->propertyVisibilities ?? [];
            $propertyDefaults = $parent?->propertyDefaults ?? [];
            $readonlyProperties = $parent?->readonlyProperties ?? [];
            $staticProperties = $parent?->staticProperties ?? [];
            $staticOwners = $parent?->staticPropertyOwners ?? [];
            $staticPropertyVisibilities = $parent?->staticPropertyVisibilities ?? [];
            $staticPropertyDefaults = $parent?->staticPropertyDefaults ?? [];
            $classConstants = $parent?->classConstants ?? [];

            foreach ($data['classConstants'] as $constantName => $constant) {
                $classConstants[$constantName] = $constant;
            }

            foreach ($data['properties'] as $propertyName => $propertyType) {
                if (isset($properties[$propertyName]) || isset($staticProperties[$propertyName])) {
                    throw new CompilerException(
                        "ligne {$data['line']} : propriété déjà définie dans l’héritage : \${$propertyName}",
                    );
                }

                $properties[$propertyName] = $propertyType;
                $propertyOwners[$propertyName] = $name;
                $propertyVisibilities[$propertyName] = $data['propertyVisibilities'][$propertyName]
                    ?? 'public';

                if (isset($data['readonlyProperties'][$propertyName])) {
                    $readonlyProperties[$propertyName] = true;
                }

                if (isset($data['propertyDefaults'][$propertyName])) {
                    $default = $data['propertyDefaults'][$propertyName];

                    if (!$this->defaultMatchesType($default, $propertyType)) {
                        throw new CompilerException(
                            "ligne {$data['line']} : valeur par défaut de \${$propertyName} de type "
                            . $default['type'] . ' incompatible avec ' . $propertyType,
                        );
                    }

                    $propertyDefaults[$propertyName] = $default;
                }
            }

            foreach ($data['staticProperties'] as $propertyName => $propertyType) {
                if (isset($properties[$propertyName]) || isset($staticProperties[$propertyName])) {
                    throw new CompilerException(
                        "ligne {$data['line']} : propriété statique déjà définie dans l’héritage : \${$propertyName}",
                    );
                }

                $staticProperties[$propertyName] = $propertyType;
                $staticOwners[$propertyName] = $name;
                $staticPropertyVisibilities[$propertyName] = $data['staticPropertyVisibilities'][$propertyName]
                    ?? 'public';

                if (isset($data['staticPropertyDefaults'][$propertyName])) {
                    $default = $data['staticPropertyDefaults'][$propertyName];

                    if (!$this->defaultMatchesType($default, $propertyType)) {
                        throw new CompilerException(
                            "ligne {$data['line']} : valeur par défaut de \${$propertyName} de type "
                            . $default['type'] . ' incompatible avec ' . $propertyType,
                        );
                    }

                    $staticPropertyDefaults[$propertyName] = $default;
                }
            }

            $methods = $parent?->methods ?? [];
            $owners = $parent?->methodOwners ?? [];
            $vtable = $parent?->vtable ?? [];
            $vtableSlots = $parent?->vtableSlots ?? [];
            $interfaces = $parent?->interfaces ?? [];
            $constructor = $parent?->constructor;
            $constructorClass = $parent?->constructorClass;

            foreach ($data['interfaces'] as $interfaceName) {
                if (!isset($rawInterfaces[$interfaceName])) {
                    if (isset($rawClasses[$interfaceName])) {
                        throw new CompilerException(
                            "ligne {$data['line']} : une classe ne peut pas implémenter une classe : {$interfaceName}",
                        );
                    }

                    if (in_array($interfaceName, ['ArrayAccess', 'ArrayObject', 'ArrayIterator'], true)) {
                        throw new CompilerException(
                            "ligne {$data['line']} : {$interfaceName} non supporté par le compilateur natif (mixed dynamique requis)",
                        );
                    }

                    throw new CompilerException(
                        "ligne {$data['line']} : interface inconnue : {$interfaceName}",
                    );
                }

                $interface = $resolved[$interfaceName]
                    ?? $resolveInterface($interfaceName);

                if (!in_array($interfaceName, $interfaces, true)) {
                    $interfaces[] = $interfaceName;
                }

                foreach ($interface->interfaces as $ancestor) {
                    if (!in_array($ancestor, $interfaces, true)) {
                        $interfaces[] = $ancestor;
                    }
                }
            }

            foreach ($data['methods'] as $methodName => $methodInfo) {
                if ($methodName === '__construct') {
                    $constructor = '__construct';
                    $constructorClass = $name;
                    $methods[$methodName] = $methodInfo;
                    $owners[$methodName] = $name;
                    continue;
                }

                $parentMethod = $parent?->methods[$methodName] ?? null;

                if ($parentMethod !== null) {
                    $this->validateOverride(
                        $parentMethod,
                        $methodInfo,
                        $data['line'],
                        $name . '::' . $methodName,
                    );
                    $methods[$methodName] = $methodInfo;
                    $owners[$methodName] = $name;

                    if ($methodInfo->isStatic) {
                        continue;
                    }

                    $slot = $vtableSlots[$methodName] ?? throw new CompilerException(
                        "ligne {$data['line']} : slot de méthode absent pour {$methodName}",
                    );
                    $vtable[$slot] = $methodInfo->isAbstract
                        ? [null, $methodName]
                        : [$name, $methodName];
                    continue;
                }

                $methods[$methodName] = $methodInfo;
                $owners[$methodName] = $name;

                if ($methodInfo->isStatic) {
                    continue;
                }

                $slot = count($vtable);
                $vtable[] = $methodInfo->isAbstract
                    ? [null, $methodName]
                    : [$name, $methodName];
                $vtableSlots[$methodName] = $slot;
            }

            if (!$data['isAbstract']) {
                foreach ($methods as $methodName => $methodInfo) {
                    if ($methodInfo->isAbstract) {
                        throw new CompilerException(
                            "ligne {$data['line']} : classe concrète {$name} doit implémenter {$methodName}",
                        );
                    }
                }
            }

            $interfaceVtables = [];

            foreach ($interfaces as $interfaceName) {
                $interface = $resolved[$interfaceName] ?? throw new CompilerException(
                    "interface absente : {$interfaceName}",
                );
                $entries = [];

                foreach ($interface->methods as $methodName => $interfaceMethod) {
                    if (!isset($methods[$methodName])) {
                        if (!$data['isAbstract']) {
                            throw new CompilerException(
                                "ligne {$data['line']} : {$name} doit implémenter {$interfaceName}::{$methodName}",
                            );
                        }

                        $entries[] = [null, $methodName];
                        continue;
                    }

                    $implementation = $methods[$methodName];
                    $this->validateOverride(
                        $interfaceMethod,
                        $implementation,
                        $data['line'],
                        $name . '::' . $methodName,
                    );

                    if ($implementation->isAbstract) {
                        if (!$data['isAbstract']) {
                            throw new CompilerException(
                                "ligne {$data['line']} : {$name} doit implémenter {$interfaceName}::{$methodName}",
                            );
                        }

                        $entries[] = [null, $methodName];
                        continue;
                    }

                    $entries[] = [$owners[$methodName], $methodName];
                }

                $interfaceVtables[$interfaceName] = [
                    'id' => $interfaceIds[$interfaceName],
                    'vtable' => $entries,
                ];
            }

            foreach ($interfaces as $interfaceName) {
                $interface = $resolved[$interfaceName] ?? null;

                if ($interface === null) {
                    continue;
                }

                foreach ($interface->classConstants as $constantName => $constant) {
                    if (!isset($classConstants[$constantName])) {
                        $classConstants[$constantName] = $constant;
                    }
                }
            }

            $class = new ClassInfo(
                $name,
                $data['parent'],
                false,
                $data['isAbstract'],
                $data['isFinal'],
                $interfaces,
                $properties,
                $propertyOwners,
                $propertyVisibilities,
                $propertyDefaults,
                $staticProperties,
                $staticOwners,
                $staticPropertyVisibilities,
                $staticPropertyDefaults,
                $classConstants,
                $methods,
                $data['methods'],
                $data['declarations'],
                $owners,
                $constructor,
                $constructorClass,
                $vtable,
                $vtableSlots,
                $interfaceVtables,
                null,
                $readonlyProperties,
                $data['isReadonly'],
            );
            unset($resolving[$name]);
            $resolved[$name] = $class;

            return $class;
        };

        foreach (array_keys($rawClasses) as $name) {
            $resolveClass($name);
        }

        $this->classes = $resolved;

        foreach ($rawClasses as $name => $data) {
            $class = $resolved[$name];

            foreach ($class->properties as $propertyType) {
                $this->validateDeclaredType(
                    $propertyType,
                    $data['line'],
                    "propriété de {$name}",
                    false,
                );
            }

            foreach ($class->staticProperties as $propertyType) {
                $this->validateDeclaredType(
                    $propertyType,
                    $data['line'],
                    "propriété statique de {$name}",
                    false,
                );
            }

            foreach ($data['declarations'] as $methodName => $method) {
                foreach ($method->params as $param) {
                    $this->validateDeclaredType(
                        $param->type,
                        $param->line,
                        "paramètre de {$name}::{$methodName}",
                        false,
                    );
                }

                $this->validateDeclaredType(
                    $method->returnType,
                    $method->line,
                    "retour de {$name}::{$methodName}",
                    true,
                );
            }
        }

        foreach ($rawInterfaces as $name => $data) {
            $builtinIterator = in_array(
                $name,
                ['Iterator', 'IteratorAggregate', 'Traversable'],
                true,
            );

            foreach ($data['declarations'] as $methodName => $method) {
                foreach ($method->params as $param) {
                    $this->validateDeclaredType(
                        $param->type,
                        $param->line,
                        "paramètre de {$name}::{$methodName}",
                        false,
                    );
                }

                $this->validateDeclaredType(
                    $method->returnType,
                    $method->line,
                    "retour de {$name}::{$methodName}",
                    true,
                    $builtinIterator,
                );
            }
        }

        return $resolved;
    }

    /** @return array<string, string> */
    /**
     * Fusionne les membres des traits utilisés par une classe.
     *
     * @param list<string> $traitNames
     * @param array<string, TraitDecl> $traitDecls
     * @param list<string> $stack
     * @return array{
     *     properties: array<string, PropertyDecl>,
     *     methods: array<string, MethodDecl>,
     *     constants: array<string, ClassConstantDecl>
     * }
     */
    private function mergeTraitMembers(
        array $traitNames,
        array $traitDecls,
        int $line,
        string $owner,
        array $stack = [],
        array $adaptations = [],
    ): array {
        $members = [
            'properties' => [],
            'methods' => [],
            'constants' => [],
        ];
        $excluded = [];
        $aliases = [];

        foreach ($adaptations as $adaptation) {
            if (!in_array($adaptation->trait, $traitNames, true)) {
                throw new CompilerException(
                    "ligne {$adaptation->line} : trait non utilisé dans cette adaptation : {$adaptation->trait}",
                );
            }

            if ($adaptation->kind === 'insteadof') {
                foreach ($adaptation->targets as $target) {
                    if (!in_array($target, $traitNames, true)) {
                        throw new CompilerException(
                            "ligne {$adaptation->line} : trait cible inconnu dans insteadof : {$target}",
                        );
                    }

                    $excluded[$target][$adaptation->method] = true;
                }
                continue;
            }

            $aliases[$adaptation->trait][$adaptation->method][] = (string) $adaptation->alias;
        }

        foreach ($traitNames as $traitName) {
            $trait = $traitDecls[$traitName]
                ?? throw new CompilerException(
                    "ligne {$line} : trait inconnu : {$traitName}",
                );

            if (in_array($traitName, $stack, true)) {
                throw new CompilerException(
                    "ligne {$line} : cycle de traits détecté : {$traitName}",
                );
            }

            $nested = $this->mergeTraitMembers(
                $trait->traits,
                $traitDecls,
                $line,
                $owner,
                [...$stack, $traitName],
            );
            $localMethods = $nested['methods'];

            foreach ($trait->methods as $declaration) {
                $localMethods[$declaration->name] = $declaration;
            }

            foreach (['properties', 'constants'] as $kind) {
                $local = $nested[$kind];

                foreach ($trait->{$kind} as $declaration) {
                    $local[$declaration->name] = $declaration;
                }

                foreach ($local as $name => $declaration) {
                    if (isset($members[$kind][$name])) {
                        throw new CompilerException(
                            "ligne {$line} : conflit de traits pour {$kind} {$name} dans {$owner}",
                        );
                    }

                    $members[$kind][$name] = $declaration;
                }
            }

            foreach ($localMethods as $name => $declaration) {
                if (isset($excluded[$traitName][$name])) {
                    continue;
                }

                if (isset($members['methods'][$name])) {
                    throw new CompilerException(
                        "ligne {$line} : conflit de traits pour methods {$name} dans {$owner}",
                    );
                }

                $members['methods'][$name] = $declaration;
            }

            foreach ($aliases[$traitName] ?? [] as $name => $targets) {
                if (!isset($localMethods[$name])) {
                    throw new CompilerException(
                        "ligne {$line} : méthode de trait inconnue pour un alias : {$traitName}::{$name}",
                    );
                }

                $method = $localMethods[$name];

                foreach ($targets as $alias) {
                    if (isset($members['methods'][$alias])) {
                        throw new CompilerException(
                            "ligne {$line} : alias de trait en conflit : {$alias} dans {$owner}",
                        );
                    }

                    $members['methods'][$alias] = new MethodDecl(
                        $alias,
                        $method->params,
                        $method->returnType,
                        $method->body,
                        $method->isAbstract,
                        $method->isStatic,
                        $method->line,
                        $method->visibility,
                        $method->isFinal,
                    );
                }
            }
        }

        return $members;
    }

    private function collectMethodParams(MethodDecl $method): array
    {
        $params = [];

        foreach ($method->params as $param) {
            if ($param->type === 'void') {
                throw new CompilerException(
                    "ligne {$param->line} : un paramètre ne peut pas être de type void",
                );
            }

            if ($param->name === 'this') {
                throw new CompilerException(
                    "ligne {$param->line} : \$this est réservé aux méthodes",
                );
            }

            if (isset($params[$param->name])) {
                throw new CompilerException(
                    "ligne {$param->line} : paramètre dupliqué \${$param->name}",
                );
            }

            $params[$param->name] = $param->type;
        }

        return $params;
    }

    /** @return array<string, true> */
    private function collectMethodByRef(MethodDecl $method): array
    {
        $byRef = [];

        foreach ($method->params as $param) {
            if ($param->byRef) {
                $byRef[$param->name] = true;
            }
        }

        return $byRef;
    }

    /**
     * Vérifie qu’un argument passé par référence est une variable simple.
     *
     * @param list<Expr> $arguments
     */
    private function requireReferenceArguments(
        array $arguments,
        FunctionInfo $info,
        int $line,
        string $context,
    ): void {
        $index = 0;

        foreach (array_keys($info->params) as $name) {
            $byRef = isset($info->byRefParams[$name]);
            $argument = $arguments[$index] ?? null;
            $index++;

            if (!$byRef) {
                continue;
            }

            if (!$argument instanceof VariableExpr) {
                throw new CompilerException(
                    "ligne {$line} : l’argument {$index} de {$context} est passé par référence : variable attendue",
                );
            }

            $expected = $info->params[$name];

            if (!$this->referenceTypeCompatible($argument->type, $expected)) {
                throw new CompilerException(
                    "ligne {$line} : l’argument {$index} de {$context} est passé par référence en {$expected}, reçu {$argument->type}",
                );
            }
        }
    }

    /**
     * Une référence exige le même emplacement C : seuls les pointeurs
     * (`string`, objets, tableaux, callables) acceptent la forme nullable.
     */
    private function referenceTypeCompatible(string $argument, string $expected): bool
    {
        if ($argument === $expected) {
            return true;
        }

        if (!$this->isNullableType($expected)) {
            return false;
        }

        $inner = $this->nullableInnerType($expected);

        return $argument === $inner
            && !in_array($inner, ['int', 'float', 'bool'], true);
    }

    private function resolveStaticClass(string $name, int $line, bool $allowInterface = false): ClassInfo
    {
        $className = in_array(strtolower($name), ['self', 'static'], true)
            ? $this->currentClass
            : $name;

        if ($className === null) {
            throw new CompilerException(
                "ligne {$line} : self:: utilisé hors d’une classe",
            );
        }

        $class = $this->classes[$className] ?? throw new CompilerException(
            "ligne {$line} : classe inconnue : {$name}",
        );

        if ($class->isInterface && !$allowInterface) {
            throw new CompilerException(
                "ligne {$line} : accès statique interdit sur l’interface {$className}",
            );
        }

        return $class;
    }

    private function checkMethodVisibility(
        ClassInfo $class,
        string $method,
        int $line,
    ): void {
        if (!isset($class->methods[$method])) {
            return;
        }

        $owner = $class->methodOwners[$method] ?? $class->name;
        $declaration = $this->classes[$owner]->methodDeclarations[$method] ?? null;

        if ($declaration === null || $declaration->visibility === 'public') {
            return;
        }

        $current = $this->currentClass;

        if ($current !== null) {
            if ($declaration->visibility === 'private' && $current === $owner) {
                return;
            }

            if ($declaration->visibility === 'protected'
                && ($current === $owner || $this->isSubclassOf($current, $owner))
            ) {
                return;
            }
        }

        throw new CompilerException(
            "ligne {$line} : méthode {$declaration->visibility} inaccessible : "
            . $owner . '::' . $method,
        );
    }

    private function checkPropertyVisibility(
        ClassInfo $class,
        string $property,
        int $line,
        bool $static,
    ): void {
        $owner = $static
            ? ($class->staticPropertyOwners[$property] ?? $class->name)
            : ($class->propertyOwners[$property] ?? $class->name);
        $visibility = $static
            ? ($class->staticPropertyVisibilities[$property] ?? 'public')
            : ($class->propertyVisibilities[$property] ?? 'public');

        if ($visibility === 'public') {
            return;
        }

        $current = $this->currentClass;

        if ($current !== null) {
            if ($visibility === 'private' && $current === $owner) {
                return;
            }

            if ($visibility === 'protected'
                && ($current === $owner || $this->isSubclassOf($current, $owner))
            ) {
                return;
            }
        }

        $prefix = $static ? 'propriété statique' : 'propriété';

        throw new CompilerException(
            "ligne {$line} : {$prefix} {$visibility} inaccessible : "
            . $owner . '::$' . $property,
        );
    }

    private function assertReadonlyAssignment(
        ClassInfo $class,
        string $property,
        Expr $object,
        int $line,
    ): void {
        if (!isset($class->readonlyProperties[$property])) {
            return;
        }

        $owner = $class->propertyOwners[$property] ?? $class->name;
        $allowed = $this->currentClass !== null
            && $this->currentClass === $owner
            && $this->currentMethod === '__construct'
            && $object instanceof VariableExpr
            && $object->name === 'this';

        if ($allowed) {
            return;
        }

        throw new CompilerException(
            "ligne {$line} : propriété readonly {$class->name}::\${$property} modifiable uniquement dans le constructeur",
        );
    }

    /**
     * @param array{type: string, value: mixed, visibility: string, owner: string} $constant
     */
    private function checkClassConstantVisibility(
        array $constant,
        int $line,
        string $name,
    ): void {
        $visibility = $constant['visibility'];
        $owner = $constant['owner'];

        if ($visibility === 'public') {
            return;
        }

        $current = $this->currentClass;

        if ($current !== null) {
            if ($visibility === 'private' && $current === $owner) {
                return;
            }

            if ($visibility === 'protected'
                && ($current === $owner || $this->isSubclassOf($current, $owner))
            ) {
                return;
            }
        }

        throw new CompilerException(
            "ligne {$line} : constante de classe {$visibility} inaccessible : "
            . $owner . '::' . $name,
        );
    }

    private function validateOverride(
        FunctionInfo $parent,
        FunctionInfo $child,
        int $line,
        string $context,
    ): void {
        if ($parent->isFinal) {
            throw new CompilerException(
                "ligne {$line} : la méthode finale {$context} ne peut pas être surchargée",
            );
        }

        if ($parent->isStatic !== $child->isStatic) {
            throw new CompilerException(
                "ligne {$line} : static incompatible pour la surcharge de {$context}",
            );
        }

        $parentParams = array_values($parent->params);
        $childParams = array_values($child->params);

        if (($parent->returnType !== 'mixed'
                && !$this->returnTypeIsCovariant($child->returnType, $parent->returnType))
            || $parentParams !== $childParams
            || $this->paramByRefSignature($parent) !== $this->paramByRefSignature($child)) {
            throw new CompilerException(
                "ligne {$line} : signature incompatible pour la surcharge de {$context}",
            );
        }
    }

    /** @return list<bool> */
    private function paramByRefSignature(FunctionInfo $info): array
    {
        $signature = [];

        foreach (array_keys($info->params) as $name) {
            $signature[] = isset($info->byRefParams[$name]);
        }

        return $signature;
    }

    private function returnTypeIsCovariant(string $child, string $parent): bool
    {
        if ($child === $parent) {
            return true;
        }

        if ($this->isNullableType($parent)) {
            $inner = $this->nullableInnerType($parent);

            return $this->returnTypeIsCovariant(
                $this->isNullableType($child) ? $this->nullableInnerType($child) : $child,
                $inner,
            );
        }

        if ($this->isNullableType($child)) {
            return false;
        }

        if (!isset($this->rawTypes[$child]) || !isset($this->rawTypes[$parent])) {
            return false;
        }

        $queue = [$child];
        $seen = [];

        while ($queue !== []) {
            $type = array_shift($queue);

            if ($type === $parent) {
                return true;
            }

            if (isset($seen[$type])) {
                continue;
            }

            $seen[$type] = true;
            $info = $this->rawTypes[$type] ?? null;

            if ($info === null) {
                continue;
            }

            if ($info['parent'] !== null) {
                $queue[] = $info['parent'];
            }

            foreach ($info['interfaces'] as $interface) {
                $queue[] = $interface;
            }
        }

        return false;
    }

    private function mergeInterfaceMethod(
        FunctionInfo $left,
        FunctionInfo $right,
        int $line,
        string $context,
    ): FunctionInfo {
        if ($left->isStatic !== $right->isStatic
            || array_values($left->params) !== array_values($right->params)
            || $this->paramByRefSignature($left) !== $this->paramByRefSignature($right)) {
            throw new CompilerException(
                "ligne {$line} : signature incompatible pour la fusion de {$context}",
            );
        }

        if ($left->returnType === $right->returnType) {
            return $left;
        }

        if ($this->returnTypeIsCovariant($left->returnType, $right->returnType)) {
            return $left;
        }

        if ($this->returnTypeIsCovariant($right->returnType, $left->returnType)) {
            return $right;
        }

        throw new CompilerException(
            "ligne {$line} : signature incompatible pour la fusion de {$context}",
        );
    }

    private function validateDeclaredType(
        string $type,
        int $line,
        string $context,
        bool $allowVoid,
        bool $allowMixed = false,
    ): void {
        if ($allowMixed && $type === 'mixed') {
            return;
        }

        if ($this->isUnionType($type)) {
            $members = $this->unionMembers($type);

            if (count($members) < 2) {
                throw new CompilerException(
                    "ligne {$line} : union incomplète pour {$context} : {$type}",
                );
            }

            foreach ($members as $member) {
                if ($member === 'null') {
                    continue;
                }

                if (str_starts_with($member, '?')
                    || $this->isUnionType($member)
                    || in_array(
                        $member,
                        ['void', 'never', 'mixed', 'array', 'callable', 'this', 'self', 'parent', 'static'],
                        true,
                    )) {
                    throw new CompilerException(
                        "ligne {$line} : membre d’union non supporté pour {$context} : {$member}",
                    );
                }

                if ($this->isEnumType($member)) {
                    throw new CompilerException(
                        "ligne {$line} : enum dans une union non supporté pour {$context} : {$member}",
                    );
                }

                if (in_array($member, ['int', 'float', 'bool', 'string', 'object'], true)
                    || isset($this->classes[$member])
                    || isset($this->rawTypes[$member])) {
                    continue;
                }

                throw new CompilerException(
                    "ligne {$line} : type inconnu dans l’union pour {$context} : {$member}",
                );
            }

            return;
        }

        if ($this->isNullableType($type)) {
            $inner = $this->nullableInnerType($type);

            if ($inner === 'void' || $inner === 'null' || str_starts_with($inner, '?')) {
                throw new CompilerException(
                    "ligne {$line} : type nullable invalide pour {$context} : {$type}",
                );
            }

            if ($inner === 'array') {
                throw new CompilerException(
                    "ligne {$line} : tableau nullable incomplet pour {$context}",
                );
            }

            if ($this->isArrayType($inner)) {
                $this->validateDeclaredType($inner, $line, $context, false);

                return;
            }

            $this->validateDeclaredType($inner, $line, $context, false);

            return;
        }

        if (in_array($type, ['int', 'float', 'bool', 'string', 'object'], true)) {
            return;
        }

        if ($allowVoid && ($type === 'void' || $type === 'never')) {
            return;
        }

        if ($type === 'never') {
            throw new CompilerException(
                "ligne {$line} : le type never est réservé aux retours de fonction pour {$context}",
            );
        }

        if ($type === 'array') {
            throw new CompilerException(
                "ligne {$line} : type de tableau incomplet pour {$context} ; utilisez array<int>, array<int,T> ou array<string,T>",
            );
        }

        if ($this->isListType($type) || $this->isMapType($type)) {
            $element = $this->isMapType($type)
                ? $this->mapValueType($type)
                : $this->arrayElementType($type);

            if ($element === null) {
                throw new CompilerException(
                    "ligne {$line} : type de tableau incomplet pour {$context}",
                );
            }

            if ($this->isUnionType($element)) {
                $this->validateDeclaredType($element, $line, $context, false);

                return;
            }

            if (in_array($element, ['int', 'float', 'bool', 'string', 'object'], true)
                || isset($this->classes[$element])
                || $this->isEnumType($element)) {
                return;
            }

            if ($this->isNullableType($element)) {
                $inner = $this->nullableInnerType($element);

                if (in_array($inner, ['int', 'float', 'bool', 'string'], true)
                    || isset($this->classes[$inner])
                    || $this->isEnumType($inner)) {
                    return;
                }

                throw new CompilerException(
                    "ligne {$line} : type d’élément de tableau non supporté pour {$context} : {$element}",
                );
            }

            if ($this->isArrayType($element)) {
                $this->validateDeclaredType($element, $line, $context, false);

                return;
            }

            throw new CompilerException(
                "ligne {$line} : type d’élément de tableau non supporté pour {$context} : {$element}",
            );
        }

        if ($this->isCallableType($type)) {
            if ($type !== 'callable') {
                $this->callableSignature($type);
            }

            return;
        }

        if (isset($this->classes[$type]) || $this->isEnumType($type)) {
            return;
        }

        throw new CompilerException(
            "ligne {$line} : type inconnu pour {$context} : {$type}",
        );
    }

    /**
     * @param list<Stmt> $statements
     * @param array<string, FunctionInfo> $functions
     */
    private function analyzeStatements(
        array $statements,
        Scope $scope,
        string $returnType,
        array $functions,
    ): void {
        foreach ($statements as $statement) {
            $this->analyzeStatement($statement, $scope, $returnType, $functions);
        }
    }

    /**
     * @param array<string, FunctionInfo> $functions
     */
    private function analyzeStatement(
        Stmt $statement,
        Scope $scope,
        string $returnType,
        array $functions,
    ): void {
        if ($statement instanceof Block) {
            $this->analyzeStatements($statement->statements, $scope, $returnType, $functions);
            return;
        }

        if ($statement instanceof IncludeStmt) {
            return;
        }

        if ($statement instanceof EchoStmt) {
            foreach ($statement->expressions as $expression) {
                $type = $this->analyzeExpr($expression, $scope, $functions);
                $effective = $this->unwrapNullable($type);
                $nullableScalar = $this->isNullableType($type)
                    && in_array($effective, ['int', 'float', 'bool'], true);

                $stringable = !$this->isNullableType($type)
                    && $this->isStringableType($effective);

                if ($type !== 'null'
                    && !$stringable
                    && (!$this->isScalar($effective)
                        || ($this->isNullableType($type)
                            && $effective !== 'string'
                            && !$nullableScalar))) {
                    throw new CompilerException(
                        "ligne {$expression->line} : echo ne peut pas afficher une valeur de type {$type}",
                    );
                }
            }
            return;
        }

        if ($statement instanceof ReturnStmt) {
            if ($returnType === 'never') {
                throw new CompilerException(
                    "ligne {$statement->line} : une fonction never ne peut pas retourner",
                );
            }

            if ($returnType === 'void') {
                if ($statement->value !== null) {
                    throw new CompilerException(
                        "ligne {$statement->line} : une fonction void ne retourne pas de valeur",
                    );
                }
                return;
            }

            if ($statement->value === null) {
                throw new CompilerException(
                    "ligne {$statement->line} : return attendu avec une valeur de type {$returnType}",
                );
            }

            $type = $this->analyzeExpr($statement->value, $scope, $functions);

            if ($this->coerceEmptyArrayType($statement->value, $returnType)) {
                $type = $returnType;
            }

            $this->requireType($type, $returnType, $statement->line, 'return');

            return;
        }

        if ($statement instanceof IfStmt) {
            $condition = $this->analyzeCondition(
                $statement->condition,
                $scope,
                $functions,
            );
            $this->requireType($condition, 'bool', $statement->line, 'condition if');
            $thenScope = $scope->copy();
            $elseScope = $scope->copy();
            $this->applyConditionNarrowing(
                $statement->condition,
                $thenScope,
                $elseScope,
            );
            $this->analyzeStatement($statement->then, $thenScope, $returnType, $functions);
            $scope->adoptDeclarations($thenScope);
            $thenReturns = $this->terminates($statement->then);

            if ($statement->else !== null) {
                $this->analyzeStatement($statement->else, $elseScope, $returnType, $functions);
                $scope->adoptDeclarations($elseScope);
                $elseReturns = $this->terminates($statement->else);

                if ($thenReturns && !$elseReturns) {
                    $scope->adoptNarrowing($elseScope);
                } elseif ($elseReturns && !$thenReturns) {
                    $scope->adoptNarrowing($thenScope);
                }
            } elseif ($thenReturns) {
                $scope->adoptNarrowing($elseScope);
            }

            return;
        }

        if ($statement instanceof WhileStmt) {
            $condition = $this->analyzeExpr($statement->condition, $scope, $functions);
            $this->requireType($condition, 'bool', $statement->line, 'condition while');
            $this->loopDepth++;

            try {
                $this->analyzeStatement($statement->body, $scope, $returnType, $functions);
            } finally {
                $this->loopDepth--;
            }

            return;
        }

        if ($statement instanceof ForStmt) {
            if ($statement->init !== null) {
                $this->analyzeExpr($statement->init, $scope, $functions);
            }

            if ($statement->condition !== null) {
                $condition = $this->analyzeExpr($statement->condition, $scope, $functions);
                $this->requireType($condition, 'bool', $statement->line, 'condition for');
            }

            if ($statement->step !== null) {
                $this->analyzeExpr($statement->step, $scope, $functions);
            }

            $this->loopDepth++;

            try {
                $this->analyzeStatement($statement->body, $scope, $returnType, $functions);
            } finally {
                $this->loopDepth--;
            }

            return;
        }

        if ($statement instanceof ForeachStmt) {
            $iterableType = $this->analyzeExpr($statement->iterable, $scope, $functions);

            if ($this->isArrayType($iterableType)) {
                if ($this->isMapType($iterableType)) {
                    $keyType = $this->mapKeyType($iterableType) ?? 'string';
                    $elementType = $this->mapValueType($iterableType);
                } elseif ($this->isListType($iterableType)) {
                    $keyType = 'int';
                    $elementType = $this->arrayElementType($iterableType);
                } else {
                    $keyType = null;
                    $elementType = null;
                }
            } else {
                $lookup = $this->unwrapNullable($iterableType);

                if ($this->isNullableType($iterableType)
                    || !isset($this->classes[$lookup])
                    || $this->classes[$lookup]->isInterface) {
                    throw new CompilerException(
                        "ligne {$statement->line} : foreach attend un tableau ou une classe d’itérateur concrète, reçu {$iterableType}",
                    );
                }

                $iteratorClass = $lookup;

                if ($this->implementsInterface($lookup, 'IteratorAggregate')) {
                    $getter = $this->classes[$lookup]->methods['getIterator'] ?? null;

                    if ($getter === null) {
                        throw new CompilerException(
                            "ligne {$statement->line} : getIterator absent pour {$lookup}",
                        );
                    }

                    $iteratorClass = $this->unwrapNullable($getter->returnType);

                    if ($this->isNullableType($getter->returnType)
                        || !isset($this->classes[$iteratorClass])
                        || $this->classes[$iteratorClass]->isInterface
                        || !$this->implementsInterface($iteratorClass, 'Iterator')) {
                        throw new CompilerException(
                            "ligne {$statement->line} : getIterator de {$lookup} doit retourner une classe concrète implémentant Iterator",
                        );
                    }

                    $statement->aggregateClass = $lookup;
                } elseif (!$this->implementsInterface($lookup, 'Iterator')) {
                    throw new CompilerException(
                        "ligne {$statement->line} : foreach attend un tableau ou une classe implémentant Iterator, reçu {$iterableType}",
                    );
                }

                $iterator = $this->classes[$iteratorClass];
                $keyType = $iterator->methods['key']->returnType ?? null;
                $elementType = $iterator->methods['current']->returnType ?? null;

                if ($keyType === null || $elementType === null
                    || in_array($keyType, ['void', 'never'], true)
                    || in_array($elementType, ['void', 'never'], true)) {
                    throw new CompilerException(
                        "ligne {$statement->line} : current() et key() doivent retourner une valeur",
                    );
                }

                $statement->iteratorClass = $iteratorClass;
            }

            if ($elementType === null || $keyType === null) {
                throw new CompilerException(
                    "ligne {$statement->line} : type d’élément inconnu ; initialisez le tableau avec au moins une valeur",
                );
            }

            if ($statement->keyName !== null) {
                if ($statement->keyName === $statement->valueName) {
                    throw new CompilerException(
                        "ligne {$statement->line} : la clé et la valeur de foreach doivent avoir des noms différents",
                    );
                }

                $existingKey = $scope->typeOf($statement->keyName);

                if ($existingKey !== null && $existingKey !== $keyType) {
                    throw new CompilerException(
                        "ligne {$statement->line} : \${$statement->keyName} est de type {$existingKey}, clé {$keyType} attendue",
                    );
                }

                $scope->define($statement->keyName, $keyType);
            }

            $existingValue = $scope->typeOf($statement->valueName);
            $valueType = $elementType;

            if ($existingValue !== null) {
                if ($existingValue === $elementType
                    || ($existingValue === 'float' && $elementType === 'int')) {
                    $valueType = $existingValue;
                } else {
                    throw new CompilerException(
                        "ligne {$statement->line} : \${$statement->valueName} est de type {$existingValue}, valeur {$elementType} refusée",
                    );
                }
            }

            $scope->define($statement->valueName, $valueType);
            $statement->keyType = $keyType;
            $statement->valueType = $valueType;
            $this->loopDepth++;

            try {
                $this->analyzeStatement($statement->body, $scope, $returnType, $functions);
            } finally {
                $this->loopDepth--;
            }

            return;
        }

        if ($statement instanceof SwitchStmt) {
            $subjectType = $this->analyzeExpr($statement->subject, $scope, $functions);

            if (!$this->isScalar($subjectType)) {
                throw new CompilerException(
                    "ligne {$statement->line} : switch attend une valeur scalaire, reçu {$subjectType}",
                );
            }

            $defaults = 0;

            foreach ($statement->cases as $case) {
                if ($case->condition === null) {
                    $defaults++;

                    if ($defaults > 1) {
                        throw new CompilerException(
                            "ligne {$case->line} : plusieurs blocs default dans un switch",
                        );
                    }
                } else {
                    $caseType = $this->analyzeExpr($case->condition, $scope, $functions);
                    $this->requireSwitchComparable($subjectType, $caseType, $case->line);
                }

                $this->breakDepth++;

                try {
                    $this->analyzeStatements($case->statements, $scope, $returnType, $functions);
                } finally {
                    $this->breakDepth--;
                }
            }

            return;
        }

        if ($statement instanceof BreakStmt) {
            if ($this->breakDepth === 0 && $this->loopDepth === 0) {
                throw new CompilerException(
                    "ligne {$statement->line} : break autorisé uniquement dans une boucle ou un switch",
                );
            }

            return;
        }

        if ($statement instanceof ContinueStmt) {
            if ($this->loopDepth === 0) {
                throw new CompilerException(
                    "ligne {$statement->line} : continue autorisé uniquement dans une boucle",
                );
            }

            return;
        }

        if ($statement instanceof ThrowStmt) {
            $type = $this->analyzeExpr($statement->value, $scope, $functions);

            if ($type === 'string') {
                $statement->throwType = 'string';

                return;
            }

            if ($this->isObjectType($type) && $this->isAssignable($type, 'Throwable')) {
                $statement->throwType = $type;

                return;
            }

            throw new CompilerException(
                "ligne {$statement->line} : throw attend une chaîne ou un Throwable, reçu {$type}",
            );
        }

        if ($statement instanceof TryStmt) {
            $this->analyzeStatement($statement->body, $scope, $returnType, $functions);
            $hasObjectCatch = false;
            $hasStringCatch = false;
            $commonCatchType = 'Throwable';

            foreach ($statement->catches as $catch) {
                if (in_array('string', $catch->types, true)) {
                    if (count($catch->types) > 1) {
                        throw new CompilerException(
                            "ligne {$catch->line} : catch string ne peut pas être combiné avec une classe",
                        );
                    }

                    $hasStringCatch = true;
                    continue;
                }

                foreach ($catch->types as $type) {
                    if ($this->isObjectType($type)
                        && $this->isAssignable($type, 'Throwable')) {
                        $hasObjectCatch = true;
                        continue;
                    }

                    throw new CompilerException(
                        "ligne {$catch->line} : catch attend string, Throwable ou une classe d’exception, reçu {$type}",
                    );
                }
            }

            if ($hasStringCatch && $hasObjectCatch) {
                throw new CompilerException(
                    "ligne {$statement->line} : catch string et catch d’exception non mélangeables",
                );
            }

            if ($hasStringCatch) {
                $commonCatchType = 'string';
            }

            foreach ($statement->catches as $catch) {
                $catchType = count($catch->types) > 1 ? 'Throwable' : $catch->type;
                $scope->define($catch->variable, $catchType);
                $this->analyzeStatement($catch->body, $scope, $returnType, $functions);
            }

            foreach ($statement->catches as $catch) {
                $scope->define($catch->variable, $commonCatchType);
            }

            if ($statement->finally !== null) {
                $this->analyzeStatement($statement->finally, $scope, $returnType, $functions);
            }

            return;
        }

        if ($statement instanceof ExpressionStmt) {
            $this->analyzeExpr($statement->expression, $scope, $functions);
            return;
        }

        throw new CompilerException(
            "ligne {$statement->line} : instruction non supportée",
        );
    }

    /**
     * @param array<string, FunctionInfo> $functions
     */
    private function analyzeExpr(Expr $expression, Scope $scope, array $functions): string
    {
        if ($expression instanceof Literal) {
            return $expression->literalType;
        }

        if ($expression instanceof ConstantExpr) {
            $constant = $this->constants[$expression->name]
                ?? ($expression->fallback !== null
                    ? ($this->constants[$expression->fallback] ?? null)
                    : null);

            if ($constant === null) {
                throw new CompilerException(
                    "ligne {$expression->line} : constante inconnue : {$expression->name}",
                );
            }

            $expression->constantType = $constant['type'];
            $expression->constantValue = $constant['value'];
            $expression->type = $constant['type'];

            return $constant['type'];
        }

        if ($expression instanceof ClassConstantExpr) {
            $enumOwner = null;

            if ($this->isEnumType($expression->className)) {
                $enumOwner = $expression->className;
            } elseif (in_array(strtolower($expression->className), ['self', 'static'], true)
                && $this->currentClass !== null
                && $this->isEnumType($this->currentClass)) {
                $enumOwner = $this->currentClass;
            }

            if ($enumOwner !== null) {
                $enum = $this->enums[$enumOwner];

                if (isset($enum['cases'][$expression->name])) {
                    $expression->constantType = $enumOwner;
                    $expression->constantValue = $enum['cases'][$expression->name];
                    $expression->type = $enumOwner;

                    return $expression->type;
                }

                if (isset($enum['constants'][$expression->name])) {
                    $constant = $enum['constants'][$expression->name];

                    if ($constant['visibility'] !== 'public'
                        && $this->currentClass !== $enumOwner) {
                        throw new CompilerException(
                            "ligne {$expression->line} : constante d’enum inaccessible {$enumOwner}::{$expression->name}",
                        );
                    }

                    $expression->constantType = $constant['type'];
                    $expression->constantValue = $constant['value'];
                    $expression->type = $constant['type'];

                    return $expression->type;
                }

                throw new CompilerException(
                    "ligne {$expression->line} : case ou constante d’enum inconnue "
                    . $enumOwner . '::' . $expression->name,
                );
            }

            if (strtolower($expression->className) === 'parent') {
                if ($this->currentClass === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : constante parent:: utilisée hors d’une classe",
                    );
                }

                $current = $this->classes[$this->currentClass];

                if ($current->parentName === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : {$current->name} n’a pas de classe parente",
                    );
                }

                $class = $this->classes[$current->parentName];
            } else {
                $class = $this->resolveStaticClass(
                    $expression->className,
                    $expression->line,
                    true,
                );
            }

            if (!isset($class->classConstants[$expression->name])) {
                throw new CompilerException(
                    "ligne {$expression->line} : constante de classe inconnue "
                    . $class->name . '::' . $expression->name,
                );
            }

            $constant = $class->classConstants[$expression->name];
            $this->checkClassConstantVisibility(
                $constant,
                $expression->line,
                $expression->name,
            );
            $expression->constantType = $constant['type'];
            $expression->constantValue = $constant['value'];
            $expression->type = $constant['type'];

            return $constant['type'];
        }

        if ($expression instanceof ClosureExpr) {
            $params = [];

            foreach ($expression->params as $param) {
                if ($param->type === 'void') {
                    throw new CompilerException(
                        "ligne {$param->line} : un paramètre de closure ne peut pas être void",
                    );
                }

                $this->validateCallableParameter($param->type);

                if (isset($params[$param->name])) {
                    throw new CompilerException(
                        "ligne {$param->line} : paramètre dupliqué \${$param->name}",
                    );
                }

                $params[$param->name] = $param->type;
            }

            $captures = [];

            if ($expression->arrow) {
                foreach ($this->freeVariables($expression->expression, $params) as $name) {
                    if ($name === 'this') {
                        throw new CompilerException(
                            "ligne {$expression->line} : \$this ne peut pas être capturé par une arrow function",
                        );
                    }

                    $type = $scope->typeOf($name);

                    if ($type === null) {
                        throw new CompilerException(
                            "ligne {$expression->line} : variable capturée non définie : \${$name}",
                        );
                    }

                    $captures[$name] = $type;
                }
            } else {
                foreach ($expression->use as $name) {
                    if ($name === 'this') {
                        throw new CompilerException(
                            "ligne {$expression->line} : capture de \$this non supportée",
                        );
                    }

                    if (isset($captures[$name])) {
                        throw new CompilerException(
                            "ligne {$expression->line} : capture dupliquée : \${$name}",
                        );
                    }

                    $type = $scope->typeOf($name);

                    if ($type === null) {
                        throw new CompilerException(
                            "ligne {$expression->line} : variable capturée non définie : \${$name}",
                        );
                    }

                    $captures[$name] = $type;
                }

                foreach ($expression->useByRef as $name) {
                    if ($name === 'this') {
                        throw new CompilerException(
                            "ligne {$expression->line} : capture de \$this non supportée",
                        );
                    }

                    if (isset($captures[$name])) {
                        throw new CompilerException(
                            "ligne {$expression->line} : capture dupliquée : \${$name}",
                        );
                    }

                    $type = $scope->typeOf($name);

                    if ($type === null) {
                        throw new CompilerException(
                            "ligne {$expression->line} : variable capturée non définie : \${$name}",
                        );
                    }

                    $captures[$name] = $type;
                    $expression->captureByRef[$name] = true;
                }
            }

            foreach ($captures as $name => $_type) {
                if (isset($params[$name])) {
                    throw new CompilerException(
                        "ligne {$expression->line} : \${$name} est à la fois paramètre et capture",
                    );
                }
            }

            $expression->captureTypes = $captures;
            $closureScope = new Scope($params + $captures);
            $returnType = $expression->returnType;
            $savedBreakDepth = $this->breakDepth;
            $savedLoopDepth = $this->loopDepth;
            $this->breakDepth = 0;
            $this->loopDepth = 0;

            if ($expression->arrow) {
                if ($expression->expression === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : corps de arrow function manquant",
                    );
                }

                $bodyType = $this->analyzeExpr($expression->expression, $closureScope, $functions);

                if ($bodyType === 'void') {
                    if ($returnType !== null && $returnType !== 'void') {
                        throw new CompilerException(
                            "ligne {$expression->line} : retour fn attend {$returnType}, reçu void",
                        );
                    }

                    $returnType = 'void';
                } elseif (!$this->isScalar($bodyType)) {
                    throw new CompilerException(
                        "ligne {$expression->line} : retour de arrow function non scalaire : {$bodyType}",
                    );
                } elseif ($returnType !== null) {
                    $this->requireType($bodyType, $returnType, $expression->line, 'retour fn');
                } else {
                    $returnType = $bodyType;
                }

                $expression->variables = $closureScope->variables;
            } else {
                if ($expression->returnType === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : type de retour requis pour une closure anonyme",
                    );
                }

                if ($expression->returnType !== 'void') {
                    $this->validateCallableReturn($expression->returnType);
                }

                if ($expression->body === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : corps de closure manquant",
                    );
                }

                $this->analyzeStatements(
                    $expression->body->statements,
                    $closureScope,
                    $returnType,
                    $functions,
                );
                $expression->variables = $closureScope->variables;
                $assigned = [];

                foreach ($params as $name => $_type) {
                    $assigned[$name] = true;
                }

                foreach ($captures as $name => $_type) {
                    $assigned[$name] = true;
                }

                [, $returns] = $this->flowStatements($expression->body->statements, $assigned);

                if ($returnType !== 'void' && !$returns) {
                    throw new CompilerException(
                        "ligne {$expression->line} : la closure ne retourne pas sur tous les chemins",
                    );
                }
            }

            $this->breakDepth = $savedBreakDepth;
            $this->loopDepth = $savedLoopDepth;
            $expression->type = $this->callableType(array_values($params), (string) $returnType);

            return $expression->type;
        }

        if ($expression instanceof CallableCallExpr) {
            $calleeType = $this->analyzeExpr($expression->callee, $scope, $functions);
            $callableType = $this->unwrapNullable($calleeType);

            if (!$this->isCallableType($callableType)) {
                throw new CompilerException(
                    "ligne {$expression->line} : appel sur {$calleeType}, closure attendue",
                );
            }

            if ($callableType === 'callable') {
                throw new CompilerException(
                    "ligne {$expression->line} : signature de closure inconnue",
                );
            }

            $signature = $this->callableSignature($callableType);

            foreach ($expression->argumentNames as $name) {
                if ($name !== null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : arguments nommés non supportés pour une closure",
                    );
                }
            }

            $arguments = array_map(
                fn (Expr $argument): string => $this->analyzeExpr($argument, $scope, $functions),
                $expression->arguments,
            );

            if (count($arguments) !== count($signature['params'])) {
                throw new CompilerException(
                    "ligne {$expression->line} : closure attend "
                    . count($signature['params']) . ' argument(s)',
                );
            }

            foreach ($arguments as $index => $argumentType) {
                $this->requireType(
                    $argumentType,
                    $signature['params'][$index],
                    $expression->line,
                    'appel de closure',
                );
            }

            $expression->type = $signature['return'];

            return $signature['return'];
        }

        if ($expression instanceof ParentCallExpr) {
            if ($this->currentStatic) {
                if ($this->currentClass === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : parent:: utilisé hors d’une méthode",
                    );
                }

                $class = $this->classes[$this->currentClass];
            } else {
                $thisType = $scope->typeOf('this');

                if ($thisType === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : parent:: utilisé hors d’une méthode",
                    );
                }

                $class = $this->classes[$thisType];
            }

            $parentName = $class->parentName;

            if ($parentName === null) {
                throw new CompilerException(
                    "ligne {$expression->line} : {$class->name} n’a pas de classe parente",
                );
            }

            $parent = $this->classes[$parentName];

            if (!isset($parent->methods[$expression->method])) {
                throw new CompilerException(
                    "ligne {$expression->line} : méthode parente inconnue {$parentName}::{$expression->method}",
                );
            }

            $method = $parent->methods[$expression->method];

            if ($this->currentStatic && !$method->isStatic) {
                throw new CompilerException(
                    "ligne {$expression->line} : appel parent:: d’une méthode d’instance non supporté dans une méthode statique",
                );
            }

            $this->checkMethodVisibility($parent, $expression->method, $expression->line);

            if ($method->isAbstract) {
                throw new CompilerException(
                    "ligne {$expression->line} : appel à une méthode abstraite parente {$parentName}::{$expression->method}",
                );
            }

            $this->applyNamedArguments(
                $expression->arguments,
                $expression->argumentNames,
                $method->params,
                $method->paramDefaults,
                $expression->line,
                $parentName . '::' . $expression->method,
            );
            $expression->argumentNames = [];
            $parameters = array_values($method->params);
            $arguments = array_map(
                fn (Expr $argument): string => $this->analyzeExpr($argument, $scope, $functions),
                $expression->arguments,
            );

            if (count($arguments) !== count($parameters)) {
                throw new CompilerException(
                    "ligne {$expression->line} : {$parentName}::{$expression->method} attend "
                    . count($parameters) . ' argument(s)',
                );
            }

            $this->requireReferenceArguments(
                $expression->arguments,
                $method,
                $expression->line,
                $parentName . '::' . $expression->method,
            );

            foreach ($expression->arguments as $index => $argument) {
                $argumentType = $arguments[$index];

                if ($this->coerceEmptyArrayType($argument, $parameters[$index])) {
                    $argumentType = $parameters[$index];
                }

                $this->requireType(
                    $argumentType,
                    $parameters[$index],
                    $expression->line,
                    $parentName . '::' . $expression->method,
                );
            }

            $expression->targetClass = $method->isAbstract
                ? null
                : ($parent->methodOwners[$expression->method] ?? $parentName);
            $expression->type = $method->returnType;

            return $method->returnType;
        }

        if ($expression instanceof NewExpr) {
            if ($this->isEnumType($expression->className)) {
                throw new CompilerException(
                    "ligne {$expression->line} : instanciation d’un enum interdite : {$expression->className}",
                );
            }

            if (isset($this->traitNames[$expression->className])) {
                throw new CompilerException(
                    "ligne {$expression->line} : instanciation d’un trait interdite : {$expression->className}",
                );
            }

            if (!isset($this->classes[$expression->className])) {
                throw new CompilerException(
                    "ligne {$expression->line} : classe inconnue : {$expression->className}",
                );
            }

            $class = $this->classes[$expression->className];

            if ($class->isInterface) {
                throw new CompilerException(
                    "ligne {$expression->line} : instanciation d’une interface interdite : {$class->name}",
                );
            }

            if ($class->isAbstract) {
                throw new CompilerException(
                    "ligne {$expression->line} : instanciation d’une classe abstraite interdite : {$class->name}",
                );
            }

            if ($class->constructor === null) {
                if ($expression->arguments !== []) {
                    throw new CompilerException(
                        "ligne {$expression->line} : {$class->name} n’a pas de constructeur",
                    );
                }
            } else {
                $constructor = $class->methods[$class->constructor];
                $this->applyNamedArguments(
                    $expression->arguments,
                    $expression->argumentNames,
                    $constructor->params,
                    $constructor->paramDefaults,
                    $expression->line,
                    $class->name . '::__construct',
                );
                $expression->argumentNames = [];
                $parameters = array_values($constructor->params);
                $arguments = array_map(
                    fn (Expr $argument): string => $this->analyzeExpr($argument, $scope, $functions),
                    $expression->arguments,
                );

                if (count($arguments) !== count($parameters)) {
                    throw new CompilerException(
                        "ligne {$expression->line} : {$class->name}::__construct attend "
                        . count($parameters) . ' argument(s)',
                    );
                }

                $this->requireReferenceArguments(
                    $expression->arguments,
                    $constructor,
                    $expression->line,
                    $class->name . '::__construct',
                );

                foreach ($expression->arguments as $index => $argument) {
                    $argumentType = $arguments[$index];

                    if ($this->coerceEmptyArrayType($argument, $parameters[$index])) {
                        $argumentType = $parameters[$index];
                    }

                    $this->requireType(
                        $argumentType,
                        $parameters[$index],
                        $expression->line,
                        $class->name . '::__construct',
                    );
                }
            }

            $expression->type = $class->name;

            return $class->name;
        }

        if ($expression instanceof PropertyAccessExpr) {
            $objectType = $this->analyzeExpr($expression->object, $scope, $functions);
            $lookupType = $this->unwrapNullable($objectType);

            if ($this->isEnumType($lookupType)) {
                if ($expression->property === 'name') {
                    $expression->type = 'string';

                    return 'string';
                }

                $enum = $this->enums[$lookupType];

                if ($expression->property === 'value' && $enum['backing'] !== null) {
                    $expression->type = $enum['backing'];

                    return $enum['backing'];
                }

                throw new CompilerException(
                    "ligne {$expression->line} : propriété d’enum inconnue : {$lookupType}::\${$expression->property}",
                );
            }

            if (!$this->isObjectType($lookupType)) {
                throw new CompilerException(
                    "ligne {$expression->line} : accès -> sur {$objectType}, objet attendu",
                );
            }

            $class = $this->classes[$lookupType];

            if (!isset($class->properties[$expression->property])) {
                throw new CompilerException(
                    "ligne {$expression->line} : propriété inconnue {$lookupType}::\${$expression->property}",
                );
            }

            $this->checkPropertyVisibility($class, $expression->property, $expression->line, false);

            $type = $class->properties[$expression->property];

            if ($expression->nullsafe || $expression->nullsafeChain) {
                $type = $this->makeNullable($type);
            }

            $expression->type = $type;

            return $type;
        }

        if ($expression instanceof PropertyAssignExpr) {
            $objectType = $this->analyzeExpr($expression->object, $scope, $functions);
            $lookupType = $this->unwrapNullable($objectType);

            if (!$this->isObjectType($lookupType)) {
                throw new CompilerException(
                    "ligne {$expression->line} : affectation -> sur {$objectType}, objet attendu",
                );
            }

            $class = $this->classes[$lookupType];

            if (!isset($class->properties[$expression->property])) {
                throw new CompilerException(
                    "ligne {$expression->line} : propriété inconnue {$lookupType}::\${$expression->property}",
                );
            }

            $this->checkPropertyVisibility($class, $expression->property, $expression->line, false);
            $this->assertReadonlyAssignment(
                $class,
                $expression->property,
                $expression->object,
                $expression->line,
            );

            $valueType = $this->analyzeExpr($expression->value, $scope, $functions);
            $propertyType = $class->properties[$expression->property];

            if ($this->coerceEmptyArrayType($expression->value, $propertyType)) {
                $valueType = $propertyType;
            }

            $this->requireType(
                $valueType,
                $propertyType,
                $expression->line,
                $lookupType . '::$' . $expression->property,
            );
            $expression->type = $propertyType;

            return $propertyType;
        }

        if ($expression instanceof StaticPropertyExpr) {
            $class = $this->resolveStaticClass($expression->className, $expression->line);

            if (!isset($class->staticProperties[$expression->property])) {
                throw new CompilerException(
                    "ligne {$expression->line} : propriété statique inconnue {$class->name}::\${$expression->property}",
                );
            }

            $this->checkPropertyVisibility($class, $expression->property, $expression->line, true);

            $expression->ownerClass = $class->staticPropertyOwners[$expression->property]
                ?? $class->name;
            $expression->type = $class->staticProperties[$expression->property];

            return $expression->type;
        }

        if ($expression instanceof StaticPropertyAssignExpr) {
            $class = $this->resolveStaticClass($expression->className, $expression->line);

            if (!isset($class->staticProperties[$expression->property])) {
                throw new CompilerException(
                    "ligne {$expression->line} : propriété statique inconnue {$class->name}::\${$expression->property}",
                );
            }

            $this->checkPropertyVisibility($class, $expression->property, $expression->line, true);

            $propertyType = $class->staticProperties[$expression->property];
            $valueType = $this->analyzeExpr($expression->value, $scope, $functions);
            $this->requireType(
                $valueType,
                $propertyType,
                $expression->line,
                $class->name . '::$' . $expression->property,
            );
            $expression->ownerClass = $class->staticPropertyOwners[$expression->property]
                ?? $class->name;
            $expression->type = $propertyType;

            return $propertyType;
        }

        if ($expression instanceof StaticCallExpr) {
            $enumOwner = null;

            if ($this->isEnumType($expression->className)) {
                $enumOwner = $expression->className;
            } elseif (in_array(strtolower($expression->className), ['self', 'static'], true)
                && $this->currentClass !== null
                && $this->isEnumType($this->currentClass)) {
                $enumOwner = $this->currentClass;
            }

            if ($enumOwner !== null) {
                $enum = $this->enums[$enumOwner];
                $label = $enumOwner . '::' . $expression->method;
                $method = $enum['methods'][$expression->method] ?? null;

                if ($method !== null) {
                    if (!$method->isStatic) {
                        throw new CompilerException(
                            "ligne {$expression->line} : méthode non statique appelée statiquement : {$label}",
                        );
                    }

                    $this->applyNamedArguments(
                        $expression->arguments,
                        $expression->argumentNames,
                        $method->params,
                        $method->paramDefaults,
                        $expression->line,
                        $label,
                    );
                    $expression->argumentNames = [];
                    $parameters = array_values($method->params);
                    $arguments = array_map(
                        fn (Expr $argument): string => $this->analyzeExpr($argument, $scope, $functions),
                        $expression->arguments,
                    );

                    if (count($arguments) !== count($parameters)) {
                        throw new CompilerException(
                            "ligne {$expression->line} : {$label} attend "
                            . count($parameters) . ' argument(s)',
                        );
                    }

                    $this->requireReferenceArguments(
                        $expression->arguments,
                        $method,
                        $expression->line,
                        $label,
                    );

                    foreach ($expression->arguments as $index => $argument) {
                        $argumentType = $arguments[$index];

                        if ($this->coerceEmptyArrayType($argument, $parameters[$index])) {
                            $argumentType = $parameters[$index];
                        }

                        $this->requireType(
                            $argumentType,
                            $parameters[$index],
                            $expression->line,
                            $label,
                        );
                    }

                    $expression->resolvedClass = $enumOwner;
                    $expression->type = $method->returnType;

                    return $method->returnType;
                }

                if ($enum['backing'] === null
                    || !in_array($expression->method, ['from', 'tryFrom'], true)) {
                    throw new CompilerException(
                        "ligne {$expression->line} : méthode statique d’enum inconnue {$label}",
                    );
                }

                $this->applyNamedArguments(
                    $expression->arguments,
                    $expression->argumentNames,
                    ['value' => $enum['backing']],
                    [],
                    $expression->line,
                    $label,
                );
                $expression->argumentNames = [];

                if (count($expression->arguments) !== 1) {
                    throw new CompilerException(
                        "ligne {$expression->line} : {$label} attend 1 argument",
                    );
                }

                $argumentType = $this->analyzeExpr(
                    $expression->arguments[0],
                    $scope,
                    $functions,
                );
                $this->requireType(
                    $argumentType,
                    $enum['backing'],
                    $expression->line,
                    $label,
                );
                $expression->resolvedClass = $enumOwner;
                $expression->type = $expression->method === 'tryFrom'
                    ? '?' . $enumOwner
                    : $enumOwner;

                return $expression->type;
            }

            $class = $this->resolveStaticClass($expression->className, $expression->line);

            if (!isset($class->methods[$expression->method])) {
                throw new CompilerException(
                    "ligne {$expression->line} : méthode inconnue {$class->name}::{$expression->method}",
                );
            }

            $method = $class->methods[$expression->method];

            if (!$method->isStatic) {
                throw new CompilerException(
                    "ligne {$expression->line} : méthode non statique appelée statiquement : {$class->name}::{$expression->method}",
                );
            }

            if ($method->isAbstract) {
                throw new CompilerException(
                    "ligne {$expression->line} : appel à une méthode statique abstraite : {$class->name}::{$expression->method}",
                );
            }

            $this->checkMethodVisibility($class, $expression->method, $expression->line);

            $this->applyNamedArguments(
                $expression->arguments,
                $expression->argumentNames,
                $method->params,
                $method->paramDefaults,
                $expression->line,
                $class->name . '::' . $expression->method,
            );
            $expression->argumentNames = [];
            $parameters = array_values($method->params);
            $arguments = array_map(
                fn (Expr $argument): string => $this->analyzeExpr($argument, $scope, $functions),
                $expression->arguments,
            );

            if (count($arguments) !== count($parameters)) {
                throw new CompilerException(
                    "ligne {$expression->line} : {$class->name}::{$expression->method} attend "
                    . count($parameters) . ' argument(s)',
                );
            }

            $this->requireReferenceArguments(
                $expression->arguments,
                $method,
                $expression->line,
                $class->name . '::' . $expression->method,
            );

            foreach ($expression->arguments as $index => $argument) {
                $argumentType = $arguments[$index];

                if ($this->coerceEmptyArrayType($argument, $parameters[$index])) {
                    $argumentType = $parameters[$index];
                }

                $this->requireType(
                    $argumentType,
                    $parameters[$index],
                    $expression->line,
                    $class->name . '::' . $expression->method,
                );
            }

            $expression->resolvedClass = $class->methodOwners[$expression->method]
                ?? $class->name;
            $expression->type = $method->returnType;

            return $method->returnType;
        }

        if ($expression instanceof MethodCallExpr) {
            $objectType = $this->analyzeExpr($expression->object, $scope, $functions);
            $lookupType = $this->unwrapNullable($objectType);

            if ($this->isEnumType($lookupType)) {
                if ($expression->nullsafe) {
                    throw new CompilerException(
                        "ligne {$expression->line} : ?-> non supporté sur un enum",
                    );
                }

                $enum = $this->enums[$lookupType];

                if (!isset($enum['methods'][$expression->method])) {
                    throw new CompilerException(
                        "ligne {$expression->line} : méthode d’enum inconnue {$lookupType}::{$expression->method}",
                    );
                }

                $method = $enum['methods'][$expression->method];

                if ($method->isStatic) {
                    throw new CompilerException(
                        "ligne {$expression->line} : méthode statique appelée via -> : {$lookupType}::{$expression->method}",
                    );
                }

                $this->applyNamedArguments(
                    $expression->arguments,
                    $expression->argumentNames,
                    $method->params,
                    $method->paramDefaults,
                    $expression->line,
                    $lookupType . '::' . $expression->method,
                );
                $expression->argumentNames = [];
                $parameters = array_values($method->params);
                $arguments = array_map(
                    fn (Expr $argument): string => $this->analyzeExpr($argument, $scope, $functions),
                    $expression->arguments,
                );

                if (count($arguments) !== count($parameters)) {
                    throw new CompilerException(
                        "ligne {$expression->line} : {$lookupType}::{$expression->method} attend "
                        . count($parameters) . ' argument(s)',
                    );
                }

                $this->requireReferenceArguments(
                    $expression->arguments,
                    $method,
                    $expression->line,
                    $lookupType . '::' . $expression->method,
                );

                foreach ($expression->arguments as $index => $argument) {
                    $argumentType = $arguments[$index];

                    if ($this->coerceEmptyArrayType($argument, $parameters[$index])) {
                        $argumentType = $parameters[$index];
                    }

                    $this->requireType(
                        $argumentType,
                        $parameters[$index],
                        $expression->line,
                        $lookupType . '::' . $expression->method,
                    );
                }

                $expression->resolvedClass = $lookupType;
                $expression->type = $method->returnType;

                return $method->returnType;
            }

            if (!$this->isObjectType($lookupType)) {
                throw new CompilerException(
                    "ligne {$expression->line} : appel de méthode sur {$objectType}, objet attendu",
                );
            }

            $class = $this->classes[$lookupType];

            if ($expression->method === '__construct') {
                throw new CompilerException(
                    "ligne {$expression->line} : appel explicite à __construct non supporté",
                );
            }

            if (!isset($class->methods[$expression->method])) {
                throw new CompilerException(
                    "ligne {$expression->line} : méthode inconnue {$objectType}::{$expression->method}",
                );
            }

            $method = $class->methods[$expression->method];

            if ($method->isStatic) {
                throw new CompilerException(
                    "ligne {$expression->line} : méthode statique appelée via -> : {$objectType}::{$expression->method}",
                );
            }

            $this->checkMethodVisibility($class, $expression->method, $expression->line);

            $this->applyNamedArguments(
                $expression->arguments,
                $expression->argumentNames,
                $method->params,
                $method->paramDefaults,
                $expression->line,
                $objectType . '::' . $expression->method,
            );
            $expression->argumentNames = [];
            $parameters = array_values($method->params);
            $arguments = array_map(
                fn (Expr $argument): string => $this->analyzeExpr($argument, $scope, $functions),
                $expression->arguments,
            );

            if (count($arguments) !== count($parameters)) {
                throw new CompilerException(
                    "ligne {$expression->line} : {$objectType}::{$expression->method} attend "
                    . count($parameters) . ' argument(s)',
                );
            }

            $this->requireReferenceArguments(
                $expression->arguments,
                $method,
                $expression->line,
                $objectType . '::' . $expression->method,
            );

            foreach ($expression->arguments as $index => $argument) {
                $argumentType = $arguments[$index];

                if ($this->coerceEmptyArrayType($argument, $parameters[$index])) {
                    $argumentType = $parameters[$index];
                }

                $this->requireType(
                    $argumentType,
                    $parameters[$index],
                    $expression->line,
                    $objectType . '::' . $expression->method,
                );
            }

            $expression->type = $method->returnType;

            if (($expression->nullsafe || $expression->nullsafeChain)
                && $expression->type !== 'void'
                && $expression->type !== 'never') {
                $expression->type = $this->makeNullable($expression->type);
            }

            return $expression->type;
        }

        if ($expression instanceof MatchExpr) {
            $subjectType = $this->analyzeExpr($expression->subject, $scope, $functions);

            if (!$this->isScalar($subjectType) && !$this->isEnumType($subjectType)) {
                throw new CompilerException(
                    "ligne {$expression->line} : match attend une valeur scalaire ou un enum, reçu {$subjectType}",
                );
            }

            $defaults = 0;
            $resultType = null;

            foreach ($expression->arms as $arm) {
                if ($arm->conditions === []) {
                    $defaults++;

                    if ($defaults > 1) {
                        throw new CompilerException(
                            "ligne {$arm->line} : plusieurs branches default dans un match",
                        );
                    }
                } else {
                    foreach ($arm->conditions as $condition) {
                        $conditionType = $this->analyzeExpr($condition, $scope, $functions);

                        if ($conditionType !== $subjectType) {
                            throw new CompilerException(
                                "ligne {$condition->line} : condition match de type {$conditionType}, sujet {$subjectType}",
                            );
                        }
                    }
                }

                $bodyType = $this->analyzeExpr($arm->body, $scope, $functions);

                if (!$this->isScalar($bodyType) && !$this->isEnumType($bodyType)) {
                    throw new CompilerException(
                        "ligne {$arm->body->line} : résultat match non scalaire : {$bodyType}",
                    );
                }

                if ($resultType === null) {
                    $resultType = $bodyType;
                } elseif ($resultType !== $bodyType) {
                    if ($this->isNumeric($resultType) && $this->isNumeric($bodyType)) {
                        $resultType = 'float';
                    } else {
                        throw new CompilerException(
                            "ligne {$arm->body->line} : types de branches match incompatibles : {$resultType} et {$bodyType}",
                        );
                    }
                }
            }

            if ($resultType === null) {
                throw new CompilerException(
                    "ligne {$expression->line} : match sans branche",
                );
            }

            $expression->type = $resultType;

            return $resultType;
        }

        if ($expression instanceof VariableExpr) {
            if ($expression->name === 'this' && $this->currentStatic) {
                throw new CompilerException(
                    "ligne {$expression->line} : \$this n’est pas disponible dans une méthode statique",
                );
            }

            $type = $scope->typeOf($expression->name);

            if ($type === null) {
                throw new CompilerException(
                    "ligne {$expression->line} : variable non définie : \${$expression->name}",
                );
            }

            if ($type === 'array') {
                throw new CompilerException(
                    "ligne {$expression->line} : type de tableau inconnu pour \${$expression->name} ; initialisez-le avec une valeur indexée ou une clé",
                );
            }

            $expression->type = $type;

            return $type;
        }

        if ($expression instanceof UpdateExpr
            || $expression instanceof CompoundAssignExpr
        ) {
            $target = $expression->target;

            if ($target instanceof VariableExpr) {
                if ($target->name === 'this') {
                    throw new CompilerException(
                        "ligne {$expression->line} : affectation à \$this interdite",
                    );
                }

                $targetType = (string) $scope->typeOf($target->name);

                if ($targetType === '') {
                    throw new CompilerException(
                        "ligne {$expression->line} : variable non définie : \${$target->name}",
                    );
                }

                $target->type = $targetType;
            } else {
                if (!$target instanceof PropertyAccessExpr
                    && !$target instanceof IndexExpr
                    && !$target instanceof StaticPropertyExpr
                ) {
                    throw new CompilerException(
                        "ligne {$expression->line} : cible d’affectation combinée non supportée",
                    );
                }

                $targetType = $this->analyzeExpr($target, $scope, $functions);

                if ($target instanceof IndexExpr && $target->index === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : index manquant dans l’affectation",
                    );
                }

                if ($target instanceof PropertyAccessExpr) {
                    $lookup = $this->unwrapNullable((string) $target->object->type);

                    if ($this->isObjectType($lookup)) {
                        $this->assertReadonlyAssignment(
                            $this->classes[$lookup],
                            $target->property,
                            $target->object,
                            $expression->line,
                        );
                    }
                }
            }

            if ($expression instanceof UpdateExpr) {
                if (!$this->isNumeric($targetType)) {
                    throw new CompilerException(
                        "ligne {$expression->line} : {$expression->operator} attend un nombre, reçu {$targetType}",
                    );
                }

                $expression->type = $targetType;

                return $targetType;
            }

            $valueType = $this->analyzeExpr($expression->value, $scope, $functions);
            $result = match ($expression->operator) {
                '+', '-', '*' => $this->numericResult(
                    $targetType,
                    $valueType,
                    $expression->line,
                    $expression->operator,
                ),
                '/' => $this->floatDivision(
                    $targetType,
                    $valueType,
                    $expression->line,
                ),
                '%' => $this->modulo(
                    $targetType,
                    $valueType,
                    $expression->line,
                ),
                default => $this->concatenation(
                    $targetType,
                    $valueType,
                    $expression->line,
                ),
            };

            if ($target instanceof VariableExpr) {
                if ($result === $targetType || $this->isAssignable($result, $targetType)) {
                    $expression->type = $targetType;

                    return $targetType;
                }

                if ($this->isAssignable($targetType, $result)) {
                    $scope->define($target->name, $result);
                    $expression->type = $result;
                    $target->type = $result;

                    return $result;
                }

                throw new CompilerException(
                    "ligne {$expression->line} : \${$target->name} est de type {$targetType}, résultat {$result} refusé",
                );
            }

            if (!$this->isAssignable($result, $targetType)) {
                throw new CompilerException(
                    "ligne {$expression->line} : affectation combinée de {$result} dans {$targetType} refusée",
                );
            }

            $expression->type = $targetType;

            return $targetType;
        }

        if ($expression instanceof AssignExpr) {
            if ($expression->name === 'this') {
                throw new CompilerException(
                    "ligne {$expression->line} : affectation à \$this interdite",
                );
            }

            $valueType = $this->analyzeExpr($expression->value, $scope, $functions);

            if ($valueType === 'void') {
                throw new CompilerException(
                    "ligne {$expression->line} : valeur non stockable dans \${$expression->name}",
                );
            }

            if ($valueType === 'null') {
                if (!$scope->has($expression->name)) {
                    throw new CompilerException(
                        "ligne {$expression->line} : affectation de null à une variable non typée : \${$expression->name}",
                    );
                }

                $existing = (string) $scope->typeOf($expression->name);

                if (!$this->isNullableType($existing)) {
                    throw new CompilerException(
                        "ligne {$expression->line} : \${$expression->name} n’est pas nullable",
                    );
                }

                $expression->type = $existing;

                return $existing;
            }

            if ($scope->has($expression->name)) {
                $existing = (string) $scope->typeOf($expression->name);

                if ($this->coerceEmptyArrayType($expression->value, $existing)) {
                    $valueType = $existing;
                }

                try {
                    $result = $this->assignType(
                        $existing,
                        $valueType,
                        $expression->line,
                        $expression->name,
                    );
                } catch (CompilerException $exception) {
                    $declared = $scope->declaredTypeOf($expression->name);

                    if ($declared === null
                        || $declared === $existing
                        || !$this->isAssignable($valueType, $declared)) {
                        throw $exception;
                    }

                    $result = $declared;
                }

                if ($result !== $existing) {
                    $scope->define($expression->name, $result);
                }
            } else {
                $scope->define($expression->name, $valueType);
            }

            $expression->type = (string) $scope->typeOf($expression->name);

            return $expression->type;
        }

        if ($expression instanceof ArrayExpr) {
            $elementType = null;
            $hasKeys = false;
            $hasValues = false;
            $keyType = null;

            foreach ($expression->elements as $item) {
                $type = $this->analyzeExpr($item->value, $scope, $functions);

                if ($this->isCallableType($type) || $type === 'void') {
                    throw new CompilerException(
                        "ligne {$item->value->line} : élément de tableau non scalaire : {$type}",
                    );
                }

                if ($item->key !== null) {
                    $hasKeys = true;
                    $currentKey = $this->analyzeExpr($item->key, $scope, $functions);

                    if (!in_array($currentKey, ['int', 'string'], true)) {
                        throw new CompilerException(
                            "ligne {$item->line} : clé associative de type {$currentKey}, int ou string attendu",
                        );
                    }

                    if ($keyType !== null && $keyType !== $currentKey) {
                        throw new CompilerException(
                            "ligne {$item->line} : clés associatives mélangées : {$keyType} et {$currentKey}",
                        );
                    }

                    $keyType = $currentKey;
                } else {
                    $hasValues = true;
                }

                $elementType = $this->mergeElementType($elementType, $type, $expression->line);
            }

            if ($hasKeys && $hasValues) {
                throw new CompilerException(
                    "ligne {$expression->line} : tableau mélangeant index et clés associatives",
                );
            }

            if ($elementType === 'null') {
                throw new CompilerException(
                    "ligne {$expression->line} : un tableau ne peut pas contenir uniquement null",
                );
            }

            if ($hasKeys) {
                $expression->type = $elementType === null
                    ? 'array'
                    : $this->mapType($elementType, $keyType ?? 'string');
            } else {
                $expression->type = $elementType === null ? 'array' : $this->arrayType($elementType);
            }

            return $expression->type;
        }

        if ($expression instanceof IndexExpr) {
            $arrayType = $this->analyzeExpr($expression->array, $scope, $functions);

            if (!$this->isArrayType($arrayType)) {
                throw new CompilerException(
                    "ligne {$expression->line} : indexation sur {$arrayType}, tableau attendu",
                );
            }

            if ($expression->index === null) {
                throw new CompilerException(
                    "ligne {$expression->line} : index manquant en lecture",
                );
            }

            $indexType = $this->analyzeExpr($expression->index, $scope, $functions);

            if ($this->isMapType($arrayType)) {
                $this->requireType(
                    $indexType,
                    (string) $this->mapKeyType($arrayType),
                    $expression->line,
                    'clé associative',
                );
                $elementType = $this->mapValueType($arrayType);
            } elseif ($this->isListType($arrayType)) {
                $this->requireType($indexType, 'int', $expression->line, 'index de tableau');
                $elementType = $this->arrayElementType($arrayType);
            } else {
                throw new CompilerException(
                    "ligne {$expression->line} : type de tableau inconnu ; initialisez-le avec au moins une valeur",
                );
            }

            if ($elementType === null) {
                throw new CompilerException(
                    "ligne {$expression->line} : type d’élément inconnu ; initialisez le tableau avec au moins une valeur",
                );
            }

            $expression->type = $elementType;

            return $elementType;
        }

        if ($expression instanceof AppendExpr) {
            $arrayType = $this->analyzeArrayTarget($expression->array, $scope, $functions, $expression->line);

            if ($this->isMapType($arrayType)) {
                throw new CompilerException(
                    "ligne {$expression->line} : ajout [] interdit sur un tableau associatif",
                );
            }

            $valueType = $this->analyzeExpr($expression->value, $scope, $functions);

            if ($this->isCallableType($valueType) || $valueType === 'void') {
                throw new CompilerException(
                    "ligne {$expression->line} : valeur de tableau non scalaire : {$valueType}",
                );
            }

            if ($valueType === 'null') {
                $nullableElement = $this->arrayElementType($arrayType);

                if ($nullableElement === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : valeur de tableau non scalaire : null",
                    );
                }

                if (!$this->isNullableType($nullableElement)) {
                    if (!$expression->array instanceof VariableExpr) {
                        throw new CompilerException(
                            "ligne {$expression->line} : valeur de tableau non scalaire : null",
                        );
                    }

                    $arrayType = $this->isMapType($arrayType)
                        ? 'array<' . ($this->mapKeyType($arrayType) ?? 'string')
                            . ',?' . $nullableElement . '>'
                        : 'array<?' . $nullableElement . '>';
                    $scope->define($expression->array->name, $arrayType);
                    $expression->array->type = $arrayType;
                }
            }

            if ($arrayType === 'array') {
                $arrayType = $this->arrayType($valueType);
                $expression->array->type = $arrayType;

                if ($expression->array instanceof VariableExpr) {
                    $scope->define($expression->array->name, $arrayType);
                }
            }

            $elementType = $this->arrayElementType($arrayType);
            $this->requireType($valueType, (string) $elementType, $expression->line, 'ajout de tableau');
            $expression->type = $elementType;

            return $elementType;
        }

        if ($expression instanceof IndexAssignExpr) {
            $arrayType = $this->analyzeArrayTarget($expression->array, $scope, $functions, $expression->line);

            $indexType = $this->analyzeExpr($expression->index, $scope, $functions);
            $valueType = $this->analyzeExpr($expression->value, $scope, $functions);

            if ($this->isCallableType($valueType) || $valueType === 'void') {
                throw new CompilerException(
                    "ligne {$expression->line} : valeur de tableau non scalaire : {$valueType}",
                );
            }

            if ($valueType === 'null') {
                $nullableElement = $this->arrayElementType($arrayType);

                if ($nullableElement === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : valeur de tableau non scalaire : null",
                    );
                }

                if (!$this->isNullableType($nullableElement)) {
                    if (!$expression->array instanceof VariableExpr) {
                        throw new CompilerException(
                            "ligne {$expression->line} : valeur de tableau non scalaire : null",
                        );
                    }

                    $arrayType = $this->isMapType($arrayType)
                        ? 'array<' . ($this->mapKeyType($arrayType) ?? 'string')
                            . ',?' . $nullableElement . '>'
                        : 'array<?' . $nullableElement . '>';
                    $scope->define($expression->array->name, $arrayType);
                    $expression->array->type = $arrayType;
                }
            }

            if ($arrayType === 'array') {
                if ($indexType === 'string') {
                    $arrayType = $this->mapType($valueType);
                } elseif ($indexType === 'int') {
                    $arrayType = $this->arrayType($valueType);
                } else {
                    throw new CompilerException(
                        "ligne {$expression->line} : clé de type {$indexType} non supportée ; utilisez int ou string",
                    );
                }

                if ($expression->array instanceof VariableExpr) {
                    $scope->define($expression->array->name, $arrayType);
                }

                $expression->array->type = $arrayType;
            }

            if ($this->isMapType($arrayType)) {
                $this->requireType(
                    $indexType,
                    (string) $this->mapKeyType($arrayType),
                    $expression->line,
                    'clé associative',
                );
                $elementType = $this->mapValueType($arrayType);
            } elseif ($this->isListType($arrayType)) {
                $this->requireType($indexType, 'int', $expression->line, 'index de tableau');
                $elementType = $this->arrayElementType($arrayType);
            } else {
                throw new CompilerException(
                    "ligne {$expression->line} : type de tableau inconnu ; initialisez-le avec au moins une valeur",
                );
            }

            $this->requireType($valueType, (string) $elementType, $expression->line, 'affectation de tableau');
            $expression->type = $elementType;

            return $elementType;
        }

        if ($expression instanceof CloneExpr) {
            $type = $this->analyzeExpr($expression->value, $scope, $functions);

            if ($this->isNullableType($type) || !$this->isObjectType($type)) {
                throw new CompilerException(
                    "ligne {$expression->line} : clone attend un objet non nullable, reçu {$type}",
                );
            }

            $expression->type = $type;

            return $type;
        }

        if ($expression instanceof InstanceofExpr) {
            $valueType = $this->analyzeExpr($expression->value, $scope, $functions);
            $lookup = $this->unwrapNullable($valueType);

            if ($this->isEnumType($lookup)) {
                if ($this->isNullableType($valueType)) {
                    throw new CompilerException(
                        "ligne {$expression->line} : instanceof sur un enum nullable non supporté",
                    );
                }

                $name = strtolower($expression->className);

                if (in_array($name, ['self', 'static', 'parent'], true)) {
                    throw new CompilerException(
                        "ligne {$expression->line} : instanceof {$expression->className} non supporté dans un enum",
                    );
                }

                $target = $expression->className;

                if (isset($this->enums[$target])) {
                    throw new CompilerException(
                        "ligne {$expression->line} : instanceof sur un enum attend une interface",
                    );
                }

                if (!isset($this->classes[$target])) {
                    throw new CompilerException(
                        "ligne {$expression->line} : interface inconnue : {$target}",
                    );
                }

                if (!$this->classes[$target]->isInterface) {
                    throw new CompilerException(
                        "ligne {$expression->line} : instanceof sur un enum attend une interface",
                    );
                }

                $expression->resolvedClass = $target;
                $expression->constantResult = in_array(
                    $target,
                    $this->enums[$lookup]['interfaces'] ?? [],
                    true,
                );
                $expression->type = 'bool';

                return 'bool';
            }

            if (!$this->isObjectType($lookup) && !$this->isUnionType($lookup)) {
                throw new CompilerException(
                    "ligne {$expression->line} : instanceof attend un objet, reçu {$valueType}",
                );
            }

            $name = strtolower($expression->className);

            if ($name === 'self' || $name === 'static') {
                if ($this->currentClass === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : self utilisé hors d’une classe",
                    );
                }

                $expression->resolvedClass = $this->currentClass;
            } elseif ($name === 'parent') {
                if ($this->currentClass === null
                    || $this->classes[$this->currentClass]->parentName === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : parent sans classe parente",
                    );
                }

                $expression->resolvedClass = $this->classes[$this->currentClass]->parentName;
            } else {
                $expression->resolvedClass = $expression->className;
            }

            if (!isset($this->classes[$expression->resolvedClass])) {
                throw new CompilerException(
                    "ligne {$expression->line} : classe inconnue : {$expression->className}",
                );
            }

            $expression->type = 'bool';

            return 'bool';
        }

        if ($expression instanceof DestructureAssignExpr) {
            $valueType = $this->analyzeExpr($expression->value, $scope, $functions);

            if (!$this->isArrayType($valueType)) {
                throw new CompilerException(
                    "ligne {$expression->line} : destructuration attend un tableau, reçu {$valueType}",
                );
            }

            $map = $this->isMapType($valueType);
            $element = $map
                ? $this->mapValueType($valueType)
                : $this->arrayElementType($valueType);

            if ($element === null) {
                throw new CompilerException(
                    "ligne {$expression->line} : type de tableau incomplet pour la destructuration",
                );
            }

            $position = 0;

            foreach ($expression->entries as $entry) {
                $variable = $entry['variable'];

                if ($variable === null) {
                    if (!$map) {
                        $position++;
                    }

                    continue;
                }

                if ($map) {
                    $key = $entry['key'];

                    if ($key === null) {
                        throw new CompilerException(
                            "ligne {$variable->line} : clé attendue dans la destructuration d’une table",
                        );
                    }

                    $this->requireType(
                        $key->literalType,
                        (string) $this->mapKeyType($valueType),
                        $key->line,
                        'clé de destructuration',
                    );
                } else {
                    if ($entry['key'] !== null) {
                        throw new CompilerException(
                            "ligne {$variable->line} : clé interdite dans la destructuration d’une liste",
                        );
                    }

                    $position++;
                }

                if ($scope->has($variable->name)) {
                    $type = $this->assignType(
                        (string) $scope->typeOf($variable->name),
                        $element,
                        $variable->line,
                        $variable->name,
                    );
                    $scope->define($variable->name, $type);
                } else {
                    $scope->define($variable->name, $element);
                }

                $variable->type = (string) $scope->typeOf($variable->name);

                if ($entry['default'] !== null) {
                    $defaultType = $this->analyzeExpr(
                        $entry['default'],
                        $scope,
                        $functions,
                    );
                    $this->requireType(
                        $defaultType,
                        $variable->type,
                        $entry['default']->line,
                        'valeur par défaut de destructuration',
                    );
                }
            }

            $expression->type = $valueType;

            return $valueType;
        }

        if ($expression instanceof CoalesceAssignExpr) {
            $target = $expression->target;

            if (!$target instanceof VariableExpr
                && !$target instanceof PropertyAccessExpr
                && !$target instanceof StaticPropertyExpr
                && !$target instanceof IndexExpr) {
                throw new CompilerException(
                    "ligne {$expression->line} : cible de ??= non supportée",
                );
            }

            if ($target instanceof VariableExpr && $target->name === 'this') {
                throw new CompilerException(
                    "ligne {$expression->line} : affectation à \$this interdite",
                );
            }

            if ($target instanceof PropertyAccessExpr && $target->nullsafe) {
                throw new CompilerException(
                    "ligne {$expression->line} : affectation via ?-> non supportée",
                );
            }

            if ($target instanceof IndexExpr && $target->index === null) {
                throw new CompilerException(
                    "ligne {$expression->line} : index manquant dans ??=",
                );
            }

            $targetType = $this->analyzeExpr($target, $scope, $functions);

            if ($target instanceof PropertyAccessExpr) {
                $lookup = $this->unwrapNullable((string) $target->object->type);

                if ($this->isObjectType($lookup)) {
                    $this->assertReadonlyAssignment(
                        $this->classes[$lookup],
                        $target->property,
                        $target->object,
                        $expression->line,
                    );
                }
            }

            $valueType = $this->analyzeExpr($expression->value, $scope, $functions);
            $result = $this->isNullableType($targetType)
                ? $this->unwrapNullable($targetType)
                : $targetType;
            $this->requireType($valueType, $result, $expression->line, '??=');
            $expression->type = $result;

            return $result;
        }

        if ($expression instanceof TernaryExpr) {
            $condition = $this->analyzeExpr($expression->condition, $scope, $functions);
            $this->requireType($condition, 'bool', $expression->line, 'condition ternaire');
            $then = $expression->then === null
                ? $condition
                : $this->analyzeExpr($expression->then, $scope, $functions);
            $otherwise = $this->analyzeExpr($expression->otherwise, $scope, $functions);
            $type = $this->mergeTernaryTypes($then, $otherwise, $expression->line);
            $expression->type = $type;

            return $type;
        }

        if ($expression instanceof NullCoalesceExpr) {
            $left = $this->analyzeExpr($expression->left, $scope, $functions);
            $right = $this->analyzeExpr($expression->right, $scope, $functions);

            if ($expression->left instanceof IndexExpr
                && $expression->left->index !== null) {
                $expression->type = $this->coalesceIndexType(
                    $left,
                    $right,
                    $expression->line,
                );

                return $expression->type;
            }

            if ($left === 'null') {
                $expression->type = $right;

                return $right;
            }

            if (!$this->isNullableType($left)) {
                $expression->type = $left;

                return $left;
            }

            $inner = $this->unwrapNullable($left);

            if ($right === 'null') {
                $expression->type = $left;

                return $left;
            }

            if ($this->isAssignable($right, $inner)) {
                $expression->type = $inner;

                return $inner;
            }

            if ($this->isAssignable($inner, $right)) {
                $expression->type = $right;

                return $right;
            }

            throw new CompilerException(
                "ligne {$expression->line} : ?? attend un type compatible, reçu {$left} et {$right}",
            );
        }

        if ($expression instanceof BinaryExpr) {
            return $this->analyzeBinary($expression, $scope, $functions);
        }

        if ($expression instanceof UnaryExpr) {
            return $this->analyzeUnary($expression, $scope, $functions);
        }

        if ($expression instanceof CallExpr) {
            return $this->analyzeCall($expression, $scope, $functions);
        }

        throw new CompilerException(
            "ligne {$expression->line} : expression non supportée",
        );
    }

    private function analyzeArrayTarget(
        Expr $target,
        Scope $scope,
        array $functions,
        int $line,
    ): string {
        if ($target instanceof VariableExpr) {
            $type = $scope->typeOf($target->name);

            if ($type === null) {
                throw new CompilerException(
                    "ligne {$line} : variable non définie : \${$target->name}",
                );
            }

            $target->type = $type;
        } else {
            $type = $this->analyzeExpr($target, $scope, $functions);
        }

        if (!$this->isArrayType($type)) {
            $name = $target instanceof VariableExpr
                ? '$' . $target->name
                : 'expression';

            throw new CompilerException(
                "ligne {$line} : {$name} est de type {$type}, tableau attendu",
            );
        }

        return $type;
    }

    /**
     * @param array<string, FunctionInfo> $functions
     */
    private function analyzeBinary(BinaryExpr $expression, Scope $scope, array $functions): string
    {
        $left = $this->analyzeExpr($expression->left, $scope, $functions);
        $right = $this->analyzeExpr($expression->right, $scope, $functions);
        $operator = $expression->operator;

        if (in_array($operator, ['===', '!==', '==', '!='], true)
            && ($left === 'null' || $right === 'null')) {
            $expression->type = 'bool';

            return 'bool';
        }

        if ($this->isArrayType($left) || $this->isArrayType($right)) {
            throw new CompilerException(
                "ligne {$expression->line} : opérateur {$operator} non supporté sur un tableau",
            );
        }

        $stringableConcat = $operator === '.'
            && $this->isStringableOrScalar($left)
            && $this->isStringableOrScalar($right);

        if (($this->isObjectType($left) || $this->isObjectType($right))
            && !$stringableConcat) {
            throw new CompilerException(
                "ligne {$expression->line} : opérateur {$operator} non supporté sur un objet",
            );
        }

        if ($this->isCallableType($left) || $this->isCallableType($right)) {
            throw new CompilerException(
                "ligne {$expression->line} : opérateur {$operator} non supporté sur une closure",
            );
        }

        $type = match ($operator) {
            '+', '-', '*' => $this->numericResult($left, $right, $expression->line, $operator),
            '/' => $this->floatDivision($left, $right, $expression->line),
            '%' => $this->modulo($left, $right, $expression->line),
            '.' => $this->concatenation($left, $right, $expression->line),
            '<', '<=', '>', '>=' => $this->comparison($left, $right, $expression->line, $operator),
            '==', '!=', '===', '!==' => $this->equality($left, $right, $expression->line, $operator),
            '&&', '||' => $this->logical($left, $right, $expression->line, $operator),
            default => throw new CompilerException(
                "ligne {$expression->line} : opérateur non supporté : {$operator}",
            ),
        };

        $expression->type = $type;

        return $type;
    }

    /**
     * @param array<string, FunctionInfo> $functions
     */
    private function analyzeUnary(UnaryExpr $expression, Scope $scope, array $functions): string
    {
        $operand = $this->analyzeExpr($expression->operand, $scope, $functions);
        $operator = $expression->operator;

        if ($this->isArrayType($operand)) {
            throw new CompilerException(
                "ligne {$expression->line} : opérateur {$operator} non supporté sur un tableau",
            );
        }

        if ($this->isObjectType($operand)) {
            throw new CompilerException(
                "ligne {$expression->line} : opérateur {$operator} non supporté sur un objet",
            );
        }

        if ($this->isCallableType($operand)) {
            throw new CompilerException(
                "ligne {$expression->line} : opérateur {$operator} non supporté sur une closure",
            );
        }

        if ($operator === '!') {
            $this->requireType($operand, 'bool', $expression->line, 'opérateur !');
            $expression->type = 'bool';
            return 'bool';
        }

        if ($operator === '-' || $operator === '+') {
            if (!$this->isNumeric($operand)) {
                throw new CompilerException(
                    "ligne {$expression->line} : {$operator} attend un opérande numérique, reçu {$operand}",
                );
            }

            $expression->type = $operand;
            return $operand;
        }

        throw new CompilerException(
            "ligne {$expression->line} : opérateur unaire non supporté : {$operator}",
        );
    }

    /**
     * @param array<string, FunctionInfo> $functions
     */
    private function analyzeCall(CallExpr $expression, Scope $scope, array $functions): string
    {
        if ($expression->name === 'isset') {
            foreach ($expression->argumentNames as $name) {
                if ($name !== null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : arguments nommés non supportés pour isset",
                    );
                }
            }

            if (count($expression->arguments) === 0) {
                throw new CompilerException(
                    "ligne {$expression->line} : isset attend au moins un accès à un tableau",
                );
            }

            foreach ($expression->arguments as $argument) {
                if (!$argument instanceof IndexExpr || $argument->index === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : isset attend une expression de la forme \$tableau[\$clé]",
                    );
                }

                $arrayType = $this->analyzeExpr($argument->array, $scope, $functions);

                if (!$this->isArrayType($arrayType)) {
                    throw new CompilerException(
                        "ligne {$expression->line} : isset attend un tableau, reçu {$arrayType}",
                    );
                }

                $keyType = $this->analyzeExpr($argument->index, $scope, $functions);

                if ($this->isMapType($arrayType)) {
                    $this->requireType(
                        $keyType,
                        (string) $this->mapKeyType($arrayType),
                        $expression->line,
                        'isset (clé associative)',
                    );
                } elseif ($this->isListType($arrayType)) {
                    $this->requireType($keyType, 'int', $expression->line, 'isset (index de tableau)');
                } else {
                    throw new CompilerException(
                        "ligne {$expression->line} : type de tableau inconnu pour isset",
                    );
                }
            }

            $expression->type = 'bool';

            return 'bool';
        }

        $resolvedName = $expression->name;

        if ($expression->namespace !== null
            && $expression->namespace !== ''
            && !str_contains($expression->name, '\\')) {
            $candidate = $expression->namespace . '\\' . $expression->name;

            if (isset($functions[$candidate]) || $this->builtin($candidate) !== null) {
                $resolvedName = $candidate;
            } elseif (!isset($functions[$expression->name])
                && $this->builtin($expression->name) === null) {
                $resolvedName = $candidate;
            }
        }

        $expression->resolvedName = $resolvedName;
        $builtin = $this->builtin($resolvedName);

        if ($builtin !== null) {
            foreach ($expression->argumentNames as $name) {
                if ($name !== null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : arguments nommés non supportés pour {$expression->name}",
                    );
                }
            }

            $arguments = array_map(
                fn (Expr $argument): string => $this->analyzeExpr($argument, $scope, $functions),
                $expression->arguments,
            );

            $expectedCount = count($builtin['params']);
            $givenCount = count($arguments);
            $optionalCount = (int) ($builtin['optional'] ?? 0);
            $minimumCount = max(0, $expectedCount - $optionalCount);
            $optionalData = in_array(
                $expression->name,
                ['ui_on_click', 'ui_on_activate', 'ui_after'],
                true,
            );

            if ($optionalData
                ? ($givenCount !== $expectedCount && $givenCount !== $expectedCount + 1)
                : ($givenCount < $minimumCount || $givenCount > $expectedCount)) {
                throw new CompilerException(
                    "ligne {$expression->line} : {$expression->name} attend "
                    . ($optionalData
                        ? '2 ou 3'
                        : ($minimumCount === $expectedCount
                            ? (string) $expectedCount
                            : $minimumCount . ' à ' . $expectedCount))
                    . ' argument(s)',
                );
            }

            if ($optionalData && $givenCount === $expectedCount + 1) {
                $this->requireType(
                    $arguments[$expectedCount],
                    'int',
                    $expression->line,
                    $expression->name . ' (handle de données)',
                );
            }

            foreach ($builtin['params'] as $index => $expected) {
                if (!isset($arguments[$index])) {
                    continue;
                }

                if ($expected === 'any') {
                    continue;
                }

                if ($expected === 'scalar') {
                    $this->requireScalar($arguments[$index], $expression->line, $expression->name);
                    continue;
                }

                if ($expected === 'numeric') {
                    if (!$this->isNumeric($arguments[$index])) {
                        throw new CompilerException(
                            "ligne {$expression->line} : {$expression->name} attend une valeur numérique, reçu {$arguments[$index]}",
                        );
                    }
                    continue;
                }

                if ($expected === 'array') {
                    if ($expression->name === 'count'
                        && $this->isCountableType($arguments[$index])) {
                        continue;
                    }

                    if (!$this->isArrayType($arguments[$index])) {
                        throw new CompilerException(
                            "ligne {$expression->line} : {$expression->name} attend un tableau, reçu {$arguments[$index]}",
                        );
                    }
                    continue;
                }

                if ($expected === 'json') {
                    $this->requireJsonEncodable(
                        $arguments[$index],
                        $expression->line,
                        $expression->name,
                    );
                    continue;
                }

                $this->requireType($arguments[$index], $expected, $expression->line, $expression->name);
            }

            if (in_array($expression->name, ['ui_on_click', 'ui_on_activate', 'ui_after'], true)) {
                $handler = $expression->arguments[1] ?? null;

                if (!$handler instanceof Literal || $handler->literalType !== 'string') {
                    throw new CompilerException(
                        "ligne {$expression->line} : {$expression->name} attend un nom de fonction littéral",
                    );
                }

                $handlerName = (string) $handler->value;

                if (!isset($functions[$handlerName])) {
                    throw new CompilerException(
                        "ligne {$handler->line} : gestionnaire inconnu : {$handlerName}",
                    );
                }

                $handlerInfo = $functions[$handlerName];
                $handlerParams = array_values($handlerInfo->params);

                if ($handlerInfo->returnType !== 'void'
                    || !($handlerParams === []
                        || (count($handlerParams) === 1 && $handlerParams[0] === 'int'))) {
                    throw new CompilerException(
                        "ligne {$handler->line} : le gestionnaire {$handlerName} doit être déclaré function {$handlerName}(): void ou function {$handlerName}(int \$handle): void",
                    );
                }
            }

            if (in_array(
                $expression->name,
                [
                    'ui_on_click_closure',
                    'ui_on_activate_closure',
                    'ui_on_entry_changed_closure',
                    'ui_on_toggle_closure',
                    'ui_on_drop_down_change_closure',
                    'ui_on_row_activated_closure',
                    'ui_on_list_view_activated_closure',
                    'ui_string_list_on_changed',
                    'ui_menu_add_item',
                    'ui_menu_add_item_ex',
                    'ui_menu_add_check_item',
                    'ui_menu_add_radio_item',
                    'ui_shortcut',
                    'ui_after_closure',
                    'ui_game_on_draw_closure',
                    'ui_game_start_closure',
                    'ui_open_file',
                    'ui_save_file',
                    'ui_select_folder',
                    'ui_clipboard_get',
                    'ui_on_drop',
                    'ui_open_file_filtered',
                    'ui_save_file_filtered',
                ],
                true,
            )) {
                $callableIndex = match ($expression->name) {
                    'ui_menu_add_item' => 2,
                    'ui_menu_add_item_ex' => 4,
                    'ui_menu_add_check_item' => 5,
                    'ui_menu_add_radio_item' => 7,
                    'ui_shortcut' => 2,
                    'ui_save_file' => 2,
                    'ui_clipboard_get' => 0,
                    'ui_on_drop' => 0,
                    'ui_open_file_filtered' => 3,
                    'ui_save_file_filtered' => 4,
                    default => 1,
                };
                $callableType = $arguments[$callableIndex] ?? null;
                $expected = match ($expression->name) {
                    'ui_on_activate_closure' => 'callable():void ou callable(string):void',
                    'ui_on_entry_changed_closure' => 'callable():void ou callable(string):void',
                    'ui_on_toggle_closure' => 'callable():void ou callable(bool):void',
                    'ui_on_drop_down_change_closure' => 'callable():void, callable(int):void ou callable(string):void',
                    'ui_on_row_activated_closure' => 'callable():void ou callable(int):void',
                    'ui_on_list_view_activated_closure' => 'callable():void ou callable(int):void',
                    'ui_string_list_on_changed' => 'callable():void ou callable(int):void',
                    'ui_menu_add_check_item' => 'callable():void ou callable(bool):void',
                    'ui_menu_add_radio_item' => 'callable():void ou callable(string):void',
                    'ui_game_on_draw_closure' => 'callable():void ou callable(int):void',
                    'ui_game_start_closure' => 'callable():void ou callable(float):void',
                    'ui_open_file', 'ui_save_file', 'ui_select_folder',
                    'ui_clipboard_get', 'ui_on_drop', 'ui_open_file_filtered',
                    'ui_save_file_filtered' => 'callable(string):void',
                    default => 'callable():void',
                };

                $genericAllowed = in_array(
                    $expression->name,
                    [
                        'ui_on_activate_closure',
                        'ui_on_entry_changed_closure',
                        'ui_on_toggle_closure',
                        'ui_on_drop_down_change_closure',
                        'ui_on_row_activated_closure',
                        'ui_on_list_view_activated_closure',
                        'ui_string_list_on_changed',
                        'ui_menu_add_item',
                        'ui_menu_add_item_ex',
                        'ui_menu_add_check_item',
                        'ui_menu_add_radio_item',
                        'ui_shortcut',
                    ],
                    true,
                );

                if ($callableType === null
                    || !$this->isCallableType($callableType)
                    || (!$genericAllowed && $callableType === 'callable')) {
                    throw new CompilerException(
                        "ligne {$expression->line} : {$expression->name} attend {$expected}",
                    );
                }

                if ($callableType === 'callable') {
                    $return = $builtin['return'] === 'same'
                        ? $arguments[0]
                        : $builtin['return'];
                    $expression->type = $return;

                    return $expression->type;
                }

                $signature = $this->callableSignature($callableType);
                $accepted = match ($expression->name) {
                    'ui_on_activate_closure' => [[], ['string']],
                    'ui_on_entry_changed_closure' => [[], ['string']],
                    'ui_on_toggle_closure' => [[], ['bool']],
                    'ui_on_drop_down_change_closure' => [[], ['int'], ['string']],
                    'ui_on_row_activated_closure' => [[], ['int']],
                    'ui_on_list_view_activated_closure' => [[], ['int']],
                    'ui_string_list_on_changed' => [[], ['int']],
                    'ui_menu_add_check_item' => [[], ['bool']],
                    'ui_menu_add_radio_item' => [[], ['string']],
                    'ui_game_on_draw_closure' => [[], ['int']],
                    'ui_game_start_closure' => [[], ['float']],
                    'ui_open_file', 'ui_save_file', 'ui_select_folder',
                    'ui_clipboard_get', 'ui_on_drop', 'ui_open_file_filtered',
                    'ui_save_file_filtered' => [['string']],
                    default => [[]],
                };

                if (!in_array($signature['params'], $accepted, true)
                    || $signature['return'] !== 'void') {
                    throw new CompilerException(
                        "ligne {$expression->line} : {$expression->name} attend {$expected}",
                    );
                }
            }

            $dynamicReturn = $this->builtinDynamicReturn(
                $resolvedName,
                $arguments,
                $expression->line,
            );

            if ($dynamicReturn !== null) {
                $expression->type = $dynamicReturn;

                return $dynamicReturn;
            }

            $return = $builtin['return'] === 'same'
                ? $arguments[0]
                : $builtin['return'];
            $expression->type = $return;

            return $expression->type;
        }

        if (!isset($functions[$resolvedName])) {
            throw new CompilerException(
                "ligne {$expression->line} : fonction inconnue : {$resolvedName}",
            );
        }

        $function = $functions[$resolvedName];
        $this->applyNamedArguments(
            $expression->arguments,
            $expression->argumentNames,
            $function->params,
            $function->paramDefaults,
            $expression->line,
            $expression->name,
        );
        $expression->argumentNames = [];
        $parameters = array_values($function->params);

        if (count($expression->arguments) !== count($parameters)) {
            throw new CompilerException(
                "ligne {$expression->line} : {$expression->name} attend "
                . count($parameters) . ' argument(s), reçu ' . count($expression->arguments),
            );
        }

        foreach ($expression->arguments as $index => $argument) {
            $type = $this->analyzeExpr($argument, $scope, $functions);

            if ($this->coerceEmptyArrayType($argument, $parameters[$index])) {
                $type = $parameters[$index];
            }

            $this->requireType($type, $parameters[$index], $expression->line, $expression->name);
        }

        $this->requireReferenceArguments(
            $expression->arguments,
            $function,
            $expression->line,
            $expression->name,
        );

        $expression->type = $function->returnType;

        return $expression->type;
    }

    /**
     * @param list<Stmt> $statements
     * @param array<string, true> $assigned
     * @return array{0: array<string, true>, 1: bool}
     */
    private function flowStatements(array $statements, array $assigned): array
    {
        foreach ($statements as $statement) {
            [$assigned, $returns] = $this->flowStatement($statement, $assigned);

            if ($returns) {
                return [$assigned, true];
            }
        }

        return [$assigned, false];
    }

    /**
     * @param array<string, true> $assigned
     * @return array{0: array<string, true>, 1: bool}
     */
    private function flowStatement(Stmt $statement, array $assigned): array
    {
        if ($statement instanceof Block) {
            return $this->flowStatements($statement->statements, $assigned);
        }

        if ($statement instanceof IncludeStmt) {
            return [$assigned, false];
        }

        if ($statement instanceof EchoStmt) {
            foreach ($statement->expressions as $expression) {
                $assigned = $this->flowExpr($expression, $assigned);
            }

            return [$assigned, false];
        }

        if ($statement instanceof ReturnStmt) {
            if ($statement->value !== null) {
                $assigned = $this->flowExpr($statement->value, $assigned);
            }

            return [$assigned, true];
        }

        if ($statement instanceof ExpressionStmt) {
            $assigned = $this->flowExpr($statement->expression, $assigned);

            return [$assigned, false];
        }

        if ($statement instanceof IfStmt) {
            $assigned = $this->flowExpr($statement->condition, $assigned);
            [$thenAssigned, $thenReturns] = $this->flowStatement($statement->then, $assigned);

            if ($statement->else !== null) {
                [$elseAssigned, $elseReturns] = $this->flowStatement($statement->else, $assigned);
            } else {
                $elseAssigned = $assigned;
                $elseReturns = false;
            }

            return [
                array_intersect_key($thenAssigned, $elseAssigned),
                $thenReturns && $elseReturns,
            ];
        }

        if ($statement instanceof WhileStmt) {
            $assigned = $this->flowExpr($statement->condition, $assigned);
            $this->flowStatement($statement->body, $assigned);

            return [$assigned, false];
        }

        if ($statement instanceof ForStmt) {
            if ($statement->init !== null) {
                $assigned = $this->flowExpr($statement->init, $assigned);
            }

            if ($statement->condition !== null) {
                $assigned = $this->flowExpr($statement->condition, $assigned);
            }

            [$bodyAssigned] = $this->flowStatement($statement->body, $assigned);

            if ($statement->step !== null) {
                $this->flowExpr($statement->step, $bodyAssigned);
            }

            return [$assigned, false];
        }

        if ($statement instanceof ForeachStmt) {
            $assigned = $this->flowExpr($statement->iterable, $assigned);
            $bodyAssigned = $assigned;

            if ($statement->keyName !== null) {
                $bodyAssigned[$statement->keyName] = true;
            }

            $bodyAssigned[$statement->valueName] = true;
            $this->flowStatement($statement->body, $bodyAssigned);

            return [$assigned, false];
        }

        if ($statement instanceof SwitchStmt) {
            $assigned = $this->flowExpr($statement->subject, $assigned);
            $hasDefault = false;
            $allReturn = true;
            $nextReturns = false;

            for ($i = count($statement->cases) - 1; $i >= 0; $i--) {
                $case = $statement->cases[$i];

                if ($case->condition === null) {
                    $hasDefault = true;
                }

                $caseAssigned = $assigned;

                if ($case->condition !== null) {
                    $caseAssigned = $this->flowExpr($case->condition, $caseAssigned);
                }

                [, $bodyReturns] = $this->flowStatements($case->statements, $caseAssigned);
                $caseReturns = $bodyReturns;

                if (!$caseReturns) {
                    $caseReturns = $this->endsWithBreak($case->statements)
                        ? false
                        : $nextReturns;
                }

                if (!$caseReturns) {
                    $allReturn = false;
                }

                $nextReturns = $caseReturns;
            }

            return [$assigned, $hasDefault && $allReturn];
        }

        if ($statement instanceof BreakStmt) {
            return [$assigned, false];
        }

        if ($statement instanceof ContinueStmt) {
            return [$assigned, false];
        }

        if ($statement instanceof ThrowStmt) {
            $assigned = $this->flowExpr($statement->value, $assigned);

            return [$assigned, true];
        }

        if ($statement instanceof TryStmt) {
            $before = $assigned;
            [$tryAssigned, $tryReturns] = $this->flowStatements(
                $statement->body->statements,
                $before,
            );
            $resultAssigned = $tryAssigned;
            $returns = $tryReturns;

            if ($statement->catches !== []) {
                $returns = $tryReturns;

                foreach ($statement->catches as $catch) {
                    $catchAssigned = $before;
                    $catchAssigned[$catch->variable] = true;
                    [$catchAssigned, $catchReturns] = $this->flowStatements(
                        $catch->body->statements,
                        $catchAssigned,
                    );
                    $resultAssigned = array_intersect_key($resultAssigned, $catchAssigned);
                    $returns = $returns && $catchReturns;
                }
            }

            if ($statement->finally !== null) {
                [$finallyAssigned, $finallyReturns] = $this->flowStatements(
                    $statement->finally->statements,
                    $resultAssigned,
                );
                $resultAssigned = $finallyAssigned;
                $returns = $finallyReturns || $returns;
            }

            return [$resultAssigned, $returns];
        }

        throw new CompilerException(
            "ligne {$statement->line} : instruction non supportée par l’analyse de flux",
        );
    }

    /**
     * @param array<string, true> $assigned
     * @return array<string, true>
     */
    private function flowExpr(Expr $expression, array $assigned): array
    {
        if ($expression instanceof Literal) {
            return $assigned;
        }

        if ($expression instanceof MatchExpr) {
            $assigned = $this->flowExpr($expression->subject, $assigned);

            foreach ($expression->arms as $arm) {
                $armAssigned = $assigned;

                foreach ($arm->conditions as $condition) {
                    $armAssigned = $this->flowExpr($condition, $armAssigned);
                }

                $this->flowExpr($arm->body, $armAssigned);
            }

            return $assigned;
        }

        if ($expression instanceof ParentCallExpr) {
            foreach ($expression->arguments as $argument) {
                $assigned = $this->flowExpr($argument, $assigned);
            }

            return $assigned;
        }

        if ($expression instanceof NewExpr) {
            foreach ($expression->arguments as $argument) {
                $assigned = $this->flowExpr($argument, $assigned);
            }

            return $assigned;
        }

        if ($expression instanceof ClosureExpr) {
            foreach ($expression->captureTypes as $name => $_type) {
                if (!isset($assigned[$name])) {
                    throw new CompilerException(
                        "ligne {$expression->line} : \${$name} capturée mais peut ne pas être affectée",
                    );
                }
            }

            return $assigned;
        }

        if ($expression instanceof CallableCallExpr) {
            $assigned = $this->flowExpr($expression->callee, $assigned);

            foreach ($expression->arguments as $argument) {
                $assigned = $this->flowExpr($argument, $assigned);
            }

            return $assigned;
        }

        if ($expression instanceof PropertyAccessExpr) {
            return $this->flowExpr($expression->object, $assigned);
        }

        if ($expression instanceof PropertyAssignExpr) {
            $assigned = $this->flowExpr($expression->object, $assigned);

            return $this->flowExpr($expression->value, $assigned);
        }

        if ($expression instanceof StaticPropertyExpr) {
            return $assigned;
        }

        if ($expression instanceof StaticPropertyAssignExpr) {
            return $this->flowExpr($expression->value, $assigned);
        }

        if ($expression instanceof StaticCallExpr) {
            foreach ($expression->arguments as $argument) {
                $assigned = $this->flowExpr($argument, $assigned);
            }

            return $assigned;
        }

        if ($expression instanceof MethodCallExpr) {
            $assigned = $this->flowExpr($expression->object, $assigned);

            foreach ($expression->arguments as $argument) {
                $assigned = $this->flowExpr($argument, $assigned);
            }

            return $assigned;
        }

        if ($expression instanceof VariableExpr) {
            if (!isset($assigned[$expression->name])) {
                throw new CompilerException(
                    "ligne {$expression->line} : \${$expression->name} peut ne pas être affectée sur tous les chemins",
                );
            }

            return $assigned;
        }

        if ($expression instanceof UpdateExpr) {
            return $this->flowExpr($expression->target, $assigned);
        }

        if ($expression instanceof CompoundAssignExpr) {
            $assigned = $this->flowExpr($expression->target, $assigned);

            return $this->flowExpr($expression->value, $assigned);
        }

        if ($expression instanceof AssignExpr) {
            $assigned = $this->flowExpr($expression->value, $assigned);
            $assigned[$expression->name] = true;

            return $assigned;
        }

        if ($expression instanceof ArrayExpr) {
            foreach ($expression->elements as $item) {
                if ($item->key !== null) {
                    $assigned = $this->flowExpr($item->key, $assigned);
                }

                $assigned = $this->flowExpr($item->value, $assigned);
            }

            return $assigned;
        }

        if ($expression instanceof IndexExpr) {
            $assigned = $this->flowExpr($expression->array, $assigned);

            if ($expression->index !== null) {
                $assigned = $this->flowExpr($expression->index, $assigned);
            }

            return $assigned;
        }

        if ($expression instanceof AppendExpr) {
            $assigned = $this->flowExpr($expression->array, $assigned);

            return $this->flowExpr($expression->value, $assigned);
        }

        if ($expression instanceof IndexAssignExpr) {
            $assigned = $this->flowExpr($expression->array, $assigned);
            $assigned = $this->flowExpr($expression->index, $assigned);

            return $this->flowExpr($expression->value, $assigned);
        }

        if ($expression instanceof DestructureAssignExpr) {
            $assigned = $this->flowExpr($expression->value, $assigned);

            foreach ($expression->entries as $entry) {
                if ($entry['variable'] !== null) {
                    $assigned[$entry['variable']->name] = true;
                }

                if ($entry['default'] !== null) {
                    $this->flowExpr($entry['default'], $assigned);
                }
            }

            return $assigned;
        }

        if ($expression instanceof CoalesceAssignExpr) {
            $assigned = $this->flowExpr($expression->target, $assigned);
            $copy = $assigned;
            $this->flowExpr($expression->value, $copy);

            return $assigned;
        }

        if ($expression instanceof TernaryExpr) {
            $assigned = $this->flowExpr($expression->condition, $assigned);
            $thenAssigned = $assigned;

            if ($expression->then !== null) {
                $thenAssigned = $this->flowExpr($expression->then, $thenAssigned);
            }

            $elseAssigned = $this->flowExpr($expression->otherwise, $assigned);

            return array_intersect_key($thenAssigned, $elseAssigned);
        }

        if ($expression instanceof NullCoalesceExpr) {
            $assigned = $this->flowExpr($expression->left, $assigned);
            $copy = $assigned;
            $this->flowExpr($expression->right, $copy);

            return $assigned;
        }

        if ($expression instanceof BinaryExpr) {
            $assigned = $this->flowExpr($expression->left, $assigned);

            if ($expression->operator === '&&' || $expression->operator === '||') {
                $copy = $assigned;
                $this->flowExpr($expression->right, $copy);

                return $assigned;
            }

            return $this->flowExpr($expression->right, $assigned);
        }

        if ($expression instanceof CloneExpr) {
            return $this->flowExpr($expression->value, $assigned);
        }

        if ($expression instanceof InstanceofExpr) {
            return $this->flowExpr($expression->value, $assigned);
        }

        if ($expression instanceof UnaryExpr) {
            return $this->flowExpr($expression->operand, $assigned);
        }

        if ($expression instanceof CallExpr) {
            foreach ($expression->arguments as $argument) {
                $assigned = $this->flowExpr($argument, $assigned);
            }

            return $assigned;
        }

        if ($expression instanceof Literal
            || $expression instanceof ConstantExpr
            || $expression instanceof ClassConstantExpr
        ) {
            return $assigned;
        }

        throw new CompilerException(
            "ligne {$expression->line} : expression non supportée par l’analyse de flux",
        );
    }

    /** @param list<Stmt> $statements */
    private function endsWithBreak(array $statements): bool
    {
        $last = $statements === [] ? null : $statements[count($statements) - 1];

        if ($last instanceof BreakStmt) {
            return true;
        }

        if ($last instanceof Block) {
            return $this->endsWithBreak($last->statements);
        }

        return false;
    }

    private function numericResult(string $left, string $right, int $line, string $operator): string
    {
        if (!$this->isNumeric($left) || !$this->isNumeric($right)) {
            throw new CompilerException(
                "ligne {$line} : {$operator} attend des opérandes numériques, reçu {$left} et {$right}",
            );
        }

        return $left === 'float' || $right === 'float' ? 'float' : 'int';
    }

    private function floatDivision(string $left, string $right, int $line): string
    {
        if (!$this->isNumeric($left) || !$this->isNumeric($right)) {
            throw new CompilerException(
                "ligne {$line} : / attend des opérandes numériques, reçu {$left} et {$right}",
            );
        }

        return 'float';
    }

    private function modulo(string $left, string $right, int $line): string
    {
        if ($left !== 'int' || $right !== 'int') {
            throw new CompilerException(
                "ligne {$line} : % attend deux entiers, reçu {$left} et {$right}",
            );
        }

        return 'int';
    }

    private function concatenation(string $left, string $right, int $line): string
    {
        $leftType = $this->unwrapNullable($left);
        $rightType = $this->unwrapNullable($right);
        $leftStringable = !$this->isNullableType($left)
            && $this->isStringableType($leftType);
        $rightStringable = !$this->isNullableType($right)
            && $this->isStringableType($rightType);

        if (!$leftStringable) {
            $this->requireScalar($leftType, $line, '.');
        }

        if (!$rightStringable) {
            $this->requireScalar($rightType, $line, '.');
        }

        return 'string';
    }

    private function comparison(string $left, string $right, int $line, string $operator): string
    {
        if (!$this->isNumeric($left) || !$this->isNumeric($right)) {
            throw new CompilerException(
                "ligne {$line} : {$operator} attend des opérandes numériques, reçu {$left} et {$right}",
            );
        }

        return 'bool';
    }

    private function equality(string $left, string $right, int $line, string $operator): string
    {
        $leftValue = $this->unwrapNullable($left);
        $rightValue = $this->unwrapNullable($right);

        if ($operator === '===' || $operator === '!==') {
            if ($leftValue !== $rightValue) {
                throw new CompilerException(
                    "ligne {$line} : {$operator} attend deux types identiques, reçu {$left} et {$right}",
                );
            }

            return 'bool';
        }

        if ($leftValue === $rightValue
            || ($this->isNumeric($leftValue) && $this->isNumeric($rightValue))) {
            return 'bool';
        }

        throw new CompilerException(
            "ligne {$line} : {$operator} attend des types compatibles, reçu {$left} et {$right}",
        );
    }

    private function logical(string $left, string $right, int $line, string $operator): string
    {
        if ($left !== 'bool' || $right !== 'bool') {
            throw new CompilerException(
                "ligne {$line} : {$operator} attend deux booléens, reçu {$left} et {$right}",
            );
        }

        return 'bool';
    }

    private function coerceEmptyArrayType(Expr $expression, string $expected): bool
    {
        if (!$expression instanceof ArrayExpr
            || $expression->type !== 'array'
            || $expected === 'array') {
            return false;
        }

        if (!$this->isListType($expected) && !$this->isMapType($expected)) {
            return false;
        }

        $expression->type = $expected;

        return true;
    }

    private function requireJsonEncodable(string $type, int $line, string $context): void
    {
        if ($type === 'null') {
            return;
        }

        $effective = $this->unwrapNullable($type);

        if (in_array($effective, ['int', 'float', 'bool', 'string'], true)) {
            return;
        }

        if ($effective === 'array') {
            return;
        }

        if ($this->isArrayType($effective)) {
            $element = $this->isMapType($effective)
                ? $this->mapValueType($effective)
                : $this->arrayElementType($effective);

            if ($element !== null) {
                if (in_array($element, ['int', 'float', 'bool', 'string'], true)) {
                    return;
                }

                if ($this->isNullableType($element)
                    && in_array(
                        $this->nullableInnerType($element),
                        ['int', 'float', 'bool', 'string'],
                        true,
                    )) {
                    return;
                }

                if ($this->isArrayType($element)) {
                    $this->requireJsonEncodable($element, $line, $context);

                    return;
                }
            }
        }

        throw new CompilerException(
            "ligne {$line} : {$context} ne supporte pas le type {$type}",
        );
    }

    private function requireType(string $actual, string $expected, int $line, string $context): void
    {
        if ($this->isAssignable($actual, $expected)) {
            return;
        }

        throw new CompilerException(
            "ligne {$line} : {$context} attend {$expected}, reçu {$actual}",
        );
    }

    private function requireSwitchComparable(string $subject, string $case, int $line): void
    {
        if ($subject === $case || ($this->isNumeric($subject) && $this->isNumeric($case))) {
            return;
        }

        throw new CompilerException(
            "ligne {$line} : case de type {$case} incompatible avec switch {$subject}",
        );
    }

    private function requireScalar(string $type, int $line, string $context): void
    {
        if ($this->isScalar($type)) {
            return;
        }

        if ($this->isNullableType($type)
            && $this->isScalar($this->nullableInnerType($type))) {
            return;
        }

        throw new CompilerException(
            "ligne {$line} : {$context} attend une valeur scalaire, reçu {$type}",
        );
    }

    private function assignType(string $existing, string $valueType, int $line, string $name): string
    {
        if ($this->isNullableType($existing)) {
            if ($this->isAssignable($valueType, $existing)) {
                return $existing;
            }

            throw new CompilerException(
                "ligne {$line} : \${$name} est de type {$existing}, valeur {$valueType} refusée",
            );
        }

        if ($valueType === 'null') {
            throw new CompilerException(
                "ligne {$line} : \${$name} n’est pas nullable",
            );
        }

        if ($existing === 'callable') {
            if ($this->isCallableType($valueType)) {
                return 'callable';
            }

            throw new CompilerException(
                "ligne {$line} : \${$name} est de type callable, valeur {$valueType} refusée",
            );
        }

        if ($this->isArrayType($existing)) {
            if (!$this->isArrayType($valueType)) {
                throw new CompilerException(
                    "ligne {$line} : \${$name} est un tableau, valeur {$valueType} refusée",
                );
            }

            if ($existing === 'array') {
                return $valueType;
            }

            if ($valueType === $existing) {
                return $existing;
            }

            if ($valueType === 'array' && $this->isListType($existing)) {
                return $existing;
            }

            if ($this->isAssignable($valueType, $existing)) {
                return $existing;
            }

            throw new CompilerException(
                "ligne {$line} : \${$name} est de type {$existing}, valeur {$valueType} refusée",
            );
        }

        if ($this->isArrayType($valueType)) {
            throw new CompilerException(
                "ligne {$line} : \${$name} est de type {$existing}, tableau {$valueType} refusé",
            );
        }

        if (isset($this->classes[$existing])) {
            if ($this->isAssignable($valueType, $existing)) {
                return $existing;
            }

            throw new CompilerException(
                "ligne {$line} : \${$name} est de type {$existing}, valeur {$valueType} refusée",
            );
        }

        if (isset($this->classes[$valueType])) {
            throw new CompilerException(
                "ligne {$line} : \${$name} est de type {$existing}, objet {$valueType} refusé",
            );
        }

        if ($existing === $valueType) {
            return $existing;
        }

        if ($existing === 'float' && $valueType === 'int') {
            return 'float';
        }

        throw new CompilerException(
            "ligne {$line} : \${$name} est de type {$existing}, valeur {$valueType} refusée",
        );
    }

    private function mergeElementType(?string $current, string $type, int $line): string
    {
        if ($current !== null
            && ($this->isUnionType($current) || $this->isUnionType($type))) {
            try {
                return $this->unionType(
                    array_merge(
                        $this->effectiveTypeMembers($current),
                        $this->effectiveTypeMembers($type),
                    ),
                    $line,
                );
            } catch (CompilerException) {
                throw new CompilerException(
                    "ligne {$line} : tableau hétérogène : {$current} et {$type}",
                );
            }
        }

        if ($type === 'null') {
            if ($current === null) {
                return 'null';
            }

            return $this->isNullableType($current) ? $current : '?' . $current;
        }

        if ($current === null) {
            return $type;
        }

        if ($current === 'null') {
            return $this->isNullableType($type) ? $type : '?' . $type;
        }

        if ($current === $type) {
            return $current;
        }

        if ($this->isNullableType($current) || $this->isNullableType($type)) {
            $currentInner = $this->nullableInnerType($current);
            $typeInner = $this->nullableInnerType($type);

            if ($this->isAssignable($typeInner, $currentInner)) {
                return $this->isNullableType($current) ? $current : '?' . $current;
            }

            if ($this->isAssignable($currentInner, $typeInner)) {
                return $this->isNullableType($type) ? $type : '?' . $type;
            }
        }

        if ($this->isNumeric($current) && $this->isNumeric($type)) {
            return 'float';
        }

        if (isset($this->classes[$current]) && isset($this->classes[$type])) {
            if ($this->isAssignable($current, $type)) {
                return $type;
            }

            if ($this->isAssignable($type, $current)) {
                return $current;
            }
        }

        try {
            return $this->unionType(
                array_merge(
                    $this->effectiveTypeMembers($current),
                    $this->effectiveTypeMembers($type),
                ),
                $line,
            );
        } catch (CompilerException) {
            throw new CompilerException(
                "ligne {$line} : tableau hétérogène : {$current} et {$type}",
            );
        }
    }

    private function isListType(string $type): bool
    {
        $type = $this->unwrapNullable($type);

        if ($type === 'array') {
            return true;
        }

        return str_starts_with($type, 'array<')
            && !str_starts_with($type, 'array<string,')
            && !str_starts_with($type, 'array<int,');
    }

    private function isMapType(string $type): bool
    {
        $type = $this->unwrapNullable($type);

        return (str_starts_with($type, 'array<string,')
                || str_starts_with($type, 'array<int,'))
            && str_ends_with($type, '>');
    }

    private function mapKeyType(string $type): ?string
    {
        $type = $this->unwrapNullable($type);

        if (str_starts_with($type, 'array<string,')) {
            return 'string';
        }

        if (str_starts_with($type, 'array<int,')) {
            return 'int';
        }

        return null;
    }

    private function isArrayType(string $type): bool
    {
        return $this->isListType($type) || $this->isMapType($type);
    }

    private function arrayElementType(string $type): ?string
    {
        $type = $this->unwrapNullable($type);

        if (!str_starts_with($type, 'array<') || !str_ends_with($type, '>')) {
            return null;
        }

        $inner = substr($type, 6, -1);

        if (str_starts_with($inner, 'string,')) {
            return substr($inner, 7);
        }

        if (str_starts_with($inner, 'int,')) {
            return substr($inner, 4);
        }

        return $inner;
    }

    private function mapValueType(string $type): ?string
    {
        $type = $this->unwrapNullable($type);

        if (str_starts_with($type, 'array<string,') && str_ends_with($type, '>')) {
            return substr($type, 13, -1);
        }

        if (str_starts_with($type, 'array<int,') && str_ends_with($type, '>')) {
            return substr($type, 10, -1);
        }

        return null;
    }

    private function arrayType(string $element): string
    {
        return 'array<' . $element . '>';
    }

    private function mapType(string $value, string $key = 'string'): string
    {
        return 'array<' . $key . ',' . $value . '>';
    }

    private function isNumeric(string $type): bool
    {
        return $type === 'int' || $type === 'float';
    }

    private function isNullableType(string $type): bool
    {
        return str_starts_with($type, '?');
    }

    private function analyzeCondition(
        Expr $condition,
        Scope $scope,
        array $functions,
    ): string {
        if ($condition instanceof BinaryExpr
            && $condition->operator === '&&') {
            $left = $this->analyzeCondition($condition->left, $scope, $functions);
            $this->requireType($left, 'bool', $condition->line, 'condition &&');
            $thenScope = $scope->copy();
            $elseScope = $scope->copy();
            $this->applyConditionNarrowing($condition->left, $thenScope, $elseScope);
            $right = $this->analyzeCondition($condition->right, $thenScope, $functions);
            $this->requireType($right, 'bool', $condition->line, 'condition &&');
            $condition->type = 'bool';

            return 'bool';
        }

        if ($condition instanceof BinaryExpr
            && $condition->operator === '||') {
            $left = $this->analyzeCondition($condition->left, $scope, $functions);
            $this->requireType($left, 'bool', $condition->line, 'condition ||');
            $right = $this->analyzeCondition($condition->right, $scope, $functions);
            $this->requireType($right, 'bool', $condition->line, 'condition ||');
            $condition->type = 'bool';

            return 'bool';
        }

        if ($condition instanceof UnaryExpr && $condition->operator === '!') {
            $inner = $this->analyzeCondition($condition->operand, $scope, $functions);
            $this->requireType($inner, 'bool', $condition->line, 'condition !');
            $condition->type = 'bool';

            return 'bool';
        }

        return $this->analyzeExpr($condition, $scope, $functions);
    }

    private function terminates(Stmt $statement): bool
    {
        if ($statement instanceof ReturnStmt || $statement instanceof ThrowStmt) {
            return true;
        }

        if ($statement instanceof Block) {
            foreach ($statement->statements as $inner) {
                if ($this->terminates($inner)) {
                    return true;
                }
            }

            return false;
        }

        if ($statement instanceof IfStmt) {
            return $statement->else !== null
                && $this->terminates($statement->then)
                && $this->terminates($statement->else);
        }

        return false;
    }

    private function applyConditionNarrowing(
        Expr $condition,
        Scope $thenScope,
        Scope $elseScope,
    ): void {
        if ($condition instanceof UnaryExpr && $condition->operator === '!') {
            $this->applyConditionNarrowing($condition->operand, $elseScope, $thenScope);

            return;
        }

        if ($condition instanceof BinaryExpr
            && ($condition->operator === '&&' || $condition->operator === '||')) {
            $thenTarget = $condition->operator === '&&' ? $thenScope : $thenScope->copy();
            $elseTarget = $condition->operator === '||' ? $elseScope : $elseScope->copy();
            $this->applyConditionNarrowing($condition->left, $thenTarget, $elseTarget);
            $this->applyConditionNarrowing($condition->right, $thenTarget, $elseTarget);

            return;
        }

        if ($condition instanceof BinaryExpr
            && in_array($condition->operator, ['===', '!=='], true)) {
            $variable = null;
            $againstNull = false;

            if ($condition->left instanceof VariableExpr
                && $condition->right->type === 'null') {
                $variable = $condition->left;
                $againstNull = true;
            } elseif ($condition->right instanceof VariableExpr
                && $condition->left->type === 'null') {
                $variable = $condition->right;
                $againstNull = true;
            }

            if ($againstNull && $variable !== null) {
                $equals = $condition->operator === '===';

                if ($equals) {
                    $this->narrowVariable($thenScope, $elseScope, $variable->name, 'null');
                } else {
                    $this->narrowVariable($elseScope, $thenScope, $variable->name, 'null');
                }
            }

            return;
        }

        if ($condition instanceof CallExpr
            && count($condition->arguments) === 1
            && $condition->arguments[0] instanceof VariableExpr) {
            $name = strtolower($condition->name);
            $members = [
                'is_int' => 'int',
                'is_string' => 'string',
                'is_float' => 'float',
                'is_bool' => 'bool',
                'is_object' => 'object',
                'is_null' => 'null',
            ];

            if (isset($members[$name])) {
                $this->narrowVariable(
                    $thenScope,
                    $elseScope,
                    $condition->arguments[0]->name,
                    $members[$name],
                );
            }

            return;
        }

        if ($condition instanceof InstanceofExpr
            && $condition->value instanceof VariableExpr
            && $condition->resolvedClass !== null) {
            $name = $condition->value->name;
            $target = $condition->resolvedClass;
            $current = $thenScope->typeOf($name);

            if ($current === 'object') {
                $thenScope->defineNarrowed($name, $target);
                return;
            }

            if ($current !== null
                && ($this->isUnionType($current) || $this->isNullableType($current))) {
                $members = $this->effectiveTypeMembers($current);

                if (in_array($target, $members, true)) {
                    $this->narrowVariable($thenScope, $elseScope, $name, $target);

                    return;
                }

                if (in_array('object', $members, true)) {
                    $thenScope->defineNarrowed($name, $target);
                    $remaining = $this->unionRemaining($current, ['object']);

                    if ($remaining !== '') {
                        $elseScope->defineNarrowed($name, $remaining);
                    }

                    return;
                }
            }

            $this->narrowVariable($thenScope, $elseScope, $name, $target);
        }
    }

    private function narrowVariable(
        Scope $thenScope,
        Scope $elseScope,
        string $name,
        string $member,
    ): void {
        $current = $thenScope->typeOf($name);

        if ($current === null
            || (!$this->isUnionType($current) && !$this->isNullableType($current))) {
            return;
        }

        $members = $this->effectiveTypeMembers($current);
        if (!in_array($member, $members, true)) {
            return;
        }

        $thenScope->define($name, $member);
        $remaining = $this->unionRemaining($current, [$member]);
        if ($remaining !== '') {
            $elseScope->define($name, $remaining);
        }
    }

    private function isUnionType(string $type): bool
    {
        if ($this->isCallableType($type)) {
            return false;
        }

        $depth = 0;
        $length = strlen($type);

        for ($index = 0; $index < $length; $index++) {
            $char = $type[$index];

            if ($char === '<' || $char === '(') {
                $depth++;
                continue;
            }

            if ($char === '>' || $char === ')') {
                $depth--;
                continue;
            }

            if ($char === '|' && $depth === 0) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function unionMembers(string $type): array
    {
        return $this->isUnionType($type) ? explode('|', $type) : [$type];
    }

    /**
     * Membres effectifs : une union ou un nullable `?T` est déplié en
     * `T` + `null` pour les contrôles d’affectabilité.
     *
     * @return list<string>
     */
    private function effectiveTypeMembers(string $type): array
    {
        if ($this->isUnionType($type)) {
            return $this->unionMembers($type);
        }

        if ($this->isNullableType($type)) {
            return [$this->nullableInnerType($type), 'null'];
        }

        return [$type];
    }

    private function unionRemaining(string $type, array $removed): string
    {
        $remaining = [];

        foreach ($this->effectiveTypeMembers($type) as $member) {
            if (!in_array($member, $removed, true)) {
                $remaining[] = $member;
            }
        }

        if (count($remaining) === 1) {
            return $remaining[0];
        }

        return implode('|', $remaining);
    }

    private function nullableInnerType(string $type): string
    {
        return $this->isNullableType($type) ? substr($type, 1) : $type;
    }

    private function unwrapNullable(string $type): string
    {
        return $this->nullableInnerType($type);
    }

    private function makeNullable(string $type): string
    {
        return $this->isNullableType($type) ? $type : '?' . $type;
    }

    private function mergeTernaryTypes(string $then, string $otherwise, int $line): string
    {
        if ($then === $otherwise) {
            return $then;
        }

        if ($then === 'null') {
            return $this->makeNullable($otherwise);
        }

        if ($otherwise === 'null') {
            return $this->makeNullable($then);
        }

        if ($this->isNumeric($then) && $this->isNumeric($otherwise)) {
            return 'float';
        }

        if ($this->isNullableType($then) && $this->isNullableType($otherwise)) {
            $thenInner = $this->nullableInnerType($then);
            $otherwiseInner = $this->nullableInnerType($otherwise);

            if ($thenInner === $otherwiseInner) {
                return $then;
            }
        }

        if ($this->isNullableType($then)) {
            $inner = $this->nullableInnerType($then);

            if ($this->isAssignable($otherwise, $inner)) {
                return $then;
            }
        }

        if ($this->isNullableType($otherwise)) {
            $inner = $this->nullableInnerType($otherwise);

            if ($this->isAssignable($then, $inner)) {
                return $otherwise;
            }
        }

        throw new CompilerException(
            "ligne {$line} : types de branches ternaires incompatibles : {$then} et {$otherwise}",
        );
    }

    /**
     * @param list<\Cyonima\Compiler\Ast\Param> $params
     * @return array{defaults: array<string, array{type: string, value: mixed}>, required: int}
     */
    private function paramMetadata(array $params, int $line, string $label): array
    {
        $defaults = [];
        $required = 0;
        $optional = false;

        foreach ($params as $param) {
            if (!$param->hasDefault) {
                if ($optional) {
                    throw new CompilerException(
                        "ligne {$param->line} : paramètre requis après un paramètre avec valeur par défaut ({$label})",
                    );
                }

                $required++;
                continue;
            }

            $optional = true;
            $defaultType = (string) $param->defaultType;

            if ($defaultType === 'null') {
                $nullableUnion = $this->isUnionType($param->type)
                    && in_array('null', $this->unionMembers($param->type), true);

                if (!$this->isNullableType($param->type) && !$nullableUnion) {
                    throw new CompilerException(
                        "ligne {$param->line} : valeur par défaut null pour un paramètre non nullable ({$label})",
                    );
                }
            } else {
                $target = $this->isNullableType($param->type)
                    ? $this->nullableInnerType($param->type)
                    : $param->type;

                if (!($defaultType === 'array'
                    && $param->defaultValue === []
                    && $this->isArrayType($target))) {
                    $this->requireType(
                        $defaultType,
                        $target,
                        $param->line,
                        $label . ' (valeur par défaut)',
                    );
                }
            }

            $defaults[$param->name] = [
                'type' => $defaultType,
                'value' => $param->defaultValue,
            ];
        }

        return ['defaults' => $defaults, 'required' => $required];
    }

    /**
     * Réordonne les arguments nommés selon la déclaration.
     *
     * @param list<Expr> $arguments
     * @param list<null|string> $names
     * @param array<string, string> $parameters noms => types
     * @param array<string, array{type: string, value: mixed}> $defaults
     */
    private function applyNamedArguments(
        array &$arguments,
        array $names,
        array $parameters,
        array $defaults,
        int $line,
        string $label,
    ): void {
        $hasNamed = false;

        foreach ($names as $name) {
            if ($name !== null) {
                $hasNamed = true;
                break;
            }
        }

        if (!$hasNamed) {
            $ordered = array_values($arguments);
            $index = 0;

            foreach ($parameters as $name => $_type) {
                if (!isset($ordered[$index]) && isset($defaults[$name])) {
                    $default = $defaults[$name];
                    $defaultType = $default['type'];

                    if ($defaultType === 'array'
                        && $default['value'] === []
                        && $this->isArrayType($parameters[$name])) {
                        $defaultType = $parameters[$name];
                    }

                    $ordered[$index] = new Literal(
                        $default['value'],
                        $defaultType,
                        $line,
                    );
                }

                $index++;
            }

            $arguments = $ordered;

            return;
        }

        $positions = array_flip(array_keys($parameters));
        $ordered = [];
        $used = [];
        $seenNamed = false;
        $cursor = 0;

        foreach ($arguments as $index => $argument) {
            $name = $names[$index] ?? null;

            if ($name === null) {
                if ($seenNamed) {
                    throw new CompilerException(
                        "ligne {$line} : argument positionnel après un argument nommé",
                    );
                }

                while (isset($used[$cursor])) {
                    $cursor++;
                }

                $ordered[$cursor] = $argument;
                $used[$cursor] = true;
                $cursor++;
                continue;
            }

            $seenNamed = true;
            $position = $positions[$name] ?? null;

            if ($position === null) {
                throw new CompilerException(
                    "ligne {$line} : argument nommé inconnu pour {$label} : {$name}",
                );
            }

            if (isset($used[$position])) {
                throw new CompilerException(
                    "ligne {$line} : argument nommé en double : {$name}",
                );
            }

            $ordered[$position] = $argument;
            $used[$position] = true;
        }

        $index = 0;

        foreach ($parameters as $name => $_type) {
            if (!isset($ordered[$index]) && isset($defaults[$name])) {
                $default = $defaults[$name];
                $defaultType = $default['type'];

                if ($defaultType === 'array'
                    && $default['value'] === []
                    && $this->isArrayType($parameters[$name])) {
                    $defaultType = $parameters[$name];
                }

                $ordered[$index] = new Literal(
                    $default['value'],
                    $defaultType,
                    $line,
                );
            }

            $index++;
        }

        ksort($ordered);
        $arguments = array_values($ordered);
    }

    private function isScalar(string $type): bool
    {
        return in_array($type, ['int', 'float', 'bool', 'string'], true);
    }

    private function isObjectType(string $type): bool
    {
        return $type === 'object' || isset($this->classes[$type]);
    }

    private function isEnumType(string $type): bool
    {
        return isset($this->enums[$type]);
    }

    private function isCountableType(string $type): bool
    {
        $type = $this->unwrapNullable($type);

        if ($type === 'Countable') {
            return true;
        }

        return isset($this->classes[$type])
            && $this->implementsInterface($type, 'Countable');
    }

    private function isStringableType(string $type): bool
    {
        $type = $this->unwrapNullable($type);

        if ($type === 'Stringable') {
            return true;
        }

        return isset($this->classes[$type])
            && $this->implementsInterface($type, 'Stringable');
    }

    private function isStringableOrScalar(string $type): bool
    {
        if ($this->isNullableType($type)) {
            return false;
        }

        $inner = $this->unwrapNullable($type);

        return $this->isScalar($inner) || $this->isStringableType($inner);
    }

    private function isSubclassOf(string $child, string $parent): bool
    {
        $current = $child;
        $seen = [];

        while ($current !== null && isset($this->classes[$current]) && !isset($seen[$current])) {
            if ($current === $parent) {
                return true;
            }

            $seen[$current] = true;
            $current = $this->classes[$current]->parentName;
        }

        return false;
    }

    private function implementsInterface(string $class, string $interface): bool
    {
        if (isset($this->enums[$class])) {
            return in_array(
                $interface,
                $this->enums[$class]['interfaces'] ?? [],
                true,
            );
        }

        $current = $class;
        $seen = [];

        while ($current !== null && isset($this->classes[$current]) && !isset($seen[$current])) {
            $info = $this->classes[$current];

            if (in_array($interface, $info->interfaces, true)) {
                return true;
            }

            $seen[$current] = true;
            $current = $info->parentName;
        }

        return false;
    }

    private function isAssignable(string $actual, string $expected): bool
    {
        if ($actual === $expected || ($expected === 'float' && $actual === 'int')) {
            return true;
        }

        if ($this->isUnionType($actual) || $this->isUnionType($expected)) {
            $expectedMembers = $this->effectiveTypeMembers($expected);

            foreach ($this->effectiveTypeMembers($actual) as $member) {
                $assignable = false;

                foreach ($expectedMembers as $target) {
                    if ($member === 'null') {
                        if ($target === 'null') {
                            $assignable = true;
                            break;
                        }

                        continue;
                    }

                    if ($target !== 'null' && $this->memberAssignable($member, $target)) {
                        $assignable = true;
                        break;
                    }
                }

                if (!$assignable) {
                    return false;
                }
            }

            return true;
        }

        if ($actual === 'null') {
            return $this->isNullableType($expected);
        }

        if ($this->isNullableType($expected)) {
            $inner = $this->nullableInnerType($expected);

            if ($this->isNullableType($actual)) {
                return $this->isAssignable($this->nullableInnerType($actual), $inner);
            }

            return $this->isAssignable($actual, $inner);
        }

        if ($this->isNullableType($actual)) {
            return false;
        }

        if ($expected === 'callable' && $this->isCallableType($actual)) {
            return true;
        }

        if ($this->isArrayType($actual) && $this->isArrayType($expected)) {
            if ($actual === $expected || $expected === 'array') {
                return true;
            }

            if ($actual === 'array') {
                return $this->isListType($expected);
            }

            if ($this->isListType($actual) !== $this->isListType($expected)) {
                return false;
            }

            if ($this->isMapType($actual) && $this->isMapType($expected)
                && $this->mapKeyType($actual) !== $this->mapKeyType($expected)) {
                return false;
            }

            $actualElement = $this->isMapType($actual)
                ? $this->mapValueType($actual)
                : $this->arrayElementType($actual);
            $expectedElement = $this->isMapType($expected)
                ? $this->mapValueType($expected)
                : $this->arrayElementType($expected);

            if ($actualElement === null || $expectedElement === null) {
                return false;
            }

            if (isset($this->enums[$actualElement])
                && isset($this->classes[$expectedElement])
                && $this->classes[$expectedElement]->isInterface) {
                return false;
            }

            return $this->isAssignable($actualElement, $expectedElement);
        }

        if ($expected === 'object') {
            return $actual === 'object'
                || isset($this->classes[$actual])
                || $this->isCallableType($actual);
        }

        if (!isset($this->classes[$expected])) {
            return false;
        }

        if (!isset($this->classes[$actual])) {
            return isset($this->enums[$actual])
                && $this->classes[$expected]->isInterface
                && $this->implementsInterface($actual, $expected);
        }

        if ($this->classes[$expected]->isInterface) {
            return $this->implementsInterface($actual, $expected);
        }

        return $this->isSubclassOf($actual, $expected);
    }

    private function coalesceIndexType(string $present, string $fallback, int $line): string
    {
        if ($this->isNullableType($present)) {
            $present = $this->nullableInnerType($present);
        } elseif ($this->isUnionType($present)
            && in_array('null', $this->unionMembers($present), true)) {
            $present = $this->unionRemaining($present, ['null']);
        }

        if ($present === $fallback) {
            return $present;
        }

        if ($fallback === 'null') {
            return $this->unionType([$present, 'null'], $line);
        }

        if ($this->isAssignable($fallback, $present)) {
            return $present;
        }

        if ($this->isAssignable($present, $fallback)) {
            return $fallback;
        }

        if ($this->isNumeric($present) && $this->isNumeric($fallback)) {
            return 'float';
        }

        return $this->unionType(
            array_merge(
                $this->effectiveTypeMembers($present),
                $this->effectiveTypeMembers($fallback),
            ),
            $line,
        );
    }

    /**
     * @param list<string> $members
     */
    private function unionType(array $members, int $line): string
    {
        $unique = [];

        foreach ($members as $member) {
            if ($member === 'null') {
                if (!in_array('null', $unique, true)) {
                    $unique[] = 'null';
                }

                continue;
            }

            if (str_starts_with($member, '?')
                || $this->isUnionType($member)
                || in_array(
                    $member,
                    ['void', 'never', 'mixed', 'array', 'callable', 'this', 'self', 'parent', 'static'],
                    true,
                )) {
                throw new CompilerException(
                    "ligne {$line} : type incompatible pour ?? : {$member}",
                );
            }

            if (!in_array($member, ['int', 'float', 'bool', 'string', 'object'], true)
                && !isset($this->classes[$member])) {
                throw new CompilerException(
                    "ligne {$line} : type incompatible pour ?? : {$member}",
                );
            }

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

    /**
     * @param array{type: string, value: mixed} $default
     */
    private function defaultMatchesType(array $default, string $type): bool
    {
        if ($default['type'] === 'array'
            && $default['value'] === []
            && $this->isArrayType($type)) {
            return true;
        }

        return $this->isAssignable($default['type'], $type);
    }

    private function memberAssignable(string $actual, string $expected): bool
    {
        if ($actual === $expected || ($expected === 'float' && $actual === 'int')) {
            return true;
        }

        if ($expected === 'object') {
            return isset($this->classes[$actual]) || $this->isCallableType($actual);
        }

        if ($actual === 'object' || !isset($this->classes[$actual]) || !isset($this->classes[$expected])) {
            return false;
        }

        if ($this->classes[$expected]->isInterface) {
            return $this->implementsInterface($actual, $expected);
        }

        return $this->isSubclassOf($actual, $expected);
    }

    private function isCallableType(string $type): bool
    {
        return CallableType::is($type);
    }

    /** @param list<string> $params */
    private function callableType(array $params, string $return): string
    {
        return 'callable(' . implode(',', $params) . '):' . $return;
    }

    /** @return array{params: list<string>, return: string} */
    private function callableSignature(string $type): array
    {
        $signature = CallableType::parse($type);

        if ($signature === null) {
            throw new CompilerException('signature callable invalide : ' . $type);
        }

        foreach ($signature['params'] as $param) {
            $this->validateCallableParameter($param);
        }

        $this->validateCallableReturn($signature['return']);

        return $signature;
    }

    private function validateCallableParameter(string $param): void
    {
        $nullable = $this->isNullableType($param);
        $inner = $nullable ? $this->nullableInnerType($param) : $param;

        if (in_array($inner, ['int', 'float', 'bool', 'string'], true)) {
            return;
        }

        if ($inner === 'array') {
            throw new CompilerException(
                'paramètre callable incomplet : annotation de tableau requise',
            );
        }

        if ($this->isArrayType($inner)) {
            return;
        }

        if ($inner === 'void'
            || $this->isCallableType($inner)
            || !isset($this->classes[$inner])) {
            throw new CompilerException(
                'paramètre callable non supporté : ' . $param,
            );
        }
    }

    private function validateCallableReturn(string $return): void
    {
        if (in_array($return, ['void', 'int', 'float', 'bool', 'string'], true)) {
            return;
        }

        $nullable = $this->isNullableType($return);
        $inner = $nullable ? $this->nullableInnerType($return) : $return;

        if ($inner === 'string') {
            return;
        }

        if ($inner === 'array') {
            throw new CompilerException(
                'retour callable incomplet : annotation de tableau requise',
            );
        }

        if ($this->isArrayType($inner)) {
            return;
        }

        if ($inner === 'void'
            || $this->isCallableType($inner)
            || !isset($this->classes[$inner])) {
            if (in_array($inner, ['int', 'float', 'bool'], true) && $nullable) {
                return;
            }

            throw new CompilerException(
                'retour callable non supporté : ' . $return,
            );
        }
    }

    /**
     * @param array<string, string> $params
     * @return list<string>
     */
    private function freeVariables(?Expr $expression, array $params): array
    {
        if ($expression === null) {
            return [];
        }

        $free = [];
        $this->collectFreeVariables($expression, $params, $free);

        return array_keys($free);
    }

    /**
     * @param array<string, string> $params
     * @param array<string, true> $free
     */
    private function collectFreeVariables(Expr $expression, array $params, array &$free): void
    {
        if ($expression instanceof VariableExpr) {
            if ($expression->name !== 'this' && !isset($params[$expression->name])) {
                $free[$expression->name] = true;
            }
            return;
        }

        if ($expression instanceof Literal) {
            return;
        }

        if ($expression instanceof ClosureExpr) {
            return;
        }

        if ($expression instanceof UpdateExpr) {
            $this->collectFreeVariables($expression->target, $params, $free);
            return;
        }

        if ($expression instanceof CompoundAssignExpr) {
            $this->collectFreeVariables($expression->target, $params, $free);
            $this->collectFreeVariables($expression->value, $params, $free);
            return;
        }

        if ($expression instanceof AssignExpr) {
            if ($expression->name !== 'this' && !isset($params[$expression->name])) {
                $free[$expression->name] = true;
            }
            $this->collectFreeVariables($expression->value, $params, $free);
            return;
        }

        if ($expression instanceof ArrayExpr) {
            foreach ($expression->elements as $item) {
                if ($item->key !== null) {
                    $this->collectFreeVariables($item->key, $params, $free);
                }
                $this->collectFreeVariables($item->value, $params, $free);
            }
            return;
        }

        if ($expression instanceof IndexExpr) {
            $this->collectFreeVariables($expression->array, $params, $free);

            if ($expression->index !== null) {
                $this->collectFreeVariables($expression->index, $params, $free);
            }
            return;
        }

        if ($expression instanceof IndexAssignExpr) {
            $this->collectFreeVariables($expression->array, $params, $free);
            $this->collectFreeVariables($expression->index, $params, $free);
            $this->collectFreeVariables($expression->value, $params, $free);
            return;
        }

        if ($expression instanceof AppendExpr) {
            $this->collectFreeVariables($expression->array, $params, $free);
            $this->collectFreeVariables($expression->value, $params, $free);
            return;
        }

        if ($expression instanceof NullCoalesceExpr) {
            $this->collectFreeVariables($expression->left, $params, $free);
            $this->collectFreeVariables($expression->right, $params, $free);
            return;
        }

        if ($expression instanceof BinaryExpr) {
            $this->collectFreeVariables($expression->left, $params, $free);
            $this->collectFreeVariables($expression->right, $params, $free);
            return;
        }

        if ($expression instanceof CloneExpr) {
            $this->collectFreeVariables($expression->value, $params, $free);
            return;
        }

        if ($expression instanceof InstanceofExpr) {
            $this->collectFreeVariables($expression->value, $params, $free);
            return;
        }

        if ($expression instanceof UnaryExpr) {
            $this->collectFreeVariables($expression->operand, $params, $free);
            return;
        }

        if ($expression instanceof CallExpr) {
            foreach ($expression->arguments as $argument) {
                $this->collectFreeVariables($argument, $params, $free);
            }
            return;
        }

        if ($expression instanceof CallableCallExpr) {
            $this->collectFreeVariables($expression->callee, $params, $free);

            foreach ($expression->arguments as $argument) {
                $this->collectFreeVariables($argument, $params, $free);
            }
            return;
        }

        if ($expression instanceof MethodCallExpr) {
            $this->collectFreeVariables($expression->object, $params, $free);

            foreach ($expression->arguments as $argument) {
                $this->collectFreeVariables($argument, $params, $free);
            }
            return;
        }

        if ($expression instanceof PropertyAccessExpr) {
            $this->collectFreeVariables($expression->object, $params, $free);
            return;
        }

        if ($expression instanceof PropertyAssignExpr) {
            $this->collectFreeVariables($expression->object, $params, $free);
            $this->collectFreeVariables($expression->value, $params, $free);
            return;
        }

        if ($expression instanceof StaticPropertyExpr) {
            return;
        }

        if ($expression instanceof StaticPropertyAssignExpr) {
            $this->collectFreeVariables($expression->value, $params, $free);
            return;
        }

        if ($expression instanceof StaticCallExpr) {
            foreach ($expression->arguments as $argument) {
                $this->collectFreeVariables($argument, $params, $free);
            }
            return;
        }

        if ($expression instanceof ParentCallExpr) {
            foreach ($expression->arguments as $argument) {
                $this->collectFreeVariables($argument, $params, $free);
            }
            return;
        }

        if ($expression instanceof NewExpr) {
            foreach ($expression->arguments as $argument) {
                $this->collectFreeVariables($argument, $params, $free);
            }
            return;
        }

        if ($expression instanceof MatchExpr) {
            $this->collectFreeVariables($expression->subject, $params, $free);

            foreach ($expression->arms as $arm) {
                foreach ($arm->conditions as $condition) {
                    $this->collectFreeVariables($condition, $params, $free);
                }
                $this->collectFreeVariables($arm->body, $params, $free);
            }
        }
    }

    /**
     * @return null|array{params: list<string>, return: string}
     */
    private function builtinDynamicReturn(string $name, array $arguments, int $line): ?string
    {
        if ($name === 'array_keys') {
            $type = $arguments[0] ?? null;

            if ($type === null) {
                return null;
            }

            if ($this->isMapType($type)) {
                return 'array<' . $this->mapKeyType($type) . '>';
            }

            return 'array<int>';
        }

        if ($name === 'array_values') {
            $type = $arguments[0] ?? null;

            if ($type === null) {
                return null;
            }

            $element = $this->isMapType($type)
                ? $this->mapValueType($type)
                : $this->arrayElementType($type);

            if ($element === null) {
                throw new CompilerException(
                    "ligne {$line} : type de tableau incomplet pour array_values",
                );
            }

            return 'array<' . $element . '>';
        }

        if ($name === 'in_array') {
            $needle = $arguments[0] ?? null;
            $haystack = $arguments[1] ?? null;

            if ($needle === null || $haystack === null || !$this->isArrayType($haystack)) {
                throw new CompilerException(
                    "ligne {$line} : in_array attend une valeur et un tableau",
                );
            }

            $element = $this->isMapType($haystack)
                ? $this->mapValueType($haystack)
                : $this->arrayElementType($haystack);

            if ($element === null) {
                throw new CompilerException(
                    "ligne {$line} : type de tableau incomplet pour in_array",
                );
            }

            if (!$this->isAssignable($needle, $element)
                && !($this->isNumeric($needle) && $this->isNumeric($element))) {
                throw new CompilerException(
                    "ligne {$line} : in_array attend {$element}, reçu {$needle}",
                );
            }

            return 'bool';
        }

        return null;
    }

    private function builtin(string $name): ?array
    {
        return match ($name) {
            'strlen' => ['params' => ['string'], 'return' => 'int'],
            'str_starts_with' => ['params' => ['string', 'string'], 'return' => 'bool'],
            'str_contains' => ['params' => ['string', 'string'], 'return' => 'bool'],
            'str_ends_with' => ['params' => ['string', 'string'], 'return' => 'bool'],
            'str_repeat' => ['params' => ['string', 'int'], 'return' => 'string'],
            'array_keys' => ['params' => ['array'], 'return' => 'array<int>'],
            'array_values' => ['params' => ['array'], 'return' => 'array<int>'],
            'in_array' => ['params' => ['any', 'array'], 'return' => 'bool'],
            'trim' => ['params' => ['string'], 'return' => 'string'],
            'is_numeric' => ['params' => ['string'], 'return' => 'bool'],
            'is_integer' => ['params' => ['string'], 'return' => 'bool'],
            'is_int' => ['params' => ['any'], 'return' => 'bool'],
            'is_string' => ['params' => ['any'], 'return' => 'bool'],
            'is_float' => ['params' => ['any'], 'return' => 'bool'],
            'is_bool' => ['params' => ['any'], 'return' => 'bool'],
            'is_object' => ['params' => ['any'], 'return' => 'bool'],
            'is_null' => ['params' => ['any'], 'return' => 'bool'],
            'substr' => ['params' => ['string', 'int'], 'return' => 'string'],
            'substr_len' => ['params' => ['string', 'int', 'int'], 'return' => 'string'],
            'explode' => ['params' => ['string', 'string'], 'return' => 'array<string>'],
            'implode' => ['params' => ['string', 'array<string>'], 'return' => 'string'],
            'strpos' => ['params' => ['string', 'string'], 'return' => 'int'],
            'mb_strlen' => ['params' => ['string', 'string'], 'return' => 'int', 'optional' => 1],
            'mb_substr' => [
                'params' => ['string', 'int', 'int', 'string'],
                'return' => 'string',
                'optional' => 2,
            ],
            'mb_strtolower' => [
                'params' => ['string', 'string'],
                'return' => 'string',
                'optional' => 1,
            ],
            'mb_strtoupper' => [
                'params' => ['string', 'string'],
                'return' => 'string',
                'optional' => 1,
            ],
            'mb_strpos' => [
                'params' => ['string', 'string', 'int', 'string'],
                'return' => 'int',
                'optional' => 2,
            ],
            'mb_check_encoding' => [
                'params' => ['string', 'string'],
                'return' => 'bool',
                'optional' => 1,
            ],
            'mb_str_split' => [
                'params' => ['string', 'int', 'string'],
                'return' => 'array<string>',
                'optional' => 2,
            ],
            'stderr_write' => ['params' => ['string'], 'return' => 'void'],
            'cli_args' => ['params' => [], 'return' => 'array<string>'],
            'intval' => ['params' => ['scalar'], 'return' => 'int'],
            'floatval' => ['params' => ['scalar'], 'return' => 'float'],
            'strval' => ['params' => ['scalar'], 'return' => 'string'],
            'abs' => ['params' => ['numeric'], 'return' => 'same'],
            'count' => ['params' => ['array'], 'return' => 'int'],
            'json_encode' => ['params' => ['json'], 'return' => 'string'],
            'json_decode_int' => ['params' => ['string'], 'return' => 'int'],
            'json_decode_float' => ['params' => ['string'], 'return' => 'float'],
            'json_decode_bool' => ['params' => ['string'], 'return' => 'bool'],
            'json_decode_string' => ['params' => ['string'], 'return' => 'string'],
            'json_decode_array_int' => ['params' => ['string'], 'return' => 'array<int>'],
            'json_decode_array_float' => ['params' => ['string'], 'return' => 'array<float>'],
            'json_decode_array_bool' => ['params' => ['string'], 'return' => 'array<bool>'],
            'json_decode_array_string' => ['params' => ['string'], 'return' => 'array<string>'],
            'json_decode_map_int' => ['params' => ['string'], 'return' => 'array<string,int>'],
            'json_decode_map_float' => ['params' => ['string'], 'return' => 'array<string,float>'],
            'json_decode_map_bool' => ['params' => ['string'], 'return' => 'array<string,bool>'],
            'json_decode_map_string' => ['params' => ['string'], 'return' => 'array<string,string>'],
            'json_decode_array_array_int' => ['params' => ['string'], 'return' => 'array<array<int>>'],
            'json_decode_array_array_float' => ['params' => ['string'], 'return' => 'array<array<float>>'],
            'json_decode_array_array_bool' => ['params' => ['string'], 'return' => 'array<array<bool>>'],
            'json_decode_array_array_string' => ['params' => ['string'], 'return' => 'array<array<string>>'],
            'json_decode_map_array_int' => ['params' => ['string'], 'return' => 'array<string,array<int>>'],
            'json_decode_map_array_float' => ['params' => ['string'], 'return' => 'array<string,array<float>>'],
            'json_decode_map_array_bool' => ['params' => ['string'], 'return' => 'array<string,array<bool>>'],
            'json_decode_map_array_string' => ['params' => ['string'], 'return' => 'array<string,array<string>>'],
            'ui_init' => ['params' => ['string'], 'return' => 'void'],
            'ui_open_file' => ['params' => ['string', 'callable'], 'return' => 'void'],
            'ui_open_file_filtered' => [
                'params' => ['string', 'string', 'string', 'callable'],
                'return' => 'void',
            ],
            'ui_save_file_filtered' => [
                'params' => ['string', 'string', 'string', 'string', 'callable'],
                'return' => 'void',
            ],
            'ui_save_file' => [
                'params' => ['string', 'string', 'callable'],
                'return' => 'void',
            ],
            'ui_select_folder' => ['params' => ['string', 'callable'], 'return' => 'void'],
            'ui_clipboard_set' => ['params' => ['string'], 'return' => 'void'],
            'ui_clipboard_get' => ['params' => ['callable'], 'return' => 'void'],
            'ui_notify' => ['params' => ['string', 'string'], 'return' => 'void'],
            'ui_export_pdf' => ['params' => ['string', 'string'], 'return' => 'bool'],
            'ui_print' => ['params' => ['string'], 'return' => 'bool'],
            'ui_on_drop' => ['params' => ['callable'], 'return' => 'void'],
            'ui_window' => ['params' => ['string', 'int', 'int'], 'return' => 'int'],
            'ui_box' => ['params' => ['bool', 'int'], 'return' => 'int'],
            'ui_label' => ['params' => ['string'], 'return' => 'int'],
            'ui_button' => ['params' => ['string'], 'return' => 'int'],
            'ui_entry' => ['params' => ['string'], 'return' => 'int'],
            'ui_check_button' => ['params' => ['string'], 'return' => 'int'],
            'ui_check_active' => ['params' => ['int'], 'return' => 'bool'],
            'ui_set_check_active' => ['params' => ['int', 'bool'], 'return' => 'void'],
            'ui_progress_bar' => ['params' => [], 'return' => 'int'],
            'ui_progress_fraction' => ['params' => ['int'], 'return' => 'float'],
            'ui_set_progress_fraction' => ['params' => ['int', 'float'], 'return' => 'void'],
            'ui_separator' => ['params' => ['bool'], 'return' => 'int'],
            'ui_popover' => ['params' => [], 'return' => 'int'],
            'ui_popover_set_child' => ['params' => ['int', 'int'], 'return' => 'void'],
            'ui_menu_button' => ['params' => ['string'], 'return' => 'int'],
            'ui_menu_button_set_label' => ['params' => ['int', 'string'], 'return' => 'void'],
            'ui_menu_button_set_popover' => ['params' => ['int', 'int'], 'return' => 'void'],
            'ui_menu_button_popup' => ['params' => ['int'], 'return' => 'void'],
            'ui_menu_button_popdown' => ['params' => ['int'], 'return' => 'void'],
            'ui_menu' => ['params' => [], 'return' => 'int'],
            'ui_menu_bar' => ['params' => ['int'], 'return' => 'int'],
            'ui_menu_add_item' => ['params' => ['int', 'string', 'callable'], 'return' => 'int'],
            'ui_menu_add_item_ex' => ['params' => ['int', 'string', 'string', 'string', 'callable'], 'return' => 'int'],
            'ui_menu_add_check_item' => ['params' => ['int', 'string', 'bool', 'string', 'string', 'callable'], 'return' => 'int'],
            'ui_menu_add_radio_item' => ['params' => ['int', 'string', 'string', 'string', 'bool', 'string', 'string', 'callable'], 'return' => 'int'],
            'ui_menu_set_check' => ['params' => ['int', 'bool'], 'return' => 'void'],
            'ui_menu_select_radio' => ['params' => ['int'], 'return' => 'void'],
            'ui_menu_set_enabled' => ['params' => ['int', 'bool'], 'return' => 'void'],
            'ui_menu_is_enabled' => ['params' => ['int'], 'return' => 'bool'],
            'ui_menu_activate' => ['params' => ['int'], 'return' => 'void'],
            'ui_menu_add_separator' => ['params' => ['int'], 'return' => 'void'],
            'ui_menu_add_submenu' => ['params' => ['int', 'string', 'int'], 'return' => 'void'],
            'ui_shortcut' => ['params' => ['int', 'string', 'callable'], 'return' => 'void'],
            'ui_image' => ['params' => ['string'], 'return' => 'int'],
            'ui_scrolled' => ['params' => [], 'return' => 'int'],
            'ui_scrolled_set_child' => ['params' => ['int', 'int'], 'return' => 'void'],
            'ui_string_list' => ['params' => [], 'return' => 'int'],
            'ui_string_list_append' => ['params' => ['int', 'string'], 'return' => 'void'],
            'ui_string_list_count' => ['params' => ['int'], 'return' => 'int'],
            'ui_string_list_item' => ['params' => ['int', 'int'], 'return' => 'string'],
            'ui_string_list_on_changed' => ['params' => ['int', 'callable'], 'return' => 'void'],
            'ui_drop_down' => ['params' => ['int'], 'return' => 'int'],
            'ui_drop_down_selected' => ['params' => ['int'], 'return' => 'int'],
            'ui_set_drop_down_selected' => ['params' => ['int', 'int'], 'return' => 'void'],
            'ui_drop_down_text' => ['params' => ['int'], 'return' => 'string'],
            'ui_list_box' => ['params' => [], 'return' => 'int'],
            'ui_list_box_append' => ['params' => ['int', 'int'], 'return' => 'void'],
            'ui_list_box_selected' => ['params' => ['int'], 'return' => 'int'],
            'ui_list_box_select' => ['params' => ['int', 'int'], 'return' => 'void'],
            'ui_list_box_mode' => ['params' => ['int', 'int'], 'return' => 'void'],
            'ui_list_box_activate' => ['params' => ['int', 'int'], 'return' => 'void'],
            'ui_list_view' => ['params' => ['int', 'int'], 'return' => 'int'],
            'ui_list_view_selected' => ['params' => ['int'], 'return' => 'int'],
            'ui_list_view_select' => ['params' => ['int', 'int'], 'return' => 'void'],
            'ui_list_view_set_single_click' => ['params' => ['int', 'bool'], 'return' => 'void'],
            'ui_list_view_activate' => ['params' => ['int', 'int'], 'return' => 'void'],
            'ui_set_name' => ['params' => ['int', 'string'], 'return' => 'void'],
            'ui_set_size' => ['params' => ['int', 'int', 'int'], 'return' => 'void'],
            'ui_add_class' => ['params' => ['int', 'string'], 'return' => 'void'],
            'ui_set_tooltip' => ['params' => ['int', 'string'], 'return' => 'void'],
            'ui_set_sensitive' => ['params' => ['int', 'bool'], 'return' => 'void'],
            'ui_add_css' => ['params' => ['string'], 'return' => 'void'],
            'ui_append' => ['params' => ['int', 'int'], 'return' => 'void'],
            'ui_set_child' => ['params' => ['int', 'int'], 'return' => 'void'],
            'ui_present' => ['params' => ['int'], 'return' => 'void'],
            'ui_set_text' => ['params' => ['int', 'string'], 'return' => 'void'],
            'ui_label_text' => ['params' => ['int'], 'return' => 'string'],
            'ui_entry_text' => ['params' => ['int'], 'return' => 'string'],
            'ui_entry_set_text' => ['params' => ['int', 'string'], 'return' => 'void'],
            'ui_activate_entry' => ['params' => ['int'], 'return' => 'void'],
            'ui_set_visible' => ['params' => ['int', 'bool'], 'return' => 'void'],
            'ui_on_click' => ['params' => ['int', 'string'], 'return' => 'void'],
            'ui_on_activate' => ['params' => ['int', 'string'], 'return' => 'void'],
            'ui_after' => ['params' => ['int', 'string'], 'return' => 'void'],
            'ui_click' => ['params' => ['int'], 'return' => 'void'],
            'ui_on_click_closure' => ['params' => ['int', 'callable'], 'return' => 'void'],
            'ui_on_activate_closure' => ['params' => ['int', 'callable'], 'return' => 'void'],
            'ui_on_entry_changed_closure' => ['params' => ['int', 'callable'], 'return' => 'void'],
            'ui_on_toggle_closure' => ['params' => ['int', 'callable'], 'return' => 'void'],
            'ui_on_drop_down_change_closure' => ['params' => ['int', 'callable'], 'return' => 'void'],
            'ui_on_row_activated_closure' => ['params' => ['int', 'callable'], 'return' => 'void'],
            'ui_on_list_view_activated_closure' => ['params' => ['int', 'callable'], 'return' => 'void'],
            'ui_after_closure' => ['params' => ['int', 'callable'], 'return' => 'void'],
            'ui_game_area' => ['params' => ['int', 'int'], 'return' => 'int'],
            'ui_game_on_draw_closure' => ['params' => ['int', 'callable'], 'return' => 'void'],
            'ui_game_start_closure' => ['params' => ['int', 'callable'], 'return' => 'void'],
            'ui_game_stop' => ['params' => [], 'return' => 'void'],
            'ui_game_queue_draw' => ['params' => ['int'], 'return' => 'void'],
            'ui_game_focus' => ['params' => ['int'], 'return' => 'void'],
            'game_key_down' => ['params' => ['string'], 'return' => 'bool'],
            'game_mouse_x' => ['params' => [], 'return' => 'float'],
            'game_mouse_y' => ['params' => [], 'return' => 'float'],
            'game_mouse_down' => ['params' => ['int'], 'return' => 'bool'],
            'game_canvas_width' => ['params' => ['int'], 'return' => 'int'],
            'game_canvas_height' => ['params' => ['int'], 'return' => 'int'],
            'game_clear' => [
                'params' => ['int', 'float', 'float', 'float', 'float'],
                'return' => 'void',
            ],
            'game_rect' => [
                'params' => [
                    'int',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'bool',
                ],
                'return' => 'void',
            ],
            'game_circle' => [
                'params' => [
                    'int',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'bool',
                ],
                'return' => 'void',
            ],
            'game_line' => [
                'params' => [
                    'int',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                ],
                'return' => 'void',
            ],
            'game_text' => [
                'params' => [
                    'int',
                    'string',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                ],
                'return' => 'void',
            ],
            'game_push' => ['params' => ['int'], 'return' => 'void'],
            'game_pop' => ['params' => ['int'], 'return' => 'void'],
            'game_translate' => ['params' => ['int', 'float', 'float'], 'return' => 'void'],
            'game_scale' => ['params' => ['int', 'float', 'float'], 'return' => 'void'],
            'game_rotate' => ['params' => ['int', 'float'], 'return' => 'void'],
            'game_draw_image' => [
                'params' => ['int', 'string', 'float', 'float', 'float', 'float'],
                'return' => 'bool',
            ],
            'game_draw_image_part' => [
                'params' => [
                    'int',
                    'string',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                ],
                'return' => 'bool',
            ],
            'game_draw_image_part_alpha' => [
                'params' => [
                    'int',
                    'string',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                    'float',
                ],
                'return' => 'bool',
            ],
            'game_image_width' => ['params' => ['string'], 'return' => 'int'],
            'game_image_height' => ['params' => ['string'], 'return' => 'int'],
            'ui_quit' => ['params' => [], 'return' => 'void'],
            'ui_run' => ['params' => [], 'return' => 'int'],
            default => null,
        };
    }
}
