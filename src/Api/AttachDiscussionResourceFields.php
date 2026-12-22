<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\Api;

use Closure;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;
use FoF\Seo\SeoMeta\SeoMeta;
use Illuminate\Database\Eloquent\Collection;

/**
 * @see \Flarum\Api\Resource\DiscussionResource
 */
class AttachDiscussionResourceFields
{
    /** @var Discussion[] */
    private array $pending = [];

    /**
     * @return array<\Tobyz\JsonApiServer\Schema\Field\Field>
     */
    public function __invoke(): array
    {
        return [
            Schema\Relationship\ToOne::make('seoMeta')
                ->type('seoMeta')
                // Linkage would load the meta of every discussion in a list just for its id.
                ->withoutLinkage()
                ->includable()
                // Core would load it with SeoMetaResource::scope(), which checks the visibility
                // of every registered object type. A discussion being serialized is visible.
                ->get(fn (Discussion $discussion) => $this->load($discussion)),
        ];
    }

    /**
     * The serializer calls the closures once it has visited every discussion at
     * the same include depth, so the first one loads the meta for all of them.
     *
     * @return Closure(): ?SeoMeta
     */
    private function load(Discussion $discussion): Closure
    {
        if (!$discussion->relationLoaded('seoMeta')) {
            $this->pending[] = $discussion;
        }

        return function () use ($discussion) {
            // Discussions of the next depth may be pending by now: leave those to be loaded together.
            if (!$discussion->relationLoaded('seoMeta')) {
                (new Collection($this->pending))->loadMissing('seoMeta');
                $this->pending = [];
            }

            return $discussion->getRelationValue('seoMeta');
        };
    }
}
