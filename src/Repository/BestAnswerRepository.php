<?php

/*
 * This file is part of fof/best-answer.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\BestAnswer\Repository;

use Flarum\Discussion\Discussion;
use Flarum\Post\CommentPost;
use Flarum\Post\Post;
use Flarum\User\User;

class BestAnswerRepository
{
    public function canSelectBestAnswer(User $user, Discussion $discussion): bool
    {
        // Prevent best answers being set in a private discussion (ie byobu, etc)
        if ($discussion->is_private) {
            return false;
        }

        return $this->tagEnabledForBestAnswer($discussion) && ($user->id === $discussion->user_id
            ? $user->can('selectBestAnswerOwnDiscussion', $discussion)
            : $user->can('selectBestAnswerNotOwnDiscussion', $discussion));
    }

    public function canSelectPostAsBestAnswer(User $user, Post $post): bool
    {
        // Only replies everyone in the discussion can see can be answers: not hidden or private ones.
        if ($post->type !== CommentPost::$type || $post->number === 1 || $post->hidden_at !== null || $post->is_private || !$this->canSelectBestAnswer($user, $post->discussion)) {
            return false;
        }

        if ($user->id === $post->user_id) {
            return $user->can('fof-best-answer.allow_select_own_post', $post->discussion);
        }

        return true;
    }

    public function canRemoveBestAnswer(User $user, Discussion $discussion): bool
    {
        return $this->canSelectBestAnswer($user, $discussion);
    }

    public function tagEnabledForBestAnswer(Discussion $discussion): bool
    {
        $enabled = false;

        /** @phpstan-ignore-next-line */
        $discussionTags = $discussion->tags;
        foreach ($discussionTags as $discussionTag) {
            if ((bool) $discussionTag->is_qna) {
                $enabled = true;
                break;
            }
        }

        return $enabled;
    }

    /**
     * Calculate the number of best answers for a user, and store it.
     */
    public function calculateBestAnswersForUser(User $user): int
    {
        return $this->calculateBestAnswersForUsers([$user->id])[$user->id];
    }

    /**
     * Calculate the number of best answers for each of these users, and store them.
     *
     * @param int[] $userIds
     *
     * @return array<int, int> counts by user ID
     */
    public function calculateBestAnswersForUsers(array $userIds): array
    {
        $counts = Discussion::query()
            ->whereNotNull('best_answer_post_id')
            ->join('posts', 'posts.id', '=', 'discussions.best_answer_post_id')
            ->whereIn('posts.user_id', $userIds)
            ->groupBy('posts.user_id')
            ->select('posts.user_id')
            ->selectRaw('count(*) as best_answers')
            ->pluck('best_answers', 'user_id')
            ->map(fn (mixed $count) => (int) $count)
            ->all() + array_fill_keys($userIds, 0);

        // Written with standalone queries, as saving the models could write attributes other extensions
        // added to them that aren't columns.
        foreach (array_unique($counts) as $count) {
            User::query()->whereIn('id', array_keys($counts, $count, true))->update(['best_answer_count' => $count]);
        }

        return $counts;
    }
}
