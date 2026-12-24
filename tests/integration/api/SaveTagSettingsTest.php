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

use Flarum\Tags\Tag;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

class SaveTagSettingsTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'fof-best-answer');

        $this->prepareDatabase([
            Tag::class => [
                ['id' => 1, 'is_qna' => true, 'qna_reminders' => true],
                ['id' => 2, 'is_qna' => false, 'qna_reminders' => false],
                ['id' => 3, 'is_qna' => false, 'qna_reminders' => false],
            ],
        ]);
    }

    /**
     * @return array<string, array{bool, bool}> isQnA and qnaReminders, keyed by tag id
     */
    protected function tagFlags(): array
    {
        // qnaReminders is only serialized for admins.
        $response = $this->send($this->request('GET', '/api/tags', ['authenticatedAs' => 1]));

        $flags = [];

        foreach (json_decode($response->getBody()->getContents(), true)['data'] as $tag) {
            $flags[$tag['id']] = [$tag['attributes']['isQnA'], $tag['attributes']['qnaReminders']];
        }

        ksort($flags);

        return $flags;
    }

    #[Test]
    public function saving_the_tag_settings_updates_qna_and_reminder_flags()
    {
        $response = $this->send(
            $this->request('POST', '/api/settings', [
                'json' => [
                    'fof-best-answer.enabled-tags' => '[2,3]',
                    'fof-best-answer.remind-tags'  => '[3]',
                ],
                'authenticatedAs' => 1,
            ])
        );

        $this->assertEquals(204, $response->getStatusCode());

        $this->assertSame([
            '1' => [false, false],
            '2' => [true, false],
            '3' => [true, true],
        ], $this->tagFlags());
    }

    #[Test]
    public function resetting_the_tag_settings_clears_qna_and_reminder_flags()
    {
        $this->resetSettings(['fof-best-answer.enabled-tags', 'fof-best-answer.remind-tags']);

        $this->assertSame([false, false], $this->tagFlags()['1']);
    }

    #[Test]
    public function resetting_one_tag_setting_leaves_the_other_flag_alone()
    {
        $this->resetSettings(['fof-best-answer.remind-tags']);

        $this->assertSame([true, false], $this->tagFlags()['1']);
    }

    /**
     * @param string[] $keys
     */
    protected function resetSettings(array $keys): void
    {
        $response = $this->send(
            $this->request('DELETE', '/api/settings', [
                'json'            => ['keys' => $keys, 'extensionId' => 'fof-best-answer'],
                'authenticatedAs' => 1,
            ])
        );

        $this->assertEquals(204, $response->getStatusCode());
    }
}
