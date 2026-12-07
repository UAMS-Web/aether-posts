<?php

declare(strict_types=1);

use UAMSWebAetherPosts\Http\Controllers\Feed\PostsFeedController;
use UAMSWebAetherPosts\ServiceProvider;

/**
 * Structural rules for the add-on's own code.
 *
 * `arch()` reads direct references only, and resolves a namespace prefix against the classes the
 * autoloader knows. This add-on has no `App` namespace of its own, so an `arch()` rule against `App`
 * is vacuous here and the host-namespace rule below reads the source instead.
 *
 * @command  vendor/bin/pest tests/Unit/ArchitectureTest.php
 */
arch('the add-on leaves no debugging or process-execution call behind')
    ->expect('UAMSWebAetherPosts')
    ->not->toUse(['dd', 'dump', 'var_dump', 'print_r', 'exec', 'shell_exec', 'passthru', 'system', 'proc_open', 'popen']);

arch('every add-on file declares strict types')
    ->expect('UAMSWebAetherPosts')
    ->toUseStrictTypes();

/**
 * The names a PHP source string refers to that start in the host site's `App` namespace.
 *
 * @return list<string>
 */
function hostAppReferences(string $source): array
{
    $found = [];

    foreach (PhpToken::tokenize($source) as $token) {
        // Qualified and fully qualified names are single tokens, whether in a `use` or in code
        if ($token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && preg_match('/^\\\\?App\\\\/', $token->text) === 1) {
            $found[] = $token->text;
        }
    }

    return $found;
}

it("refers to no class in the host site's App namespace", function (): void {
    $files = glob(__DIR__.'/../../src/{,*/,*/*/,*/*/*/,*/*/*/*/}*.php', GLOB_BRACE) ?: [];

    // A sweep over no files reports clean
    expect(count($files))->toBeGreaterThan(20);

    $found = [];
    foreach ($files as $file) {
        $found = [...$found, ...hostAppReferences((string) file_get_contents($file))];
    }

    expect($found)->toBe([]);
});

it('detects a reference to a class in App where one is made', function (string $source, array $expected): void {
    expect(hostAppReferences($source))->toBe($expected);
})->with([
    'an import' => ["<?php\nuse App\\Models\\User;\n", ['App\Models\User']],
    'a fully qualified name in code' => ["<?php\n\$x = \\App\\Support\\Marker::class;\n", ['\App\Support\Marker']],
    'a class in another namespace' => ["<?php\nuse Application\\Models\\User;\nuse Illuminate\\Support\\Str;\n", []],
]);

// Controls: each matcher above sees a known use of the same kind
arch('the namespace check sees a class from another namespace where one is used')
    ->expect(PostsFeedController::class)
    ->toUse('Statamic');

arch('the function check sees a plain function call where one is made')
    ->expect(PostsFeedController::class)
    ->toUse('str_replace');

arch("the namespace check sees the add-on's own classes")
    ->expect(ServiceProvider::class)
    ->toUse('UAMSWebAetherPosts');
