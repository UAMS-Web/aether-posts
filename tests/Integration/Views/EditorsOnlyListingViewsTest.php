<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Entries\Collection as EntriesCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry as EntryFacade;
use UAMSWebAetherPosts\Tests\Support\TemporaryPaths;

/**
 * The listings the add-on's own views build leave out Editors Only posts.
 *
 * @command  vendor/bin/pest tests/Integration/Views/EditorsOnlyListingViewsTest.php
 */

/** Save a post that names both archive fixtures, with the given toggle value. */
function viewPost(string $id, ?bool $editorsOnly): void
{
    $data = ['title' => 'Post '.$id, 'post_categories' => ['cat'], 'post_tags' => ['tag']];

    if ($editorsOnly !== null) {
        $data['editors_only'] = $editorsOnly;
    }

    /** @var Entry $entry */
    $entry = EntryFacade::make();
    $entry->collection('posts');
    $entry->id($id);
    $entry->slug($id);
    $entry->data($data);
    $entry->date('2026-01-01');
    $entry->saveQuietly();
}

beforeEach(function (): void {
    /** @var EntriesCollection $posts */
    $posts = CollectionFacade::make('posts');
    $posts->dated(true);
    $posts->save();
    CollectionFacade::make('post_categories')->save();

    // A blueprint of this test's own, in place of the add-on's, which imports the host's fieldsets
    $blueprints = TemporaryPaths::make('aether-posts-views-blueprint');
    mkdir($blueprints);
    file_put_contents($blueprints.'/post.yaml', <<<'YAML'
title: Post
sections:
  main:
    display: Main
    fields:
      - { handle: title, field: { type: text } }
      - { handle: editors_only, field: { type: toggle } }
YAML);
    Blueprint::addNamespace('collections.posts', $blueprints);

    // The host supplies these partials; each stub prints only what the view passes to it
    $stubs = TemporaryPaths::make('aether-posts-views');
    $partials = [
        'page_builder/components/container_row' => '{{ slot }}',
        'posts/_card' => '[{{ title }}]',
        'taxonomies/_term_archive' => '{{ slot }}',
        'taxonomies/_term_archive_posts' => '{{ posts }}[{{ title }}]{{ /posts }}',
        'layout/_article' => '{{ slot }}',
        'layout/_entry-content' => '{{ slot }}',
    ];
    foreach ($partials as $name => $template) {
        $file = "{$stubs}/{$name}.antlers.html";
        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), recursive: true);
        }
        file_put_contents($file, $template);
    }
    // The stubs are prepended last: the first location holding a partial wins
    $finder = View::getFinder();
    if (! $finder instanceof FileViewFinder) {
        throw new RuntimeException('The view finder cannot prepend a location.');
    }
    $finder->prependLocation(dirname(__DIR__, 3).'/resources/views');
    $finder->prependLocation($stubs);

    viewPost('unset', null);
    viewPost('off', false);
    viewPost('on', true);
});

it('leaves an Editors Only post out of a listing view', function (string $view, string $id): void {
    /** @var view-string $view */
    $html = View::make($view, ['id' => $id])->render();

    // The category page prints its own list, the others the host's stub
    expect($html)->toContain('Post unset')
        ->toContain('Post off')
        ->not->toContain('Post on');
})->with([
    'posts listing' => ['aether-posts::posts._listing', ''],
    'category archive' => ['aether-posts::post_categories.show', 'cat'],
    'tag archive' => ['aether-posts::post_tags.show', 'tag'],
]);

it('leaves an Editors Only post out of the hand-picked related posts', function (): void {
    $related = [EntryFacade::find('unset'), EntryFacade::find('off'), EntryFacade::find('on')];

    /** @var view-string $view */
    $view = 'aether-posts::posts.components._curation';
    $html = View::make($view, ['related_posts' => $related])->render();

    expect($html)->toContain('Post unset')
        ->toContain('Post off')
        ->not->toContain('Post on');
});

it('renders no related section when every pick is Editors Only', function (): void {
    /** @var view-string $view */
    $view = 'aether-posts::posts.components._curation';

    $html = View::make($view, ['related_posts' => [EntryFacade::find('on')]])->render();

    expect($html)->not->toContain('Related Stories')
        ->not->toContain('Post on');
});

it('renders no related section, and does not fail, without related posts', function (array $data): void {
    /** @var view-string $view */
    $view = 'aether-posts::posts.components._curation';
    /** @var array<string, mixed> $data */
    expect(View::make($view, $data)->render())->not->toContain('Related Stories');
})->with([
    'no key' => [[]],
    'null' => [['related_posts' => null]],
    'empty string' => [['related_posts' => '']],
    'empty list' => [['related_posts' => []]],
]);

it('prints the label and address of the call to action as typed', function (): void {
    /** @var view-string $view */
    $view = 'aether-posts::posts.components._curation';
    $html = View::make($view, ['cta' => ['label' => 'Read<b>x</b>&amp;', 'url' => '/more?q="x"', 'style' => 'solid']])->render();

    expect($html)->toContain('>Read&lt;b&gt;x&lt;/b&gt;&amp;</a>')
        ->toContain('href="/more?q=&quot;x&quot;"')
        ->not->toContain('<b>');
});

it('prints the logo description of a news release as typed', function (): void {
    // Take the logo from the news release, without the page around it
    $template = (string) file_get_contents(dirname(__DIR__, 3).'/resources/views/pdf/news_release.antlers.html');
    expect(preg_match('/<img\s+class="pdf-generator-logo".*?\/>/s', $template, $logo))->toBe(1);

    $html = (string) Antlers::parse($logo[0] ?? '', [
        'uams_multisite_settings' => ['global_header_logo' => ['horizontal' => ['dark' => ['alt' => 'The "UAMS" logo']]]],
    ], true);

    expect($html)->toContain('alt="The &quot;UAMS&quot; logo"');
});
