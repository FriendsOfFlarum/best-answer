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

        // Each replier who wants the notification is checked for visibility on their own, so more of them would trip the repeated query detection.
        $users = $posts = [];

        foreach (range(3, 5) as $userId) {
            $users[] = ['id' => $userId, 'username' => "replier$userId", 'email' => "replier$userId@machine.local", 'preferences' => ['notify_bestAnswerInDiscussion_alert' => true]];
        }

        // Discussion 3 has the same replies as discussion 2, and twenty from users with the notification off, the default.
        foreach (range(10, 29) as $userId) {
            $users[] = ['id' => $userId, 'username' => "muted$userId", 'email' => "muted$userId@machine.local"];
            $posts[] = ['id' => 300 + $userId, 'discussion_id' => 3, 'number' => $userId, 'user_id' => $userId];
        }

        foreach ([1 => 4, 2 => 5, 3 => 5] as $discussionId => $lastReplier) {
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
                ['id' => 3, 'user_id' => 2, 'comment_count' => 24],
            ],
            Post::class      => $posts,
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1],
                ['discussion_id' => 2, 'tag_id' => 1],
                ['discussion_id' => 3, 'tag_id' => 1],
            ],
        ]);
    }

    /**
     * @return string[]
     */
    protected function queriesWhenChoosing(int $discussionId, int $postId): array
    {
        $this->app();
        $this->database()->flushQueryLog();
        $this->database()->enableQueryLog();

        $response = $this->send($this->request('PATCH', "/api/discussions/$discussionId", [
            'authenticatedAs' => 1,
            'json'            => ['data' => ['relationships' => ['bestAnswerPost' => ['data' => ['type' => 'posts', 'id' => (string) $postId]]]]],
        ]));

        $this->assertEquals(200, $response->getStatusCode());

        $queries = array_column($this->database()->getQueryLog(), 'query');
        $this->database()->disableQueryLog();

        return $queries;
    }

    protected function groupQueriesWhenChoosing(int $discussionId, int $postId): int
    {
        return count(array_filter($this->queriesWhenChoosing($discussionId, $postId), fn (string $sql) => str_contains($sql, 'group_user')));
    }

    #[Test]
    public function commenters_groups_are_not_loaded_one_by_one()
    {
        $this->assertSame($this->groupQueriesWhenChoosing(1, 103), $this->groupQueriesWhenChoosing(2, 203));
    }

    #[Test]
    public function commenters_with_the_notification_off_cost_no_queries()
    {
        // The first request also pays for booting the actor and permissions.
        $this->queriesWhenChoosing(1, 103);

        $this->assertCount(count($this->queriesWhenChoosing(2, 203)), $this->queriesWhenChoosing(3, 303));
    }
}
