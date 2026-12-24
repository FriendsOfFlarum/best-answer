<?php

/*
 * This file is part of fof/best-answer.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\BestAnswer\Console;

use Flarum\User\User;
use FoF\BestAnswer\Repository\BestAnswerRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class UpdateBestAnswerCounts extends Command
{
    /**
     * @var string
     */
    protected $signature = 'fof:best-answer:update-counts';

    /**
     * @var string
     */
    protected $description = 'Update best answer counts for all users';

    public function __construct(protected BestAnswerRepository $bestAnswers)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->info('Updating best answer counts...');

        $bar = $this->output->createProgressBar(User::count());

        User::query()->select('id')->chunkById(1000, function (Collection $users) use ($bar) {
            $this->bestAnswers->calculateBestAnswersForUsers($users->pluck('id')->all());

            $bar->advance($users->count());
        });

        $bar->finish();

        $this->info('Done!');

        return self::SUCCESS;
    }
}
