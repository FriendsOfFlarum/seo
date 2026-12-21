<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace FoF\Seo\SeoMeta;

use Flarum\Database\AbstractModel;
use Flarum\Database\IntegerKey;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * @see \FoF\Seo\Extend\SEO::objectType()
 */
class SeoMetaObjects
{
    /**
     * @var array<string, class-string<AbstractModel>|null>
     */
    protected array $types = [];

    /**
     * @param class-string<AbstractModel>|null $model A model with visibility scoping (`whereVisibleTo`)
     */
    public function register(string $objectType, ?string $model = null): void
    {
        $this->types[$objectType] = $model;
    }

    public function isVisibleTo(User $actor, string $objectType, int $objectId): bool
    {
        if (!array_key_exists($objectType, $this->types)) {
            return false;
        }

        $model = $this->types[$objectType];

        if ($model === null) {
            return $objectId === -1;
        }

        if (!IntegerKey::fits(new $model(), $objectId)) {
            return false;
        }

        return $model::whereVisibleTo($actor)->whereKey($objectId)->exists();
    }

    public function scopeVisibleTo(Builder $query, User $actor): void
    {
        $query->where(function (Builder $query) use ($actor) {
            $query->whereRaw('1 = 0');

            foreach ($this->types as $objectType => $model) {
                $query->orWhere(function (Builder $query) use ($objectType, $model, $actor) {
                    $query->where('object_type', $objectType);

                    if ($model === null) {
                        $query->where('object_id', -1);
                    } else {
                        // Correlated, so a query already narrowed to a row or two (an included
                        // relationship, a lookup by id) checks just those objects.
                        $key = (new $model())->getQualifiedKeyName();

                        $query->whereExists(
                            $model::whereVisibleTo($actor)
                                ->select($key)
                                ->whereColumn($key, $query->qualifyColumn('object_id'))
                                ->toBase()
                        );
                    }
                });
            }
        });
    }
}
