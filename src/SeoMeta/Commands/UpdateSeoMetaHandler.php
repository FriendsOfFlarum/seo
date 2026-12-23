<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\SeoMeta\Commands;

use Flarum\Foundation\ValidationException;
use FoF\Seo\SeoMeta\SeoMeta;
use Illuminate\Support\Arr;

class UpdateSeoMetaHandler
{
    /**
     * Handle SeoMeta update.
     */
    public function handle(UpdateSeoMeta $command): SeoMeta
    {
        $command->actor->assertCan('fof-seo.canConfigure');

        $seoMeta = SeoMeta::findOrFail($command->id);

        $includeReplies = Arr::get($command->data, 'attributes.includeReplies');

        // The endpoint's custom action skips the schema's own validation, and any
        // other value would be cast to one of the two overrides.
        if ($includeReplies !== null && !is_bool($includeReplies)) {
            throw new ValidationException(['includeReplies' => 'includeReplies must be true, false or null.']);
        }

        $seoMeta->auto_update_data = Arr::get($command->data, 'attributes.autoUpdateData', true);
        $seoMeta->title = Arr::get($command->data, 'attributes.title');
        $seoMeta->description = Arr::get($command->data, 'attributes.description');
        $seoMeta->keywords = Arr::get($command->data, 'attributes.keywords');

        // Robots
        $seoMeta->robots_noindex = Arr::get($command->data, 'attributes.robotsNoindex', false);
        $seoMeta->robots_nofollow = Arr::get($command->data, 'attributes.robotsNofollow', false);
        $seoMeta->robots_noarchive = Arr::get($command->data, 'attributes.robotsNoarchive', false);
        $seoMeta->robots_noimageindex = Arr::get($command->data, 'attributes.robotsNoimageindex', false);
        $seoMeta->robots_nosnippet = Arr::get($command->data, 'attributes.robotsNosnippet', false);

        // Structured data
        $seoMeta->include_replies = $includeReplies;

        // Twitter tags
        $seoMeta->twitter_title = Arr::get($command->data, 'attributes.twitterTitle', null);
        $seoMeta->twitter_description = Arr::get($command->data, 'attributes.twitterDescription', null);
        $seoMeta->twitter_image = Arr::get($command->data, 'attributes.twitterImage', null);
        $seoMeta->twitter_image_source = Arr::get($command->data, 'attributes.twitterImageSource', null);

        // Open graph tags
        $seoMeta->open_graph_title = Arr::get($command->data, 'attributes.openGraphTitle', null);
        $seoMeta->open_graph_description = Arr::get($command->data, 'attributes.openGraphDescription', null);
        $seoMeta->open_graph_image = Arr::get($command->data, 'attributes.openGraphImage', null);
        $seoMeta->open_graph_image_source = Arr::get($command->data, 'attributes.openGraphImageSource', null);

        // Estimated reading time
        $seoMeta->estimated_reading_time = Arr::get($command->data, 'attributes.estimatedReadingTime', null);

        // Save changes
        $seoMeta->save();

        return $seoMeta;
    }
}
