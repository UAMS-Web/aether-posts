<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;
use Symfony\Component\Yaml\Yaml;

/**
 * The add-on's references to the host's shared fields, pointed at `aether-shared`
 * (UAMS-Web/aether-posts#47).
 *
 * @command  vendor/bin/pest tests/Integration/Fieldsets/SharedFieldReferencesTest.php
 */

/** The 18 shared fieldsets a reference must name through `aether-shared::`. */
const SHARED_FIELDSETS = [
    'common', 'common_address', 'common_block_footer_link', 'common_contact', 'common_fad', 'common_fad_hours',
    'common_images', 'common_link', 'common_map', 'common_video', 'post_creator', 'post_creator_roles_all',
    'post_creator_roles_video', 'post_creator_video', 'post_settings', 'post_video_segment', 'video_caption',
    'audio_segment_local_file',
];

beforeEach(function (): void {
    // Serve the shared and page builder fieldsets under their namespaces, as the installed packages do for a host
    Fieldset::addNamespace('aether-shared', dirname(__DIR__, 3).'/vendor/uams-web/aether-shared/resources/fieldsets');
    Fieldset::addNamespace('aether-page-builder', dirname(__DIR__, 3).'/vendor/uams-web/aether-page-builder/resources/fieldsets');
});

it('points each blueprint field at the shared field and resolves it with its type', function (string $blueprint, string $handle, string $reference, string $type): void {
    // Find the blueprint's field entry with this handle, wherever it nests
    $entry = null;
    $find = function (mixed $node) use (&$find, &$entry, $handle): void {
        if (! is_array($node) || $entry !== null) {
            return;
        }

        if (($node['handle'] ?? null) === $handle && is_string($node['field'] ?? null)) {
            $entry = $node;

            return;
        }

        foreach ($node as $child) {
            $find($child);
        }
    };
    $find(Yaml::parseFile(dirname(__DIR__, 3)."/resources/collection-blueprints/posts/{$blueprint}.yaml"));

    // Expect the reference to carry the namespace, so it resolves from the installed package once the site drops its copy
    expect($entry['field'] ?? null)->toBe($reference);

    // Expect the shared fieldset to hold that field, with the type the site served
    [$fieldsetHandle, $fieldHandle] = explode('.', $reference, 2);
    $field = Fieldset::find($fieldsetHandle)?->field($fieldHandle);
    expect($field)->not->toBeNull()
        ->and($field?->type())->toBe($type);
})->with([
    'audio title' => ['audio', 'title', 'aether-shared::uamsweb_post_settings.title', 'text'],
    'audio intro' => ['audio', 'intro', 'aether-shared::uamsweb_common.article', 'bard'],
    'audio genre' => ['audio', 'genre', 'aether-shared::uamsweb_common.genre', 'replicator'],
    'audio show notes' => ['audio', 'show_notes', 'aether-shared::uamsweb_common.article', 'bard'],
    'audio transcript' => ['audio', 'episode_transcript', 'aether-shared::uamsweb_common.bard_transcript', 'bard'],
    'audio boilerplate toggle' => ['audio', 'series_boilerplate_display_query', 'aether-shared::uamsweb_common.true_false', 'true_false'],
    'news release title' => ['news_release', 'title', 'aether-shared::uamsweb_post_settings.title', 'text'],
    'news release content' => ['news_release', 'content', 'aether-page-builder::article_with_sets.article_with_sets', 'aether_article_with_sets'],
    'post title' => ['post', 'title', 'aether-shared::uamsweb_post_settings.title', 'text'],
    'post content' => ['post', 'content', 'aether-page-builder::article_with_sets.article_with_sets', 'aether_article_with_sets'],
    'video title' => ['video', 'title', 'aether-shared::uamsweb_post_settings.title', 'text'],
    'video intro' => ['video', 'intro', 'aether-shared::uamsweb_common.article', 'bard'],
    'video series' => ['video', 'series', 'aether-shared::uamsweb_common_video.series', 'terms'],
    'video boilerplate toggle' => ['video', 'series_boilerplate_display_query', 'aether-shared::uamsweb_common.true_false', 'true_false'],
    ...(function (): array {
        // The five status fields every post blueprint reaches (UAMS-Web/aether-posts#138)
        $rows = [];
        $types = [
            'editors_only' => 'toggle',
            'date' => 'date',
            'password_protected' => 'toggle',
            'visibility_password' => 'text',
            'is_password_hashed' => 'hidden',
        ];

        foreach (['audio', 'news_release', 'post', 'video'] as $blueprint) {
            foreach ($types as $handle => $type) {
                $rows["{$blueprint} {$handle}"] = [$blueprint, $handle, "aether-shared::uamsweb_common_status.{$handle}", $type];
            }
        }

        return $rows;
    })(),
]);

it('resolves the add-on fieldset references to the shared field with its handle and type', function (string $fieldset, string $handle, string $type): void {
    $field = Fieldset::find("aether-posts::{$fieldset}")?->field($handle);

    expect($field)->not->toBeNull()
        ->and($field?->type())->toBe($type);
})->with([
    'subject matter about' => ['uamsweb_post_subject_matter', 'about', 'entries'],
    'subject matter mentions' => ['uamsweb_post_subject_matter', 'mentions', 'entries'],
    'post settings toggle' => ['uamsweb_post_settings', 'hide_creator_query', 'true_false'],
]);

it('imports the whole audio segment fieldset from aether-shared', function (): void {
    // Expect the shared fieldset to carry the six fields the import brings in
    $handles = Fieldset::find('aether-shared::uamsweb_audio_segment_local_file')?->fields()->all()->keys()->sort()->values()->all();

    expect($handles)->toBe(['excerpt_override', 'file', 'file_alternate', 'loop', 'preload', 'title_override']);
});

it('leaves no unprefixed reference to a shared fieldset in the add-on resources', function (): void {
    // Walk every YAML file the add-on ships and collect each field or import value that names a shared fieldset
    $unprefixed = [];
    $root = dirname(__DIR__, 3).'/resources';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'yaml') {
            continue;
        }

        $walk = function (mixed $node) use (&$walk, &$unprefixed, $file): void {
            if (! is_array($node)) {
                return;
            }

            foreach ($node as $key => $value) {
                if (in_array($key, ['field', 'import'], true) && is_string($value)
                    && preg_match('/^uamsweb_('.implode('|', SHARED_FIELDSETS).')(\.|$)/', $value) === 1) {
                    $unprefixed[] = $file->getFilename().': '.$value;
                }

                $walk($value);
            }
        };
        $walk(Yaml::parseFile($file->getPathname()));
    }

    // Expect none: a reference left unprefixed reads the site's copy, which the site deletes
    expect($unprefixed)->toBe([]);

    // Control: the same match finds a reference that is unprefixed
    expect(preg_match('/^uamsweb_('.implode('|', SHARED_FIELDSETS).')(\.|$)/', 'uamsweb_common.true_false'))->toBe(1);
});

it('leaves no reference to a field the shared status fieldset no longer holds', function (): void {
    // Read every file the add-on ships from its source, views and resources
    $root = dirname(__DIR__, 3);
    $found = [];
    foreach (['src', 'resources/collection-blueprints', 'resources/fieldsets', 'resources/views'] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$directory}", FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && preg_match('/status_and_visibility|date_scheduled/', (string) file_get_contents($file->getPathname())) === 1) {
                $found[] = $file->getFilename();
            }
        }
    }

    // Expect no file to name either removed handle
    expect($found)->toBe([]);
});
