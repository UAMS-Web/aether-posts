<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;

/**
 * The `hide_creator_query` field the add-on serves from its own `uamsweb_post_settings` fieldset
 * (UAMS-Web/aether-posts#42), and the News block's reference to it.
 *
 * @command  vendor/bin/pest tests/Integration/Fieldsets/PostSettingsFieldsetTest.php
 */

/**
 * The field entries of a fieldset, as the YAML defines them.
 *
 * @param  string  $handle  The namespaced fieldset handle.
 * @return list<array<array-key, mixed>> One array per field entry.
 */
function postSettingsFieldsetEntries(string $handle): array
{
    $fieldset = Fieldset::find($handle);
    $fields = mustBeArray($fieldset?->contents()['fields'] ?? null, "the fields of {$handle}");

    $entries = [];
    foreach ($fields as $field) {
        $entries[] = mustBeArray($field, "a field of {$handle}");
    }

    return $entries;
}

it('serves hide_creator_query from the add-on fieldset with its handle and settings unchanged', function (): void {
    // Expect Statamic to find the fieldset under the add-on's own namespace, holding exactly the one moved field
    $entries = postSettingsFieldsetEntries('aether-posts::uamsweb_post_settings');
    expect($entries)->toHaveCount(1);

    // Expect it defined as the site defined it
    expect($entries[0])->toBe([
        'handle' => 'hide_creator_query',
        'field' => 'aether-shared::uamsweb_common.true_false',
        'config' => [
            'display' => 'Hide Creator Information',
            'validate' => ['required'],
            'default' => false,
            'replicator_preview' => false,
        ],
    ]);
});

it('points the News block at the add-on copy of hide_creator_query', function (): void {
    $references = [];
    foreach (postSettingsFieldsetEntries('aether-posts::uamsweb_block_news') as $entry) {
        if ($entry['handle'] === 'hide_creator_query') {
            $references[] = $entry['field'];
        }
    }

    expect($references)->toBe(['aether-posts::uamsweb_post_settings.hide_creator_query']);
});
