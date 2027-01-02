# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently reopening a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `.claude/skills/decision-log/scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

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


## 2026-12-01: The news section classes move first, with the one helper only they use (UAMS-Web/aether-posts#7)

**Decision.** `NewsSectionGrid`, the `news_home` and `news_springboard` tags and `AugmentedEntryIds` move into the add-on, with the tests that pin them, under the `UAMSWebAetherPosts` namespace and with handles unchanged. The rule for the rest of the list on that ticket: a helper that only moving classes call moves with them; a helper the site shares with unrelated code is a decision of its own and is recorded here before it moves. `TagParam`, `DepartmentHubResolver`, `WhitespaceDelimitedWordMetrics`, `ProtectEntry`, `SyncEntryPublishedStatus`, `SitemapInclusionComputedsRegistrar` and the PDF packages stay undecided, and their classes stay in the site until each has an entry.

**Why.** `AugmentedEntryIds` is called by `NewsSectionGrid` and by the `uams_news` and `news_archive` tags and by no other class in the site, so it follows its callers. `NewsSectionGrid`, `news_home` and `news_springboard` call only that helper and `NewsSpringboardService`, which already lives here, so nothing shared is copied.

**Rejected.** Copying `TagParam` now to free `uams_news` and `news_archive`: eleven site classes call it, so a copy would drift from the original with no owner. Moving the whole list in one change, which would settle those shared classes without a decision.

**Companion.** `UAMS-Web/aether-posts#7`, `UAMS-Web/aether-posts#5`.

## 2026-12-01: The tag parameter and word metrics helpers move to `aether-shared` (UAMS-Web/aether-posts#27)

**Decision.** `TagParam` and `WhitespaceDelimitedWordMetrics` move out of the site into `UAMS-Web/aether-shared`, which the site and `aether-posts` both require. The posts classes that call them (`uams_news`, `news_archive`, the reading-metrics service and its registrar) move to this add-on once that package carries them.

**Why.** Both are pure helpers with callers outside the posts classes: `TagParam` has eight non-posts callers in the site and `WhitespaceDelimitedWordMetrics` is used by two modifiers. `aether-shared` exists for utilities more than one add-on uses, so one owner serves every caller and each changes a `use` line.

**Rejected.** Copying them into this add-on, which leaves two copies kept identical by hand. Reaching them through a contract in the site, which adds an interface for a 64-line static helper and a fake in every test.

**Companion.** `UAMS-Web/aether-posts#27`, `UAMS-Web/aether-shared#25`, `UAMS-Web/aether-posts#7`.

## 2026-12-01: The department hub tags reach the organization through contracts in `aether-shared` (UAMS-Web/aether-posts#28)

**Decision.** Two small contracts live in `UAMS-Web/aether-shared`: one returns the `organizations` entry a site's hub maps to, the other, optional, returns the hub's people. `aether-people` binds them to its existing `DepartmentHubResolver` and `DepartmentHubPeopleRoster`. The `news_archive` and `department_hub` tags move to this add-on, and the hub's people zone is empty when the optional contract is not bound.

**Why.** The hub is a departmental news page: its lead, sections and archive are news built by `NewsSpringboardService`, which is already here. Only the organization identity and the people zone belong to the people add-on, and each is a lookup. Contracts in the shared package let `aether-posts` use them without requiring `aether-people`.

**Rejected.** Requiring `aether-people` from this add-on, which makes the posts add-on depend on the whole people add-on for one lookup. Leaving the tags in the site, which keeps a news feature out of the news add-on.

**Companion.** `UAMS-Web/aether-posts#28`, `UAMS-Web/aether-shared#26`, `UAMS-Web/aether-people#213`, `UAMS-Web/aether-posts#7`.

## 2026-12-01: The news release PDF feature moves into this add-on with the Spatie packages required (UAMS-Web/aether-posts#29)

**Decision.** `NewsReleasePdfGenerator`, its two listeners and the PDF template move into `aether-posts`, which requires `spatie/laravel-pdf` and `spatie/browsershot`. A missing Node or Chrome runtime must produce a visible failure, not a silent absence of PDFs.

**Why.** The add-on already ships the `news_release` blueprint and the page that links `news_release_pdf`, so installing it without the generator leaves the display half of a feature. A site that publishes no news releases pays only two idle packages; the runtime is needed only where a release is saved.

**Rejected.** Leaving it in the site, which keeps the display half here and the generator elsewhere. A separate opt-in add-on, which splits one feature across two repositories and needs a new repository. Suggesting the packages and guarding registration, which makes a silent no-op.

**Companion.** `UAMS-Web/aether-posts#29`, `UAMS-Web/aether-posts#7`.

## 2026-12-01: The asset credit pipeline layer moves to `aether-shared`, then the news release asset classes move here (UAMS-Web/aether-posts#30)

**Decision.** The credit pipeline layer (`ProvidesComputedCreditText`, `ComputesAssetCreditText`, the digital source values trait, `AugmentedAssetHook` and `GenericAugmentedAssetWithCredit`) moves to `UAMS-Web/aether-shared` first. The news release `AugmentedAsset`, `ComputesNewsReleaseUsage` and `NewsReleaseUsageResolver` then move to this add-on, which registers them for the `news_releases` container.

**Why.** The news release class must be credit-aware or the site's fallback replaces it, and that layer is shared with the logo asset classes, so it needs one owner both consumers require. With it in the shared package, the add-on is complete on install.

**Rejected.** Leaving the classes in the site, which keeps the posts-domain usage logic outside the posts add-on. Moving only the usage trait and resolver, which leaves the site wiring a feature the add-on only half ships.

**Companion.** `UAMS-Web/aether-posts#30`, `UAMS-Web/aether-shared#27`, `UAMS-Web/aether-posts#7`.

## 2026-12-03: The department hub people zone stays the leadership spine through `resolveLeadership()` on the contract (UAMS-Web/aether-posts#53)

**Decision.** `DepartmentHubPeopleLookup` in `UAMS-Web/aether-shared` gains `resolveLeadership()`, `aether-people` implements it on `DepartmentHubPeopleRoster`, and the `department_hub` tag in this add-on reads the people zone from it. The hub's rendered output is unchanged.

**Why.** The site's tag renders only the people who hold a mapped leadership role; its own comment gates the fuller roster on the role-link audit. The contract as first written carried only `resolvePeople()`, which `aether-people` binds to the fuller roster, so moving the tag onto it would have changed the people zone on every hub site inside a move ticket. `news_archive` needs only the organization lookup and moves independently.

**Rejected.** Using `resolvePeople()` as the contract stands, which ships a change nobody reviewed to the people zone. Leaving `department_hub` in the site, which stalls the last slice of UAMS-Web/aether-posts#7 for a method the contract can carry.

**Companion.** `UAMS-Web/aether-posts#53`, `UAMS-Web/aether-shared#44`, `UAMS-Web/aether-people#232`, `UAMS-Web/aether-posts#55`, `UAMS-Web/aether-posts#7`.

## 2026-12-14: The `statamic/cms` floor is `^6.43.2` (UAMS-Web/aether-posts#182)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`. The repository owner decided it for every repository.

**Why.** `uams-web/patches-statamic-cms` pins one exact 6.43 release, and the version in use is on the 6.43 or later line, so the older releases `^6.35` allowed were never tested.

**Rejected.** Keeping `^6.35`, which promises releases nothing tests.

## 2026-12-28: The news release PDF stays built during the save, and a build is measured before it is queued (UAMS-Web/aether-posts#230)

**Decision.** `GenerateNewsReleasePdf` keeps building the PDF in the save request. A build is timed on a server first (`UAMS-Web/aether-posts#238`). If the wait proves unacceptable, only the build is queued and the removal of a PDF stays in the save.

**Why.** News releases are saved far less often than ordinary pages, the failure message shown during the save is the only signal an editor has, and a queue adds a worker that must be running plus a case where a PDF returns after a release is hidden. The editor's wait has not been measured, so nothing justifies those costs yet.

**Rejected.** Queueing the build now, which adds the worker dependency and the hidden-release race against a wait nobody has measured, and leaves the failure message without a place to appear.

**Companion.** `UAMS-Web/aether-posts#230`, `UAMS-Web/aether-posts#238`.

## 2026-12-30: News release media contacts use the shared person check (UAMS-Web/uams-operations#426)

**Decision.** The media contacts component decides whom to list, and counts them for its heading, with the shared person check, reading `visibility_level` from each person. The repository owner decided the rule it applies.

**Why.** Being added to the media contact group is the choice to publish a person's contact details there.

**Rejected.** Counting every published person in the group without the check.
