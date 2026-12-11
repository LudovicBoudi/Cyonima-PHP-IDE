<?php

declare(strict_types=1);

namespace Cyonima\Compiler;

use Cyonima\Compiler\Backend\C\PhpCGenerator;
use Cyonima\Compiler\Ast\IncludeStmt;
use Cyonima\Compiler\Ast\Program;
use Cyonima\Compiler\Ir\IrBuilder;
use Cyonima\Compiler\Lexer\Lexer;
use Cyonima\Compiler\Lexer\TokenType;
use Cyonima\Compiler\Native\NativeModule;
use Cyonima\Compiler\Native\NativeModuleRegistry;
use Cyonima\Compiler\Packaging\NativePackager;
use Cyonima\Compiler\Parser\Parser;
use Cyonima\Compiler\Semantic\SemanticAnalyzer;
use Cyonima\Compiler\Template\TemplateCompiler;

/**
 * Compile un fichier PHP du sous-ensemble supporté vers C11 puis ELF.
 *
 * Le pipeline est strictement séparé : lexer → parser → analyse sémantique →
 * IR → backend C. Une construction hors périmètre échoue avant toute
 * génération, avec le numéro de ligne.
 */
final class PhpCompiler
{
    /**
     * @param list<string> $moduleNames
     * @param list<string> $sourcePaths
     * @param list<string> $templatePaths
     */
    public function __construct(
        private readonly string $projectRoot,
        private readonly array $moduleNames = [],
        private readonly array $sourcePaths = [],
        private readonly array $templatePaths = [],
    ) {
    }

    /**
     * @return array{
     *     ok: bool,
     *     message: string,
     *     cPath: string,
     *     binaryPath: null|string,
     *     linkFlags: string,
     *     packagePath?: string
     * }
     */
    public function compile(
        string $sourcePath,
        ?string $output = null,
        string $emit = 'elf',
        ?string $package = null,
    ): array {
        if ($package !== null) {
            if ($package !== 'appimage' && $package !== 'flatpak') {
                throw new CompilerException('Format de packaging inconnu : ' . $package);
            }

            $emit = 'elf';
        }
        $sourcePath = realpath($sourcePath) ?: $sourcePath;

        if (!is_file($sourcePath) || !is_readable($sourcePath)) {
            throw new CompilerException('Fichier PHP introuvable : ' . $sourcePath);
        }

        $sourceFiles = $this->sourceFiles($sourcePath);
        $sourceFiles = $this->expandIncludes($sourceFiles);
        $tokens = [];
        $programs = [];

        foreach ($sourceFiles as $file) {
            $source = file_get_contents($file);

            if ($source === false) {
                throw new CompilerException('Lecture impossible : ' . $file);
            }

            $fileTokens = (new Lexer($source))->tokenize();

            try {
                $fileProgram = (new Parser($fileTokens))->parse();
            } catch (CompilerException $exception) {
                if ($file === $sourcePath) {
                    throw $exception;
                }

                throw new CompilerException(
                    $this->relativePath($file) . ' : ' . $exception->getMessage(),
                );
            }

            $tokens = array_merge($tokens, $fileTokens);
            $programs[$file] = $fileProgram;
        }

        $functions = [];
        $classes = [];
        $interfaces = [];
        $constants = [];
        $entryProgram = $programs[$sourcePath];

        foreach ($programs as $file => $fileProgram) {
            if ($file === $sourcePath) {
                continue;
            }

            if ($fileProgram->statements !== []) {
                $executable = array_filter(
                    $fileProgram->statements,
                    static fn ($statement): bool => !$statement instanceof IncludeStmt,
                );

                if ($executable !== []) {
                    throw new CompilerException(
                        $this->relativePath($file)
                        . ' : un fichier source non-entry ne peut contenir que des déclarations',
                    );
                }
            }

            $functions = array_merge($functions, $fileProgram->functions);
            $classes = array_merge($classes, $fileProgram->classes);
            $interfaces = array_merge($interfaces, $fileProgram->interfaces);

            foreach ($fileProgram->constants as $name => $constant) {
                if (isset($constants[$name]) || isset($entryProgram->constants[$name])) {
                    throw new CompilerException(
                        $this->relativePath($file)
                        . ' : constante définie deux fois : ' . $name,
                    );
                }

                $constants[$name] = $constant;
            }
        }

        $program = new Program(
            array_merge($functions, $entryProgram->functions),
            array_merge($classes, $entryProgram->classes),
            array_merge($interfaces, $entryProgram->interfaces),
            $entryProgram->statements,
            $entryProgram->line,
            array_merge($constants, $entryProgram->constants),
            $entryProgram->traits,
            $entryProgram->enums,
        );

        $templatePaths = $this->templateFiles();
        $usesTemplates = $templatePaths !== [];

        /** @var array<string, string> $templateClasses */
        $templateClasses = [];
        /** @var array<string, string> $templateOwners */
        $templateOwners = [];
        /** @var list<string> $templateQueue */
        $templateQueue = [];
        /** @var array<string, true> $compiledTemplates */
        $compiledTemplates = [];
        /** @var array<string, list<array{name: string, type: string}>> $templateParams */
        $templateParams = [];
        /** @var array<string, array{offset: int, lines: int, generated: string}> $templateSources */
        $templateSources = [];
        $templatePadding = 100000;

        $registerTemplate = function (string $path) use (
            &$templateClasses,
            &$templateOwners,
            &$templateQueue,
            &$compiledTemplates,
            &$templateParams,
        ): string {
            $path = realpath($path) ?: $path;

            if (isset($templateClasses[$path])) {
                return $templateClasses[$path];
            }

            $className = $this->templateClassName($path);

            if (isset($templateOwners[$className])
                && $templateOwners[$className] !== $path) {
                throw new CompilerException(
                    'template : classe ' . $className . ' générée deux fois ('
                    . $this->relativePath($templateOwners[$className]) . ' et '
                    . $this->relativePath($path) . ')',
                );
            }

            $source = file_get_contents($path);

            if ($source === false) {
                throw new CompilerException('Lecture impossible : ' . $path);
            }

            $templateOwners[$className] = $path;
            $templateClasses[$path] = $className;
            $templateParams[$path] = TemplateCompiler::parameterDeclarations($source);

            if (!isset($compiledTemplates[$path])) {
                $templateQueue[] = $path;
            }

            return $className;
        };

        foreach ($templatePaths as $templatePath) {
            $registerTemplate($templatePath);
        }

        for ($templateIndex = 0; $templateIndex < count($templateQueue); $templateIndex++) {
            $templatePath = $templateQueue[$templateIndex];

            if (isset($compiledTemplates[$templatePath])) {
                continue;
            }

            $compiledTemplates[$templatePath] = true;
            $className = $templateClasses[$templatePath];
            $templateSource = file_get_contents($templatePath);

            if ($templateSource === false) {
                throw new CompilerException('Lecture impossible : ' . $templatePath);
            }

            $resolver = function (string $includedPath) use (
                $registerTemplate,
                &$templateParams,
            ): array {
                $includedSource = file_get_contents($includedPath);

                if ($includedSource !== false
                    && preg_match('/<window\b/i', $includedSource) === 1) {
                    throw new CompilerException(
                        'template : un template de page ne peut pas être inclus : '
                        . $this->relativePath($includedPath),
                    );
                }

                $className = $registerTemplate($includedPath);
                $path = realpath($includedPath) ?: $includedPath;

                return [
                    'class' => $className,
                    'params' => $templateParams[$path] ?? [],
                ];
            };

            try {
                $generated = (new TemplateCompiler(
                    $className,
                    $templatePath,
                    $resolver,
                ))->compile($templateSource);

                $generatedLines = substr_count($generated, "\n") + 1;
                $offset = $templatePadding;
                $templatePadding += $generatedLines + 10;
                $templateSources[$templatePath] = [
                    'offset' => $offset,
                    'lines' => $generatedLines,
                    'generated' => $generated,
                ];

                $templateProgram = (new Parser(
                    (new Lexer(str_repeat("\n", $offset) . $generated))->tokenize(),
                ))->parse();
            } catch (CompilerException $exception) {
                $message = $exception->getMessage();

                if (!str_starts_with($message, 'template ligne ')
                    && isset($offset, $generated)) {
                    $message = $this->remapGeneratedMessage(
                        $message,
                        $generated,
                        $offset,
                    );
                }

                throw new CompilerException(
                    $this->relativePath($templatePath) . ' : ' . $message,
                );
            }

            $program = new Program(
                array_merge($templateProgram->functions, $program->functions),
                array_merge($templateProgram->classes, $program->classes),
                array_merge($templateProgram->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                array_merge($templateProgram->traits, $program->traits),
                array_merge($templateProgram->enums, $program->enums),
            );
        }

        $usesDatabase = $this->usesDatabase($tokens);
        $usesMath = $this->usesMath($tokens);
        $usesOps = $this->usesOps($tokens);
        $usesGame = $this->usesGame($tokens);
        $usesGameAudio = $this->usesGameAudio($tokens);
        $usesGamepad = $this->usesGamepad($tokens);
        $usesGame3D = $this->usesGame3D($tokens);
        $requestedModules = $this->moduleNames;

        if ($usesDatabase) {
            $requestedModules[] = 'sqlite';
            $requestedModules[] = 'fs';
        }

        if ($usesMath) {
            $requestedModules[] = 'math';
        }

        if ($usesOps) {
            $requestedModules[] = 'ops';
            $requestedModules[] = 'ssh2';
        }

        if ($usesGame) {
            $requestedModules[] = 'math';
        }

        if ($usesGameAudio) {
            $requestedModules[] = 'audio';
        }

        if ($usesGamepad) {
            $requestedModules[] = 'gamepad';
        }

        if ($usesGame3D) {
            $requestedModules[] = 'gl';
            $requestedModules[] = 'fs';
        }

        $registry = new NativeModuleRegistry();
        $modules = $registry->activeForTokens($tokens, $requestedModules);
        $nativeFunctions = $registry->functions($modules);
        $exceptions = (new Parser(
            (new Lexer(ExceptionPrelude::SOURCE))->tokenize(),
        ))->parse();
        $program = new Program(
            array_merge($exceptions->functions, $program->functions),
            array_merge($exceptions->classes, $program->classes),
            array_merge($exceptions->interfaces, $program->interfaces),
            $program->statements,
            $program->line,
            $program->constants,
            $program->traits,
            $program->enums,
        );

        if ($usesDatabase) {
            $database = (new Parser(
                (new Lexer(DatabasePrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($database->functions, $program->functions),
                array_merge($database->classes, $program->classes),
                array_merge($database->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );
        }

        if ($usesMath) {
            $finance = (new Parser(
                (new Lexer(FinancePrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($finance->functions, $program->functions),
                array_merge($finance->classes, $program->classes),
                array_merge($finance->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );

            $decimal = (new Parser(
                (new Lexer(DecimalPrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($decimal->functions, $program->functions),
                array_merge($decimal->classes, $program->classes),
                array_merge($decimal->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );

            $dates = (new Parser(
                (new Lexer(DatePrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($dates->functions, $program->functions),
                array_merge($dates->classes, $program->classes),
                array_merge($dates->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );
        }

        if ($usesOps) {
            $ops = (new Parser(
                (new Lexer(OpsPrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($ops->functions, $program->functions),
                array_merge($ops->classes, $program->classes),
                array_merge($ops->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );

            $opsUnix = (new Parser(
                (new Lexer(OpsUnixPrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($opsUnix->functions, $program->functions),
                array_merge($opsUnix->classes, $program->classes),
                array_merge($opsUnix->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );

            $opsWindows = (new Parser(
                (new Lexer(OpsWindowsPrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($opsWindows->functions, $program->functions),
                array_merge($opsWindows->classes, $program->classes),
                array_merge($opsWindows->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );
        }

        $usesConsole = $this->usesConsole($tokens);

        if ($usesConsole) {
            $console = (new Parser(
                (new Lexer(ConsolePrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($console->functions, $program->functions),
                array_merge($console->classes, $program->classes),
                array_merge($console->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );
        }

        if ($this->usesValidation($tokens)) {
            $validation = (new Parser(
                (new Lexer(ValidationPrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($validation->functions, $program->functions),
                array_merge($validation->classes, $program->classes),
                array_merge($validation->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );
        }

        if ($usesTemplates
            || $usesGame
            || $this->usesUiClasses($tokens, $usesConsole)) {
            $prelude = (new Parser((new Lexer(UiPrelude::SOURCE))->tokenize()))->parse();
            $program = new Program(
                array_merge($prelude->functions, $program->functions),
                array_merge($prelude->classes, $program->classes),
                array_merge($prelude->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );
        }

        if ($usesGame) {
            $game = (new Parser(
                (new Lexer(GamePrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($game->functions, $program->functions),
                array_merge($game->classes, $program->classes),
                array_merge($game->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );
        }

        if ($usesGameAudio) {
            $gameAudio = (new Parser(
                (new Lexer(GameAudioPrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($gameAudio->functions, $program->functions),
                array_merge($gameAudio->classes, $program->classes),
                array_merge($gameAudio->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );
        }

        if ($usesGamepad) {
            $gamepad = (new Parser(
                (new Lexer(GameGamepadPrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($gamepad->functions, $program->functions),
                array_merge($gamepad->classes, $program->classes),
                array_merge($gamepad->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );
        }

        if ($usesGame3D) {
            $game3d = (new Parser(
                (new Lexer(Game3DPrelude::SOURCE))->tokenize(),
            ))->parse();
            $program = new Program(
                array_merge($game3d->functions, $program->functions),
                array_merge($game3d->classes, $program->classes),
                array_merge($game3d->interfaces, $program->interfaces),
                $program->statements,
                $program->line,
                $program->constants,
                $program->traits,
                $program->enums,
            );
        }

        try {
            $analysis = (new SemanticAnalyzer($nativeFunctions))->analyze($program);
        } catch (CompilerException $exception) {
            $mapped = $this->remapTemplateSemanticMessage(
                $exception->getMessage(),
                $templateSources,
            );

            if ($mapped !== null) {
                throw new CompilerException($mapped);
            }

            throw $exception;
        }

        $ir = (new IrBuilder($analysis))->build($program);
        $generator = new PhpCGenerator();
        $ui = $generator->usesUi($ir);
        $cSource = $generator->generate($ir, $ui, $analysis->classes, $modules, $analysis->enums);

        $project = rtrim($this->projectRoot, '/');
        $nativeDir = $project . '/dist/native';
        $this->ensureDirectory($nativeDir);

        $slug = $this->slug(pathinfo($sourcePath, PATHINFO_FILENAME));
        $cPath = $nativeDir . '/' . $slug . '.php.c';
        $this->write($cPath, $cSource);

        if ($emit === 'c') {
            return [
                'ok' => true,
                'message' => 'Code C généré : ' . $cPath,
                'cPath' => $cPath,
                'binaryPath' => null,
                'linkFlags' => $this->nativeLinkFlags($modules, false),
            ];
        }

        if ($emit !== 'elf') {
            throw new CompilerException('Sortie inconnue : ' . $emit);
        }

        $linkFlags = $this->nativeLinkFlags($modules);

        $binaryOutput = $package !== null ? null : $output;

        if ($binaryOutput === null || $binaryOutput === '') {
            $binaryOutput = $project . '/dist/' . $slug;
        }

        $this->ensureDirectory(dirname($binaryOutput));
        $gcc = trim((string) shell_exec('command -v gcc 2>/dev/null'));

        if ($gcc === '') {
            throw new CompilerException('gcc introuvable ; utilisez --emit=c pour générer le C.');
        }

        $runtime = dirname(__DIR__, 2) . '/runtime/native';
        $gtkFlags = '';

        if ($ui) {
            $gtkFlags = trim((string) shell_exec(
                'pkg-config --cflags --libs gtk4 gdk-pixbuf-2.0 2>/dev/null',
            ));

            if ($gtkFlags === '') {
                throw new CompilerException(
                    'GTK4 de développement introuvable ; installez libgtk-4-dev ou utilisez --emit=c.',
                );
            }
        }

        $command = sprintf(
            '%s -std=c11 -O2 -o %s %s -I %s %s %s -lm 2>&1',
            escapeshellarg($gcc),
            escapeshellarg($binaryOutput),
            escapeshellarg($cPath),
            escapeshellarg($runtime),
            $gtkFlags,
            $linkFlags,
        );

        exec($command, $lines, $status);

        if ($status !== 0) {
            throw new CompilerException("Échec de la compilation C :\n" . implode("\n", $lines));
        }

        if ($package !== null) {
            $packager = new NativePackager(
                $project,
                dirname(__DIR__, 2),
            );
            $packaged = $packager->build($package, $binaryOutput, $modules, $output);

            return [
                'ok' => true,
                'message' => $packaged['message'],
                'cPath' => $cPath,
                'binaryPath' => $binaryOutput,
                'linkFlags' => $linkFlags,
                'packagePath' => $packaged['path'],
            ];
        }

        return [
            'ok' => true,
            'message' => 'Binaire natif généré : ' . $binaryOutput,
            'cPath' => $cPath,
            'binaryPath' => $binaryOutput,
            'linkFlags' => $linkFlags,
        ];
    }

    /**
     * @param array<string, NativeModule> $modules
     */
    private function nativeLinkFlags(array $modules, bool $validate = true): string
    {
        $flags = [];

        foreach ($modules as $module) {
            $pkgConfig = $module->pkgConfig();

            if ($pkgConfig === null) {
                $flags[] = $module->linkFlags();
                continue;
            }

            if ($validate) {
                exec(
                    'pkg-config --exists ' . escapeshellarg($pkgConfig) . ' 2>/dev/null',
                    $lines,
                    $status,
                );

                if ($status !== 0) {
                    throw new CompilerException(
                        'module natif indisponible : ' . $module->name()
                        . ' (pkg-config ' . $pkgConfig . ')',
                    );
                }
            }

            $moduleFlags = trim((string) shell_exec(
                'pkg-config --cflags --libs ' . escapeshellarg($pkgConfig) . ' 2>/dev/null',
            ));

            $flags[] = $moduleFlags !== '' ? $moduleFlags : $module->linkFlags();
        }

        return implode(' ', array_filter($flags));
    }

    /** @return list<string> */
    private function sourceFiles(string $entry): array
    {
        $entry = realpath($entry) ?: $entry;
        $files = [$entry => true];
        $paths = $this->sourcePaths;
        $configPath = rtrim($this->projectRoot, '/') . '/.cyonima/compiler.json';
        $composerAutoload = false;

        if (is_file($configPath)) {
            $config = json_decode((string) file_get_contents($configPath), true);
            $sources = is_array($config) && is_array($config['sources'] ?? null)
                ? $config['sources']
                : [];
            $composerAutoload = is_array($config)
                && ($config['autoload'] ?? false) === true;

            foreach ($sources as $source) {
                if (is_string($source) && trim($source) !== '') {
                    $paths[] = trim($source);
                }
            }
        }

        if ($composerAutoload) {
            foreach ($this->composerSourcePaths() as $path) {
                $paths[] = $path;
            }
        }

        foreach ($paths as $path) {
            $resolved = str_starts_with($path, '/')
                ? $path
                : rtrim($this->projectRoot, '/') . '/' . $path;

            if (is_dir($resolved)) {
                $directory = realpath($resolved) ?: $resolved;
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator(
                        $directory,
                        \FilesystemIterator::SKIP_DOTS,
                    ),
                );
                $found = [];

                foreach ($iterator as $file) {
                    if (!$file->isFile() || $file->getExtension() !== 'php') {
                        continue;
                    }

                    $pathname = $file->getPathname();
                    $parts = explode(DIRECTORY_SEPARATOR, $pathname);

                    if (array_intersect($parts, [
                        'vendor',
                        'dist',
                        'build',
                        'build-dir',
                        '.cyonima',
                        '.git',
                        'node_modules',
                    ]) !== []) {
                        continue;
                    }

                    $found[] = $pathname;
                }

                sort($found);

                foreach ($found as $file) {
                    $files[$file] = true;
                }
                continue;
            }

            if (is_file($resolved)) {
                $files[realpath($resolved) ?: $resolved] = true;
                continue;
            }

            throw new CompilerException('Source déclarée introuvable : ' . $path);
        }

        return array_keys($files);
    }

    /**
     * Résout statiquement les `require`/`include` à chemin littéral.
     *
     * @param list<string> $files
     * @return list<string>
     */
    private function expandIncludes(array $files): array
    {
        $seen = array_fill_keys($files, true);
        $queue = $files;

        while (($file = array_shift($queue)) !== null) {
            $source = @file_get_contents($file);

            if ($source === false) {
                throw new CompilerException(
                    'Lecture impossible : ' . $this->relativePath($file),
                );
            }

            $tokens = (new Lexer($source))->tokenize();
            $count = count($tokens);

            for ($index = 0; $index < $count; $index++) {
                $token = $tokens[$index];

                if ($token->type !== TokenType::RequireKeyword
                    && $token->type !== TokenType::IncludeKeyword) {
                    continue;
                }

                $next = $tokens[$index + 1] ?? null;
                $path = null;

                if ($next !== null && $next->type === TokenType::String) {
                    $path = (string) $next->literal;
                } elseif ($next !== null
                    && $next->type === TokenType::InterpolatedString
                    && is_array($next->literal)) {
                    $parts = [];

                    foreach ($next->literal as $part) {
                        if (($part['kind'] ?? null) !== 'literal') {
                            $parts = null;
                            break;
                        }

                        $parts[] = (string) $part['value'];
                    }

                    if ($parts !== null) {
                        $path = implode('', $parts);
                    }
                }

                if ($path === null) {
                    throw new CompilerException(
                        "ligne {$token->line} : include/require attend un chemin littéral dans "
                        . $this->relativePath($file),
                    );
                }

                $resolved = str_starts_with($path, '/')
                    ? $path
                    : dirname($file) . DIRECTORY_SEPARATOR . $path;
                $real = realpath($resolved);

                if ($real === false || !is_file($real)) {
                    throw new CompilerException(
                        'Fichier inclus introuvable : ' . $path
                        . ' (depuis ' . $this->relativePath($file) . ')',
                    );
                }

                if (!isset($seen[$real])) {
                    $seen[$real] = true;
                    $queue[] = $real;
                }
            }
        }

        return array_keys($seen);
    }

    /**
     * Découverte statique des sources déclarées dans composer.json.
     * Seuls les mappings PSR-4 et les entrées classmap sont lus ; le dossier
     * vendor n’est pas parcouru.
     *
     * @return list<string>
     */
    private function composerSourcePaths(): array
    {
        $composerPath = rtrim($this->projectRoot, '/') . '/composer.json';

        if (!is_file($composerPath)) {
            return [];
        }

        $raw = file_get_contents($composerPath);

        if ($raw === false) {
            throw new CompilerException('Lecture impossible : composer.json');
        }

        $data = json_decode($raw, true);

        if (!is_array($data)) {
            throw new CompilerException(
                'composer.json invalide : '
                . (json_last_error_msg() ?: 'objet attendu'),
            );
        }

        $paths = [];

        foreach (['autoload', 'autoload-dev'] as $section) {
            $autoload = $data[$section] ?? null;

            if (!is_array($autoload)) {
                continue;
            }

            $psr4 = $autoload['psr-4'] ?? null;

            if (is_array($psr4)) {
                foreach ($psr4 as $directories) {
                    foreach (is_array($directories) ? $directories : [$directories] as $directory) {
                        if (is_string($directory) && trim($directory) !== '') {
                            $paths[] = trim($directory);
                        }
                    }
                }
            }

            $classmap = $autoload['classmap'] ?? null;

            if (is_array($classmap)) {
                foreach ($classmap as $entry) {
                    if (is_string($entry) && trim($entry) !== '') {
                        $paths[] = trim($entry);
                    }
                }
            }
        }

        return $paths;
    }

    /**
     * Découvre les templates `.ui`. Les includes rencontrés sont résolus par
     * `PhpCompiler::compile()` et ajoutés à la file de compilation.
     *
     * @return list<string>
     */
    private function templateFiles(): array
    {
        $project = rtrim($this->projectRoot, '/');
        $paths = [];

        foreach (['templates', '.cyonima/templates'] as $default) {
            if (is_dir($project . '/' . $default)) {
                $paths[] = $default;
            }
        }

        $configPath = $project . '/.cyonima/compiler.json';

        if (is_file($configPath)) {
            $config = json_decode((string) file_get_contents($configPath), true);
            $templates = is_array($config) && is_array($config['templates'] ?? null)
                ? $config['templates']
                : [];

            foreach ($templates as $template) {
                if (is_string($template) && trim($template) !== '') {
                    $paths[] = trim($template);
                }
            }
        }

        foreach ($this->templatePaths as $path) {
            $paths[] = $path;
        }

        $files = [];

        foreach ($paths as $path) {
            $resolved = str_starts_with($path, '/')
                ? $path
                : $project . '/' . $path;

            if (is_dir($resolved)) {
                $directory = realpath($resolved) ?: $resolved;
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator(
                        $directory,
                        \FilesystemIterator::SKIP_DOTS,
                    ),
                );
                $found = [];

                foreach ($iterator as $file) {
                    if (!$file->isFile()
                        || strtolower($file->getExtension()) !== 'ui') {
                        continue;
                    }

                    $pathname = $file->getPathname();
                    $parts = explode(DIRECTORY_SEPARATOR, $pathname);

                    if (array_intersect($parts, [
                        'vendor',
                        'dist',
                        'build',
                        'build-dir',
                        '.git',
                        'node_modules',
                    ]) !== []) {
                        continue;
                    }

                    $found[] = $pathname;
                }

                sort($found);

                foreach ($found as $file) {
                    $files[$file] = true;
                }
                continue;
            }

            if (is_file($resolved)) {
                if (strtolower(pathinfo($resolved, PATHINFO_EXTENSION)) !== 'ui') {
                    throw new CompilerException(
                        'Template invalide (extension .ui attendue) : ' . $path,
                    );
                }

                $files[realpath($resolved) ?: $resolved] = true;
                continue;
            }

            throw new CompilerException('Template déclaré introuvable : ' . $path);
        }

        $templates = [];

        foreach (array_keys($files) as $file) {
            $templates[] = $file;
        }

        return $templates;
    }

    private function templateClassName(string $path): string
    {
        $base = pathinfo($path, PATHINFO_FILENAME);
        $parts = preg_split('/[^A-Za-z0-9]+/', $base) ?: [];
        $name = '';

        foreach ($parts as $part) {
            if ($part !== '') {
                $name .= ucfirst($part);
            }
        }

        if ($name === '') {
            throw new CompilerException(
                'template : nom de fichier invalide : ' . $path,
            );
        }

        if (ctype_digit($name[0])) {
            $name = 'Template' . $name;
        }

        return $name;
    }

    private function relativePath(string $path): string
    {
        $root = rtrim($this->projectRoot, '/') . '/';

        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }

    private function remapGeneratedMessage(
        string $message,
        string $generated,
        int $offset,
    ): string {
        if (preg_match('/ligne (\d+)/', $message, $matches) !== 1) {
            return $message;
        }

        $generatedLine = (int) $matches[1] - $offset;
        $templateLine = $this->templateLineAtGenerated($generated, $generatedLine);

        if ($templateLine === null) {
            if ($generatedLine >= 1) {
                return preg_replace(
                    '/ligne \d+/',
                    'ligne ' . $generatedLine,
                    $message,
                    1,
                ) ?? $message;
            }

            return $message;
        }

        return preg_replace(
            '/ligne \d+/',
            'template ligne ' . $templateLine,
            $message,
            1,
        ) ?? $message;
    }

    /**
     * @param array<string, array{offset: int, lines: int, generated: string}> $sources
     */
    private function remapTemplateSemanticMessage(string $message, array $sources): ?string
    {
        if (preg_match('/^ligne (\d+) : (.*)$/s', $message, $matches) !== 1) {
            return null;
        }

        $line = (int) $matches[1];

        foreach ($sources as $path => $source) {
            $local = $line - $source['offset'];

            if ($local < 1 || $local > $source['lines'] + 2) {
                continue;
            }

            $templateLine = $this->templateLineAtGenerated(
                $source['generated'],
                $local,
            );

            if ($templateLine !== null) {
                return $this->relativePath($path)
                    . ' : template ligne ' . $templateLine
                    . ' : ' . $matches[2];
            }

            return $this->relativePath($path)
                . ' : ligne ' . $local . ' : ' . $matches[2];
        }

        return null;
    }

    private function templateLineAtGenerated(string $generated, int $line): ?int
    {
        if ($line < 1) {
            return null;
        }

        $lines = explode("\n", $generated);
        $index = min($line, count($lines)) - 1;

        for (; $index >= 0; $index--) {
            if (preg_match('/^\s*\/\/ template-line (\d+)/', $lines[$index], $matches) === 1) {
                return (int) $matches[1];
            }
        }

        return null;
    }

    private function write(string $path, string $content): void
    {
        if (file_put_contents($path, $content) === false) {
            throw new CompilerException('Écriture impossible : ' . $path);
        }
    }

    /** @param list<\Cyonima\Compiler\Lexer\Token> $tokens */
    private function usesValidation(array $tokens): bool
    {
        $count = count($tokens);

        for ($index = 0; $index < $count - 2; $index++) {
            if ($tokens[$index]->type === TokenType::Identifier
                && $tokens[$index]->literal === 'Cyonima'
                && $tokens[$index + 1]->type === TokenType::Backslash
                && $tokens[$index + 2]->type === TokenType::Identifier
                && $tokens[$index + 2]->literal === 'Validation') {
                return true;
            }
        }

        return false;
    }

    /** @param list<\Cyonima\Compiler\Lexer\Token> $tokens */
    private function usesDatabase(array $tokens): bool
    {
        $count = count($tokens);

        for ($index = 0; $index < $count - 2; $index++) {
            if ($tokens[$index]->type === TokenType::Identifier
                && $tokens[$index]->literal === 'Cyonima'
                && $tokens[$index + 1]->type === TokenType::Backslash
                && $tokens[$index + 2]->type === TokenType::Identifier
                && $tokens[$index + 2]->literal === 'Database') {
                return true;
            }
        }

        return false;
    }

    /** @param list<\Cyonima\Compiler\Lexer\Token> $tokens */
    private function usesMath(array $tokens): bool
    {
        $count = count($tokens);

        for ($index = 0; $index < $count - 2; $index++) {
            if ($tokens[$index]->type === TokenType::Identifier
                && $tokens[$index]->literal === 'Cyonima'
                && $tokens[$index + 1]->type === TokenType::Backslash
                && $tokens[$index + 2]->type === TokenType::Identifier
                && $tokens[$index + 2]->literal === 'Math') {
                return true;
            }
        }

        return false;
    }

    /** @param list<\Cyonima\Compiler\Lexer\Token> $tokens */
    private function usesOps(array $tokens): bool
    {
        $count = count($tokens);

        for ($index = 0; $index < $count - 2; $index++) {
            if ($tokens[$index]->type === TokenType::Identifier
                && $tokens[$index]->literal === 'Cyonima'
                && $tokens[$index + 1]->type === TokenType::Backslash
                && $tokens[$index + 2]->type === TokenType::Identifier
                && $tokens[$index + 2]->literal === 'Ops') {
                return true;
            }
        }

        return false;
    }

    /** @param list<\Cyonima\Compiler\Lexer\Token> $tokens */
    private function usesGame(array $tokens): bool
    {
        $count = count($tokens);

        for ($index = 0; $index < $count - 2; $index++) {
            if ($tokens[$index]->type === TokenType::Identifier
                && $tokens[$index]->literal === 'Cyonima'
                && $tokens[$index + 1]->type === TokenType::Backslash
                && $tokens[$index + 2]->type === TokenType::Identifier
                && $tokens[$index + 2]->literal === 'Game') {
                return true;
            }
        }

        return false;
    }

    /** @param list<\Cyonima\Compiler\Lexer\Token> $tokens */
    private function usesGameAudio(array $tokens): bool
    {
        $count = count($tokens);

        for ($index = 0; $index < $count - 4; $index++) {
            if ($tokens[$index]->type === TokenType::Identifier
                && $tokens[$index]->literal === 'Cyonima'
                && $tokens[$index + 1]->type === TokenType::Backslash
                && $tokens[$index + 2]->type === TokenType::Identifier
                && $tokens[$index + 2]->literal === 'Game'
                && $tokens[$index + 3]->type === TokenType::Backslash
                && $tokens[$index + 4]->type === TokenType::Identifier
                && $tokens[$index + 4]->literal === 'Audio') {
                return true;
            }
        }

        return false;
    }

    /** @param list<\Cyonima\Compiler\Lexer\Token> $tokens */
    private function usesGamepad(array $tokens): bool
    {
        $count = count($tokens);

        for ($index = 0; $index < $count - 4; $index++) {
            if ($tokens[$index]->type === TokenType::Identifier
                && $tokens[$index]->literal === 'Cyonima'
                && $tokens[$index + 1]->type === TokenType::Backslash
                && $tokens[$index + 2]->type === TokenType::Identifier
                && $tokens[$index + 2]->literal === 'Game'
                && $tokens[$index + 3]->type === TokenType::Backslash
                && $tokens[$index + 4]->type === TokenType::Identifier
                && $tokens[$index + 4]->literal === 'Gamepad') {
                return true;
            }
        }

        return false;
    }

    /** @param list<\Cyonima\Compiler\Lexer\Token> $tokens */
    private function usesGame3D(array $tokens): bool
    {
        $count = count($tokens);

        for ($index = 0; $index < $count - 4; $index++) {
            if ($tokens[$index]->type === TokenType::Identifier
                && $tokens[$index]->literal === 'Cyonima'
                && $tokens[$index + 1]->type === TokenType::Backslash
                && $tokens[$index + 2]->type === TokenType::Identifier
                && $tokens[$index + 2]->literal === 'Game'
                && $tokens[$index + 3]->type === TokenType::Backslash
                && $tokens[$index + 4]->type === TokenType::Identifier
                && $tokens[$index + 4]->literal === 'Game3D') {
                return true;
            }
        }

        return false;
    }

    /** @param list<\Cyonima\Compiler\Lexer\Token> $tokens */
    private function usesConsole(array $tokens): bool
    {
        $count = count($tokens);

        for ($index = 0; $index < $count - 2; $index++) {
            if ($tokens[$index]->type === TokenType::Identifier
                && $tokens[$index]->literal === 'Cyonima'
                && $tokens[$index + 1]->type === TokenType::Backslash
                && $tokens[$index + 2]->type === TokenType::Identifier
                && $tokens[$index + 2]->literal === 'Console') {
                return true;
            }
        }

        return false;
    }

    /** @param list<\Cyonima\Compiler\Lexer\Token> $tokens */
    private function usesUiClasses(array $tokens, bool $console = false): bool
    {
        $classes = [
            'Application',
            'Widget',
            'Window',
            'Box',
            'Label',
            'Button',
            'Entry',
            'CheckButton',
            'ProgressBar',
            'Separator',
            'Popover',
            'MenuButton',
            'Menu',
            'MenuBar',
            'Image',
            'ScrolledWindow',
            'StringList',
            'ObjectList',
            'DropDown',
            'ListBox',
            'ListView',
            'Binding',
        ];
        $count = count($tokens);

        for ($index = 0; $index < $count - 1; $index++) {
            if ($tokens[$index]->type !== TokenType::NewKeyword) {
                continue;
            }

            $next = $index + 1;

            if ($tokens[$next]->type === TokenType::Backslash) {
                $next++;
            }

            if (isset($tokens[$next])
                && $tokens[$next]->type === TokenType::Identifier
                && in_array($tokens[$next]->literal, $classes, true)) {
                if ($console && $tokens[$next]->literal === 'Application') {
                    continue;
                }

                return true;
            }
        }

        for ($index = 0; $index < $count - 1; $index++) {
            if ($tokens[$index]->type === TokenType::Identifier
                && $tokens[$index]->literal === 'Binding'
                && $tokens[$index + 1]->type === TokenType::DoubleColon) {
                return true;
            }
        }

        return false;
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new CompilerException('Dossier impossible à créer : ' . $directory);
        }
    }

    private function slug(string $name): string
    {
        $slug = preg_replace('/[^A-Za-z0-9_-]+/', '-', $name) ?? '';
        $slug = trim($slug, '-');

        return $slug === '' ? 'program' : $slug;
    }
}
