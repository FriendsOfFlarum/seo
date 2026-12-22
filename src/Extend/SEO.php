<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\Extend;

use Flarum\Extend\ExtenderInterface;
use Flarum\Extension\Extension;
use FoF\Seo\Page\PageManager;
use FoF\Seo\SeoMeta\SeoMetaObjects;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Arr;

class SEO implements ExtenderInterface
{
    /**
     * @var array<string, class-string>
     */
    protected array $extenders = [];

    /**
     * @var array<string, class-string|null>
     */
    protected array $objectTypes = [];

    /**
     * Register a new extender.
     *
     * @param string       $name     Unique extender name
     * @param class-string $extender Extender class
     */
    public function addExtender(string $name, string $extender): self
    {
        $this->extenders[$name] = $extender;

        return $this;
    }

    /**
     * Remove existing extender.
     *
     * @param string $name Extender name
     */
    public function removeExtender(string $name): self
    {
        Arr::forget($this->extenders, $name);

        return $this;
    }

    /**
     * Let SEO meta of an object type be read and changed through the API, for
     * objects the actor can see.
     *
     * @param string            $objectType As stored in `seo_meta.object_type`, e.g. `discussions`
     * @param class-string|null $model      The model holding these objects, with visibility scoping
     *                                      (`whereVisibleTo`); null for a page with no row of its own,
     *                                      whose meta is stored with object id -1
     */
    public function objectType(string $objectType, ?string $model = null): self
    {
        $this->objectTypes[$objectType] = $model;

        return $this;
    }

    public function extend(Container $container, ?Extension $extension = null): void
    {
        $container->resolving(PageManager::class, function (PageManager $page) use ($container) {
            foreach ($this->extenders as $name => $extender) {
                $page->addExtender($name, $container->make($extender));
            }

            return $page;
        });

        $container->singletonIf(SeoMetaObjects::class);

        $container->resolving(SeoMetaObjects::class, function (SeoMetaObjects $objects) {
            foreach ($this->objectTypes as $objectType => $model) {
                $objects->register($objectType, $model);
            }
        });
    }
}
