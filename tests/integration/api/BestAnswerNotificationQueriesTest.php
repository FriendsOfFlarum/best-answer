<?php

/*
 * This file is part of fof/best-answer.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\BestAnswer\Tests\integration\api;

use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

class BestAnswerNotificationQueriesTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-best-answer');

        // Each replier is checked for visibility on their own, so more of them would trip the repeated query detection.
        $users = $posts = [];

        foreach (range(3, 5) as $userId) {
            $users[] = ['id' => $userId, 'username' => "replier$userId", 'email' => "replier$userId@machine.local"];
        }

        foreach ([1 => 4, 2 => 5] as $discussionId => $lastReplier) {
            $posts[] = ['id' => $discussionId * 100 + 1, 'discussion_id' => $discussionId, 'number' => 1, 'user_id' => 2];

            foreach (range(3, $lastReplier) as $userId) {
                $posts[] = ['id' => $discussionId * 100 + $userId, 'discussion_id' => $discussionId, 'number' => $userId - 1, 'user_id' => $userId];
            }
        }

        $this->prepareDatabase([
            User::class       => [$this->normalUser(), ...$users],
            Tag::class        => [['id' => 1, 'is_qna' => true]],
            Discussion::class => [
                ['id' => 1, 'user_id' => 2, 'comment_count' => 3],
                ['id' => 2, 'user_id' => 2, 'comment_count' => 4],
            ],
            Post::class      => $posts,
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1],
                ['discussion_id' => 2, 'tag_id' => 1],
            ],
        ]);
    }

    protected function groupQueriesWhenChoosing(int $discussionId, int $postId): int
    {
        $this->app();
        $this->database()->flushQueryLog();
        $this->database()->enableQueryLog();

        $response = $this->send($this->request('PATCH', "/api/discussions/$discussionId", [
            'authenticatedAs' => 1,
            'json'            => ['data' => ['relationships' => ['bestAnswerPost' => ['data' => ['type' => 'posts', 'id' => (string) $postId]]]]],
        ]));

        $this->assertEquals(200, $response->getStatusCode());

        $queries = array_filter($this->database()->getQueryLog(), fn (array $query) => str_contains($query['query'], 'group_user'));
        $this->database()->disableQueryLog();

        return count($queries);
    }

    #[Test]
    public function commenters_groups_are_not_loaded_one_by_one()
    {
        $this->assertSame($this->groupQueriesWhenChoosing(1, 103), $this->groupQueriesWhenChoosing(2, 203));
    }
}
