<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;
use Statamic\Fields\Fields;
use Symfony\Component\Yaml\Yaml;

/**
 * The post blueprints' SEO imports, served by `aether-seo` (UAMS-Web/aether-posts#215).
 *
 * Only the installed packages' fieldsets are registered, so an import that still names a
 * host fieldset by its bare handle does not resolve.
 *
 * @command  vendor/bin/pest tests/Integration/Fieldsets/SeoImportsTest.php
 */
beforeEach(function (): void {
    // Serve the SEO fieldsets, and the shared ones they refer to, as the installed packages do for a host
    Fieldset::addNamespace('aether-seo', dirname(__DIR__, 3).'/vendor/uams-web/aether-seo/resources/fieldsets');
    Fieldset::addNamespace('aether-shared', dirname(__DIR__, 3).'/vendor/uams-web/aether-shared/resources/fieldsets');
});

it('resolves the SEO fields each post blueprint imports from aether-seo', function (string $blueprint): void {
    // Collect the blueprint's SEO imports, wherever they nest
    $imports = [];
    $collect = function (mixed $node) use (&$collect, &$imports): void {
        if (! is_array($node)) {
            return;
        }

        $import = $node['import'] ?? null;
        if (is_string($import) && preg_match('/uamsweb_entry_(seo_meta|seo_robots|sitemap)$/', $import) === 1) {
            $imports[] = $import;
        }

        foreach ($node as $child) {
            $collect($child);
        }
    };
    $collect(Yaml::parseFile(dirname(__DIR__, 3)."/resources/collection-blueprints/posts/{$blueprint}.yaml"));

    // Expect all three, each under the add-on's namespace
    expect($imports)->toBe([
        'aether-seo::uamsweb_entry_seo_meta',
        'aether-seo::uamsweb_entry_seo_robots',
        'aether-seo::uamsweb_entry_sitemap',
    ]);

    // Resolve them as a blueprint does, and expect a field from each of the three fieldsets
    $handles = new Fields(array_map(fn (string $import): array => ['import' => $import], $imports))
        ->all()->keys()->all();

    expect($handles)->toContain('canonical_from_origin', 'robots_index_meta', 'include_in_xml_sitemap');
})->with(['audio', 'news_release', 'post', 'video']);
