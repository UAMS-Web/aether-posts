<?php

declare(strict_types=1);

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Statamic\Entries\Collection as EntriesCollection;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Symfony\Component\HttpKernel\Exception\HttpException;
use UAMSWebAetherPosts\Http\Controllers\Feed\PostsFeedController;
use UAMSWebAetherPosts\Tests\Support\TemporaryPaths;

/**
 * Behavioral coverage for {@see PostsFeedController}, the outbound RSS 2.0 feed
 * (UAMS-Web/uams-statamic-archive#1042). Every case builds its own
 * fixtures in an isolated Stache and invokes the controller directly (the
 * per-site route registration is covered separately in PostsFeedRouteTest). This exercises the real published
 * status, future-date, site-scope, date-order, and 10-item cap paths against the
 * `whereStatus('published')` query, and the pinned excerpt-only output (UAMS-Web/uams-statamic-archive#185/UAMS-Web/uams-statamic-archive#186).
 * It also pins the public-URL gate: an "Editors Only" or password-protected post is
 * published too, so the status query alone syndicated its title, URL and excerpt.
 *
 * @command  vendor/bin/pest tests/Integration/Http/Controllers/Feed/PostsFeedControllerTest.php
 */
covers(PostsFeedController::class);

/**
 * Persist a fixture post (bypassing listeners) on a site with a date, status, and
 * excerpt: the dimensions the feed filters/orders on. `$editorsOnly` is the
 * `editors_only` toggle and `$passwordProtected` the password one; both are
 * left unset (as a legacy post stores them) unless given.
 */
function feedPost(string $id, string $site, string $date, bool $published, string $excerpt = '', ?bool $editorsOnly = null, ?bool $passwordProtected = null): void
{
    $data = ['title' => 'Post '.$id, 'excerpt' => $excerpt];

    if ($editorsOnly !== null) {
        $data['editors_only'] = $editorsOnly;
    }

    if ($passwordProtected !== null) {
        $data['password_protected'] = $passwordProtected;
    }

    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection('posts');
    $entry->id($id);
    $entry->slug($id);
    $entry->locale($site);
    $entry->published($published);
    $entry->data($data);
    $entry->date(Carbon::parse($date));
    $entry->saveQuietly();
}

/**
 * Render the feed for a site and return the raw RSS body.
 *
 * The controller always emits at least an RSS envelope, so an empty body means
 * it failed to render at all. Rejecting that here rather than at the call site
 * keeps the guarantee in one place, every caller then gets a `non-empty-string`
 * the analyser has verified, instead of narrowing it again with an `assert()`
 * that says nothing when it trips and vanishes under `zend.assertions=-1`
 * (UAMS-Web/uams-statamic-archive#1733).
 *
 * @return non-empty-string The rendered RSS body.
 */
function renderFeed(string $siteHandle = 'default'): string
{
    Site::setCurrent($siteHandle);

    $body = (string) (new PostsFeedController)()->getContent();

    if ($body === '') {
        throw new RuntimeException(sprintf('The %s posts feed rendered an empty body.', $siteHandle));
    }

    return $body;
}

/**
 * The `<item><title>` values of a rendered feed, in document order.
 *
 * @return array<int, string>
 */
function feedItemTitles(string $body): array
{
    /** @var SimpleXMLElement $xml */
    $xml = simplexml_load_string($body);
    $titles = [];

    foreach ($xml->channel->item as $item) {
        $titles[] = (string) $item->title;
    }

    return $titles;
}

beforeEach(function (): void {
    // The two sites the feed is scoped to
    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'news' => ['name' => 'News', 'url' => '/news', 'locale' => 'en_US'],
    ]);

    // A collection reads its own sites list only on a multisite install
    config(['statamic.system.multisite' => true]);

    // Serve a minimal `posts` blueprint with the two gate fields the `uamsweb_common_status`
    // fieldset gives a real post, in place of the add-on's, which imports the host's fieldsets
    $directory = TemporaryPaths::make('aether-posts-feed');
    mkdir($directory);
    file_put_contents($directory.'/post.yaml', <<<'YAML'
title: Post
sections:
  main:
    display: Main
    fields:
      - { handle: title, field: { type: text } }
      - { handle: excerpt, field: { type: text } }
      - { handle: editors_only, field: { type: toggle } }
      - { handle: password_protected, field: { type: toggle } }
YAML);
    Blueprint::addNamespace('collections.posts', $directory);

    // Mirror production posts config: dated, default + news sites, and future
    // dates treated as private so a scheduled post is excluded from the feed.
    $collection = CollectionFacade::make('posts');
    $collection->title('Posts');
    $collection->sites(['default', 'news']);
    $collection->dated(true);
    $collection->futureDateBehavior('private');
    $collection->routes(['default' => '/posts/{slug}', 'news' => '/news/posts/{slug}']);
    $collection->save();
});

it('caps the feed at the 10 most-recent published posts, newest first', function (): void {
    // 12 published posts, ascending dates p01..p12 (p12 newest).
    foreach (range(1, 12) as $n) {
        feedPost(sprintf('p%02d', $n), 'default', sprintf('2024-%02d-01', $n), true);
    }

    $titles = feedItemTitles(renderFeed('default'));

    // Exactly the 10 newest, newest first: p12 down to p03. p01/p02 dropped.
    expect($titles)->toHaveCount(10);
    expect($titles[0])->toBe('Post p12');
    expect($titles[9])->toBe('Post p03');
    expect($titles)->not->toContain('Post p01');
    expect($titles)->not->toContain('Post p02');
});

it('carries each entry excerpt as the item description, not full content', function (): void {
    feedPost('a', 'default', '2024-05-01', true, 'A concise cardiology summary.');

    /** @var SimpleXMLElement $xml */
    $xml = simplexml_load_string(renderFeed('default'));

    expect((string) $xml->channel->item[0]->description)->toBe('A concise cardiology summary.');
});

it('excludes draft posts', function (): void {
    feedPost('published', 'default', '2024-05-01', true);
    feedPost('drafted', 'default', '2024-06-01', false);

    $titles = feedItemTitles(renderFeed('default'));
    expect($titles)->toContain('Post published');
    expect($titles)->not->toContain('Post drafted');
});

it('excludes scheduled (future-dated) posts', function (): void {
    feedPost('live', 'default', '2024-05-01', true);
    feedPost('scheduled', 'default', '2999-01-01', true);

    $titles = feedItemTitles(renderFeed('default'));
    expect($titles)->toContain('Post live');
    expect($titles)->not->toContain('Post scheduled');
});

it('excludes Editors Only posts', function (): void {
    // An Editors Only post is published, so only the gate keeps it out; the
    // host serves its URL to editors and site admins alone.
    feedPost('public', 'default', '2024-05-01', true, 'Public summary.', editorsOnly: false);
    feedPost('hidden', 'default', '2024-06-01', true, 'Restricted summary.', editorsOnly: true);

    $body = renderFeed('default');
    $titles = feedItemTitles($body);

    expect($titles)->toContain('Post public');
    expect($titles)->not->toContain('Post hidden');
    expect($body)->not->toContain('Restricted summary.');
    expect($body)->not->toContain('/hidden');
});

it('keeps a post that stores no Editors Only value', function (): void {
    feedPost('unset', 'default', '2024-05-01', true);

    expect(feedItemTitles(renderFeed('default')))->toBe(['Post unset']);
});

it('excludes password-protected posts', function (): void {
    feedPost('open', 'default', '2024-05-01', true, 'Open summary.', passwordProtected: false);
    feedPost('locked', 'default', '2024-06-01', true, 'Locked summary.', passwordProtected: true);

    $body = renderFeed('default');
    $titles = feedItemTitles($body);

    expect($titles)->toContain('Post open');
    expect($titles)->not->toContain('Post locked');
    expect($body)->not->toContain('Locked summary.');
    expect($body)->not->toContain('/locked');
});

it('fills the 10-item cap from public posts only', function (): void {
    // 10 public posts, then 2 newer Editors Only and 2 newer password-protected ones.
    // The gate runs in the query, so the non-public posts neither appear nor
    // displace the oldest public ones from the cap.
    foreach (range(1, 10) as $n) {
        feedPost(sprintf('pub%02d', $n), 'default', sprintf('2024-%02d-01', $n), true, editorsOnly: false);
    }
    feedPost('priv1', 'default', '2025-01-01', true, editorsOnly: true);
    feedPost('priv2', 'default', '2025-02-01', true, editorsOnly: true);
    feedPost('lock1', 'default', '2025-03-01', true, passwordProtected: true);
    feedPost('lock2', 'default', '2025-04-01', true, passwordProtected: true);

    $titles = feedItemTitles(renderFeed('default'));

    expect($titles)->toHaveCount(10);
    expect($titles[0])->toBe('Post pub10');
    expect($titles[9])->toBe('Post pub01');
    foreach (['Post priv1', 'Post priv2', 'Post lock1', 'Post lock2'] as $withheld) {
        expect($titles)->not->toContain($withheld);
    }
});

it('scopes each feed to the requested site', function (): void {
    feedPost('on-default', 'default', '2024-05-01', true);
    feedPost('on-news', 'news', '2024-05-01', true);

    $defaultTitles = feedItemTitles(renderFeed('default'));
    expect($defaultTitles)->toContain('Post on-default');
    expect($defaultTitles)->not->toContain('Post on-news');

    $newsTitles = feedItemTitles(renderFeed('news'));
    expect($newsTitles)->toContain('Post on-news');
    expect($newsTitles)->not->toContain('Post on-default');
});

it('renders a valid RSS 2.0 document with the feed content type', function (): void {
    feedPost('a', 'default', '2024-05-01', true, 'Summary.');

    Site::setCurrent('default');
    $response = (new PostsFeedController)();

    expect($response->headers->get('Content-Type'))->toBe('application/rss+xml; charset=UTF-8');

    /** @var SimpleXMLElement $xml */
    $xml = simplexml_load_string((string) $response->getContent());
    expect($xml->getName())->toBe('rss');
    expect((string) $xml['version'])->toBe('2.0');
    expect($xml->channel->item)->toHaveCount(1);
    // The self-reference link the W3C validator recommends.
    $atom = $xml->channel->children('http://www.w3.org/2005/Atom');
    expect((string) $atom->link->attributes()['href'])->toEndWith('/feed.xml');
});

it('neutralizes a CDATA terminator in an excerpt so it cannot inject XML into the feed', function (): void {
    // An excerpt containing `]]>` (e.g. a pasted code/XML snippet, or a crafted
    // one) must not close the CDATA section early and inject a sibling element.
    feedPost('cdata', 'default', '2024-05-01', true, 'Read more ]]><injected>owned</injected>');

    $body = renderFeed('default');

    $dom = new DOMDocument;
    expect($dom->loadXML($body))->toBeTrue();

    // The `<injected>` markup survives only as CDATA text, never as a parsed element.
    expect($dom->getElementsByTagName('injected')->length)->toBe(0);

    // The item's own description (not the channel's) carries the excerpt verbatim.
    $itemDescription = null;
    foreach ($dom->getElementsByTagName('description') as $description) {
        if ($description->parentNode?->nodeName === 'item') {
            $itemDescription = $description;
            break;
        }
    }
    expect($itemDescription?->textContent)->toBe('Read more ]]><injected>owned</injected>');
});

it('answers 200 with the feed', function (): void {
    Site::setCurrent('default');

    expect((new PostsFeedController)()->getStatusCode())->toBe(200);
});

it('describes the channel with the site name, address, language and build time', function (): void {
    Carbon::setTestNow('2026-03-04 05:06:07');
    feedPost('a', 'default', '2024-05-01', true);

    Site::setCurrent('default');
    $site = Site::current();
    if (! $site instanceof Statamic\Sites\Site) {
        $this->fail('Expected the current site to resolve.');
    }
    $root = rtrim(is_string($site->absoluteUrl()) ? $site->absoluteUrl() : '', '/').'/';

    /** @var SimpleXMLElement $xml */
    $xml = simplexml_load_string(renderFeed('default'));
    $atom = $xml->channel->children('http://www.w3.org/2005/Atom')->link;

    expect((string) $xml->channel->title)->toBe('Default');
    expect((string) $xml->channel->link)->toBe($root);
    expect((string) $xml->channel->description)->toBe('Latest posts from Default.');
    expect((string) $xml->channel->language)->toBe('en');
    expect((string) $xml->channel->lastBuildDate)->toBe(Carbon::now()->toRssString());
    expect((string) $atom->attributes()['href'])->toBe($root.'feed.xml');
    expect((string) $atom->attributes()['rel'])->toBe('self');
    expect((string) $atom->attributes()['type'])->toBe('application/rss+xml');
    expect((string) $xml['version'])->toBe('2.0');
});

it('gives each item its title, permalink, identifier and publication date', function (): void {
    feedPost('a', 'default', '2024-05-01 12:30:00', true, 'Summary.');

    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::find('a');
    if (! $entry->date() instanceof CarbonInterface) {
        $this->fail('Expected the saved post to load with a date.');
    }

    /** @var SimpleXMLElement $xml */
    $xml = simplexml_load_string(renderFeed('default'));
    $item = $xml->channel->item[0];

    expect((string) $item->title)->toBe('Post a');
    expect((string) $item->link)->toBe($entry->absoluteUrl());
    expect((string) $item->link)->toEndWith('/posts/a');
    expect((string) $item->guid)->toBe($entry->absoluteUrl());
    expect((string) $item->guid['isPermaLink'])->toBe('true');
    expect((string) $item->pubDate)->toBe($entry->date()->toRssString());
    expect((string) $item->description)->toBe('Summary.');
});

it('leaves a field out of an item when the entry has no value for it', function (): void {
    $entry = Mockery::mock(Statamic\Entries\Entry::class);
    $entry->shouldReceive('value')->with('title')->andReturn(null);
    $entry->shouldReceive('value')->with('excerpt')->andReturn(null);
    $entry->shouldReceive('absoluteUrl')->andReturn(null);
    $entry->shouldReceive('date')->andReturn(null);

    $writer = new XMLWriter;
    $writer->openMemory();

    $method = new ReflectionMethod(PostsFeedController::class, 'writeItem');
    $method->invoke(new PostsFeedController, $writer, $entry);

    expect($writer->outputMemory())->toBe('<item><title></title><description><![CDATA[]]></description></item>');
});

it('falls back to empty values when the site accessors return no strings', function (): void {
    $site = Mockery::mock(Statamic\Sites\Site::class);
    $site->shouldReceive('name')->andReturn(null);
    $site->shouldReceive('absoluteUrl')->andReturn(null);
    $site->shouldReceive('lang')->andReturn(null);
    $site->shouldReceive('handle')->andReturn('default');
    $site->shouldReceive('locale')->andReturn('en_US');
    Site::partialMock()->shouldReceive('current')->andReturn($site);

    /** @var SimpleXMLElement $xml */
    $xml = simplexml_load_string((string) (new PostsFeedController)()->getContent());
    $atom = $xml->channel->children('http://www.w3.org/2005/Atom')->link;

    expect((string) $xml->channel->title)->toBe('');
    expect((string) $xml->channel->link)->toBe('/');
    expect((string) $atom->attributes()['href'])->toBe('/feed.xml');
    expect(isset($xml->channel->language))->toBeFalse();
});

it('answers 500 when the current site cannot be resolved', function (): void {
    Site::shouldReceive('current')->andReturn(null);

    try {
        (new PostsFeedController)();
        $this->fail('Expected the feed to refuse a request with no resolvable site.');
    } catch (HttpException $httpException) {
        expect($httpException->getStatusCode())->toBe(500);
        expect($httpException->getMessage())->toBe('Unable to resolve the current site for the feed.');
    }
});

it('answers 404 for a site the posts collection is not enabled on', function (): void {
    // Enable the collection on the default site only
    $collection = mustBe(EntriesCollection::class, CollectionFacade::findByHandle('posts'), 'the posts collection');
    $collection->sites(['default']);
    $collection->save();
    feedPost('mine', 'default', '2024-05-01', true);

    Site::setCurrent('news');

    try {
        (new PostsFeedController)();
        $this->fail('Expected a site without posts to answer as a missing page.');
    } catch (HttpException $httpException) {
        expect($httpException->getStatusCode())->toBe(404);
    }
});

it('answers 404 when the host has no posts collection', function (): void {
    mustBe(EntriesCollection::class, CollectionFacade::findByHandle('posts'), 'the posts collection')->delete();

    Site::setCurrent('default');

    try {
        (new PostsFeedController)();
        $this->fail('Expected a host without posts to answer as a missing page.');
    } catch (HttpException $httpException) {
        expect($httpException->getStatusCode())->toBe(404);
    }
});

it('still serves a site the posts collection is enabled on after another site was refused', function (): void {
    // Enable the collection on the default site only
    $collection = mustBe(EntriesCollection::class, CollectionFacade::findByHandle('posts'), 'the posts collection');
    $collection->sites(['default']);
    $collection->save();
    feedPost('mine', 'default', '2024-05-01', true);

    expect(feedItemTitles(renderFeed('default')))->toBe(['Post mine']);
});

it('opens with the XML declaration and ends with a newline', function (): void {
    feedPost('a', 'default', '2024-05-01', true);

    $body = renderFeed('default');

    expect($body)->toStartWith('<?xml version="1.0" encoding="UTF-8"?>');
    expect($body)->toEndWith("</rss>\n");
});

it('carries only entries of the posts collection', function (): void {
    feedPost('a', 'default', '2024-05-01', true);

    $pages = CollectionFacade::make('pages');
    $pages->title('Pages');
    $pages->dated(true);
    $pages->save();

    /** @var Statamic\Entries\Entry $page */
    $page = Entry::make();
    $page->collection('pages');
    $page->id('page-1');
    $page->slug('page-1');
    $page->locale('default');
    $page->published(true);
    $page->data(['title' => 'Not a post']);
    $page->date(Carbon::parse('2024-06-01'));
    $page->saveQuietly();

    expect(feedItemTitles(renderFeed('default')))->toBe(['Post a']);
});

it('writes the channel language as a hyphenated, lower-case code', function (string $stored, string $expected): void {
    $site = Mockery::mock(Statamic\Sites\Site::class);
    $site->shouldReceive('name')->andReturn('Example');
    $site->shouldReceive('absoluteUrl')->andReturn('https://example.test/');
    $site->shouldReceive('lang')->andReturn($stored);
    $site->shouldReceive('handle')->andReturn('default');
    $site->shouldReceive('locale')->andReturn('en_US');
    Site::partialMock()->shouldReceive('current')->andReturn($site);

    /** @var SimpleXMLElement $xml */
    $xml = simplexml_load_string((string) (new PostsFeedController)()->getContent());

    expect((string) $xml->channel->language)->toBe($expected);
})->with([
    'underscore and capitals' => ['en_US', 'en-us'],
    'lower-case underscore' => ['en_us', 'en-us'],
    'hyphen and capitals' => ['en-US', 'en-us'],
    'language only' => ['en', 'en'],
]);

it('does not double the slash when the site address already ends in one', function (): void {
    $site = Mockery::mock(Statamic\Sites\Site::class);
    $site->shouldReceive('name')->andReturn('Example');
    $site->shouldReceive('absoluteUrl')->andReturn('https://example.test/');
    $site->shouldReceive('lang')->andReturn('en');
    $site->shouldReceive('handle')->andReturn('default');
    $site->shouldReceive('locale')->andReturn('en_US');
    Site::partialMock()->shouldReceive('current')->andReturn($site);

    /** @var SimpleXMLElement $xml */
    $xml = simplexml_load_string((string) (new PostsFeedController)()->getContent());
    $atom = $xml->channel->children('http://www.w3.org/2005/Atom')->link;

    expect((string) $xml->channel->link)->toBe('https://example.test/');
    expect((string) $atom->attributes()['href'])->toBe('https://example.test/feed.xml');
});
