<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\Page;

use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\Relation;

/** @internal */
trait LoadsMentionRelations
{
    /** @return array<array-key, string|callable> */
    protected function mentionRelations(User $actor): array
    {
        if (!$this->extensionManager->isEnabled('flarum-mentions')) {
            return [];
        }

        $relations = [
            'mentionsPosts'      => fn (Relation $query) => $query->whereVisibleTo($actor),
            'mentionsPosts.user' => fn (Relation $query) => $query->whereVisibleTo($actor),
            'mentionsPosts.discussion',
            'mentionsUsers'  => fn (Relation $query) => $query->whereVisibleTo($actor),
            'mentionsGroups' => fn (Relation $query) => $query->whereVisibleTo($actor),
        ];

        if ($this->extensionManager->isEnabled('flarum-tags')) {
            $relations['mentionsTags'] = fn (Relation $query) => $query->whereVisibleTo($actor);
        }

        return $relations;
    }
}
