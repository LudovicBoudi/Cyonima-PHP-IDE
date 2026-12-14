<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ir;

use Cyonima\Compiler\Ast\AppendExpr;
use Cyonima\Compiler\Ast\ArrayExpr;
use Cyonima\Compiler\Ast\AssignExpr;
use Cyonima\Compiler\Ast\BinaryExpr;
use Cyonima\Compiler\Ast\Block;
use Cyonima\Compiler\Ast\ContinueStmt;
use Cyonima\Compiler\Ast\BreakStmt;
use Cyonima\Compiler\Ast\CallableCallExpr;
use Cyonima\Compiler\Ast\CallExpr;
use Cyonima\Compiler\Ast\ClosureExpr;
use Cyonima\Compiler\Ast\ConstantExpr;
use Cyonima\Compiler\Ast\ClassConstantExpr;
use Cyonima\Compiler\Ast\CloneExpr;
use Cyonima\Compiler\Ast\CoalesceAssignExpr;
use Cyonima\Compiler\Ast\CompoundAssignExpr;
use Cyonima\Compiler\Ast\DestructureAssignExpr;
use Cyonima\Compiler\Ast\EchoStmt;
use Cyonima\Compiler\Ast\Expr;
use Cyonima\Compiler\Ast\ExpressionStmt;
use Cyonima\Compiler\Ast\ForStmt;
use Cyonima\Compiler\Ast\ForeachStmt;
use Cyonima\Compiler\Ast\IfStmt;
use Cyonima\Compiler\Ast\IncludeStmt;
use Cyonima\Compiler\Ast\IndexAssignExpr;
use Cyonima\Compiler\Ast\IndexExpr;
use Cyonima\Compiler\Ast\InstanceofExpr;
use Cyonima\Compiler\Ast\Literal;
use Cyonima\Compiler\Ast\MatchExpr;
use Cyonima\Compiler\Ast\MethodCallExpr;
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
use Cyonima\Compiler\Ast\ThrowStmt;
use Cyonima\Compiler\Ast\TernaryExpr;
use Cyonima\Compiler\Ast\TryStmt;
use Cyonima\Compiler\Ast\UnaryExpr;
use Cyonima\Compiler\Ast\UpdateExpr;
use Cyonima\Compiler\Ast\VariableExpr;
use Cyonima\Compiler\Ast\WhileStmt;
use Cyonima\Compiler\CallableType;
use Cyonima\Compiler\CompilerException;
use Cyonima\Compiler\Semantic\Analysis;

/**
 * Abaissement de l’AST vers une IR linéaire à trois adresses.
 *
 * L’IR reste indépendante du backend C : elle peut recevoir d’autres cibles
 * (LLVM, interpréteur, bytecode) sans modifier le frontend.
 */
final class IrBuilder
{
    private int $temporary = 0;
    private int $label = 0;

    /** @var list<string> */
    private array $breakLabels = [];

    /** @var list<string> */
    private array $continueLabels = [];

    /** @var list<string> */
    private array $exceptionLabels = [];

    /** @var list<IrClosure> */
    private array $closures = [];

    private int $closureCounter = 0;

    private ?string $currentClass = null;

    /** @var array<string, true> */
    private array $currentByRefCaptures = [];

    /** @var list<Block> */
    private array $finallyReturnStack = [];

    /** @var list<Block> */
    private array $finallyThrowStack = [];

    public function __construct(private readonly Analysis $analysis)
    {
    }

    public function build(Program $program): IrProgram
    {
        $functions = [];

        foreach ($program->functions as $function) {
            $info = $this->analysis->functions[$function->name]
                ?? throw new CompilerException("fonction absente de l’analyse : {$function->name}");

            $params = [];
            $paramNames = [];

            foreach ($function->params as $param) {
                $params[] = new IrParam($param->name, $param->type, $param->byRef);
                $paramNames[$param->name] = true;
            }

            $variables = array_diff_key($info->variables, $paramNames);
            $ir = new IrFunction(
                $function->name,
                $params,
                $function->returnType,
                $variables,
            );
            $exceptionLabel = $this->newLabel();
            $normalEnd = $this->newLabel();
            $this->breakLabels = [];
            $this->continueLabels = [];
            $this->exceptionLabels = [$exceptionLabel];
            $this->lowerStatements($function->body->statements, $ir);
            $this->assertByRefNotCaptured($ir);
            $this->exceptionLabels = [];
            $ir->instructions[] = new JumpInstruction($normalEnd);
            $ir->instructions[] = new LabelInstruction($exceptionLabel);
            $ir->instructions[] = new ReturnInstruction(
                $this->defaultOperand($function->returnType),
            );
            $ir->instructions[] = new LabelInstruction($normalEnd);
            $ir->instructions[] = new ReturnInstruction(
                $this->defaultOperand($function->returnType),
            );
            $functions[] = $ir;
        }

        $methods = [];

        foreach ($program->classes as $classDeclaration) {
            $classInfo = $this->analysis->classes[$classDeclaration->name]
                ?? throw new CompilerException(
                    "classe absente de l’analyse : {$classDeclaration->name}",
                );

            foreach ($classInfo->methodDeclarations as $method) {
                if ($method->isAbstract || $method->body === null) {
                    continue;
                }

                $info = $classInfo->methods[$method->name]
                    ?? throw new CompilerException(
                        "méthode absente de l’analyse : {$classDeclaration->name}::{$method->name}",
                    );
                $params = $method->isStatic
                    ? []
                    : [new IrParam('this', $classDeclaration->name)];
                $paramNames = $method->isStatic ? [] : ['this' => true];

                foreach ($method->params as $param) {
                    $params[] = new IrParam($param->name, $param->type, $param->byRef);
                    $paramNames[$param->name] = true;
                }

                $variables = array_diff_key($info->variables, $paramNames);
                $ir = new IrFunction(
                    $classDeclaration->name . '__' . $method->name,
                    $params,
                    $method->returnType,
                    $variables,
                );
                $exceptionLabel = $this->newLabel();
                $normalEnd = $this->newLabel();
                $this->breakLabels = [];
                $this->continueLabels = [];
                $this->exceptionLabels = [$exceptionLabel];
                $this->currentClass = $classDeclaration->name;

                if ($method->name === '__construct') {
                    foreach ($method->params as $param) {
                        if (!$param->isPromoted()) {
                            continue;
                        }

                        $ir->instructions[] = new PropertySetInstruction(
                            new VariableOperand('this', $classDeclaration->name),
                            $param->name,
                            new VariableOperand($param->name, $param->type),
                        );
                    }
                }

                $this->lowerStatements($method->body->statements, $ir);
                $this->assertByRefNotCaptured($ir);
                $this->currentClass = null;
                $this->exceptionLabels = [];
                $ir->instructions[] = new JumpInstruction($normalEnd);
                $ir->instructions[] = new LabelInstruction($exceptionLabel);
                $ir->instructions[] = new ReturnInstruction(
                    $this->defaultOperand($method->returnType),
                );
                $ir->instructions[] = new LabelInstruction($normalEnd);
                $ir->instructions[] = new ReturnInstruction(
                    $this->defaultOperand($method->returnType),
                );
                $methods[] = new IrMethod(
                    $classDeclaration->name,
                    $method->name,
                    $ir,
                );
            }
        }

        foreach ($this->analysis->enums as $enumName => $enum) {
            foreach ($enum['methods'] as $methodName => $info) {
                $method = $enum['declarations'][$methodName] ?? null;

                if ($method === null || $method->body === null) {
                    continue;
                }

                $params = $method->isStatic ? [] : [new IrParam('this', $enumName)];
                $paramNames = $method->isStatic ? [] : ['this' => true];

                foreach ($method->params as $param) {
                    $params[] = new IrParam($param->name, $param->type, $param->byRef);
                    $paramNames[$param->name] = true;
                }

                $variables = array_diff_key($info->variables, $paramNames);
                $ir = new IrFunction(
                    $enumName . '__' . $methodName,
                    $params,
                    $method->returnType,
                    $variables,
                );
                $exceptionLabel = $this->newLabel();
                $normalEnd = $this->newLabel();
                $this->breakLabels = [];
                $this->continueLabels = [];
                $this->exceptionLabels = [$exceptionLabel];
                $this->lowerStatements($method->body->statements, $ir);
                $this->assertByRefNotCaptured($ir);
                $this->exceptionLabels = [];
                $ir->instructions[] = new JumpInstruction($normalEnd);
                $ir->instructions[] = new LabelInstruction($exceptionLabel);
                $ir->instructions[] = new ReturnInstruction(
                    $this->defaultOperand($method->returnType),
                );
                $ir->instructions[] = new LabelInstruction($normalEnd);
                $ir->instructions[] = new ReturnInstruction(
                    $this->defaultOperand($method->returnType),
                );
                $methods[] = new IrMethod($enumName, $methodName, $ir);
            }
        }

        $main = new IrFunction('__main', [], 'int', $this->analysis->mainVariables);
        $exceptionLabel = $this->newLabel();
        $normalEnd = $this->newLabel();
        $this->breakLabels = [];
        $this->continueLabels = [];
        $this->exceptionLabels = [$exceptionLabel];
        $this->lowerStatements($program->statements, $main);
        $this->exceptionLabels = [];
        $main->instructions[] = new JumpInstruction($normalEnd);
        $main->instructions[] = new LabelInstruction($exceptionLabel);
        $main->instructions[] = new UncaughtExceptionInstruction();
        $main->instructions[] = new LabelInstruction($normalEnd);

        return new IrProgram($functions, $methods, $this->closures, $main);
    }

    /**
     * Une référence capturée par une closure serait copiée dans une cellule :
     * les écritures ne remonteraient pas vers l’appelant.
     */
    private function assertByRefNotCaptured(IrFunction $function): void
    {
        foreach ($function->params as $param) {
            if ($param->byRef && isset($function->boxedVariables[$param->name])) {
                throw new CompilerException(
                    "le paramètre par référence \${$param->name} ne peut pas être capturé par référence dans une closure",
                );
            }
        }
    }

    /** @param list<Stmt> $statements */
    private function lowerStatements(array $statements, IrFunction $function): void
    {
        foreach ($statements as $statement) {
            $this->lowerStatement($statement, $function);
        }
    }

    private function lowerStatement(Stmt $statement, IrFunction $function): void
    {
        if ($statement instanceof Block) {
            $this->lowerStatements($statement->statements, $function);
            return;
        }

        if ($statement instanceof IncludeStmt) {
            return;
        }

        if ($statement instanceof EchoStmt) {
            foreach ($statement->expressions as $expression) {
                $function->instructions[] = new EchoInstruction(
                    $this->lowerExpr($expression, $function),
                );
            }
            return;
        }

        if ($statement instanceof ReturnStmt) {
            if ($this->finallyReturnStack !== []) {
                $this->lowerFinallyBlocks($this->finallyReturnStack, $function);
            }

            $function->instructions[] = new ReturnInstruction(
                $statement->value === null ? null : $this->lowerExpr($statement->value, $function),
            );
            return;
        }

        if ($statement instanceof IfStmt) {
            $condition = $this->lowerExpr($statement->condition, $function);

            if ($statement->else === null) {
                $end = $this->newLabel();
                $function->instructions[] = new JumpIfFalseInstruction($condition, $end);
                $this->lowerStatement($statement->then, $function);
                $function->instructions[] = new LabelInstruction($end);
                return;
            }

            $elseLabel = $this->newLabel();
            $endLabel = $this->newLabel();
            $function->instructions[] = new JumpIfFalseInstruction($condition, $elseLabel);
            $this->lowerStatement($statement->then, $function);
            $function->instructions[] = new JumpInstruction($endLabel);
            $function->instructions[] = new LabelInstruction($elseLabel);
            $this->lowerStatement($statement->else, $function);
            $function->instructions[] = new LabelInstruction($endLabel);
            return;
        }

        if ($statement instanceof WhileStmt) {
            $start = $this->newLabel();
            $end = $this->newLabel();
            $function->instructions[] = new LabelInstruction($start);
            $condition = $this->lowerExpr($statement->condition, $function);
            $function->instructions[] = new JumpIfFalseInstruction($condition, $end);
            $this->breakLabels[] = $end;
            $this->continueLabels[] = $start;
            $this->lowerStatement($statement->body, $function);
            array_pop($this->continueLabels);
            array_pop($this->breakLabels);
            $function->instructions[] = new GcInstruction();
            $function->instructions[] = new JumpInstruction($start);
            $function->instructions[] = new LabelInstruction($end);
            return;
        }

        if ($statement instanceof ForStmt) {
            if ($statement->init !== null) {
                $this->lowerExpr($statement->init, $function);
            }

            $start = $this->newLabel();
            $continue = $this->newLabel();
            $end = $this->newLabel();
            $function->instructions[] = new LabelInstruction($start);

            if ($statement->condition !== null) {
                $condition = $this->lowerExpr($statement->condition, $function);
                $function->instructions[] = new JumpIfFalseInstruction($condition, $end);
            }

            $this->breakLabels[] = $end;
            $this->continueLabels[] = $continue;
            $this->lowerStatement($statement->body, $function);
            array_pop($this->continueLabels);
            array_pop($this->breakLabels);
            $function->instructions[] = new LabelInstruction($continue);

            if ($statement->step !== null) {
                $this->lowerExpr($statement->step, $function);
            }

            $function->instructions[] = new GcInstruction();
            $function->instructions[] = new JumpInstruction($start);
            $function->instructions[] = new LabelInstruction($end);
            return;
        }

        if ($statement instanceof ForeachStmt) {
            if ($statement->iteratorClass !== null) {
                $iteratorClass = $statement->iteratorClass;
                $iterator = $this->lowerExpr($statement->iterable, $function);

                if ($statement->aggregateClass !== null) {
                    $aggregate = $iterator;
                    $iterator = $this->newTemporary($iteratorClass, $function);
                    $function->instructions[] = new MethodCallInstruction(
                        $statement->aggregateClass,
                        'getIterator',
                        $aggregate,
                        [],
                        $iterator,
                    );
                    $this->appendExceptionCheck($function);
                }

                $function->instructions[] = new MethodCallInstruction(
                    $iteratorClass,
                    'rewind',
                    $iterator,
                    [],
                    null,
                );
                $this->appendExceptionCheck($function);

                $start = $this->newLabel();
                $end = $this->newLabel();
                $function->instructions[] = new LabelInstruction($start);
                $valid = $this->newTemporary('bool', $function);
                $function->instructions[] = new MethodCallInstruction(
                    $iteratorClass,
                    'valid',
                    $iterator,
                    [],
                    $valid,
                );
                $this->appendExceptionCheck($function);
                $function->instructions[] = new JumpIfFalseInstruction($valid, $end);

                $valueType = (string) $statement->valueType;
                $value = $this->newTemporary($valueType, $function);
                $function->instructions[] = new MethodCallInstruction(
                    $iteratorClass,
                    'current',
                    $iterator,
                    [],
                    $value,
                );
                $this->appendExceptionCheck($function);

                if ($statement->keyName !== null) {
                    $keyType = (string) ($statement->keyType ?? 'int');
                    $key = $this->newTemporary($keyType, $function);
                    $function->instructions[] = new MethodCallInstruction(
                        $iteratorClass,
                        'key',
                        $iterator,
                        [],
                        $key,
                    );
                    $this->appendExceptionCheck($function);
                    $function->instructions[] = new AssignInstruction(
                        new VariableOperand($statement->keyName, $keyType),
                        $key,
                    );
                }

                $function->instructions[] = new AssignInstruction(
                    new VariableOperand($statement->valueName, $valueType),
                    $value,
                );

                $this->breakLabels[] = $end;
                $continue = $this->newLabel();
                $this->continueLabels[] = $continue;
                $this->lowerStatement($statement->body, $function);
                array_pop($this->continueLabels);
                array_pop($this->breakLabels);
                $function->instructions[] = new LabelInstruction($continue);
                $function->instructions[] = new MethodCallInstruction(
                    $iteratorClass,
                    'next',
                    $iterator,
                    [],
                    null,
                );
                $this->appendExceptionCheck($function);
                $function->instructions[] = new GcInstruction();
                $function->instructions[] = new JumpInstruction($start);
                $function->instructions[] = new LabelInstruction($end);

                return;
            }

            $array = $this->lowerExpr($statement->iterable, $function);
            $length = $this->newTemporary('int', $function);
            $function->instructions[] = new CallInstruction('count', [$array], $length);
            $index = $this->newTemporary('int', $function);
            $function->instructions[] = new AssignInstruction(
                $index,
                new ConstantOperand('int', 0),
            );

            $start = $this->newLabel();
            $end = $this->newLabel();
            $function->instructions[] = new LabelInstruction($start);
            $condition = $this->newTemporary('bool', $function);
            $function->instructions[] = new BinaryInstruction('<', $index, $length, $condition);
            $function->instructions[] = new JumpIfFalseInstruction($condition, $end);

            $iterableType = (string) $statement->iterable->type;

            if ($this->isMapType($iterableType)) {
                $mapValueType = $this->mapValueType($iterableType)
                    ?? throw new CompilerException(
                        "ligne {$statement->line} : type de valeur foreach inconnu",
                    );
                $key = $this->newTemporary(
                    (string) ($statement->keyType ?? 'string'),
                    $function,
                );
                $function->instructions[] = new MapKeyInstruction($array, $index, $key);
                $value = $this->newTemporary($mapValueType, $function);
                $function->instructions[] = new MapValueInstruction(
                    $array,
                    $index,
                    $value,
                    $mapValueType,
                );

                if ($statement->keyName !== null) {
                    $function->instructions[] = new AssignInstruction(
                        new VariableOperand(
                            $statement->keyName,
                            $statement->keyType ?? 'string',
                        ),
                        $key,
                    );
                }

                $function->instructions[] = new AssignInstruction(
                    new VariableOperand(
                        $statement->valueName,
                        $statement->valueType ?? $mapValueType,
                    ),
                    $value,
                );
            } else {
                $arrayElementType = $this->arrayElementType($iterableType)
                    ?? throw new CompilerException(
                        "ligne {$statement->line} : type d’élément foreach inconnu",
                    );
                $value = $this->newTemporary($arrayElementType, $function);
                $function->instructions[] = new IndexInstruction(
                    $array,
                    $index,
                    $value,
                    $arrayElementType,
                );

                if ($statement->keyName !== null) {
                    $function->instructions[] = new AssignInstruction(
                        new VariableOperand(
                            $statement->keyName,
                            $statement->keyType ?? 'int',
                        ),
                        $index,
                    );
                }

                $function->instructions[] = new AssignInstruction(
                    new VariableOperand(
                        $statement->valueName,
                        $statement->valueType ?? $arrayElementType,
                    ),
                    $value,
                );
            }

            $this->breakLabels[] = $end;
            $continue = $this->newLabel();
            $this->continueLabels[] = $continue;
            $this->lowerStatement($statement->body, $function);
            array_pop($this->continueLabels);
            array_pop($this->breakLabels);
            $function->instructions[] = new LabelInstruction($continue);
            $function->instructions[] = new BinaryInstruction(
                '+',
                $index,
                new ConstantOperand('int', 1),
                $index,
            );
            $function->instructions[] = new GcInstruction();
            $function->instructions[] = new JumpInstruction($start);
            $function->instructions[] = new LabelInstruction($end);
            return;
        }

        if ($statement instanceof ExpressionStmt) {
            $this->lowerExpr($statement->expression, $function);
            return;
        }

        if ($statement instanceof SwitchStmt) {
            $subject = $this->lowerExpr($statement->subject, $function);
            $end = $this->newLabel();
            $labels = [];

            foreach ($statement->cases as $index => $case) {
                $labels[$index] = $this->newLabel();
            }

            $defaultLabel = null;

            foreach ($statement->cases as $index => $case) {
                if ($case->condition === null) {
                    $defaultLabel = $labels[$index];
                    continue;
                }

                $condition = $this->lowerExpr($case->condition, $function);
                $match = $this->newTemporary('bool', $function);
                $function->instructions[] = new BinaryInstruction(
                    '==',
                    $subject,
                    $condition,
                    $match,
                );
                $function->instructions[] = new JumpIfTrueInstruction(
                    $match,
                    $labels[$index],
                );
            }

            $function->instructions[] = new JumpInstruction($defaultLabel ?? $end);
            $this->breakLabels[] = $end;

            foreach ($statement->cases as $index => $case) {
                $function->instructions[] = new LabelInstruction($labels[$index]);
                $this->lowerStatements($case->statements, $function);
            }

            array_pop($this->breakLabels);
            $function->instructions[] = new LabelInstruction($end);
            return;
        }

        if ($statement instanceof BreakStmt) {
            if ($this->breakLabels === []) {
                throw new CompilerException(
                    "ligne {$statement->line} : break hors boucle ou switch",
                );
            }

            if ($this->finallyReturnStack !== []) {
                throw new CompilerException(
                    "ligne {$statement->line} : break dans try/finally non supporté",
                );
            }

            $function->instructions[] = new JumpInstruction(
                $this->breakLabels[count($this->breakLabels) - 1],
            );
            return;
        }

        if ($statement instanceof ContinueStmt) {
            if ($this->continueLabels === []) {
                throw new CompilerException(
                    "ligne {$statement->line} : continue hors boucle",
                );
            }

            if ($this->finallyReturnStack !== []) {
                throw new CompilerException(
                    "ligne {$statement->line} : continue dans try/finally non supporté",
                );
            }

            $function->instructions[] = new JumpInstruction(
                $this->continueLabels[count($this->continueLabels) - 1],
            );
            return;
        }

        if ($statement instanceof ThrowStmt) {
            $value = $this->lowerExpr($statement->value, $function);

            if ($this->finallyThrowStack !== []) {
                $this->lowerFinallyBlocks($this->finallyThrowStack, $function);
            }

            if ($statement->throwType === null || $statement->throwType === 'string') {
                $function->instructions[] = new ThrowInstruction($value);
            } else {
                $message = $this->newTemporary('string', $function);
                $function->instructions[] = new PropertyGetInstruction(
                    $value,
                    'message',
                    $message,
                );
                $function->instructions[] = new ThrowObjectInstruction($value, $message);
            }

            $handler = $this->exceptionLabels[count($this->exceptionLabels) - 1]
                ?? throw new CompilerException(
                    "ligne {$statement->line} : aucun gestionnaire d’exception",
                );
            $function->instructions[] = new JumpInstruction($handler);
            return;
        }

        if ($statement instanceof TryStmt) {
            $this->lowerTry($statement, $function);
            return;
        }

        throw new CompilerException(
            "ligne {$statement->line} : instruction non supportée par l’IR",
        );
    }

    /** @param list<Block> $blocks */
    private function lowerFinallyBlocks(array $blocks, IrFunction $function): void
    {
        $savedReturn = $this->finallyReturnStack;
        $savedThrow = $this->finallyThrowStack;
        $this->finallyReturnStack = [];
        $this->finallyThrowStack = [];

        foreach (array_reverse($blocks) as $block) {
            $this->lowerStatements($block->statements, $function);
        }

        $this->finallyReturnStack = $savedReturn;
        $this->finallyThrowStack = $savedThrow;
    }

    private function lowerTry(TryStmt $statement, IrFunction $function): void
    {
        $outer = $this->exceptionLabels[count($this->exceptionLabels) - 1]
            ?? throw new CompilerException(
                "ligne {$statement->line} : aucun gestionnaire d’exception englobant",
            );
        $hasCatches = $statement->catches !== [];
        $hasFinally = $statement->finally !== null;
        $endLabel = $this->newLabel();
        $finallyLabel = $hasFinally ? $this->newLabel() : $endLabel;
        $catchLabel = $hasCatches ? $this->newLabel() : null;
        $exceptionFinallyLabel = ($hasFinally && !$hasCatches)
            ? $this->newLabel()
            : null;
        $handler = $hasCatches ? $catchLabel : ($exceptionFinallyLabel ?? $outer);

        $this->exceptionLabels[] = $handler;

        if ($hasFinally) {
            $this->finallyReturnStack[] = $statement->finally;
        }

        $this->lowerStatement($statement->body, $function);

        if ($hasFinally) {
            array_pop($this->finallyReturnStack);
        }

        array_pop($this->exceptionLabels);
        $function->instructions[] = new JumpInstruction($finallyLabel);

        if ($hasCatches) {
            $function->instructions[] = new LabelInstruction((string) $catchLabel);
            $bodyLabels = [];

            foreach ($statement->catches as $index => $_catch) {
                $bodyLabels[$index] = $this->newLabel();
            }

            $noMatchLabel = $this->newLabel();

            foreach ($statement->catches as $index => $catch) {
                foreach ($catch->types as $type) {
                    $match = $this->newTemporary('bool', $function);

                    if ($type === 'string') {
                        $function->instructions[] = new ExceptionMatchInstruction(null, $match);
                    } else {
                        $catchClass = $this->analysis->classes[$type]
                            ?? throw new CompilerException(
                                "ligne {$catch->line} : classe de catch absente : {$type}",
                            );
                        $function->instructions[] = new ExceptionMatchInstruction(
                            $catchClass->name,
                            $match,
                            $catchClass->isInterface,
                            $catchClass->interfaceId,
                        );
                    }

                    $function->instructions[] = new JumpIfTrueInstruction(
                        $match,
                        $bodyLabels[$index],
                    );
                }
            }

            $function->instructions[] = new JumpInstruction($noMatchLabel);
            $commonType = $statement->catches[0]->type === 'string'
                ? 'string'
                : 'Throwable';

            foreach ($statement->catches as $index => $catch) {
                $function->instructions[] = new LabelInstruction($bodyLabels[$index]);
                $captureType = $catch->type === 'string' ? 'string' : 'Throwable';
                $capture = $this->newTemporary($captureType, $function);

                if ($catch->type === 'string') {
                    $function->instructions[] = new CaptureExceptionInstruction($capture);
                } else {
                    $function->instructions[] = new CaptureExceptionObjectInstruction(
                        $capture,
                    );
                }

                $function->instructions[] = new AssignInstruction(
                    new VariableOperand($catch->variable, $commonType),
                    $capture,
                );

                if ($hasFinally) {
                    $this->finallyReturnStack[] = $statement->finally;
                    $this->finallyThrowStack[] = $statement->finally;
                }

                $this->lowerStatement($catch->body, $function);

                if ($hasFinally) {
                    array_pop($this->finallyReturnStack);
                    array_pop($this->finallyThrowStack);
                }

                $function->instructions[] = new JumpInstruction($finallyLabel);
            }

            $function->instructions[] = new LabelInstruction($noMatchLabel);

            if ($hasFinally) {
                $function->instructions[] = new SuspendExceptionInstruction();
                $this->lowerStatement($statement->finally, $function);
                $this->appendExceptionCheck($function);
                $function->instructions[] = new ResumeExceptionInstruction();
            }

            $function->instructions[] = new JumpInstruction($outer);
        } elseif ($exceptionFinallyLabel !== null) {
            $function->instructions[] = new LabelInstruction($exceptionFinallyLabel);
            $function->instructions[] = new SuspendExceptionInstruction();
            $this->lowerStatement($statement->finally, $function);
            $this->appendExceptionCheck($function);
            $function->instructions[] = new ResumeExceptionInstruction();
            $function->instructions[] = new JumpInstruction($outer);
        }

        if ($hasFinally) {
            $function->instructions[] = new LabelInstruction($finallyLabel);
            $this->lowerStatement($statement->finally, $function);
            $this->appendExceptionCheck($function);
        }

        $function->instructions[] = new LabelInstruction($endLabel);
    }

    private function lowerExpr(Expr $expression, IrFunction $function): Operand
    {
        if ($expression instanceof Literal) {
            return new ConstantOperand($expression->literalType, $expression->value);
        }

        if ($expression instanceof ConstantExpr) {
            return new ConstantOperand(
                (string) $expression->constantType,
                $expression->constantValue,
            );
        }

        if ($expression instanceof ClassConstantExpr) {
            return new ConstantOperand(
                (string) $expression->constantType,
                $expression->constantValue,
            );
        }

        if ($expression instanceof ClosureExpr) {
            $id = $this->closureCounter++;
            $signature = $this->callableSignature((string) $expression->type);
            $params = [];
            $paramNames = [];

            foreach ($expression->params as $param) {
                $params[] = new IrParam($param->name, $param->type, $param->byRef);
                $paramNames[$param->name] = true;
            }

            $captureNames = [];

            foreach ($expression->captureTypes as $name => $_type) {
                $captureNames[$name] = true;
            }

            $variables = array_diff_key(
                $expression->variables,
                $paramNames,
                $captureNames,
            );
            $ir = new IrFunction(
                'closure_' . $id,
                $params,
                $signature['return'],
                $variables,
            );
            $savedBreakLabels = $this->breakLabels;
            $savedContinueLabels = $this->continueLabels;
            $savedExceptionLabels = $this->exceptionLabels;
            $savedByRefCaptures = $this->currentByRefCaptures;
            $exceptionLabel = $this->newLabel();
            $normalEnd = $this->newLabel();
            $this->breakLabels = [];
            $this->continueLabels = [];
            $this->exceptionLabels = [$exceptionLabel];
            $this->currentByRefCaptures = $expression->captureByRef;

            if ($expression->arrow) {
                if ($expression->expression === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : corps de arrow function manquant",
                    );
                }

                $body = $this->lowerExpr($expression->expression, $ir);
                $ir->instructions[] = new ReturnInstruction(
                    $body->type === 'void' ? null : $body,
                );
            } elseif ($expression->body !== null) {
                $this->lowerStatements($expression->body->statements, $ir);
            } else {
                throw new CompilerException(
                    "ligne {$expression->line} : corps de closure manquant",
                );
            }

            $this->exceptionLabels = [];
            $ir->instructions[] = new JumpInstruction($normalEnd);
            $ir->instructions[] = new LabelInstruction($exceptionLabel);
            $ir->instructions[] = new ReturnInstruction(
                $this->defaultOperand($signature['return']),
            );
            $ir->instructions[] = new LabelInstruction($normalEnd);
            $ir->instructions[] = new ReturnInstruction(
                $this->defaultOperand($signature['return']),
            );
            $this->breakLabels = $savedBreakLabels;
            $this->continueLabels = $savedContinueLabels;
            $this->exceptionLabels = $savedExceptionLabels;
            $this->currentByRefCaptures = $savedByRefCaptures;
            $closure = new IrClosure(
                $id,
                $params,
                $expression->captureTypes,
                $expression->captureByRef,
                $signature['return'],
                $ir,
            );
            $this->closures[] = $closure;
            $captures = [];

            foreach ($expression->captureTypes as $name => $type) {
                if (isset($expression->captureByRef[$name])) {
                    if (!isset($this->currentByRefCaptures[$name])) {
                        $function->boxedVariables[$name] = true;
                    }

                    $captures[] = new CellOperand($name, $type);
                    continue;
                }

                $variable = new VariableExpr($name, $expression->line);
                $variable->type = $type;
                $captures[] = $this->lowerExpr($variable, $function);
            }

            $result = $this->newTemporary((string) $expression->type, $function);
            $function->instructions[] = new ClosureCreateInstruction(
                $closure,
                $captures,
                $result,
            );

            return $result;
        }

        if ($expression instanceof CallableCallExpr) {
            $closure = $this->lowerExpr($expression->callee, $function);
            $signature = $this->callableSignature(
                $this->unwrapNullableType((string) $expression->callee->type),
            );
            $arguments = array_map(
                fn (Expr $argument): Operand => $this->lowerExpr($argument, $function),
                $expression->arguments,
            );

            if ($signature['return'] === 'void') {
                $function->instructions[] = new ClosureCallInstruction(
                    $closure,
                    $arguments,
                    $signature['params'],
                    'void',
                    null,
                );
                $this->appendExceptionCheck($function);

                return new ConstantOperand('void', null);
            }

            $result = $this->newTemporary($signature['return'], $function);
            $function->instructions[] = new ClosureCallInstruction(
                $closure,
                $arguments,
                $signature['params'],
                $signature['return'],
                $result,
            );
            $this->appendExceptionCheck($function);

            return $result;
        }

        if ($expression instanceof ParentCallExpr) {
            $target = $expression->targetClass
                ?? throw new CompilerException(
                    "ligne {$expression->line} : cible parent:: inconnue",
                );
            $methodInfo = $this->analysis->classes[$target]->methods[$expression->method]
                ?? throw new CompilerException(
                    "méthode parente absente : {$target}::{$expression->method}",
                );
            $object = new VariableOperand('this', $this->currentClass ?? $target);
            $arguments = array_map(
                fn (Expr $argument): Operand => $this->lowerExpr($argument, $function),
                $expression->arguments,
            );
            $parameterTypes = array_values($methodInfo->params);

            if ($methodInfo->returnType === 'void' || $methodInfo->returnType === 'never') {
                $function->instructions[] = new ParentCallInstruction(
                    $target,
                    $expression->method,
                    $object,
                    $arguments,
                    $parameterTypes,
                    'void',
                    null,
                    $methodInfo->isStatic,
                );
                $this->appendExceptionCheck($function);

                return new ConstantOperand('void', null);
            }

            $result = $this->newTemporary($methodInfo->returnType, $function);
            $function->instructions[] = new ParentCallInstruction(
                $target,
                $expression->method,
                $object,
                $arguments,
                $parameterTypes,
                $methodInfo->returnType,
                $result,
                $methodInfo->isStatic,
            );
            $this->appendExceptionCheck($function);

            return $result;
        }

        if ($expression instanceof NewExpr) {
            $arguments = array_map(
                fn (Expr $argument): Operand => $this->lowerExpr($argument, $function),
                $expression->arguments,
            );
            $result = $this->newTemporary((string) $expression->type, $function);
            $function->instructions[] = new NewInstruction(
                $expression->className,
                $arguments,
                $result,
            );
            $this->appendExceptionCheck($function);

            return $result;
        }

        if ($expression instanceof PropertyAccessExpr) {
            $enumType = $this->unwrapNullableType((string) $expression->object->type);

            if (isset($this->analysis->enums[$enumType])) {
                $object = $this->lowerExpr($expression->object, $function);

                if ($this->isNullableType((string) $expression->object->type)) {
                    $unwrapped = $this->newTemporary($enumType, $function);
                    $function->instructions[] = new UnwrapNullableInstruction(
                        $object,
                        $unwrapped,
                    );
                    $object = $unwrapped;
                }

                if ($expression->property === 'name') {
                    $result = $this->newTemporary('string', $function);
                    $function->instructions[] = new EnumNameInstruction(
                        $enumType,
                        $object,
                        $result,
                    );

                    return $result;
                }

                if ($expression->property === 'value') {
                    $result = $this->newTemporary((string) $expression->type, $function);
                    $function->instructions[] = new EnumValueInstruction(
                        $enumType,
                        $object,
                        $result,
                    );

                    return $result;
                }
            }

            $type = (string) $expression->type;

            if ($expression->nullsafe || $expression->nullsafeChain) {
                $object = $this->lowerExpr($expression->object, $function);
                $result = $this->newTemporary($type, $function);
                $end = $this->newLabel();
                $function->instructions[] = new AssignInstruction(
                    $result,
                    new ConstantOperand($type, null),
                );
                $function->instructions[] = new JumpIfNullInstruction($object, $end);
                $function->instructions[] = new PropertyGetInstruction(
                    $object,
                    $expression->property,
                    $result,
                );
                $function->instructions[] = new LabelInstruction($end);

                return $result;
            }

            $nullable = $this->isNullableType((string) $expression->object->type);
            $object = $this->lowerExpr($expression->object, $function);
            $result = $this->newTemporary($type, $function);
            $function->instructions[] = new PropertyGetInstruction(
                $object,
                $expression->property,
                $result,
            );

            if ($nullable) {
                $this->appendExceptionCheck($function);
            }

            return $result;
        }

        if ($expression instanceof PropertyAssignExpr) {
            $nullable = $this->isNullableType((string) $expression->object->type);
            $object = $this->lowerExpr($expression->object, $function);
            $value = $this->lowerExpr($expression->value, $function);
            $function->instructions[] = new PropertySetInstruction(
                $object,
                $expression->property,
                $value,
            );

            if ($nullable) {
                $this->appendExceptionCheck($function);
            }

            return $value;
        }

        if ($expression instanceof StaticPropertyExpr) {
            $owner = $expression->ownerClass
                ?? throw new CompilerException(
                    "ligne {$expression->line} : propriétaire statique inconnu",
                );
            $class = $this->analysis->classes[$owner]
                ?? throw new CompilerException(
                    "classe absente de l’analyse : {$owner}",
                );
            $propertyType = $class->staticProperties[$expression->property]
                ?? throw new CompilerException(
                    "propriété statique absente : {$owner}::\${$expression->property}",
                );
            $result = $this->newTemporary($propertyType, $function);
            $function->instructions[] = new StaticPropertyGetInstruction(
                $owner,
                $expression->property,
                $propertyType,
                $result,
            );

            return $result;
        }

        if ($expression instanceof StaticPropertyAssignExpr) {
            $owner = $expression->ownerClass
                ?? throw new CompilerException(
                    "ligne {$expression->line} : propriétaire statique inconnu",
                );
            $class = $this->analysis->classes[$owner]
                ?? throw new CompilerException(
                    "classe absente de l’analyse : {$owner}",
                );
            $propertyType = $class->staticProperties[$expression->property]
                ?? throw new CompilerException(
                    "propriété statique absente : {$owner}::\${$expression->property}",
                );
            $value = $this->lowerExpr($expression->value, $function);
            $function->instructions[] = new StaticPropertySetInstruction(
                $owner,
                $expression->property,
                $propertyType,
                $value,
            );

            return $value;
        }

        if ($expression instanceof StaticCallExpr) {
            $enumOwner = $expression->resolvedClass;

            if ($enumOwner === null && isset($this->analysis->enums[$expression->className])) {
                $enumOwner = $expression->className;
            }

            if ($enumOwner !== null && isset($this->analysis->enums[$enumOwner])) {
                $enum = $this->analysis->enums[$enumOwner];
                $method = $enum['methods'][$expression->method] ?? null;

                if ($method !== null && $method->isStatic) {
                    $arguments = array_map(
                        fn (Expr $argument): Operand => $this->lowerExpr($argument, $function),
                        $expression->arguments,
                    );
                    $parameterTypes = array_values($method->params);
                    $name = $enumOwner . '__' . $expression->method;

                    if ($method->returnType === 'void' || $method->returnType === 'never') {
                        $function->instructions[] = new CallInstruction(
                            $name,
                            $arguments,
                            null,
                            $parameterTypes,
                        );
                        $this->appendExceptionCheck($function);

                        return new ConstantOperand('void', null);
                    }

                    $result = $this->newTemporary($method->returnType, $function);
                    $function->instructions[] = new CallInstruction(
                        $name,
                        $arguments,
                        $result,
                        $parameterTypes,
                    );
                    $this->appendExceptionCheck($function);

                    return $result;
                }

                $value = $this->lowerExpr($expression->arguments[0], $function);
                $result = $this->newTemporary((string) $expression->type, $function);
                $function->instructions[] = new EnumFromInstruction(
                    $enumOwner,
                    $value,
                    $result,
                    $expression->method === 'tryFrom',
                );

                if ($expression->method !== 'tryFrom') {
                    $this->appendExceptionCheck($function);
                }

                return $result;
            }

            $owner = $expression->resolvedClass
                ?? throw new CompilerException(
                    "ligne {$expression->line} : cible statique inconnue",
                );
            $methodInfo = $this->analysis->classes[$owner]->methods[$expression->method]
                ?? throw new CompilerException(
                    "méthode statique absente : {$owner}::{$expression->method}",
                );
            $arguments = array_map(
                fn (Expr $argument): Operand => $this->lowerExpr($argument, $function),
                $expression->arguments,
            );
            $parameterTypes = array_values($methodInfo->params);

            if ($methodInfo->returnType === 'void' || $methodInfo->returnType === 'never') {
                $function->instructions[] = new StaticCallInstruction(
                    $owner,
                    $expression->method,
                    $arguments,
                    $parameterTypes,
                    'void',
                    null,
                );
                $this->appendExceptionCheck($function);

                return new ConstantOperand('void', null);
            }

            $result = $this->newTemporary($methodInfo->returnType, $function);
            $function->instructions[] = new StaticCallInstruction(
                $owner,
                $expression->method,
                $arguments,
                $parameterTypes,
                $methodInfo->returnType,
                $result,
            );
            $this->appendExceptionCheck($function);

            return $result;
        }

        if ($expression instanceof MethodCallExpr) {
            $enumType = $this->unwrapNullableType((string) $expression->object->type);

            if (isset($this->analysis->enums[$enumType])
                && $expression->resolvedClass === $enumType) {
                $enum = $this->analysis->enums[$enumType];
                $method = $enum['methods'][$expression->method]
                    ?? throw new CompilerException(
                        "méthode d’enum absente : {$enumType}::{$expression->method}",
                    );
                $object = $this->lowerExpr($expression->object, $function);

                if ($this->isNullableType((string) $expression->object->type)) {
                    $unwrapped = $this->newTemporary($enumType, $function);
                    $function->instructions[] = new UnwrapNullableInstruction(
                        $object,
                        $unwrapped,
                    );
                    $object = $unwrapped;
                }

                $arguments = [$object];

                foreach ($expression->arguments as $argument) {
                    $arguments[] = $this->lowerExpr($argument, $function);
                }

                $parameterTypes = [$enumType, ...array_values($method->params)];
                $name = $enumType . '__' . $expression->method;

                if ($method->returnType === 'void' || $method->returnType === 'never') {
                    $function->instructions[] = new CallInstruction(
                        $name,
                        $arguments,
                        null,
                        $parameterTypes,
                    );
                    $this->appendExceptionCheck($function);

                    return new ConstantOperand('void', null);
                }

                $result = $this->newTemporary($method->returnType, $function);
                $function->instructions[] = new CallInstruction(
                    $name,
                    $arguments,
                    $result,
                    $parameterTypes,
                );
                $this->appendExceptionCheck($function);

                return $result;
            }

            if ($expression->nullsafe || $expression->nullsafeChain) {
                $object = $this->lowerExpr($expression->object, $function);
                $type = (string) $expression->type;
                $end = $this->newLabel();
                $result = null;

                if ($type === 'void' || $type === 'never') {
                    $function->instructions[] = new JumpIfNullInstruction($object, $end);
                } else {
                    $result = $this->newTemporary($type, $function);
                    $function->instructions[] = new AssignInstruction(
                        $result,
                        new ConstantOperand($type, null),
                    );
                    $function->instructions[] = new JumpIfNullInstruction($object, $end);
                }

                $arguments = array_map(
                    fn (Expr $argument): Operand => $this->lowerExpr($argument, $function),
                    $expression->arguments,
                );
                $className = $this->unwrapNullableType((string) $expression->object->type);

                if ($type === 'void' || $type === 'never') {
                    $function->instructions[] = new MethodCallInstruction(
                        $className,
                        $expression->method,
                        $object,
                        $arguments,
                        null,
                    );
                    $this->appendExceptionCheck($function);
                    $function->instructions[] = new LabelInstruction($end);

                    return new ConstantOperand('void', null);
                }

                $function->instructions[] = new MethodCallInstruction(
                    $className,
                    $expression->method,
                    $object,
                    $arguments,
                    $result,
                );
                $this->appendExceptionCheck($function);
                $function->instructions[] = new LabelInstruction($end);

                return $result;
            }

            $object = $this->lowerExpr($expression->object, $function);
            $arguments = array_map(
                fn (Expr $argument): Operand => $this->lowerExpr($argument, $function),
                $expression->arguments,
            );
            $className = $this->unwrapNullableType((string) $expression->object->type);

            if ($expression->type === 'void' || $expression->type === 'never') {
                $function->instructions[] = new MethodCallInstruction(
                    $className,
                    $expression->method,
                    $object,
                    $arguments,
                    null,
                );
                $this->appendExceptionCheck($function);

                return new ConstantOperand('void', null);
            }

            $result = $this->newTemporary((string) $expression->type, $function);
            $function->instructions[] = new MethodCallInstruction(
                $className,
                $expression->method,
                $object,
                $arguments,
                $result,
            );
            $this->appendExceptionCheck($function);

            return $result;
        }
        if ($expression instanceof MatchExpr) {
            $subject = $this->lowerExpr($expression->subject, $function);
            $result = $this->newTemporary((string) $expression->type, $function);
            $end = $this->newLabel();
            $labels = [];

            foreach ($expression->arms as $index => $arm) {
                $labels[$index] = $this->newLabel();
            }

            $defaultLabel = null;

            foreach ($expression->arms as $index => $arm) {
                if ($arm->conditions === []) {
                    $defaultLabel = $labels[$index];
                    continue;
                }

                foreach ($arm->conditions as $condition) {
                    $conditionValue = $this->lowerExpr($condition, $function);
                    $match = $this->newTemporary('bool', $function);
                    $function->instructions[] = new BinaryInstruction(
                        '===',
                        $subject,
                        $conditionValue,
                        $match,
                    );
                    $function->instructions[] = new JumpIfTrueInstruction(
                        $match,
                        $labels[$index],
                    );
                }
            }

            if ($defaultLabel === null) {
                $missing = $this->newLabel();
                $function->instructions[] = new JumpInstruction($missing);
                $function->instructions[] = new LabelInstruction($missing);
                $message = new ConstantOperand(
                    'string',
                    'match sans valeur correspondante',
                );
                $function->instructions[] = new ThrowInstruction($message);
                $handler = $this->exceptionLabels[count($this->exceptionLabels) - 1]
                    ?? throw new CompilerException(
                        "ligne {$expression->line} : aucun gestionnaire d’exception",
                    );
                $function->instructions[] = new JumpInstruction($handler);
            } else {
                $function->instructions[] = new JumpInstruction($defaultLabel);
            }

            foreach ($expression->arms as $index => $arm) {
                $function->instructions[] = new LabelInstruction($labels[$index]);
                $body = $this->lowerExpr($arm->body, $function);
                $function->instructions[] = new AssignInstruction($result, $body);
                $function->instructions[] = new JumpInstruction($end);
            }

            $function->instructions[] = new LabelInstruction($end);

            return $result;
        }

        if ($expression instanceof VariableExpr) {
            return $this->variableReadOperand(
                $expression->name,
                (string) $expression->type,
                $function,
            );
        }

        if ($expression instanceof UpdateExpr) {
            $type = (string) $expression->target->type;
            $old = $this->newTemporary($type, $function);
            $read = $this->lowerLValueRead($expression->target, $function);
            $function->instructions[] = new AssignInstruction($old, $read);
            $one = new ConstantOperand(
                $type === 'float' ? 'float' : 'int',
                $type === 'float' ? 1.0 : 1,
            );
            $updated = $this->newTemporary($type, $function);
            $function->instructions[] = new BinaryInstruction(
                $expression->operator === '++' ? '+' : '-',
                $old,
                $one,
                $updated,
            );
            $this->lowerLValueWrite($expression->target, $updated, $function);

            return $expression->prefix ? $updated : $old;
        }

        if ($expression instanceof CompoundAssignExpr) {
            $left = $this->lowerLValueRead($expression->target, $function);
            $right = $this->lowerExpr($expression->value, $function);
            $result = $this->newTemporary((string) $expression->type, $function);
            $function->instructions[] = new BinaryInstruction(
                $expression->operator,
                $left,
                $right,
                $result,
            );
            $this->lowerLValueWrite($expression->target, $result, $function);

            return $result;
        }

        if ($expression instanceof AssignExpr) {
            $declared = $this->variableType($function, $expression->name);

            if ($declared !== null
                && $declared !== 'array'
                && $expression->value instanceof ArrayExpr
                && $expression->value->type === 'array') {
                $expression->value->type = $declared;
            }

            $value = $this->lowerExpr($expression->value, $function);
            $target = new VariableOperand(
                $expression->name,
                $declared ?? $expression->type ?? $value->type,
            );
            $function->instructions[] = new AssignInstruction($target, $value);

            return $target;
        }

        if ($expression instanceof ArrayExpr) {
            $type = (string) $expression->type;
            $result = $this->newTemporary($type, $function);

            if ($this->isMapType($type)) {
                $valueType = $this->mapValueType($type);

                if ($valueType === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : type de valeur associative inconnu",
                    );
                }

                $entries = [];

                foreach ($expression->elements as $item) {
                    if ($item->key === null) {
                        throw new CompilerException(
                            "ligne {$item->line} : clé associative manquante",
                        );
                    }

                    $entries[] = [
                        $this->lowerExpr($item->key, $function),
                        $this->lowerExpr($item->value, $function),
                    ];
                }

                $function->instructions[] = new MapInstruction($valueType, $entries, $result);

                return $result;
            }

            $elementType = $this->arrayElementType($type);
            $elements = [];

            foreach ($expression->elements as $item) {
                $elements[] = $this->lowerExpr($item->value, $function);
            }

            $function->instructions[] = new ArrayInstruction($elementType, $elements, $result);

            return $result;
        }

        if ($expression instanceof IndexExpr) {
            $array = $this->lowerExpr($expression->array, $function);
            $index = $expression->index === null
                ? throw new CompilerException(
                    "ligne {$expression->line} : index manquant en lecture",
                )
                : $this->lowerExpr($expression->index, $function);
            $result = $this->newTemporary((string) $expression->type, $function);
            $arrayType = (string) $expression->array->type;

            if ($this->isMapType($arrayType)) {
                $function->instructions[] = new MapIndexInstruction(
                    $array,
                    $index,
                    $result,
                    (string) $expression->type,
                );
            } else {
                $function->instructions[] = new IndexInstruction(
                    $array,
                    $index,
                    $result,
                    (string) $expression->type,
                );
            }

            $this->appendExceptionCheck($function);

            return $result;
        }

        if ($expression instanceof AppendExpr) {
            $array = $this->lowerExpr($expression->array, $function);
            $value = $this->lowerExpr($expression->value, $function);
            $function->instructions[] = new AppendInstruction(
                $array,
                $value,
                (string) $expression->type,
            );

            return $value;
        }

        if ($expression instanceof IndexAssignExpr) {
            $array = $this->lowerExpr($expression->array, $function);
            $index = $this->lowerExpr($expression->index, $function);
            $value = $this->lowerExpr($expression->value, $function);
            $arrayType = (string) $expression->array->type;

            if ($this->isMapType($arrayType)) {
                $function->instructions[] = new SetMapIndexInstruction(
                    $array,
                    $index,
                    $value,
                    (string) $expression->type,
                );
            } else {
                $function->instructions[] = new SetIndexInstruction(
                    $array,
                    $index,
                    $value,
                    (string) $expression->type,
                );
            }

            $this->appendExceptionCheck($function);

            return $value;
        }

        if ($expression instanceof CloneExpr) {
            $className = (string) $expression->type;
            $class = $this->analysis->classes[$className]
                ?? throw new CompilerException(
                    "ligne {$expression->line} : classe inconnue : {$className}",
                );
            $value = $this->lowerExpr($expression->value, $function);
            $result = $this->newTemporary($class->name, $function);
            $function->instructions[] = new CloneInstruction(
                $value,
                $class->name,
                $result,
            );

            if (isset($class->methods['__clone'])) {
                $owner = $class->methodOwners['__clone'] ?? $class->name;
                $function->instructions[] = new MethodCallInstruction(
                    $owner,
                    '__clone',
                    $result,
                    [],
                    null,
                );
            }

            return $result;
        }

        if ($expression instanceof InstanceofExpr) {
            if ($expression->constantResult !== null) {
                return new ConstantOperand('bool', $expression->constantResult);
            }

            $target = $expression->resolvedClass
                ?? throw new CompilerException(
                    "ligne {$expression->line} : classe instanceof non résolue",
                );
            $class = $this->analysis->classes[$target]
                ?? throw new CompilerException(
                    "ligne {$expression->line} : classe inconnue : {$target}",
                );
            $value = $this->lowerExpr($expression->value, $function);
            $result = $this->newTemporary('bool', $function);
            $function->instructions[] = new InstanceofInstruction(
                $value,
                $class->name,
                $class->isInterface,
                $class->interfaceId,
                $result,
            );

            return $result;
        }

        if ($expression instanceof DestructureAssignExpr) {
            $value = $this->lowerExpr($expression->value, $function);
            $valueType = (string) $expression->value->type;
            $map = $this->isMapType($valueType);
            $element = $map
                ? (string) $this->mapValueType($valueType)
                : (string) $this->arrayElementType($valueType);
            $position = 0;

            foreach ($expression->entries as $entry) {
                $variable = $entry['variable'];

                if ($variable === null) {
                    if (!$map) {
                        $position++;
                    }

                    continue;
                }

                $keyOperand = $map
                    ? $this->lowerExpr(
                        $entry['key'] ?? throw new CompilerException(
                            "ligne {$expression->line} : clé de destructuration absente",
                        ),
                        $function,
                    )
                    : new ConstantOperand('int', $position);

                if (!$map) {
                    $position++;
                }

                $target = new VariableOperand($variable->name, (string) $variable->type);
                $hasDefault = $entry['default'] !== null;

                if (!$hasDefault && !$this->isNullableType($element)) {
                    $item = $this->newTemporary($element, $function);
                    $this->emitDestructureRead(
                        $value,
                        $keyOperand,
                        $item,
                        $element,
                        $map,
                        $function,
                    );
                    $function->instructions[] = new AssignInstruction($target, $item);
                    continue;
                }

                $missing = $this->newLabel();
                $end = $this->newLabel();
                $present = $this->newTemporary('bool', $function);
                $function->instructions[] = new HasIndexInstruction(
                    $value,
                    $keyOperand,
                    $present,
                    $map,
                );
                $function->instructions[] = new JumpIfFalseInstruction($present, $missing);
                $item = $this->newTemporary($element, $function);
                $this->emitDestructureRead(
                    $value,
                    $keyOperand,
                    $item,
                    $element,
                    $map,
                    $function,
                );
                $function->instructions[] = new AssignInstruction($target, $item);
                $function->instructions[] = new JumpInstruction($end);
                $function->instructions[] = new LabelInstruction($missing);
                $fallback = $hasDefault
                    ? $this->lowerExpr($entry['default'], $function)
                    : new ConstantOperand($element, null);
                $function->instructions[] = new AssignInstruction($target, $fallback);
                $function->instructions[] = new LabelInstruction($end);
            }

            return $value;
        }

        if ($expression instanceof CoalesceAssignExpr) {
            if ($expression->target instanceof IndexExpr) {
                return $this->lowerCoalesceIndexAssign($expression, $function);
            }

            $target = $expression->target;
            $targetType = (string) $target->type;
            $state = [];
            $read = $this->lowerCoalesceRead($target, $function, $state);

            if (!$this->isNullableType($targetType)) {
                $result = $this->newTemporary((string) $expression->type, $function);
                $function->instructions[] = new AssignInstruction($result, $read);

                return $result;
            }

            $result = $this->newTemporary((string) $expression->type, $function);
            $assign = $this->newLabel();
            $end = $this->newLabel();
            $function->instructions[] = new JumpIfNullInstruction($read, $assign);
            $function->instructions[] = new UnwrapNullableInstruction($read, $result);
            $function->instructions[] = new JumpInstruction($end);
            $function->instructions[] = new LabelInstruction($assign);
            $value = $this->lowerExpr($expression->value, $function);
            $this->lowerCoalesceWrite($target, $value, $state, $function);
            $function->instructions[] = new AssignInstruction($result, $value);
            $function->instructions[] = new LabelInstruction($end);

            return $result;
        }

        if ($expression instanceof TernaryExpr) {
            $condition = $this->lowerExpr($expression->condition, $function);
            $result = $this->newTemporary((string) $expression->type, $function);
            $elseLabel = $this->newLabel();
            $end = $this->newLabel();
            $function->instructions[] = new JumpIfFalseInstruction($condition, $elseLabel);
            $then = $expression->then === null
                ? $condition
                : $this->lowerExpr($expression->then, $function);
            $function->instructions[] = new AssignInstruction($result, $then);
            $function->instructions[] = new JumpInstruction($end);
            $function->instructions[] = new LabelInstruction($elseLabel);
            $otherwise = $this->lowerExpr($expression->otherwise, $function);
            $function->instructions[] = new AssignInstruction($result, $otherwise);
            $function->instructions[] = new LabelInstruction($end);

            return $result;
        }

        if ($expression instanceof NullCoalesceExpr) {
            if ($expression->left instanceof IndexExpr
                && $expression->left->index !== null) {
                return $this->lowerIndexCoalesce($expression, $function);
            }

            $resultType = (string) $expression->type;

            if ($expression->left->type === 'null') {
                return $this->lowerExpr($expression->right, $function);
            }

            $left = $this->lowerExpr($expression->left, $function);

            if (!$this->isNullableType((string) $expression->left->type)) {
                return $left;
            }

            $result = $this->newTemporary($resultType, $function);
            $fallback = $this->newLabel();
            $end = $this->newLabel();
            $function->instructions[] = new JumpIfNullInstruction($left, $fallback);
            $function->instructions[] = new UnwrapNullableInstruction($left, $result);
            $function->instructions[] = new JumpInstruction($end);
            $function->instructions[] = new LabelInstruction($fallback);
            $right = $this->lowerExpr($expression->right, $function);
            $function->instructions[] = new AssignInstruction($result, $right);
            $function->instructions[] = new LabelInstruction($end);

            return $result;
        }

        if ($expression instanceof BinaryExpr) {
            $left = $this->lowerExpr($expression->left, $function);
            $right = $this->lowerExpr($expression->right, $function);
            $result = $this->newTemporary((string) $expression->type, $function);
            $function->instructions[] = new BinaryInstruction(
                $expression->operator,
                $left,
                $right,
                $result,
            );

            return $result;
        }

        if ($expression instanceof UnaryExpr) {
            $operand = $this->lowerExpr($expression->operand, $function);
            $result = $this->newTemporary((string) $expression->type, $function);
            $function->instructions[] = new UnaryInstruction(
                $expression->operator,
                $operand,
                $result,
            );

            return $result;
        }

        if ($expression instanceof CallExpr) {
            if ($expression->name === 'isset') {
                $result = null;

                foreach ($expression->arguments as $argument) {
                    if (!$argument instanceof IndexExpr || $argument->index === null) {
                        throw new CompilerException(
                            "ligne {$expression->line} : isset attend \$tableau[\$clé]",
                        );
                    }

                    $collection = $this->lowerExpr($argument->array, $function);
                    $key = $this->lowerExpr($argument->index, $function);
                    $present = $this->newTemporary('bool', $function);
                    $function->instructions[] = new HasIndexInstruction(
                        $collection,
                        $key,
                        $present,
                        $this->isMapType((string) $argument->array->type),
                    );

                    if ($result === null) {
                        $result = $present;
                        continue;
                    }

                    $combined = $this->newTemporary('bool', $function);
                    $function->instructions[] = new BinaryInstruction(
                        '&&',
                        $result,
                        $present,
                        $combined,
                    );
                    $result = $combined;
                }

                if ($result === null) {
                    throw new CompilerException(
                        "ligne {$expression->line} : isset sans argument",
                    );
                }

                return $result;
            }

            if ($expression->name === 'count'
                && count($expression->arguments) === 1
                && $this->isCountableType((string) $expression->arguments[0]->type)) {
                $object = $this->lowerExpr($expression->arguments[0], $function);
                $className = $this->unwrapNullableType(
                    (string) $expression->arguments[0]->type,
                );
                $result = $this->newTemporary('int', $function);
                $function->instructions[] = new MethodCallInstruction(
                    $className,
                    'count',
                    $object,
                    [],
                    $result,
                );
                $this->appendExceptionCheck($function);

                return $result;
            }

            $callName = $expression->resolvedName ?? $expression->name;
            $arguments = array_map(
                fn (Expr $argument): Operand => $this->lowerExpr($argument, $function),
                $expression->arguments,
            );
            $functionInfo = $this->analysis->functions[$callName] ?? null;
            $parameterTypes = $functionInfo === null
                ? null
                : array_values($functionInfo->params);
            $parameterByRef = [];

            if ($functionInfo !== null) {
                foreach (array_keys($functionInfo->params) as $paramName) {
                    $parameterByRef[] = isset($functionInfo->byRefParams[$paramName]);
                }
            }

            if ($expression->type === 'void' || $expression->type === 'never') {
                $function->instructions[] = new CallInstruction(
                    $callName,
                    $arguments,
                    null,
                    $parameterTypes,
                    $parameterByRef,
                );
                $this->appendExceptionCheck($function);

                return new ConstantOperand('void', null);
            }

            $result = $this->newTemporary((string) $expression->type, $function);
            $function->instructions[] = new CallInstruction(
                $callName,
                $arguments,
                $result,
                $parameterTypes,
                $parameterByRef,
            );
            $this->appendExceptionCheck($function);

            return $result;
        }

        throw new CompilerException(
            "ligne {$expression->line} : expression non supportée par l’IR",
        );
    }

    private function newTemporary(string $type, IrFunction $function): TemporaryOperand
    {
        $id = $this->temporary++;
        $temporary = new TemporaryOperand($id, $type);
        $function->temporaries[$id] = $type;

        return $temporary;
    }

    private function appendExceptionCheck(IrFunction $function): void
    {
        $handler = $this->exceptionLabels[count($this->exceptionLabels) - 1] ?? null;

        if ($handler !== null) {
            $function->instructions[] = new ExceptionCheckInstruction($handler);
        }
    }

    private function emitDestructureRead(
        Operand $value,
        Operand $key,
        TemporaryOperand $result,
        string $type,
        bool $map,
        IrFunction $function,
    ): void {
        if ($map) {
            $function->instructions[] = new MapIndexInstruction(
                $value,
                $key,
                $result,
                $type,
            );
        } else {
            $function->instructions[] = new IndexInstruction(
                $value,
                $key,
                $result,
                $type,
            );
        }

        $this->appendExceptionCheck($function);
    }

    private function lowerCoalesceIndexAssign(
        CoalesceAssignExpr $expression,
        IrFunction $function,
    ): Operand {
        $target = $expression->target;

        if (!$target instanceof IndexExpr || $target->index === null) {
            throw new CompilerException(
                "ligne {$expression->line} : index manquant dans ??=",
            );
        }

        $array = $this->lowerExpr($target->array, $function);
        $index = $this->lowerExpr($target->index, $function);
        $map = $this->isMapType((string) $target->array->type);
        $type = (string) $target->type;
        $result = $this->newTemporary((string) $expression->type, $function);
        $assign = $this->newLabel();
        $end = $this->newLabel();
        $present = $this->newTemporary('bool', $function);
        $function->instructions[] = new HasIndexInstruction(
            $array,
            $index,
            $present,
            $map,
        );
        $function->instructions[] = new JumpIfFalseInstruction($present, $assign);
        $read = $this->newTemporary($type, $function);

        if ($map) {
            $function->instructions[] = new MapIndexInstruction(
                $array,
                $index,
                $read,
                $type,
            );
        } else {
            $function->instructions[] = new IndexInstruction(
                $array,
                $index,
                $read,
                $type,
            );
        }

        $this->appendExceptionCheck($function);

        if ($this->isNullableType($type)) {
            $function->instructions[] = new JumpIfNullInstruction($read, $assign);
            $function->instructions[] = new UnwrapNullableInstruction($read, $result);
        } else {
            $function->instructions[] = new AssignInstruction($result, $read);
        }

        $function->instructions[] = new JumpInstruction($end);
        $function->instructions[] = new LabelInstruction($assign);
        $value = $this->lowerExpr($expression->value, $function);

        if ($map) {
            $function->instructions[] = new SetMapIndexInstruction(
                $array,
                $index,
                $value,
                $type,
            );
        } else {
            $function->instructions[] = new SetIndexInstruction(
                $array,
                $index,
                $value,
                $type,
            );
        }

        $this->appendExceptionCheck($function);
        $function->instructions[] = new AssignInstruction($result, $value);
        $function->instructions[] = new LabelInstruction($end);

        return $result;
    }

    /**
     * Lit une cible de ??= en mémorisant les opérandes de base pour l’écriture.
     *
     * @param array<string, mixed> $state
     */
    private function lowerIndexCoalesce(
        NullCoalesceExpr $expression,
        IrFunction $function,
    ): Operand {
        $left = $expression->left;

        if (!$left instanceof IndexExpr || $left->index === null) {
            throw new CompilerException(
                "ligne {$expression->line} : ?? attend un index",
            );
        }

        $collection = $this->lowerExpr($left->array, $function);
        $key = $this->lowerExpr($left->index, $function);
        $map = $this->isMapType((string) $left->array->type);
        $presentType = (string) $left->type;
        $resultType = (string) $expression->type;
        $has = $this->newTemporary('bool', $function);
        $function->instructions[] = new HasIndexInstruction(
            $collection,
            $key,
            $has,
            $map,
        );
        $result = $this->newTemporary($resultType, $function);
        $fallback = $this->newLabel();
        $end = $this->newLabel();
        $function->instructions[] = new JumpIfFalseInstruction($has, $fallback);
        $present = $this->newTemporary($presentType, $function);

        if ($map) {
            $function->instructions[] = new MapIndexInstruction(
                $collection,
                $key,
                $present,
                $presentType,
            );
        } else {
            $function->instructions[] = new IndexInstruction(
                $collection,
                $key,
                $present,
                $presentType,
            );
        }

        $nullablePresent = $this->isNullableType($presentType)
            || ($this->isUnionType($presentType)
                && in_array('null', explode('|', $presentType), true));

        if ($nullablePresent) {
            $function->instructions[] = new JumpIfNullInstruction($present, $fallback);
        }

        $value = $present;

        if ($this->isNullableType($presentType)) {
            $value = $this->newTemporary(
                $this->unwrapNullableType($presentType),
                $function,
            );
            $function->instructions[] = new UnwrapNullableInstruction($present, $value);
        }

        $function->instructions[] = new AssignInstruction($result, $value);
        $function->instructions[] = new JumpInstruction($end);
        $function->instructions[] = new LabelInstruction($fallback);
        $right = $this->lowerExpr($expression->right, $function);
        $function->instructions[] = new AssignInstruction($result, $right);
        $function->instructions[] = new LabelInstruction($end);

        return $result;
    }

    private function lowerCoalesceRead(Expr $target, IrFunction $function, array &$state): Operand
    {
        $type = (string) $target->type;

        if ($target instanceof VariableExpr) {
            $state = ['kind' => 'variable'];

            return new VariableOperand($target->name, $type);
        }

        if ($target instanceof PropertyAccessExpr) {
            $object = $this->lowerExpr($target->object, $function);
            $state = ['kind' => 'property', 'object' => $object];
            $result = $this->newTemporary($type, $function);
            $function->instructions[] = new PropertyGetInstruction(
                $object,
                $target->property,
                $result,
            );

            if ($this->isNullableType((string) $target->object->type)) {
                $this->appendExceptionCheck($function);
            }

            return $result;
        }

        if ($target instanceof IndexExpr) {
            $array = $this->lowerExpr($target->array, $function);
            $index = $this->lowerExpr(
                $target->index ?? throw new CompilerException(
                    "ligne {$target->line} : index manquant dans ??=",
                ),
                $function,
            );
            $map = $this->isMapType((string) $target->array->type);
            $state = [
                'kind' => 'index',
                'array' => $array,
                'index' => $index,
                'map' => $map,
            ];
            $result = $this->newTemporary($type, $function);

            if ($map) {
                $function->instructions[] = new MapIndexInstruction(
                    $array,
                    $index,
                    $result,
                    $type,
                );
            } else {
                $function->instructions[] = new IndexInstruction(
                    $array,
                    $index,
                    $result,
                    $type,
                );
            }

            $this->appendExceptionCheck($function);

            return $result;
        }

        if ($target instanceof StaticPropertyExpr) {
            $owner = $target->ownerClass
                ?? throw new CompilerException(
                    "ligne {$target->line} : propriétaire statique inconnu",
                );
            $state = ['kind' => 'static', 'owner' => $owner];
            $result = $this->newTemporary($type, $function);
            $function->instructions[] = new StaticPropertyGetInstruction(
                $owner,
                $target->property,
                $type,
                $result,
            );

            return $result;
        }

        throw new CompilerException(
            "ligne {$target->line} : cible de ??= non supportée",
        );
    }

    /** @param array<string, mixed> $state */
    private function lowerCoalesceWrite(
        Expr $target,
        Operand $value,
        array $state,
        IrFunction $function,
    ): void {
        $type = (string) $target->type;

        if ($target instanceof PropertyAccessExpr && isset($state['object'])) {
            $function->instructions[] = new PropertySetInstruction(
                $state['object'],
                $target->property,
                $value,
            );

            return;
        }

        if ($target instanceof IndexExpr && isset($state['array'], $state['index'])) {
            if ($state['map'] === true) {
                $function->instructions[] = new SetMapIndexInstruction(
                    $state['array'],
                    $state['index'],
                    $value,
                    $type,
                );
            } else {
                $function->instructions[] = new SetIndexInstruction(
                    $state['array'],
                    $state['index'],
                    $value,
                    $type,
                );
            }

            $this->appendExceptionCheck($function);

            return;
        }

        if ($target instanceof StaticPropertyExpr && isset($state['owner'])) {
            $function->instructions[] = new StaticPropertySetInstruction(
                $state['owner'],
                $target->property,
                $type,
                $value,
            );

            return;
        }

        if ($target instanceof VariableExpr) {
            $storage = $this->variableType($function, $target->name) ?? $type;
            $function->instructions[] = new AssignInstruction(
                new VariableOperand($target->name, $storage),
                $value,
            );

            return;
        }

        throw new CompilerException(
            "ligne {$target->line} : cible de ??= non supportée",
        );
    }

    private function lowerLValueRead(Expr $target, IrFunction $function): Operand
    {
        $type = (string) $target->type;

        if ($target instanceof VariableExpr) {
            return $this->variableReadOperand($target->name, $type, $function);
        }

        if ($target instanceof PropertyAccessExpr) {
            $object = $this->lowerExpr($target->object, $function);
            $result = $this->newTemporary($type, $function);
            $function->instructions[] = new PropertyGetInstruction(
                $object,
                $target->property,
                $result,
            );

            return $result;
        }

        if ($target instanceof IndexExpr) {
            $array = $this->lowerExpr($target->array, $function);
            $index = $this->lowerExpr(
                $target->index ?? throw new CompilerException(
                    "ligne {$target->line} : index manquant",
                ),
                $function,
            );
            $result = $this->newTemporary($type, $function);

            if ($this->isMapType((string) $target->array->type)) {
                $function->instructions[] = new MapIndexInstruction(
                    $array,
                    $index,
                    $result,
                    $type,
                );
            } else {
                $function->instructions[] = new IndexInstruction(
                    $array,
                    $index,
                    $result,
                    $type,
                );
            }

            $this->appendExceptionCheck($function);

            return $result;
        }

        if ($target instanceof StaticPropertyExpr) {
            $owner = $target->ownerClass
                ?? throw new CompilerException(
                    "ligne {$target->line} : propriétaire statique inconnu",
                );
            $result = $this->newTemporary($type, $function);
            $function->instructions[] = new StaticPropertyGetInstruction(
                $owner,
                $target->property,
                $type,
                $result,
            );

            return $result;
        }

        throw new CompilerException(
            "ligne {$target->line} : cible d’affectation combinée non supportée",
        );
    }

    private function lowerLValueWrite(Expr $target, Operand $value, IrFunction $function): void
    {
        $type = (string) $target->type;

        if ($target instanceof VariableExpr) {
            $function->instructions[] = new AssignInstruction(
                new VariableOperand($target->name, $type),
                $value,
            );

            return;
        }

        if ($target instanceof PropertyAccessExpr) {
            $function->instructions[] = new PropertySetInstruction(
                $this->lowerExpr($target->object, $function),
                $target->property,
                $value,
            );

            return;
        }

        if ($target instanceof IndexExpr) {
            $array = $this->lowerExpr($target->array, $function);
            $index = $this->lowerExpr(
                $target->index ?? throw new CompilerException(
                    "ligne {$target->line} : index manquant",
                ),
                $function,
            );

            if ($this->isMapType((string) $target->array->type)) {
                $function->instructions[] = new SetMapIndexInstruction(
                    $array,
                    $index,
                    $value,
                    $type,
                );
            } else {
                $function->instructions[] = new SetIndexInstruction(
                    $array,
                    $index,
                    $value,
                    $type,
                );
            }

            $this->appendExceptionCheck($function);

            return;
        }

        if ($target instanceof StaticPropertyExpr) {
            $owner = $target->ownerClass
                ?? throw new CompilerException(
                    "ligne {$target->line} : propriétaire statique inconnu",
                );
            $function->instructions[] = new StaticPropertySetInstruction(
                $owner,
                $target->property,
                $type,
                $value,
            );

            return;
        }

        throw new CompilerException(
            "ligne {$target->line} : cible d’affectation combinée non supportée",
        );
    }

    private function variableReadOperand(
        string $name,
        string $type,
        IrFunction $function,
    ): Operand {
        $storage = $this->variableType($function, $name);

        if ($storage !== null
            && $this->isNullableType($storage)
            && $type === $this->unwrapNullableType($storage)) {
            $result = $this->newTemporary($type, $function);
            $function->instructions[] = new UnwrapNullableInstruction(
                new VariableOperand($name, $storage),
                $result,
            );

            return $result;
        }

        if ($storage !== null
            && $this->isUnionType($storage)
            && $type !== $storage
            && !$this->isUnionType($type)) {
            if ($type === 'null') {
                return new ConstantOperand('null', null);
            }

            $result = $this->newTemporary($type, $function);
            $function->instructions[] = new UnionGetInstruction(
                new VariableOperand($name, $storage),
                $type,
                $result,
            );

            return $result;
        }

        return new VariableOperand($name, $type);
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

    private function variableType(IrFunction $function, string $name): ?string
    {
        foreach ($function->params as $param) {
            if ($param->name === $name) {
                return $param->type;
            }
        }

        return $function->variables[$name] ?? null;
    }

    private function defaultOperand(string $type): ?Operand
    {
        if ($this->isNullableType($type) || $this->isUnionType($type)) {
            return new ConstantOperand($type, null);
        }

        if (isset($this->analysis->classes[$type])
            || $this->isCallableType($type)
            || $type === 'object') {
            return new ConstantOperand($type, null);
        }

        if (isset($this->analysis->enums[$type])) {
            return new ConstantOperand($type, 0);
        }

        if ($this->isListType($type) || $this->isMapType($type)) {
            return new ConstantOperand($type, null);
        }

        return match ($type) {
            'void', 'never' => null,
            'int' => new ConstantOperand('int', 0),
            'float' => new ConstantOperand('float', 0.0),
            'bool' => new ConstantOperand('bool', false),
            'string' => new ConstantOperand('string', ''),
            default => throw new CompilerException(
                'type de retour non supporté pour le chemin d’exception : ' . $type,
            ),
        };
    }

    private function isCallableType(string $type): bool
    {
        return CallableType::is($type);
    }

    private function isNullableType(string $type): bool
    {
        return str_starts_with($type, '?');
    }

    private function isCountableType(string $type): bool
    {
        $type = $this->unwrapNullableType($type);

        if ($type === 'Countable') {
            return true;
        }

        $class = $this->analysis->classes[$type] ?? null;

        while ($class !== null) {
            if (in_array('Countable', $class->interfaces, true)) {
                return true;
            }

            $class = $class->parentName === null
                ? null
                : ($this->analysis->classes[$class->parentName] ?? null);
        }

        return false;
    }

    private function unwrapNullableType(string $type): string
    {
        return $this->isNullableType($type) ? substr($type, 1) : $type;
    }

    private function arrayElementType(string $type): ?string
    {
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

    private function isListType(string $type): bool
    {
        return $type === 'array'
            || (str_starts_with($type, 'array<')
                && !str_starts_with($type, 'array<string,')
                && !str_starts_with($type, 'array<int,'));
    }

    private function isMapType(string $type): bool
    {
        return (str_starts_with($type, 'array<string,')
                || str_starts_with($type, 'array<int,'))
            && str_ends_with($type, '>');
    }

    private function mapValueType(string $type): ?string
    {
        if (str_starts_with($type, 'array<string,') && str_ends_with($type, '>')) {
            return substr($type, 13, -1);
        }

        if (str_starts_with($type, 'array<int,') && str_ends_with($type, '>')) {
            return substr($type, 10, -1);
        }

        return null;
    }

    /** @return array{params: list<string>, return: string} */
    private function callableSignature(string $type): array
    {
        $signature = CallableType::parse($type);

        if ($signature === null) {
            throw new CompilerException('signature callable invalide : ' . $type);
        }

        return $signature;
    }

    private function newLabel(): string
    {
        return 'L' . $this->label++;
    }
}
