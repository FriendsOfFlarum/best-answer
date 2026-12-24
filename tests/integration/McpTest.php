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
use Flarum\Mcp\Testing\InteractsWithMcp;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * Follows the instructions to the letter, as one the API doesn't accept would send assistants astray.
 */
class McpTest extends TestCase
{
    use InteractsWithMcp;
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        $this->setUpMcp();
        $this->extension('flarum-tags', 'fof-best-answer');

        // By default, user 2 may choose answers in their own discussions, but not their own replies.
        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'answerer', 'email' => 'answerer@machine.local'],
            ],
            Tag::class => [
                ['id' => 1, 'is_qna' => true],
                ['id' => 2, 'is_qna' => false],
            ],
            Discussion::class => [
                ['id' => 1, 'user_id' => 2, 'comment_count' => 2],
                ['id' => 2, 'user_id' => 2, 'comment_count' => 1],
                ['id' => 3, 'user_id' => 2, 'comment_count' => 2, 'best_answer_post_id' => 5, 'best_answer_user_id' => 1],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 3],
                ['id' => 3, 'discussion_id' => 2, 'number' => 1, 'user_id' => 2],
                ['id' => 4, 'discussion_id' => 3, 'number' => 1, 'user_id' => 2],
                ['id' => 5, 'discussion_id' => 3, 'number' => 2, 'user_id' => 2],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1],
                ['discussion_id' => 2, 'tag_id' => 2],
                ['discussion_id' => 3, 'tag_id' => 1],
            ],
        ]);
    }

    /**
     * @param array<string, string> $headers
     */
    protected function instructions(array $headers = []): string
    {
        $result = $this->rpcResult($this->modern('resources/read', ['uri' => 'flarum://forum'], $headers, 'flarum://forum'));

        return array_column(json_decode($result['contents'][0]['text'], true)['extensions'], 'instructions', 'id')['fof-best-answer'];
    }

    /**
     * @return string[]
     */
    protected function discussionsMatching(array $filter): array
    {
        $output = json_encode($this->toolOutput($this->callTool('list_resources', ['type' => 'discussions', 'filter' => $filter], $this->bearer($this->developerToken(2)))));
        preg_match_all('/"type":"discussions","id":"(\d+)"/', $output, $matches);

        return $matches[1];
    }

    #[Test]
    public function those_who_may_choose_an_answer_are_told_how()
    {
        $this->assertStringContainsString('{"bestAnswerPost": post ID}', $this->instructions($this->bearer($this->developerToken(2))));
    }

    #[Test]
    public function others_are_only_told_how_to_read_answers()
    {
        $this->database()->table('group_permission')->where('permission', 'like', '%selectBestAnswer%')->delete();

        $instructions = $this->instructions($this->bearer($this->developerToken(2)));

        $this->assertStringContainsString('hasBestAnswer', $instructions);
        $this->assertStringNotContainsString('bestAnswerPost', $instructions);
    }

    #[Test]
    public function an_answer_is_chosen_and_removed_as_instructed()
    {
        $member = $this->bearer($this->developerToken(2));

        $this->toolOutput($this->callTool('update_resource', ['type' => 'discussions', 'id' => '1', 'relationships' => ['bestAnswerPost' => '2']], $member));
        $this->assertSame(2, Discussion::find(1)->best_answer_post_id);

        $this->toolOutput($this->callTool('update_resource', ['type' => 'discussions', 'id' => '1', 'relationships' => ['bestAnswerPost' => null]], $member));
        $this->assertNull(Discussion::find(1)->best_answer_post_id);
    }

    #[Test]
    public function an_answer_that_could_not_be_chosen_is_removed_where_the_discussion_allows()
    {
        $member = $this->bearer($this->developerToken(2));
        $read = fn (string $type, string $id) => json_encode($this->toolOutput($this->callTool('get_resource', ['type' => $type, 'id' => $id], $member)));

        $this->assertStringContainsString('"canSelectAsBestAnswer":false', $read('posts', '5'));
        $this->assertStringContainsString('"canSelectBestAnswer":true', $read('discussions', '3'));

        $this->toolOutput($this->callTool('update_resource', ['type' => 'discussions', 'id' => '3', 'relationships' => ['bestAnswerPost' => null]], $member));
        $this->assertNull(Discussion::find(3)->best_answer_post_id);
    }

    #[Test]
    public function questions_are_listed_as_instructed()
    {
        $this->assertEqualsCanonicalizing(['1', '3'], $this->discussionsMatching(['qna' => 'true']));
        $this->assertSame(['3'], $this->discussionsMatching(['solved-discussions' => 'true']));
        $this->assertSame(['1'], $this->discussionsMatching(['qna' => 'true', '-solved-discussions' => 'true']));
    }
}
