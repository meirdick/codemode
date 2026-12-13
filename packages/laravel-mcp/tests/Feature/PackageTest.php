<?php

declare(strict_types=1);

/*
 * The package holds only what is specific to laravel/mcp (SPEC.md rules
 * 2.11, 14.1, 14.37, 15.1, 15.3).
 */

function packageFiles(): array
{
    $root = dirname(__DIR__, 2).'/src';
    $files = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $files[] = substr($file->getPathname(), strlen($root) + 1);
    }

    sort($files);

    return $files;
}

it('holds the trait, the key class, the catalog, the bridge, the tools/call method and the tool, and nothing else', function (): void {
    expect(packageFiles())->toBe([
        'CatalogBridge.php',
        'CodeCatalog.php',
        'CodeMode.php',
        'HasCodeMode.php',
        'Methods/CallTool.php',
        'Tools/ExecuteCode.php',
    ]);
});

it('uses the shared package and the core for config, runners, answers, names and results', function (): void {
    $source = implode("\n", array_map(fn (string $file): string => (string) file_get_contents(dirname(__DIR__, 2)."/src/{$file}"), packageFiles()));

    expect($source)->toContain(
        'CodeMode\Laravel\Host',
        'CodeMode\Laravel\Bridge\HostBridge',
        'CodeMode\Laravel\Bridge\HostTools',
        'CodeMode\Tools\ToolResult',
    )->not->toContain('json_validate')
        ->not->toContain('config(')
        ->not->toContain('mcp.code_mode')
        ->not->toContain('#[\Override]');
});

it('names the package and its requirements as rule 15.1 and 14.37 say', function (): void {
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, 512, JSON_THROW_ON_ERROR);

    expect($composer['name'])->toBe('codemode/laravel-mcp')
        ->and($composer['autoload']['psr-4'])->toBe(['CodeMode\\Mcp\\' => 'src/'])
        ->and($composer['require'])->toBe([
            'php' => '^8.2',
            'codemode/codemode' => '^0.1.1',
            'codemode/laravel' => '^0.1',
            'laravel/mcp' => '^1.4',
        ]);
});

it('takes laravel/mcp from Packagist and has no CI file (14.37; no CI until the packages are published)', function (): void {
    $root = dirname(__DIR__, 2);
    $composer = json_decode((string) file_get_contents("{$root}/composer.json"), true, 512, JSON_THROW_ON_ERROR);
    $paths = array_column($composer['repositories'], 'url');

    expect($paths)->each->toStartWith('../')
        ->and(array_filter($paths, fn (string $url): bool => str_contains($url, 'forks')))->toBe([])
        ->and(is_dir("{$root}/.github"))->toBeFalse();
});

it('reads no file outside the package in the workbench and the tests', function (): void {
    $root = dirname(__DIR__, 2);
    $hits = [];

    foreach (['workbench', 'tests'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && preg_match('/dirname\(__DIR__, ?[3-9]\)/', (string) file_get_contents($file->getPathname()))) {
                $hits[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }
    }

    sort($hits);

    expect($hits)->toBe([]);
});
