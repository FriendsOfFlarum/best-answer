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

use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

class SettingsDefaultsTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-best-answer');
    }

    /**
     * The admin page counts a setting without a default as an unsaved change.
     */
    #[Test]
    public function every_setting_on_the_admin_page_has_a_default()
    {
        preg_match_all("/setting: '(fof-best-answer\.[^']+)'/", file_get_contents(__DIR__.'/../../js/src/admin/extend.tsx'), $matches);

        $this->assertNotEmpty($matches[1]);

        $settings = $this->app()->getContainer()->make(SettingsRepositoryInterface::class);

        foreach ($matches[1] as $key) {
            $settings->delete($key);
        }

        $this->assertSame([], array_values(array_diff($matches[1], array_keys($settings->all()))));
    }
}
