<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\Subscribers;

use Flarum\Post\Event as PostEvent;
use FoF\Seo\SeoMeta\SeoMeta;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Keeps a discussion's stored meta in step with its posts.
 */
class PostSubscriber
{
    public function __construct(
        private readonly DiscussionSubscriber $discussionSubscriber,
    ) {
    }

    /**
     * Subscribe to events.
     */
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(PostEvent\Deleting::class, [$this, 'onModelEvent']);
        $events->listen(PostEvent\Posted::class, [$this, 'onModelEvent']);
        $events->listen(PostEvent\Revised::class, [$this, 'onModelEvent']);
        $events->listen(PostEvent\Hidden::class, [$this, 'onModelEvent']);
        $events->listen(PostEvent\Restored::class, [$this, 'onModelEvent']);
    }

    /**
     * Handle model event.
     */
    public function onModelEvent(object $event): void
    {
        $discussion = $event->post->discussion;

        $meta = SeoMeta::findOneByModel($discussion);

        if (!$meta) {
            $meta = SeoMeta::buildByModel($discussion);
        }

        if (!$meta->auto_update_data) {
            return;
        }

        $this->discussionSubscriber->updateMeta(
            $meta,
            $discussion,
            // The event comes before the delete, so the post can still be loaded.
            openingPostDeleted: $event instanceof PostEvent\Deleting && $event->post->id === $discussion->first_post_id
        );

        $meta->save();
    }
}
