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

use Carbon\Carbon;
use Flarum\Audit\AuditLog;
use Flarum\Audit\AuditLogger;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use FoF\BestAnswer\Events\BestAnswerUnset;
use Illuminate\Contracts\Events\Dispatcher;
use PHPUnit\Framework\Attributes\Test;

/**
 * The forum's "Delete" button hides a post rather than deleting it.
 */
class HidingBestAnswerTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        AuditLogger::$testMode = true;

        $this->extension('flarum-tags', 'fof-best-answer', 'flarum-audit');

        $this->setting('fof-best-answer.select_best_answer_tags', '[3]');

        $this->prepareDatabase([
            'audit_log' => [],
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'answerer', 'email' => 'answerer@machine.local', 'best_answer_count' => 2],
            ],
            Tag::class => [
                ['id' => 1, 'is_qna' => true, 'discussion_count' => 1],
                ['id' => 3, 'discussion_count' => 1],
            ],
            Discussion::class => [
                ['id' => 1, 'user_id' => 2, 'comment_count' => 3, 'first_post_id' => 1, 'last_post_id' => 3, 'last_post_number' => 3, 'best_answer_post_id' => 2, 'best_answer_user_id' => 2],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>The question.</p></t>'],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 3, 'type' => 'comment', 'content' => '<t><p>The answer.</p></t>'],
                ['id' => 3, 'discussion_id' => 1, 'number' => 3, 'user_id' => 3, 'type' => 'comment', 'content' => '<t><p>Another reply.</p></t>'],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1],
                ['discussion_id' => 1, 'tag_id' => 3],
            ],
            'notifications' => [
                ['id' => 1, 'user_id' => 3, 'from_user_id' => 2, 'type' => 'awardedBestAnswer', 'subject_id' => 1, 'created_at' => Carbon::now()],
            ],
        ]);
    }

    protected function setHidden(int $postId, bool $hidden): void
    {
        $response = $this->send($this->request('PATCH', "/api/posts/$postId", [
            'authenticatedAs' => 1,
            'json'            => ['data' => ['attributes' => ['isHidden' => $hidden]]],
        ]));

        $this->assertEquals(200, $response->getStatusCode());
    }

    protected function hideBestAnswerPost(): void
    {
        $this->setHidden(2, true);
    }

    protected function discussion(): array
    {
        $response = $this->send($this->request('GET', '/api/discussions/1'));

        $this->assertEquals(200, $response->getStatusCode());

        return json_decode($response->getBody()->getContents(), true)['data'];
    }

    protected function solvedDiscussionIds(): array
    {
        $response = $this->send(
            $this->request('GET', '/api/discussions')->withQueryParams(['filter' => ['solved-discussions' => 1]])
        );

        $this->assertEquals(200, $response->getStatusCode());

        return array_column(json_decode($response->getBody()->getContents(), true)['data'], 'id');
    }

    #[Test]
    public function a_guest_is_not_told_the_discussion_is_answered()
    {
        $this->hideBestAnswerPost();

        $this->assertFalse($this->discussion()['attributes']['hasBestAnswer']);
    }

    #[Test]
    public function the_discussion_is_not_listed_as_solved()
    {
        $this->hideBestAnswerPost();

        $this->assertSame([], $this->solvedDiscussionIds());
    }

    #[Test]
    public function the_tag_it_added_is_removed()
    {
        $this->hideBestAnswerPost();

        $this->assertFalse($this->database()->table('discussion_tag')->where('discussion_id', 1)->where('tag_id', 3)->exists());
        $this->assertSame(0, (int) $this->database()->table('tags')->where('id', 3)->value('discussion_count'));
        $this->assertSame(1, (int) $this->database()->table('tags')->where('id', 1)->value('discussion_count'));
    }

    #[Test]
    public function its_authors_count_is_reduced()
    {
        $this->hideBestAnswerPost();

        $this->assertSame(1, User::find(3)->best_answer_count);
    }

    #[Test]
    public function the_awarded_notification_is_withdrawn()
    {
        $this->hideBestAnswerPost();

        $this->assertTrue((bool) $this->database()->table('notifications')->where('id', 1)->value('is_deleted'));
    }

    #[Test]
    public function it_is_audited_as_an_unset()
    {
        $this->hideBestAnswerPost();

        $this->assertSame(1, AuditLog::query()->where('action', 'discussion.best_answer_unset')->count());
    }

    #[Test]
    public function the_unset_is_by_the_user_who_hid_it()
    {
        $actors = [];
        $this->app()->getContainer()->make(Dispatcher::class)->listen(BestAnswerUnset::class, function (BestAnswerUnset $event) use (&$actors) {
            $actors[] = $event->actor->id;
        });

        $this->hideBestAnswerPost();

        $this->assertSame([1], $actors);
    }

    #[Test]
    public function restoring_the_post_does_not_select_it_again()
    {
        $this->hideBestAnswerPost();
        $this->setHidden(2, false);

        $this->assertNull(Discussion::find(1)->best_answer_post_id);
        $this->assertSame(1, User::find(3)->best_answer_count);
    }

    #[Test]
    public function hiding_another_post_keeps_the_best_answer()
    {
        $this->setHidden(3, true);

        $this->assertSame(2, Discussion::find(1)->best_answer_post_id);
        $this->assertSame(2, User::find(3)->best_answer_count);
        $this->assertTrue($this->database()->table('discussion_tag')->where('discussion_id', 1)->where('tag_id', 3)->exists());
    }

    #[Test]
    public function hiding_it_outside_the_api_unsets_it_too()
    {
        $this->app();
        $post = Post::find(2);
        $post->hide(User::find(1));
        $post->save();

        $this->assertNull(Discussion::find(1)->best_answer_post_id);
        $this->assertSame(1, User::find(3)->best_answer_count);
    }
}
