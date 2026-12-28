One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [A collection that lists its blueprints fails with Undefined array key 0](#a-collection-that-lists-its-blueprints-fails-with-undefined-array-key-0)
- [A template change in the host has no effect](#a-template-change-in-the-host-has-no-effect)
- [A news release saves but its PDF could not be generated](#a-news-release-saves-but-its-pdf-could-not-be-generated)
- [Fixed](#fixed)

## A collection that lists its blueprints fails with Undefined array key 0

Opening the collection in the Control Panel, or any code that lists its blueprints, fails with:

```text
Undefined array key 0
```

**Cause:** the add-on serves its collection blueprints from its own directories, which needs the `statamic-blueprint-namespace-slash` patch for `statamic/cms`. Without the patch, Statamic cannot read a collection blueprint from an add-on.

**Fix:** require [`uams-web/patches-statamic-cms`](https://github.com/UAMS-Web/patches-statamic-cms) in the host and list the patch in the host's patch configuration, then reinstall `statamic/cms` so the patch applies.

## A template change in the host has no effect

You edit `resources/views/posts/post.antlers.html` in the add-on's `vendor/` copy, and the page does not change, or a copy in the host's own views is not used.

**Cause:** the add-on's templates are added after the host's views, so a host copy wins, and `vendor/` is overwritten on every install.

**Fix:** copy the template into the host's `resources/views` at the same path and edit that copy.

## A news release saves but its PDF could not be generated

Saving a published news release shows an error toast:

```text
The news release was saved, but its PDF could not be generated. Check that Node and Chrome are installed on the server, and see the application log.
```

The application log holds `NewsReleasePdfGenerator: failed to generate or store PDF` with the underlying error.

**Cause:** the PDF is drawn by Chrome, driven through Node, and one of them is missing or not on the path the server user sees.

**Fix:** install Node and Chrome on the server that saves news releases, or point `laravel-pdf.browsershot.node_binary` and `laravel-pdf.browsershot.chrome_path` at them. Then save the release again; the release itself was saved, so only the PDF is missing. Since v0.2.0.

**Other failures show no toast and leave only a warning in the log.** A missing `news_releases` asset container logs `NewsReleasePdfGenerator: asset container not found` and stores nothing. A release with no publish date or slug logs `NewsReleasePdfGenerator: could not build PDF storage path`. A PDF template that cannot be rendered logs `GenerateNewsReleasePdf: listener failed`, with the error's message and the entry id in the log context. In each case the release is saved without a PDF, so check the application log when a release has none. Create the `news_releases` container, or fix the template copy in the host's `resources/views/pdf/`, and save the release again.

## Fixed

### Full displays the news feed

Before v0.3.6, the News tag could treat the saved Full setting as blank and return the news feed. Upgrade to v0.3.6 or later to display the selected published post. If the host overrides the News block template, check the override against the bundled template.
