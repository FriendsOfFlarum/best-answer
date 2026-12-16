<?php

/*
 * This file is part of fof/best-answer.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        if (!$schema->hasIndex('users', ['best_answer_count'])) {
            $schema->table('users', function (Blueprint $table) {
                $table->index('best_answer_count');
            });
        }
    },
    'down' => function (Builder $schema) {
        $prefix = $schema->getConnection()->getTablePrefix();

        if ($schema->hasIndex('users', "{$prefix}users_best_answer_count_index")) {
            $schema->table('users', function (Blueprint $table) {
                $table->dropIndex(['best_answer_count']);
            });
        }
    },
];
