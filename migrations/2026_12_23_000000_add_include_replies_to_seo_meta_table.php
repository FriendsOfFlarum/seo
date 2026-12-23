<?php

/*
 * This file is part of fof/seo.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

use Flarum\Database\Migration;

// NULL follows the forum-wide setting.
return Migration::addColumns('seo_meta', [
    'include_replies' => ['boolean', 'nullable' => true],
]);
