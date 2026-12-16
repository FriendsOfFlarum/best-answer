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

use Flarum\Testing\integration\TestCase;
use Illuminate\Database\Schema\Blueprint;
use PHPUnit\Framework\Attributes\Test;

class UserBestAnswerCountIndexTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-best-answer');
    }

    #[Test]
    public function the_best_answer_count_is_indexed_until_rolled_back()
    {
        $this->app();
        $schema = $this->database()->getSchemaBuilder();
        $migration = require __DIR__.'/../../../migrations/2026_12_16_000000_add_index_to_users_best_answer_count.php';

        $this->assertTrue($schema->hasIndex('users', ['best_answer_count']));

        $migration['down']($schema);
        $this->assertFalse($schema->hasIndex('users', ['best_answer_count']));

        $migration['up']($schema);
        $this->assertTrue($schema->hasIndex('users', ['best_answer_count']));
    }

    #[Test]
    public function rolling_back_keeps_an_index_the_migration_did_not_add()
    {
        $this->app();
        $schema = $this->database()->getSchemaBuilder();
        $migration = require __DIR__.'/../../../migrations/2026_12_16_000000_add_index_to_users_best_answer_count.php';

        $migration['down']($schema);
        $schema->table('users', fn (Blueprint $table) => $table->index('best_answer_count', 'custom_best_answer_count'));

        try {
            $migration['up']($schema);
            $migration['down']($schema);

            $this->assertTrue($schema->hasIndex('users', 'custom_best_answer_count'));
        } finally {
            $schema->table('users', fn (Blueprint $table) => $table->dropIndex('custom_best_answer_count'));
            $migration['up']($schema);
        }
    }
}
