<?php

/*
 * This file is part of fof/best-answer.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Schema\Builder;

// Earlier versions kept hidden best answers selected. A tag added by fof-best-answer.select_best_answer_tags
// stays on these discussions: moving it from here would leave the tags' discussion counts and last posted
// discussions behind.
return [
    'up' => function (Builder $schema) {
        // Flarum only runs migrations in a transaction on PostgreSQL, and a retry after a partial run
        // could no longer find the authors whose counts need recalculating.
        $schema->getConnection()->transaction(function (ConnectionInterface $connection) {
            $unset = $connection->table('discussions')
                ->join('posts', 'posts.id', '=', 'discussions.best_answer_post_id')
                ->whereNotNull('posts.hidden_at')
                ->select('discussions.id as discussion_id', 'posts.user_id')
                ->get();

            foreach ($unset->pluck('discussion_id')->chunk(500) as $ids) {
                $connection->table('notifications')
                    ->whereIn('type', ['awardedBestAnswer', 'bestAnswerInDiscussion'])
                    ->whereIn('subject_id', $ids)
                    ->update(['is_deleted' => true]);

                $connection->table('discussions')
                    ->whereIn('id', $ids)
                    ->update([
                        'best_answer_post_id' => null,
                        'best_answer_user_id' => null,
                        'best_answer_set_at'  => null,
                    ]);
            }

            // The user directory sorts by stored counts, so recalculate them; NULL ones are calculated on first read.
            foreach ($unset->pluck('user_id')->filter()->unique()->chunk(500) as $userIds) {
                $counts = $connection->table('discussions')
                    ->join('posts', 'posts.id', '=', 'discussions.best_answer_post_id')
                    ->whereIn('posts.user_id', $userIds)
                    ->groupBy('posts.user_id')
                    ->select('posts.user_id')
                    ->selectRaw('count(*) as best_answers')
                    ->pluck('best_answers', 'user_id');

                foreach ($userIds as $userId) {
                    $connection->table('users')
                        ->where('id', $userId)
                        ->whereNotNull('best_answer_count')
                        ->update(['best_answer_count' => (int) ($counts[$userId] ?? 0)]);
                }
            }
        });
    },
    'down' => function (Builder $schema) {
    },
];
