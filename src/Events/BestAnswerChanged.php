<?php

/*
 * This file is part of fof/best-answer.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\BestAnswer\Events;

use Flarum\Discussion\Discussion;
use Flarum\User\User;

/**
 * Dispatched once per change to a discussion's best answer, after every BestAnswerUnset and BestAnswerSet
 * listener has run, so its solved tags are up to date. Not dispatched when the discussion itself is deleted.
 */
class BestAnswerChanged
{
    public function __construct(public Discussion $discussion, public User $actor)
    {
    }
}
