<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Field;
use Statamic\Fields\Value;

/**
 * The media contacts component: who is listed, and the heading that counts them.
 *
 * @command  vendor/bin/pest tests/Integration/Views/MediaContactsViewTest.php
 */
beforeEach(function (): void {
    CollectionFacade::make('people')->save();

    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder cannot prepend a location.');
    }
    $finder->prependLocation(dirname(__DIR__, 3).'/resources/views');
});

/**
 * Save one person per level and render the component for them all.
 *
 * @param  array<string, string|null>  $people  The stored level of each person, by id.
 */
function renderMediaContacts(array $people): string
{
    foreach ($people as $id => $level) {
        /** @var Entry $entry */
        $entry = EntryFacade::make();
        $entry->collection('people');
        $entry->id($id);
        $entry->slug($id);
        $entry->data(array_filter(['title' => 'Person '.$id, 'email' => $id.'@example.com', 'visibility_level' => $level]));
        $entry->saveQuietly();
    }

    $field = new Field('people', ['type' => 'entries', 'collections' => ['people']]);

    return (string) Antlers::parse('{{ partial:posts/components/_media_contacts display_enabled="true" }}', [
        'media_contact' => ['people' => new Value(array_keys($people), 'people', $field->fieldtype())],
    ], true);
}

it('lists a person the shared person check accepts, with their email', function (?string $level): void {
    $html = renderMediaContacts(['one' => $level]);

    expect($html)->toContain('Person one')
        ->toContain('mailto:one@example.com')
        ->toContain('>Media Contact</h2>');
})->with([null, 'full', 'listed', 'references']);

it('counts and lists only the people the shared person check accepts', function (): void {
    $html = renderMediaContacts(['one' => 'full', 'two' => 'withheld']);

    expect($html)->toContain('Person one')
        ->not->toContain('Person two')
        ->not->toContain('two@example.com')
        ->toContain('>Media Contact</h2>');
});

it('uses the plural heading for two listed people', function (): void {
    expect(renderMediaContacts(['one' => 'full', 'two' => 'listed']))->toContain('>Media Contacts</h2>');
});

it('prints nothing when the shared person check accepts nobody', function (): void {
    expect(trim(renderMediaContacts(['one' => 'withheld'])))->toBe('');
});
