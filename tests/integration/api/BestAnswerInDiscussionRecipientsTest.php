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
use Flarum\Discussion\Discussion;
use Flarum\Group\Group;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

class BestAnswerInDiscussionRecipientsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-best-answer');

        // The discussion is in a restricted Q&A tag that only the Experts group (5) can see.
        // User 2 asks and user 3 answers. User 4 replies. User 5 only renamed the discussion.
        // User 6's only reply is hidden. User 7 replied but has since left the Experts group.
        // User 8's only reply is private, e.g. still awaiting approval. User 9 replied but left this notification off, the default.
        $wantsNotification = ['notify_bestAnswerInDiscussion_alert' => true];

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'answerer', 'email' => 'answerer@machine.local'],
                ['id' => 4, 'username' => 'replier', 'email' => 'replier@machine.local', 'preferences' => $wantsNotification],
                ['id' => 5, 'username' => 'renamer', 'email' => 'renamer@machine.local', 'preferences' => $wantsNotification],
                ['id' => 6, 'username' => 'hidden_replier', 'email' => 'hidden_replier@machine.local', 'preferences' => $wantsNotification],
                ['id' => 7, 'username' => 'former_expert', 'email' => 'former_expert@machine.local', 'preferences' => $wantsNotification],
                ['id' => 8, 'username' => 'unapproved_replier', 'email' => 'unapproved_replier@machine.local', 'preferences' => $wantsNotification],
                ['id' => 9, 'username' => 'muted_replier', 'email' => 'muted_replier@machine.local'],
            ],
            Group::class => [
                ['id' => 5, 'name_singular' => 'Expert', 'name_plural' => 'Experts'],
            ],
            'group_user' => [
                ['user_id' => 2, 'group_id' => 5],
                ['user_id' => 3, 'group_id' => 5],
                ['user_id' => 4, 'group_id' => 5],
                ['user_id' => 5, 'group_id' => 5],
                ['user_id' => 6, 'group_id' => 5],
                ['user_id' => 8, 'group_id' => 5],
                ['user_id' => 9, 'group_id' => 5],
            ],
            'group_permission' => [
                ['group_id' => 5, 'permission' => 'tag1.viewForum'],
                ['group_id' => 5, 'permission' => 'tag1.discussion.selectBestAnswerOwnDiscussion'],
            ],
            Tag::class => [
                ['id' => 1, 'is_qna' => true, 'is_restricted' => true],
            ],
            Discussion::class => [
                ['id' => 1, 'user_id' => 2, 'comment_count' => 4],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 3],
                ['id' => 3, 'discussion_id' => 1, 'number' => 3, 'user_id' => 4],
                ['id' => 4, 'discussion_id' => 1, 'number' => 4, 'user_id' => 5, 'type' => 'discussionRenamed', 'content' => json_encode(['Old', 'New'])],
                ['id' => 5, 'discussion_id' => 1, 'number' => 5, 'user_id' => 6, 'hidden_at' => Carbon::now(), 'hidden_user_id' => 1],
                ['id' => 6, 'discussion_id' => 1, 'number' => 6, 'user_id' => 7],
                ['id' => 7, 'discussion_id' => 1, 'number' => 7, 'user_id' => 8, 'is_private' => true],
                ['id' => 8, 'discussion_id' => 1, 'number' => 8, 'user_id' => 9],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1],
            ],
        ]);
    }

    /**
     * @return int[] the users sent a notification of the given type
     */
    protected function recipientsAfterChoosingAnAnswer(int $postId = 2, string $type = 'bestAnswerInDiscussion'): array
    {
        $response = $this->send(
            $this->request('PATCH', '/api/discussions/1', [
                'json' => [
                    'data' => [
                        'relationships' => [
                            'bestAnswerPost' => ['data' => ['type' => 'posts', 'id' => (string) $postId]],
                        ],
                    ],
                ],
                'authenticatedAs' => 2,
            ])
        );

        $this->assertEquals(200, $response->getStatusCode());

        return $this->database()->table('notifications')
            ->where('type', $type)
            ->where('subject_id', 1)
            ->where('is_deleted', false)
            ->orderBy('user_id')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    #[Test]
    public function a_commenter_who_can_see_the_discussion_is_notified()
    {
        $this->assertContains(4, $this->recipientsAfterChoosingAnAnswer());
    }

    #[Test]
    public function a_commenter_who_only_wants_the_email_is_notified()
    {
        $this->app();
        $this->database()->table('users')->update(['preferences' => null]);
        $this->database()->table('users')->where('id', 9)->update(['preferences' => json_encode(['notify_bestAnswerInDiscussion_email' => true])]);

        $this->assertContains(9, $this->recipientsAfterChoosingAnAnswer());
    }

    #[Test]
    public function a_commenter_who_turned_the_notification_off_is_not_notified()
    {
        $this->assertNotContains(9, $this->recipientsAfterChoosingAnAnswer());
    }

    #[Test]
    public function a_user_whose_only_post_is_an_event_post_is_not_notified()
    {
        $this->assertNotContains(5, $this->recipientsAfterChoosingAnAnswer());
    }

    #[Test]
    public function a_user_whose_only_comment_is_hidden_is_not_notified()
    {
        $this->assertNotContains(6, $this->recipientsAfterChoosingAnAnswer());
    }

    #[Test]
    public function a_commenter_who_can_no_longer_see_the_discussion_is_not_notified()
    {
        $this->assertNotContains(7, $this->recipientsAfterChoosingAnAnswer());
    }

    #[Test]
    public function a_user_whose_only_comment_is_private_is_not_notified()
    {
        $this->assertNotContains(8, $this->recipientsAfterChoosingAnAnswer());
    }

    #[Test]
    public function the_author_of_the_chosen_answer_is_notified()
    {
        $this->assertSame([3], $this->recipientsAfterChoosingAnAnswer(2, 'awardedBestAnswer'));
    }

    #[Test]
    public function an_author_who_can_no_longer_see_the_discussion_is_not_notified_that_their_answer_was_chosen()
    {
        $this->assertSame([], $this->recipientsAfterChoosingAnAnswer(6, 'awardedBestAnswer'));
    }
}
