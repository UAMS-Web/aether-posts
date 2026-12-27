<?php

declare(strict_types=1);

namespace UAMSWebAetherPosts\Listeners;

use Illuminate\Support\Facades\Log;
use Statamic\Entries\Entry;
use Statamic\Events\EntrySaved;
use UAMSWebAetherPosts\Services\NewsRelease\NewsReleasePdfGenerator;

/**
 * Listens for {@see EntrySaved} and syncs a news release PDF when appropriate.
 *
 * Runs only for entries in the `posts` collection whose blueprint handle is
 * `news_release`. Delegates to {@see NewsReleasePdfGenerator::syncPdfForEntry()}
 * so the PDF is stored in the `news_releases` container and the
 * `news_release_pdf` field is updated. Uses a static guard against nested runs so
 * `saveQuietly()` inside the generator does not trigger nested listener runs.
 * Logs listener-level failures without throwing them again.
 */
class GenerateNewsReleasePdf
{
    /**
     * When true, {@see self::handle()} returns immediately to avoid nested PDF
     * generation while {@see NewsReleasePdfGenerator::syncPdfForEntry()} runs.
     */
    // A property default is never a covered line, so the mutation runner skips it as
    // uncovered. Applied by hand, `true` fails GenerateNewsReleasePdfListenerTest.
    // @pest-mutate-ignore: FalseToTrue
    private static bool $generating = false;

    /**
     * Sync or remove the PDF for a qualifying news release entry, or no-op.
     *
     * Skips when already generating or when the entry is not a `posts`
     * `news_release`. The PDF is generated only when the entry is publicly live:
     * `status() === 'published'`, not Editors Only and not password protected.
     * Otherwise any existing PDF is removed instead, so a release that not every
     * visitor may open has no public file.
     *
     * @param  EntrySaved  $event  Statamic entry save event
     */
    public function handle(EntrySaved $event): void
    {
        // Skip nested invocations while a PDF sync is already running
        if (self::$generating) {
            return;
        }

        // Read the entry from the event payload
        /** @var Entry $entry */
        $entry = $event->entry;

        // Resolve the generator that owns the PDF lifecycle
        $generator = app(NewsReleasePdfGenerator::class);

        // Skip entries that are not a `posts` `news_release`
        if (! $generator->appliesTo($entry)) {
            return;
        }

        // Set the generating flag to prevent nested runs
        self::$generating = true;

        // Generate when every visitor may open the release; otherwise remove any existing PDF
        try {
            if ($entry->status() === 'published'
                && (bool) $entry->value('editors_only') === false
                && (bool) $entry->value('password_protected') === false
            ) {
                // Entry is publicly live: (re)generate and attach its PDF
                $generator->syncPdfForEntry($entry);
            } else {
                // Draft, scheduled, expired, Editors Only or password protected: ensure no public PDF lingers
                $generator->removePdfForEntry($entry);
            }
        } catch (\Throwable $throwable) {
            // Log failures without breaking the control panel save response
            Log::warning('GenerateNewsReleasePdf: listener failed', [
                'entry_id' => $entry->id(),
                'message' => $throwable->getMessage(),
            ]);
        } finally {
            // Reset the generating flag to allow nested runs
            self::$generating = false;
        }
    }
}
