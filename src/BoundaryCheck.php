<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use SchoolOs\ModuleApi\Module;

/**
 * What a module package may use, checked on the syntax tree of its PHP files (its PSR-4 directories, views included):
 *
 * - a class, interface, trait or enum only of its own namespaces, of the module API (`SchoolOs\ModuleApi\`), of the PSR
 *   interfaces (`Psr\`) or of PHP itself (a global name PHP defines); every other name is a breach, a host class above
 *   all, however it is written (imported, qualified, in a type, an `instanceof`, a `catch`, a `::class`);
 * - a function only of PHP itself or of its own namespaces;
 * - in SQL (a string starting with SELECT, INSERT, UPDATE, DELETE, REPLACE or WITH), only the tables of its manifest
 *   after FROM, JOIN, INTO and UPDATE. The SQL check reads the string literals: a table name built at runtime is not
 *   seen, and it is a review matter.
 *
 * Names are checked as written, by the names; nothing is loaded except the module class (for its manifest's tables).
 * It is a rule check for honest code, not a sandbox.
 */
final class BoundaryCheck
{

    /**
     * The breaches in a package directory, one line each (`file:line: …`). The module class must be autoloadable.
     *
     * @return list<string>
     */
    public static function package(string $directory): array
    {
        $composer = json_decode((string) @file_get_contents($directory.'/composer.json'), true);
        if (!is_array($composer)) {
            return ["$directory: no readable composer.json"];
        }
        $autoload = is_array($composer['autoload'] ?? null) ? $composer['autoload'] : [];
        $psr4 = is_array($autoload['psr-4'] ?? null) ? $autoload['psr-4'] : [];
        $namespaces = [];
        $directories = [];
        foreach ($psr4 as $namespace => $paths) {
            foreach (is_array($paths) ? $paths : [$paths] as $path) {
                if (is_string($path)) {
                    $namespaces[] = (string) $namespace;
                    $directories[] = rtrim($directory.'/'.$path, '/');
                }
            }
        }
        $extra = is_array($composer['extra'] ?? null) ? $composer['extra'] : [];
        $manifest = is_array($extra['school-os-module'] ?? null) ? $extra['school-os-module'] : [];
        $class = $manifest['module'] ?? null;
        if (!is_string($class) || !is_subclass_of($class, Module::class)) {
            return ["$directory: extra.school-os-module.module names no loadable ".Module::class];
        }
        $tables = (new $class())->manifest()->tables;
        $problems = [];
        foreach (array_unique($directories) as $source) {
            foreach (self::phpFiles($source) as $file) {
                foreach (self::file($file, array_values(array_unique($namespaces)), $tables) as $problem) {
                    $problems[] = substr($file, strlen($directory) + 1).$problem;
                }
            }
        }
        return $problems;
    }

    /**
     * The breaches of one file, each `:line: …`.
     *
     * @param list<string> $namespaces the module's own namespace prefixes
     * @param list<string> $tables its manifest's tables
     * @return list<string>
     */
    public static function file(string $file, array $namespaces, array $tables): array
    {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        try {
            $ast = $parser->parse((string) file_get_contents($file)) ?? [];
        } catch (\PhpParser\Error $e) {
            return [':'.$e->getStartLine().': not valid PHP: '.$e->getRawMessage()];
        }
        $visitor = new class ($namespaces, $tables) extends NodeVisitorAbstract {
            /** @var list<string> */
            public array $problems = [];

            /**
             * @param list<string> $namespaces
             * @param list<string> $tables
             */
            public function __construct(private readonly array $namespaces, private readonly array $tables)
            {
            }

            public function enterNode(Node $node): null
            {
                $line = $node->getStartLine();
                if ($node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name) {
                    $this->function($node->name, $line);
                    return null;
                }
                if ($node instanceof Node\Name && !$this->isFunctionOrConstantName($node)) {
                    $this->class($node, $line);
                }
                if ($node instanceof Node\Scalar\String_) {
                    $this->sql($node->value, $line);
                }
                return null;
            }

            private function isFunctionOrConstantName(Node\Name $name): bool
            {
                $parent = $name->getAttribute('parent');
                // an import is checked where the name is used; a namespace's own name is no reference
                return $parent instanceof Node\Expr\FuncCall || $parent instanceof Node\Expr\ConstFetch
                    || $parent instanceof Node\Stmt\Namespace_ || $parent instanceof Node\UseItem || $parent instanceof Node\Stmt\GroupUse;
            }

            private function class(Node\Name $name, int $line): void
            {
                $resolved = $name->toString();
                if (in_array(strtolower($resolved), ['self', 'static', 'parent'], true) || $this->own($resolved)) {
                    return;
                }
                foreach (BoundaryCheckRules::allowedPrefixes() as $prefix) {
                    if (str_starts_with($resolved, $prefix)) {
                        return;
                    }
                }
                if (!str_contains($resolved, '\\') && BoundaryCheckRules::isPhpClass($resolved)) {
                    return;
                }
                $this->problems[] = ":$line: uses $resolved (only the module API, Psr\\, PHP and its own namespaces)";
            }

            private function function(Node\Name $name, int $line): void
            {
                $namespaced = $name->getAttribute('namespacedName');
                $global = $name->toString();
                if ($namespaced instanceof Node\Name && $this->own($namespaced->toString()) && function_exists($namespaced->toString())) {
                    return;
                }
                if (!str_contains(ltrim($global, '\\'), '\\') && BoundaryCheckRules::isPhpFunction(ltrim($global, '\\'))) {
                    return;
                }
                if ($this->own($global)) {
                    return;
                }
                $this->problems[] = ":$line: calls the function $global (only PHP's and its own)";
            }

            private function sql(string $text, int $line): void
            {
                foreach (BoundaryCheckRules::tables($text) as $table) {
                    if (!in_array($table, $this->tables, true)) {
                        $this->problems[] = ":$line: its SQL names the table $table, which is not in its manifest";
                    }
                }
            }

            private function own(string $name): bool
            {
                foreach ($this->namespaces as $namespace) {
                    if (str_starts_with(ltrim($name, '\\'), $namespace)) {
                        return true;
                    }
                }
                return false;
            }
        };
        $traverser = new NodeTraverser(new \PhpParser\NodeVisitor\ParentConnectingVisitor(), new NameResolver(), $visitor);
        $traverser->traverse($ast);
        return $visitor->problems;
    }

    /** @return list<string> */
    private static function phpFiles(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);
        return $files;
    }
}
