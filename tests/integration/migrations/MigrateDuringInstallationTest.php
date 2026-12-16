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

use Flarum\Discussion\Discussion;
use Flarum\Group\Group;
use Flarum\Testing\integration\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use PHPUnit\Framework\Attributes\Test;

/**
 * The installer runs the migrations of the extensions it enables before
 * Eloquent has a connection, so they can't use models.
 */
class MigrateDuringInstallationTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-best-answer');

        $this->prepareDatabase([
            Discussion::class => [['id' => 1, 'user_id' => 1]],
        ]);
    }

    protected function migrateWithoutEloquent(string $name): void
    {
        $schema = $this->database()->getSchemaBuilder();
        $migration = require __DIR__."/../../../migrations/$name.php";
        $resolver = Model::getConnectionResolver();

        Model::unsetConnectionResolver();

        try {
            $migration['up']($schema);
        } finally {
            Model::setConnectionResolver($resolver);
        }
    }

    #[Test]
    public function existing_discussions_are_marked_as_notified()
    {
        $this->app();
        $schema = $this->database()->getSchemaBuilder();

        $schema->table('discussions', fn (Blueprint $table) => $table->dropColumn('best_answer_notified'));

        try {
            $this->migrateWithoutEloquent('2019_11_04_000001_add_columns_to_discussions_table');
            $notified = $this->database()->table('discussions')->where('id', 1)->value('best_answer_notified');
        } finally {
            $default = require __DIR__.'/../../../migrations/2025_10_17_000000_alter_discussions_set_default_best_answer_notified.php';
            $default['up']($schema);

            // MySQL and MariaDB commit the test's transaction on a schema change, which would leave the discussion behind for other tests.
            $this->database()->table('discussions')->where('id', 1)->delete();
        }

        $this->assertTrue((bool) $notified);
    }

    #[Test]
    public function members_are_allowed_to_select_a_best_answer_in_their_own_discussions()
    {
        $this->app();
        $permissions = fn () => $this->database()->table('group_permission')->where('permission', 'discussion.selectBestAnswerOwnDiscussion');

        $permissions()->delete();
        $this->migrateWithoutEloquent('2019_11_04_000003_migrate_extension_settings');

        $this->assertSame([Group::MEMBER_ID], $permissions()->pluck('group_id')->map(fn ($id) => (int) $id)->all());
    }
}
