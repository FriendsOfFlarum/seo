<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Schema\Builder;

/*
 * Viewing a page doesn't refresh its stored meta, so clear what was taken from
 * opening posts that are hidden or deleted.
 */
return [
    'up' => function (Builder $schema) {
        $meta = fn () => $schema->getConnection()->table('seo_meta')
            ->where('object_type', 'discussions')
            ->where('auto_update_data', true)
            ->whereIn('object_id', fn (Query $query) => $query
                ->select('discussions.id')
                ->from('discussions')
                ->leftJoin('posts', 'posts.id', '=', 'discussions.first_post_id')
                ->where(fn (Query $query) => $query->whereNull('posts.id')->orWhereNotNull('posts.hidden_at')));

        $meta()->update(['description' => null, 'estimated_reading_time' => null]);
        $meta()->where(fn (Query $query) => $query->whereNull('open_graph_image_source')->orWhere('open_graph_image_source', 'auto'))
            ->update(['open_graph_image' => null, 'open_graph_image_source' => null]);
    },
    'down' => function (Builder $schema) {
        // The cleared values came from the posts and are stored again when those change.
    },
];
