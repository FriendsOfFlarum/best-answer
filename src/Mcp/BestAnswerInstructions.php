<?php

/*
 * This file is part of fof/best-answer.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\BestAnswer\Mcp;

use Flarum\Mcp\Capability\McpContext;

/**
 * Assistants choose best answers with MCP's generic `update_resource` tool, as `bestAnswerPost` is a writable
 * relationship with its own permission checks.
 */
class BestAnswerInstructions
{
    public function __invoke(McpContext $context): string
    {
        $text = 'In Q&A tags (isQnA) a reply can be the best answer: hasBestAnswer on discussions is its post ID, or false.'
            .' Filters: {"qna": "true"}, {"solved-discussions": "true"}.';

        // Anywhere: the permissions may be granted for some tags only.
        if ($context->actor->hasPermissionLike('discussion.selectBestAnswerOwnDiscussion') || $context->actor->hasPermissionLike('discussion.selectBestAnswerNotOwnDiscussion')) {
            $text .= ' Set: update_resource on discussions with relationships {"bestAnswerPost": post ID}, where the post\'s canSelectAsBestAnswer allows;'
                .' null removes it, where the discussion\'s canSelectBestAnswer does.';
        }

        return $text;
    }
}
