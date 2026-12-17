<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\Integration\Sitemap;

use FoF\Seo\Indexability\IndexabilityPolicy;
use Illuminate\Support\Collection;

/**
 * fof/sitemap query modifier: leaves out the homepage while it shows a
 * fof/pages Page fof/seo marks noindex.
 */
class ConstrainStaticUrls
{
    public function __construct(
        protected readonly IndexabilityPolicy $policy,
    ) {
    }

    /**
     * @param Collection<array-key, string> $routes Route names; fof/sitemap 3.2 lists the homepage as `default`.
     *
     * @return Collection<array-key, string>
     */
    public function __invoke(Collection $routes): Collection
    {
        return $this->policy->homepageNoindexed()
            ? $routes->reject(fn (string $route) => $route === 'default')
            : $routes;
    }
}
