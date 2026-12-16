<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\Breadcrumb;

use Flarum\Http\SlugManager;
use Flarum\Http\UrlGenerator;
use Flarum\Tags\Tag;
use FoF\Seo\SeoProperties;
use Illuminate\Support\Collection;

/**
 * Builds the tag-hierarchy portion of breadcrumb trails.
 *
 * Only *primary* tags form a breadcrumb path — secondary tags are flat labels,
 * not a category hierarchy, so they are ignored. Each distinct primary lineage
 * (a deepest primary tag plus its ancestors) yields one trail; a discussion in
 * two unrelated primary tags therefore produces two BreadcrumbLists.
 */
class TagBreadcrumb
{
    /**
     * All tags keyed by id, loaded once so the ancestor walk never lazy-loads
     * a parent per level. Tags are a small, bounded set.
     *
     * @var Collection<int, Tag>|null
     */
    private ?Collection $tagsById = null;

    public function __construct(
        private readonly UrlGenerator $url,
        private readonly SlugManager $slugs,
    ) {
    }

    /**
     * The distinct primary lineages among a discussion's tags. Each lineage is
     * a list of Crumbs beginning with the "Tags" root and continuing root →
     * leaf through the primary ancestry. Secondary tags are excluded.
     *
     * Returns an empty array when there are no primary tags (e.g. a discussion
     * tagged only with secondary tags), so the caller emits just Home › title.
     *
     * @param Collection<int, Tag> $tags
     *
     * @return list<list<Crumb>>
     */
    public function primaryLineages(Collection $tags): array
    {
        $primary = $tags->filter(fn (Tag $tag) => $this->isHierarchical($tag));

        if ($primary->isEmpty()) {
            return [];
        }

        $attachedIds = $primary->map(fn (Tag $tag) => $tag->id)->all();

        // A "leaf" is a hierarchical tag that is not an ancestor of another
        // attached hierarchical tag — i.e. the most specific tag on each branch.
        // This folds a parent + its attached child into a single lineage.
        $parentIds = $primary
            ->map(fn (Tag $tag) => $tag->parent_id)
            ->filter(fn (?int $id) => $id !== null && in_array($id, $attachedIds, true))
            ->all();

        // Order lineages as the forum lists tags (root position, then the
        // leaf's own), not by the unordered discussion_tag rows, so the first
        // trail is stable across databases.
        $leaves = $primary
            ->reject(fn (Tag $tag) => in_array($tag->id, $parentIds, true))
            ->sortBy([
                fn (Tag $a, Tag $b) => ($this->lineage($a)[0]->position ?? PHP_INT_MAX) <=> ($this->lineage($b)[0]->position ?? PHP_INT_MAX),
                fn (Tag $a, Tag $b) => ($a->position ?? PHP_INT_MAX) <=> ($b->position ?? PHP_INT_MAX),
                fn (Tag $a, Tag $b) => $a->id <=> $b->id,
            ]);

        $lineages = [];

        foreach ($leaves as $leaf) {
            // The lineage is the pure tag chain (root → leaf). The "Tags" root
            // crumb is only used on tag pages (see pushAncestorsOf), not on
            // discussion trails, which read Forum › {tag lineage} › {title}.
            $crumbs = [];

            foreach ($this->lineage($leaf) as $tag) {
                $crumbs[] = $this->crumbFor($tag);
            }

            $lineages[] = $crumbs;
        }

        return $lineages;
    }

    /**
     * Whether a tag is part of the navigable tag hierarchy (and so belongs in a
     * breadcrumb path). Mirrors core's own definition — a primary tag has a
     * `position` and no parent; a child tag has a parent — rather than the
     * legacy `is_primary` column, which can drift out of sync on older forums
     * (e.g. discuss.flarum.org, where every top-level tag has `is_primary = 0`
     * but a non-null `position`). Secondary tags (no position, no parent) are
     * flat labels and excluded.
     */
    private function isHierarchical(Tag $tag): bool
    {
        return $tag->parent_id !== null || $tag->position !== null;
    }

    /**
     * Compose the breadcrumb trail(s) for a discussion: Home › {primary
     * lineage} › {title}, one trail per primary lineage. The first lineage
     * fills the pre-seeded primary trail; any further lineages are added as
     * extra trails. With no primary lineages the discussion gets a single
     * Home › title trail.
     *
     * Returns the leaf of the first trail's lineage (the tag the discussion is
     * filed under), or null when there is no primary lineage, so callers can
     * reference it without building the lineages again.
     *
     * @param Collection<int, Tag> $tags
     */
    public function emitDiscussionTrails(SeoProperties $properties, Collection $tags, string $title): ?Crumb
    {
        $lineages = $this->primaryLineages($tags);

        // First (or only) trail uses the pre-seeded primary trail.
        $first = $properties->breadcrumb();

        foreach ($lineages[0] ?? [] as $crumb) {
            $first->push($crumb);
        }

        $first->push(new Crumb($title));

        // Additional primary lineages each become their own trail.
        foreach (array_slice($lineages, 1) as $lineage) {
            $trail = $properties->newBreadcrumb();

            foreach ($lineage as $crumb) {
                $trail->push($crumb);
            }

            $trail->push(new Crumb($title));

            $properties->addBreadcrumb($trail);
        }

        return $lineages === [] ? null : $lineages[0][array_key_last($lineages[0])];
    }

    /**
     * Push "Tags" then the lineage *down to but not including* the given tag —
     * used on a tag page, where the tag itself is the current (last) crumb. A
     * tag page is about that tag, so it is shown even for a secondary tag.
     */
    public function pushAncestorsOf(BreadcrumbTrail $trail, Tag $tag): void
    {
        $trail->push(new Crumb('Tags', $this->url->to('forum')->route('tags'), 'CollectionPage'));

        $lineage = $this->lineage($tag);
        array_pop($lineage); // drop the tag itself; the caller adds it as the leaf

        foreach ($lineage as $ancestor) {
            $trail->push($this->crumbFor($ancestor));
        }
    }

    public function parentOf(Tag $tag): ?Tag
    {
        return $tag->parent_id !== null ? $this->allTagsById()->get($tag->parent_id) : null;
    }

    public function crumbFor(Tag $tag): Crumb
    {
        return new Crumb(
            $tag->name,
            // The configured slug driver's form, as the tag page uses (#204).
            $this->url->to('forum')->route('tag', ['slug' => $this->slugs->forResource(Tag::class)->toSlug($tag)]),
            'CollectionPage',
        );
    }

    /**
     * The tag's ancestor chain, ordered root → … → tag. Walks `parent_id`
     * against an in-memory map of all tags so a deep chain costs no extra
     * queries (core only eager-loads one level of `parent`). Guards against
     * cycles.
     *
     * @return list<Tag>
     */
    private function lineage(Tag $tag): array
    {
        $byId = $this->allTagsById();

        $chain = [];
        $seen = [];
        $current = $tag;

        while ($current !== null && !isset($seen[$current->id])) {
            $seen[$current->id] = true;
            array_unshift($chain, $current);
            $current = $current->parent_id !== null ? $byId->get($current->parent_id) : null;
        }

        return $chain;
    }

    /**
     * @return Collection<int, Tag>
     */
    private function allTagsById(): Collection
    {
        return $this->tagsById ??= $this->loadAllTags()->keyBy('id');
    }

    /**
     * Load every tag once for the in-memory ancestor walk. Overridable so the
     * lineage logic can be unit-tested without a database.
     *
     * @return Collection<int, Tag>
     */
    protected function loadAllTags(): Collection
    {
        return Tag::all();
    }
}
