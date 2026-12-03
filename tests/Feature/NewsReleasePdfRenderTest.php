<?php

declare(strict_types=1);

namespace UAMSWebAetherPosts\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Vite as LaravelVite;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use Statamic\Contracts\Globals\GlobalSet as GlobalSetContract;
use Statamic\Entries\Entry;
use Statamic\Facades\CP\Toast;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\GlobalCollection;
use Statamic\Globals\Variables;
use Tests\TestCase;
use UAMSWebAetherPosts\Services\NewsRelease\NewsReleasePdfGenerator;

/**
 * Host-bound full render of the news release PDF template, and the missing Node and
 * Chrome failure path.
 *
 * A host that still carries its own `resources/views/pdf/news_release.antlers.html`
 * renders that copy instead of the add-on's, so set it aside before a run that is meant
 * to cover the add-on's template.
 *
 * The template calls the host's modifiers (`ap_style_date`, `ensure_left_bard`,
 * `merge_array`), partials, the `uams_multisite_settings` global and Vite
 * entries, so only a host application can render it. The add-on's own suite
 * pins the generator with a stubbed Antlers parse instead.
 *
 * This class extends the host's `Tests\TestCase`, so it runs from the host root
 * (see `docs/DEVELOPMENT.md`) and never in `composer ci`.
 *
 * @command  php artisan test vendor/uams-web/aether-posts/tests/Feature/NewsReleasePdfRenderTest.php
 */
final class NewsReleasePdfRenderTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    /**
     * The rendered page carries the release line, the title and the footer
     * end marker, and none of the placeholder contact names.
     */
    public function test_it_renders_press_release_html_containing_the_core_template_markup(): void
    {
        // Swap the Vite manager so the vite tags do not read manifest.json
        $this->disableVite();

        // Seed the multisite global so the cascade exposes it to the template
        $this->stubMultisiteSettingsGlobal();

        // Render a mocked entry through the add-on's generator and the host's template
        $html = (new NewsReleasePdfGenerator)->renderPressReleaseHtml($this->makeEntryMock());

        // The release line
        $this->assertStringContainsString('FOR IMMEDIATE RELEASE:', $html);

        // The entry title
        $this->assertStringContainsString('Mock News Release Title for PDF Test', $html);

        // The footer end marker
        $this->assertStringContainsString('class="end-marker"', $html);
        $this->assertStringContainsString('###', $html);

        // The default boilerplate heading
        $this->assertStringContainsString('About UAMS', $html);

        // No media contact on the entry, so no contact list is rendered
        $this->assertStringNotContainsString('media-contacts-list', $html);
    }

    /**
     * With Node and Chrome absent, saving a published release logs an error and queues the
     * failure toast, and leaves the entry without a PDF.
     */
    public function test_it_reports_a_missing_node_and_chrome_runtime(): void
    {
        // Point the PDF driver at binaries that do not exist
        config([
            'laravel-pdf.browsershot.node_binary' => 'C:/absent/node.exe',
            'laravel-pdf.browsershot.chrome_path' => 'C:/absent/chrome.exe',
        ]);

        // Record every logged message
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = [$event->level, $event->message];
        });

        // Save a published news release without firing the save listeners
        $entry = EntryFacade::make()
            ->collection('posts')
            ->blueprint('news_release')
            ->slug('missing-runtime-release')
            ->published(true)
            ->date(now()->subHour())
            ->data(['title' => 'Missing Runtime Release']);
        $entry->saveQuietly();

        // Run the add-on's sync against it
        (new NewsReleasePdfGenerator)->syncPdfForEntry(EntryFacade::find($entry->id()));

        // The error is logged
        $this->assertContains(
            ['error', 'NewsReleasePdfGenerator: failed to generate or store PDF'],
            $logged
        );

        // The Control Panel toast is the failure toast
        $toasts = array_map(static fn (\Statamic\CP\Toasts\Toast $toast): array => $toast->toArray(), Toast::all());
        $this->assertSame(NewsReleasePdfGenerator::FAILURE_TOAST, $toasts[0]['message'] ?? null);
        $this->assertSame('error', $toasts[0]['type'] ?? null);

        // No PDF was attached
        $this->assertEmpty((array) EntryFacade::find($entry->id())->get('news_release_pdf'));

        // Remove the entry from the mirror
        EntryFacade::find($entry->id())->deleteQuietly();
    }

    /**
     * Seed the `uams_multisite_settings` global into the cascade, because the
     * content submodule that normally holds it may be absent.
     */
    private function stubMultisiteSettingsGlobal(): void
    {
        // Resolve the default site for the localization the cascade requests
        $siteHandle = Site::default()->handle();

        // Build a real global set and variables carrying the fields the template reads
        $parent = GlobalSet::make('uams_multisite_settings');

        $variables = new Variables;
        $variables->globalSet($parent);
        $variables->locale($siteHandle);
        $variables->data([
            'copyright_holder' => 'University of Arkansas for Medical Sciences',
            'boilerplate' => ['about-uams'],
        ]);

        // Stub the contract so the cascade resolves the variables for the site
        $set = Mockery::mock(GlobalSetContract::class);
        $set->shouldReceive('in')->andReturn($variables);

        // The cascade reads globals through this one call
        GlobalSet::shouldReceive('all')->andReturn(GlobalCollection::make([$set]));
    }

    /**
     * Replace the container's Vite manager with one that renders nothing.
     */
    private function disableVite(): void
    {
        $fake = new class extends LaravelVite
        {
            public function toHtml(): string
            {
                return '';
            }

            public function asset($asset, $buildDirectory = null): string
            {
                return '';
            }

            public function content($asset, $buildDirectory = null): string
            {
                return '';
            }
        };

        $this->app->instance(LaravelVite::class, $fake);
    }

    /**
     * A mocked news release entry shaped like the augmented template variables.
     *
     * @return Entry&MockInterface
     */
    private function makeEntryMock(): Entry
    {
        // Minimal entry data; an empty Bard list skips block asset detection
        $entryData = [
            'title' => 'Mock News Release Title for PDF Test',
            'date' => Carbon::parse('2026-04-06 12:00:00'),
            'excerpt' => '',
            'content' => [],
            'dateline' => "LITTLE ROCK \u{2014} ",
            'boilerplate_query' => true,
            'page_builder' => null,
            'template' => 'news_release',
        ];

        // Build a strict mock of the concrete entry class
        $entry = Mockery::mock(Entry::class);
        $entry->shouldReceive('site')->andReturn(Site::default());
        $entry->shouldReceive('toDeferredAugmentedArray')->andReturn($entryData);
        $entry->shouldReceive('toAugmentedArray')->andReturn($entryData);
        $entry->shouldReceive('get')->andReturnUsing(
            fn (string $key, mixed $default = null): mixed => array_key_exists($key, $entryData)
                ? $entryData[$key]
                : $default
        );

        return $entry;
    }
}
