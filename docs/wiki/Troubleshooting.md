Written against v0.1.0.

One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [A collection that lists its blueprints fails with Undefined array key 0](#a-collection-that-lists-its-blueprints-fails-with-undefined-array-key-0)
- [A template change in the host has no effect](#a-template-change-in-the-host-has-no-effect)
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

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted. None yet.
