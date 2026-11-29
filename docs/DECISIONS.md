# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently relitigating a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-11-28: Posts, post categories and post tags are their own add-on (UAMS-Web/aether-posts#1)

**Decision.** `aether-posts` (package `uams-web/aether-posts`, namespace `UAMSWebAetherPosts`) holds the `posts`, `post_categories` and `post_tags` collections, shared by every site that publishes posts. It started from `UAMS-Web/statamic-addon-template` and is MIT licensed, as the other add-ons are, ahead of the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`.

**Why.** The move of every remaining collection out of the site into add-ons was decided in `UAMS-Web/uams-statamic#1608`: each collection group gets one definition that every consuming site installs, instead of a copy in the site. The table on that ticket assigns `posts`, `post_categories` and `post_tags` to `aether-posts`, shared.

**Rejected.** Leaving the collections in the site, which `UAMS-Web/uams-statamic#1608` decided against for every remaining collection.

**Companion.** `UAMS-Web/aether-posts#1`, `UAMS-Web/uams-statamic#1608`, `UAMS-Web/uams-statamic#1606`.

## 2026-11-29: The posts collections arrive in slices; the page builder News block waits for its release (UAMS-Web/aether-posts#5)

**Decision.** The first move carries the six blueprints, the `uamsweb_post_curation` and `uamsweb_post_subject_matter` fieldsets, the 14 templates, the five scopes, the news springboard and syndication services, the reverse-reference computed and the category link tag. Classes that read site code stay in the site for a later slice: the feed controller, the `news_archive` and `uams_news` tags, the reading-metrics service, the news-release PDF generator and its two listeners, the news-release asset classes, `NewsSectionGrid` with the `news_home` and `news_springboard` tags, and `DepartmentHub`. The News block is registered from here only when the page builder's registry does not already hold it.

**Why.** Each class was read before it moved. Those left behind call classes the site shares with other code (`ProtectEntry`, `DepartmentHubResolver`, `AugmentedEntryIds`, `TagParam`, `WhitespaceDelimitedWordMetrics`), or need packages the add-on would have to start requiring (`spatie/laravel-pdf`, `spatie/browsershot`). `aether-page-builder` 0.1.0 registers `uamsweb_block_news` with its own fieldset, and its registry refuses a second fieldset for a handle, so registering it unconditionally would fail at boot.

**Rejected.** Moving every candidate in one change, which would copy shared site classes into the add-on. Registering the block unconditionally, which breaks boot against the page builder as released.

**Companion.** `UAMS-Web/aether-posts#5`, `UAMS-Web/uams-statamic#1608`.

