<?php

/*
 * This file is part of fof/best-answer.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\BestAnswer\Api;

use Flarum\Api\Context;
use Flarum\Post\CommentPost;
use Flarum\Post\Post;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Loads what the best answers included in a post list mention, which rendering would otherwise look up for each answer.
 */
class LoadMentionsInBestAnswers
{
    public function __invoke(Context $context, array $results): void
    {
        $answers = [];

        /** @var Post $post */
        foreach ($results['models'] as $post) {
            $discussion = $post->relationLoaded('discussion') ? $post->discussion : null;
            $answer = $discussion?->relationLoaded('bestAnswerPost') ? $discussion->getRelation('bestAnswerPost') : null;

            if ($answer instanceof CommentPost) {
                $answers[] = $answer;
            }
        }

        // Mentions renders a loaded relation without checking who can see it.
        $visible = fn (Relation $query) => $query->whereVisibleTo($context->getActor());

        $relations = [
            'POSTMENTION'  => ['mentionsPosts' => $visible, 'mentionsPosts.user' => $visible, 'mentionsPosts.discussion' => $visible],
            'USERMENTION'  => ['mentionsUsers' => $visible],
            'GROUPMENTION' => ['mentionsGroups' => $visible],
            'TAGMENTION'   => ['mentionsTags' => $visible],
        ];

        foreach ($relations as $tagName => $load) {
            // Only for the answers that need it: most mention nothing, and rendering those costs no queries.
            $mentioning = array_filter($answers, fn (CommentPost $answer) => str_contains($answer->getAttributes()['content'] ?? '', "<$tagName "));

            (new Collection($mentioning))->loadMissing($load);
        }
    }
}
