<?php

/*
 * This file is part of fof/best-answer.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\BestAnswer\Tests\integration\migrations;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

class UnsetHiddenBestAnswersMigrationTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-best-answer');

        // User 3 also has a visible answer, so their count is recalculated rather than reduced to zero.
        $this->prepareDatabase([
            User::class => [
                ['id' => 3, 'username' => 'answerer', 'email' => 'answerer@machine.local', 'best_answer_count' => 2],
                ['id' => 4, 'username' => 'other', 'email' => 'other@machine.local', 'best_answer_count' => 1],
                ['id' => 5, 'username' => 'uncounted', 'email' => 'uncounted@machine.local', 'best_answer_count' => null],
            ],
            Discussion::class => [
                ['id' => 1, 'user_id' => 1, 'comment_count' => 2, 'best_answer_post_id' => 12, 'best_answer_user_id' => 1, 'best_answer_set_at' => Carbon::now()],
                ['id' => 2, 'user_id' => 1, 'comment_count' => 2, 'best_answer_post_id' => 22, 'best_answer_user_id' => 1, 'best_answer_set_at' => Carbon::now()],
                ['id' => 3, 'user_id' => 1, 'comment_count' => 2, 'best_answer_post_id' => 32, 'best_answer_user_id' => 1, 'best_answer_set_at' => Carbon::now()],
                ['id' => 4, 'user_id' => 1, 'comment_count' => 2, 'best_answer_post_id' => 42, 'best_answer_user_id' => 1, 'best_answer_set_at' => Carbon::now()],
            ],
            Post::class => [
                ['id' => 11, 'discussion_id' => 1, 'number' => 1, 'user_id' => 1],
                ['id' => 12, 'discussion_id' => 1, 'number' => 2, 'user_id' => 3, 'hidden_at' => Carbon::now(), 'hidden_user_id' => 1],
                ['id' => 21, 'discussion_id' => 2, 'number' => 1, 'user_id' => 1],
                ['id' => 22, 'discussion_id' => 2, 'number' => 2, 'user_id' => 3],
                ['id' => 31, 'discussion_id' => 3, 'number' => 1, 'user_id' => 1],
                ['id' => 32, 'discussion_id' => 3, 'number' => 2, 'user_id' => 4],
                ['id' => 41, 'discussion_id' => 4, 'number' => 1, 'user_id' => 1],
                ['id' => 42, 'discussion_id' => 4, 'number' => 2, 'user_id' => 5, 'hidden_at' => Carbon::now(), 'hidden_user_id' => 1],
            ],
            'notifications' => [
                ['id' => 1, 'user_id' => 3, 'from_user_id' => 1, 'type' => 'awardedBestAnswer', 'subject_id' => 1, 'created_at' => Carbon::now()],
                ['id' => 2, 'user_id' => 1, 'from_user_id' => 1, 'type' => 'bestAnswerInDiscussion', 'subject_id' => 1, 'created_at' => Carbon::now()],
                ['id' => 3, 'user_id' => 3, 'from_user_id' => 1, 'type' => 'awardedBestAnswer', 'subject_id' => 2, 'created_at' => Carbon::now()],
            ],
        ]);
    }

    protected function migrate(): void
    {
        $this->app();

        $migration = require __DIR__.'/../../../migrations/2026_12_18_000000_unset_hidden_best_answers.php';
        $migration['up']($this->database()->getSchemaBuilder());
    }

    #[Test]
    public function unsets_a_hidden_best_answer()
    {
        $this->migrate();

        $discussion = $this->database()->table('discussions')->where('id', 1)->first();

        $this->assertNull($discussion->best_answer_post_id);
        $this->assertNull($discussion->best_answer_user_id);
        $this->assertNull($discussion->best_answer_set_at);
    }

    #[Test]
    public function recalculates_its_authors_count()
    {
        $this->migrate();

        $this->assertSame(1, (int) $this->database()->table('users')->where('id', 3)->value('best_answer_count'));
    }

    #[Test]
    public function withdraws_its_notifications()
    {
        $this->migrate();

        $this->assertSame([1, 2], $this->database()->table('notifications')->where('is_deleted', true)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    #[Test]
    public function keeps_visible_best_answers_and_other_counts()
    {
        $this->migrate();

        $this->assertSame([22, 32], $this->database()->table('discussions')->whereIn('id', [2, 3])->orderBy('id')->pluck('best_answer_post_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(1, (int) $this->database()->table('users')->where('id', 4)->value('best_answer_count'));
    }

    #[Test]
    public function leaves_an_uncalculated_count_to_be_calculated_on_first_read()
    {
        $this->migrate();

        $this->assertNull($this->database()->table('discussions')->where('id', 4)->value('best_answer_post_id'));
        $this->assertNull($this->database()->table('users')->where('id', 5)->value('best_answer_count'));
    }
}
