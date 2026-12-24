<?php

/*
 * This file is part of fof/best-answer.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\BestAnswer\Api;

use Closure;
use Flarum\Api\Schema;
use Flarum\User\User;
use FoF\BestAnswer\Repository\BestAnswerRepository;

class UserBestAnswerCount
{
    /** @var User[] */
    protected array $uncalculated = [];

    public function __construct(
        public BestAnswerRepository $bestAnswers
    ) {
    }

    public function __invoke(): array
    {
        return [
            Schema\Integer::make('bestAnswerCount')
                // NULL means not calculated yet: calculate and store it once, rather than backfilling every user in a migration.
                ->get(fn (User $user) => $user->best_answer_count ?? $this->calculateLater($user)),
        ];
    }

    /**
     * The serializer calls the returned closure after going through every resource at the same include depth, so their counts are calculated together.
     *
     * @return Closure(): int
     */
    protected function calculateLater(User $user): Closure
    {
        $this->uncalculated[] = $user;

        return function () use ($user) {
            $this->calculateUncalculated();

            return $user->best_answer_count;
        };
    }

    protected function calculateUncalculated(): void
    {
        if (!$this->uncalculated) {
            return;
        }

        $counts = $this->bestAnswers->calculateBestAnswersForUsers(array_values(array_unique(array_map(fn (User $user) => $user->id, $this->uncalculated))));

        foreach ($this->uncalculated as $user) {
            $user->best_answer_count = $counts[$user->id];
            $user->syncOriginalAttribute('best_answer_count');
        }

        $this->uncalculated = [];
    }
}
