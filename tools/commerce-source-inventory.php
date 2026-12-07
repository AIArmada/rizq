<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Contracts\Console\Kernel;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$emit = static function (string $kind, array $payload): void {
    echo 'COMMERCE_SOURCE_AUDIT '.json_encode(['kind' => $kind] + $payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;
};

$parser = (new ParserFactory)->createForNewestSupportedVersion();
$finder = new NodeFinder;
$packageTables = [];
$packageConfigs = [];
$compare = static function (array $native, array $local, array $effective, string $prefix = '') use (&$compare): array {
    $result = ['extra' => [], 'overridden' => [], 'missing' => []];

    foreach ($local as $key => $value) {
        $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
        if (! array_key_exists($key, $native)) {
            $result['extra'][] = $path;
        } elseif (is_array($value) && is_array($native[$key]) && ! array_is_list($value) && ! array_is_list($native[$key])) {
            $nested = $compare($native[$key], $value, is_array($effective[$key] ?? null) ? $effective[$key] : [], $path);
            foreach ($result as $kind => $items) {
                $result[$kind] = array_merge($items, $nested[$kind]);
            }
        } elseif ($value !== $native[$key]) {
            $result['overridden'][] = $path;
        }
    }

    foreach ($native as $key => $value) {
        if (! array_key_exists($key, $effective)) {
            $result['missing'][] = $prefix === '' ? (string) $key : $prefix.'.'.$key;
        }
    }

    return $result;
};

foreach (InstalledVersions::getInstalledPackages() as $package) {
    if (! str_starts_with($package, 'aiarmada/')) {
        continue;
    }

    $install = InstalledVersions::getInstallPath($package);
    if (! is_string($install)) {
        continue;
    }

    foreach (glob($install.'/config/*.php') ?: [] as $file) {
        $key = basename($file, '.php');
        $packageConfigs[$key] = $package;
        $effective = config($key, []);
        if (! is_array($effective)) {
            continue;
        }

        foreach (($effective['database']['tables'] ?? []) as $table) {
            if (is_string($table)) {
                $packageTables[$table][] = $package;
            }
        }

        $localFile = $root.'/config/'.$key.'.php';
        if (! is_file($localFile)) {
            continue;
        }

        try {
            $native = require $file;
            $local = require $localFile;
            if (is_array($native) && is_array($local)) {
                $emit('config', ['package' => $package, 'file' => 'config/'.$key.'.php'] + $compare($native, $local, $effective));
            }
        } catch (Throwable $exception) {
            $emit('config_error', ['file' => 'config/'.$key.'.php', 'type' => $exception::class]);
        }
    }

    foreach (glob($install.'/database/migrations/*.php') ?: [] as $file) {
        preg_match_all("~Schema::create\\(\\s*['\"]([a-zA-Z0-9_]+)['\"]~", (string) file_get_contents($file), $matches);
        foreach ($matches[1] as $table) {
            $packageTables[$table][] = $package;
        }
    }
}

$files = 0;
$integrationFiles = 0;
$parseErrors = 0;
$hostTables = [];
$allSymbols = [];
$writeMethods = ['create', 'createMany', 'insert', 'insertGetId', 'upsert', 'update', 'updateOrCreate', 'firstOrCreate', 'firstOrNew', 'save', 'saveMany', 'delete', 'destroy', 'forceDelete', 'forceFill', 'sync', 'attach', 'detach', 'increment', 'decrement'];

foreach (['app', 'bootstrap', 'config', 'database', 'routes', 'tests', 'resources/views'] as $directory) {
    if (! is_dir($root.'/'.$directory)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        $path = $file->getPathname();
        $relative = substr($path, strlen($root) + 1);
        if (! $file->isFile() || $file->getExtension() !== 'php' || str_starts_with($relative, 'bootstrap/cache/')) {
            continue;
        }

        ++$files;
        $source = (string) file_get_contents($path);
        if (str_ends_with($relative, '.blade.php')) {
            if (str_contains($source, 'AIArmada\\') || preg_match('/@signals|@cart|@authz/i', $source)) {
                $emit('blade', ['file' => $relative]);
            }
            continue;
        }

        try {
            $nodes = $parser->parse($source) ?? [];
            $traverser = new NodeTraverser(new NameResolver);
            $nodes = $traverser->traverse($nodes);
        } catch (Throwable $exception) {
            ++$parseErrors;
            $emit('parse_error', ['file' => $relative, 'type' => $exception::class]);
            continue;
        }

        $symbols = [];
        foreach ($finder->findInstanceOf($nodes, Node\Name::class) as $name) {
            $class = $name->toString();
            if (str_starts_with($class, 'AIArmada\\')) {
                $symbols[$class] = true;
                $allSymbols[$class] = true;
            }
        }

        $static = [];
        foreach ($finder->findInstanceOf($nodes, Node\Expr\StaticCall::class) as $call) {
            if (! $call->class instanceof Node\Name || ! $call->name instanceof Node\Identifier) {
                continue;
            }

            $class = $call->class->toString();
            $method = $call->name->toString();
            if (str_starts_with($class, 'AIArmada\\')) {
                $static[] = [$call->getStartLine(), $class, $method];
            }
            if (str_starts_with($relative, 'database/migrations/') && $class === 'Illuminate\\Support\\Facades\\Schema' && $method === 'create') {
                $arg = $call->args[0] ?? null;
                if ($arg instanceof Node\Arg && $arg->value instanceof Node\Scalar\String_) {
                    $hostTables[$arg->value->value][] = $relative;
                }
            }
        }

        $writes = [];
        if ($symbols !== [] && (str_starts_with($relative, 'app/') || str_starts_with($relative, 'database/seeders/'))) {
            foreach ($finder->findInstanceOf($nodes, Node\Expr\MethodCall::class) as $call) {
                if (! $call->name instanceof Node\Identifier || ! in_array($call->name->toString(), $writeMethods, true)) {
                    continue;
                }
                $receiver = $call->var;
                while ($receiver instanceof Node\Expr\MethodCall || $receiver instanceof Node\Expr\PropertyFetch) {
                    $receiver = $receiver->var;
                }
                $origin = $receiver instanceof Node\Expr\StaticCall && $receiver->class instanceof Node\Name
                    ? $receiver->class->toString()
                    : ($receiver instanceof Node\Expr\Variable && is_string($receiver->name) ? '$'.$receiver->name : get_debug_type($receiver));
                $writes[] = [$call->getStartLine(), $origin, $call->name->toString()];
            }
        }

        $markers = [];
        if (str_starts_with($relative, 'app/') || str_starts_with($relative, 'database/migrations/')) {
            foreach ($finder->findInstanceOf($nodes, Node\Expr\FuncCall::class) as $call) {
                if ($call->name instanceof Node\Name && in_array($call->name->getLast(), ['class_alias', 'class_exists', 'method_exists', 'function_exists', 'interface_exists', 'trait_exists'], true)) {
                    $markers[] = [$call->getStartLine(), $call->name->getLast()];
                }
            }
        }

        if ($symbols !== [] || $markers !== []) {
            ++$integrationFiles;
            if (! str_starts_with($relative, 'tests/')) {
                $emit('file', ['file' => $relative, 'symbols' => array_keys($symbols), 'static' => $static, 'write_candidates' => $writes, 'markers' => $markers]);
            }
        }
    }
}

$overlaps = [];
foreach ($hostTables as $table => $paths) {
    if (isset($packageTables[$table])) {
        $overlaps[$table] = ['host' => $paths, 'packages' => array_values(array_unique($packageTables[$table]))];
    }
}

$emit('schema', ['host_tables' => $hostTables, 'possible_package_table_overlaps' => $overlaps]);
$emit('summary', ['php_files' => $files, 'integration_files' => $integrationFiles, 'unique_symbols' => count($allSymbols), 'parse_errors' => $parseErrors, 'package_configs' => $packageConfigs]);
