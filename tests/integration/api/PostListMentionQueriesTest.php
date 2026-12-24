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

class PostListMentionQueriesTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'flarum-mentions', 'fof-best-answer');

        // Listing user 4's posts, as mentions already loads what the replies to a listed post mention.
        $discussions = $posts = $tags = $postMentions = $userMentions = $groupMentions = $tagMentions = [];

        foreach (range(1, 6) as $id) {
            $question = $id * 10 + 1;
            $answer = $id * 10 + 2;

            $discussions[] = ['id' => $id, 'title' => "Question $id", 'user_id' => 2, 'comment_count' => 3, 'best_answer_post_id' => $answer, 'best_answer_user_id' => 2];
            $posts[] = ['id' => $question, 'discussion_id' => $id, 'number' => 1, 'user_id' => 2];
            $posts[] = ['id' => $answer, 'discussion_id' => $id, 'number' => 2, 'user_id' => 3, 'content' => '<r>'
                .'<POSTMENTION discussionid="'.$id.'" displayname="normal" id="'.$question.'" number="1">@"normal"#p'.$question.'</POSTMENTION> '
                .'<USERMENTION displayname="normal" id="2">@"normal"#2</USERMENTION> '
                .'<GROUPMENTION groupname="Mods" id="4">@"Mods"#g4</GROUPMENTION> '
                .'<TAGMENTION id="1" slug="support" tagname="Support">#support</TAGMENTION></r>'];
            $posts[] = ['id' => $id * 10 + 3, 'discussion_id' => $id, 'number' => 3, 'user_id' => 4];
            $tags[] = ['discussion_id' => $id, 'tag_id' => 1];
            $postMentions[] = ['post_id' => $answer, 'mentions_post_id' => $question];
            $userMentions[] = ['post_id' => $answer, 'mentions_user_id' => 2];
            $groupMentions[] = ['post_id' => $answer, 'mentions_group_id' => Group::MODERATOR_ID];
            $tagMentions[] = ['post_id' => $answer, 'mentions_tag_id' => 1];
        }

        $this->prepareDatabase([
            User::class           => [$this->normalUser(), ['id' => 3], ['id' => 4, 'username' => 'grateful'], ['id' => 5, 'username' => 'secretive']],
            Tag::class            => [['id' => 1, 'name' => 'Support', 'slug' => 'support', 'is_qna' => true]],
            Discussion::class     => $discussions,
            Post::class           => $posts,
            'discussion_tag'      => $tags,
            'post_mentions_post'  => $postMentions,
            'post_mentions_user'  => $userMentions,
            'post_mentions_group' => $groupMentions,
            'post_mentions_tag'   => $tagMentions,
        ]);
    }

    protected function listPosts(int $pageSize): array
    {
        $response = $this->send($this->request('GET', '/api/posts', ['authenticatedAs' => 2])
            ->withQueryParams(['filter' => ['author' => 'grateful'], 'page' => ['limit' => $pageSize], 'sort' => 'createdAt']));

        $this->assertEquals(200, $response->getStatusCode());

        return json_decode($response->getBody()->getContents(), true);
    }

    protected function queriesWhenListingPosts(int $pageSize): int
    {
        $this->database()->flushQueryLog();
        $this->database()->enableQueryLog();
        $this->listPosts($pageSize);
        $this->database()->disableQueryLog();

        return count($this->database()->getQueryLog());
    }

    protected function answerHtml(int $postId): string
    {
        foreach ($this->listPosts(6)['included'] as $resource) {
            if ($resource['type'] === 'posts' && $resource['id'] === (string) $postId) {
                return $resource['attributes']['contentHtml'];
            }
        }

        $this->fail("Post $postId is not included.");
    }

    #[Test]
    public function mentions_in_best_answers_are_not_looked_up_per_answer()
    {
        // The first request also pays for booting the actor and permissions.
        $this->app();
        $this->queriesWhenListingPosts(1);

        $this->assertSame($this->queriesWhenListingPosts(2), $this->queriesWhenListingPosts(6));
    }

    #[Test]
    public function best_answers_without_mentions_cost_no_queries()
    {
        $this->app();
        $this->database()->table('posts')->where('user_id', 3)->update(['content' => '<t>Plain</t>']);
        $this->queriesWhenListingPosts(1);

        $this->database()->flushQueryLog();
        $this->database()->enableQueryLog();
        $this->listPosts(6);
        $this->database()->disableQueryLog();

        $sql = array_map(fn (string $sql) => str_replace(['`', '"'], '', $sql), array_column($this->database()->getQueryLog(), 'query'));

        $this->assertSame([], preg_grep('/post_mentions_(post|user|group|tag)\.post_id in \(12,/', $sql));
    }

    #[Test]
    public function mentions_in_best_answers_are_rendered()
    {
        $html = $this->answerHtml(12);

        $this->assertStringContainsString('/d/1', $html);
        $this->assertStringContainsString('normal', $html);
        $this->assertStringContainsString('Mods', $html);
        $this->assertStringContainsString('Support', $html);
        $this->assertStringNotContainsString('deleted', $html);
    }

    #[Test]
    public function a_mentioned_post_the_reader_cannot_see_stays_hidden()
    {
        // Answer 12 mentions post 71, by user 5, in a private discussion.
        $this->prepareDatabase([
            Discussion::class => [
                ['id' => 7, 'title' => 'Confidential plans', 'slug' => 'confidential-plans', 'user_id' => 5, 'comment_count' => 1, 'is_private' => true, 'created_at' => Carbon::now()],
            ],
            Post::class => [
                ['id' => 71, 'discussion_id' => 7, 'number' => 1, 'user_id' => 5],
                ['id' => 12, 'discussion_id' => 1, 'number' => 2, 'user_id' => 3, 'content' => '<r><POSTMENTION discussionid="7" displayname="someone" id="71" number="1">@"someone"#p71</POSTMENTION></r>'],
            ],
            'post_mentions_post' => [
                ['post_id' => 12, 'mentions_post_id' => 71],
            ],
        ]);

        $html = $this->answerHtml(12);

        $this->assertStringContainsString('PostMention--deleted', $html);
        $this->assertStringNotContainsString('secretive', $html);
        $this->assertStringNotContainsString('confidential-plans', $html);
    }
}
