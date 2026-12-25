<?php

/*
 * This file is part of fof/best-answer.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\BestAnswer\Tests\integration;

use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Realtime\Push\Jobs\SendTriggerJob;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Queue\NullQueue;
use PHPUnit\Framework\Attributes\Test;

/**
 * Setting or removing a best answer is broadcast, so open lists and Deck columns can follow it.
 */
class RealtimeTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    /** @var array<int, object> */
    protected array $pushed = [];

    /** @var array<int, int[]> The discussion's tags as each broadcast was queued, which is when a sync queue sends it. */
    protected array $tagsWhenBroadcast = [];

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-best-answer', 'flarum-realtime');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
            ],
            Tag::class => [
                ['id' => 1, 'name' => 'Support', 'slug' => 'support', 'is_qna' => true],
                ['id' => 2, 'name' => 'Solved', 'slug' => 'solved'],
            ],
            Discussion::class => [
                ['id' => 1, 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 3, 'last_post_number' => 3],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'user_id' => 2, 'number' => 1],
                ['id' => 2, 'discussion_id' => 1, 'user_id' => 1, 'number' => 2],
                ['id' => 3, 'discussion_id' => 1, 'user_id' => 1, 'number' => 3],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1],
            ],
        ]);

        $this->setting('fof-best-answer.select_best_answer_tags', '["2"]');

        // Records jobs instead of running them, so nothing tries to reach a websocket server.
        $this->recordQueue();
    }

    protected function recordQueue(): void
    {
        $this->app()->getContainer()->instance(Queue::class, new class($this->pushed, $this->tagsWhenBroadcast, fn () => $this->currentTags()) extends NullQueue {
            /**
             * @param array<int, object> $pushed
             * @param array<int, int[]>  $tagsWhenBroadcast
             */
            public function __construct(protected array &$pushed, protected array &$tagsWhenBroadcast, protected \Closure $currentTags)
            {
            }

            public function push($job, $data = '', $queue = null)
            {
                $this->pushed[] = $job;

                if ($job instanceof SendTriggerJob) {
                    $this->tagsWhenBroadcast[] = ($this->currentTags)();
                }

                return null;
            }
        });
    }

    /**
     * @return int[]
     */
    protected function currentTags(): array
    {
        return $this->database()->table('discussion_tag')->where('discussion_id', 1)->orderBy('tag_id')->pluck('tag_id')->map(intval(...))->all();
    }

    protected function forgetBroadcasts(): void
    {
        $this->pushed = [];
        $this->tagsWhenBroadcast = [];
    }

    protected function setBestAnswer(?int $postId): void
    {
        $response = $this->send(
            $this->request('PATCH', '/api/discussions/1', [
                'authenticatedAs' => 1,
                'json'            => ['data' => ['relationships' => ['bestAnswerPost' => ['data' => $postId ? ['type' => 'posts', 'id' => (string) $postId] : null]]]],
            ])
        );

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
    }

    /**
     * @return array<int, array{event: string, discussion: int, actor: ?int}>
     */
    protected function triggers(): array
    {
        $triggers = array_filter($this->pushed, fn (object $job) => $job instanceof SendTriggerJob);

        return array_values(array_map(fn (SendTriggerJob $job) => (fn () => [
            'event'      => $this->event,
            'discussion' => $this->model->id,
            'actor'      => $this->actor?->id,
        ])->call($job), $triggers));
    }

    #[Test]
    public function setting_a_best_answer_is_broadcast(): void
    {
        $this->setBestAnswer(2);

        $this->assertEquals([['event' => 'bestAnswerEvent', 'discussion' => 1, 'actor' => 1]], $this->triggers());
    }

    #[Test]
    public function replacing_a_best_answer_is_broadcast_once(): void
    {
        $this->setBestAnswer(2);
        $this->forgetBroadcasts();

        $this->setBestAnswer(3);

        $this->assertEquals([['event' => 'bestAnswerEvent', 'discussion' => 1, 'actor' => 1]], $this->triggers());
    }

    #[Test]
    public function solved_tags_are_up_to_date_when_the_change_is_broadcast(): void
    {
        $this->setBestAnswer(2);
        $this->assertSame([[1, 2]], $this->tagsWhenBroadcast, 'after setting');

        $this->forgetBroadcasts();
        $this->setBestAnswer(3);
        $this->assertSame([[1, 2]], $this->tagsWhenBroadcast, 'after replacing');

        $this->forgetBroadcasts();
        $this->setBestAnswer(null);
        $this->assertSame([[1]], $this->tagsWhenBroadcast, 'after removing');
    }

    #[Test]
    public function solved_tags_are_up_to_date_when_a_hidden_answer_is_broadcast(): void
    {
        $this->setBestAnswer(2);
        $this->forgetBroadcasts();

        $post = Post::find(2);
        $post->hide();
        $post->save();

        $this->assertSame([[1]], $this->tagsWhenBroadcast);
    }

    #[Test]
    public function deleting_a_best_answer_is_broadcast_once_with_its_tags_up_to_date(): void
    {
        $this->setBestAnswer(2);
        $this->forgetBroadcasts();

        $this->assertEquals(204, $this->send($this->request('DELETE', '/api/posts/2', ['authenticatedAs' => 1]))->getStatusCode());

        $this->assertEquals([['event' => 'bestAnswerEvent', 'discussion' => 1, 'actor' => 1]], $this->triggers());
        $this->assertSame([[1]], $this->tagsWhenBroadcast);
    }

    #[Test]
    public function deleting_the_discussion_is_not_broadcast_as_a_best_answer_change(): void
    {
        $this->setBestAnswer(2);
        $this->forgetBroadcasts();

        $this->assertEquals(204, $this->send($this->request('DELETE', '/api/discussions/1', ['authenticatedAs' => 1]))->getStatusCode());

        $this->assertNotContains('bestAnswerEvent', array_column($this->triggers(), 'event'));
    }

    #[Test]
    public function removing_a_best_answer_is_broadcast(): void
    {
        $this->setBestAnswer(2);
        $this->forgetBroadcasts();

        $this->setBestAnswer(null);

        $this->assertEquals([['event' => 'bestAnswerEvent', 'discussion' => 1, 'actor' => 1]], $this->triggers());
    }

    #[Test]
    public function hiding_a_best_answer_without_an_actor_is_broadcast_without_one(): void
    {
        $this->setBestAnswer(2);
        $this->forgetBroadcasts();

        // e.g. an anti-spam extension hiding the post.
        $post = Post::find(2);
        $post->hide();
        $post->save();

        $this->assertEquals([['event' => 'bestAnswerEvent', 'discussion' => 1, 'actor' => null]], $this->triggers());

        // Queues serialize jobs, which needs any model in them to be one that can be found again.
        foreach ($this->pushed as $job) {
            unserialize(serialize($job));
        }
    }
}
