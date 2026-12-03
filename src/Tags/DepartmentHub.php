<?php

declare(strict_types=1);

namespace UAMSWebAetherPosts\Tags;

use Illuminate\Support\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Site;
use Statamic\Fields\Value;
use Statamic\Sites\Site as SiteModel;
use Statamic\Tags\Context;
use Statamic\Tags\Parameters;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubOrganizationLookup;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubPeopleLookup;
use UAMSWebAetherPosts\Services\Posts\NewsSpringboardService;

/**
 * Provides the {{ department_hub }} tag backing the Departmental News Hub template
 * (UAMS-Web/uams-statamic-archive#1602).
 *
 * The hub is the `axis=type`, `scope={the site's org}`, `zones=department`
 * configuration of the shared news-magazine core. It resolves the current site's
 * `department_organization` (UAMS-Web/uams-statamic-archive#1556) through the
 * `DepartmentHubOrganizationLookup` contract and, when the site opts in, returns the
 * org-filtered, sticky-first lead + per-blueprint type sections (offset de-duplication,
 * {@see NewsSpringboardService::resolveDepartmentMagazine()}) and the leadership zone, read
 * through `DepartmentHubPeopleLookup::resolveLeadership()` (UAMS-Web/aether-posts#53).
 *
 * A site with no `department_organization`, or a host that binds no organization lookup, is
 * not a hub: `is_hub` is false so the template degrades to the news-only base rung (the
 * UAMS-Web/uams-statamic-archive#179 posts listing), with no people zone. A host that binds no people lookup
 * renders a hub with no leadership zone. Org-filtering is invariant on the enriched rung.
 *
 * Usage:
 *   {{ department_hub }}
 *     {{ if is_hub }}
 *       {{ lead }} … {{ /lead }}
 *       {{ sections }} <h2>{{ heading }}</h2> {{ posts }} … {{ /posts }} {{ /sections }}
 *       {{ if has_people }}{{ leadership }} … {{ /leadership }}{{ /if }}
 *     {{ else }} {{# degrade to the base-rung posts listing #}} {{ /if }}
 *   {{ /department_hub }}
 */
class DepartmentHub extends Tags
{
    /**
     * The {{ department_hub }} tag.
     *
     * @return array<string, mixed>
     */
    public function index(): array
    {
        /** @var SiteModel $current */
        $current = Site::current();
        $handle = $current->handle();
        $handle = \is_string($handle) ? $handle : '';

        $organization = $this->organization($handle);

        // Not an opt-in hub site, so the template degrades to the base-rung listing.
        if (! $organization instanceof Entry) {
            return [
                'is_hub' => false,
                'has_people' => false,
                'no_results' => true,
                'lead' => collect(),
                'sections' => [],
                'leadership' => collect(),
            ];
        }

        $orgId = $organization->id();
        $organizationIds = \is_string($orgId) && $orgId !== '' ? [$orgId] : [];

        $magazine = app(NewsSpringboardService::class)->resolveDepartmentMagazine(
            ['lead_count' => $this->leadCount()],
            $organizationIds,
            $handle
        );

        /** @var Collection<int, Entry> $lead */
        $lead = $magazine['lead'];
        $sections = $magazine['sections'];

        // The leadership spine (UAMS-Web/uams-statamic-archive#1557); the fuller roster is not shown.
        $leadership = $this->leadership($organization);

        return [
            'is_hub' => true,
            'organization' => $organization,
            'lead' => $lead,
            'sections' => $sections,
            'leadership' => $leadership,
            'has_people' => $leadership->isNotEmpty(),
            'no_results' => $lead->isEmpty() && ! $this->anySectionHasPosts($sections),
        ];
    }

    /**
     * The organization the site is the hub for.
     *
     * A host that binds no lookup has no hub sites, so the result is null and the tag degrades.
     *
     * @param  string  $siteHandle  The site being rendered.
     * @return Entry|null The organization, or null.
     */
    private function organization(string $siteHandle): ?Entry
    {
        // Degrade to the base rung when the host binds no lookup
        if (! app()->bound(DepartmentHubOrganizationLookup::class)) {
            return null;
        }

        return app(DepartmentHubOrganizationLookup::class)->organization($siteHandle);
    }

    /**
     * The people who hold a mapped leadership role in the organization.
     *
     * A host that binds no people lookup has no leadership zone.
     *
     * @param  Entry  $organization  The hub's organization.
     * @return Collection<int, Entry> The leadership entries, empty when none.
     */
    private function leadership(Entry $organization): Collection
    {
        // Render no leadership zone when the host binds no people lookup
        if (! app()->bound(DepartmentHubPeopleLookup::class)) {
            return collect();
        }

        return app(DepartmentHubPeopleLookup::class)->resolveLeadership($organization);
    }

    /**
     * The lead-band post count: an explicit `:lead_count` param wins, else the hub
     * entry's `lead_count` field, else the magazine default.
     */
    private function leadCount(): int
    {
        /** @var Parameters $params */
        $params = $this->params;
        /** @var Context $context */
        $context = $this->context;

        $value = $params->get('lead_count') ?? $context->get('lead_count');

        // An entry field reaches a tag's context AUGMENTED, so the context read is a
        // Value wrapper, not a scalar, so `is_numeric()` on it is false and the
        // editor's setting would be silently discarded. Unwrap first (the same
        // handling NewsSectionGrid applies to the sibling `sections` read).
        if ($value instanceof Value) {
            $value = $value->value();
        }

        return \is_numeric($value) && (int) $value > 0
            ? (int) $value
            : NewsSpringboardService::DEFAULT_LEAD_COUNT;
    }

    /**
     * Whether any resolved type section has posts.
     *
     * @param  array<int, array{type: string, heading: ?string, posts: Collection<int, Entry>}>  $sections
     */
    private function anySectionHasPosts(array $sections): bool
    {
        return \array_any($sections, static fn (array $section): bool => $section['posts']->isNotEmpty());
    }
}
