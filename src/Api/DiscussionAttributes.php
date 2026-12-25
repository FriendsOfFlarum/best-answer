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

use Carbon\Carbon;
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;
use Flarum\Foundation\ValidationException;
use Flarum\Notification\Notification;
use Flarum\Notification\NotificationSyncer;
use Flarum\Post\Post;
use Flarum\User\Exception\PermissionDeniedException;
use FoF\BestAnswer\Events\BestAnswerChanged;
use FoF\BestAnswer\Events\BestAnswerSet;
use FoF\BestAnswer\Events\BestAnswerUnset;
use FoF\BestAnswer\Notification\SelectBestAnswerBlueprint;
use FoF\BestAnswer\Repository\BestAnswerRepository;
use Illuminate\Events\Dispatcher;
use Symfony\Contracts\Translation\TranslatorInterface;

class DiscussionAttributes
{
    public function __construct(
        protected BestAnswerRepository $bestAnswerRepository,
        protected NotificationSyncer $notifications,
        protected Dispatcher $bus,
        protected TranslatorInterface $translator
    ) {
    }

    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('canSelectBestAnswer')
                ->get(fn (Discussion $discussion, Context $context) => $this->bestAnswerRepository->canSelectBestAnswer($context->getActor(), $discussion)),
            Schema\Attribute::make('hasBestAnswer')
                ->get(fn (Discussion $discussion) => $discussion->best_answer_post_id ?: false),
            Schema\DateTime::make('bestAnswerSetAt'),

            Schema\Relationship\ToOne::make('bestAnswerPost')
                ->type('posts')
                ->includable()
                ->writableOnUpdate()
                ->set(function (Discussion $discussion, ?Post $post, Context $context) {
                    $actor = $context->getActor();

                    if ($discussion->best_answer_post_id === $post?->id) {
                        return;
                    }

                    // Permission is checked against the post's discussion, so it must be this one.
                    if ($post && $post->discussion_id !== $discussion->id) {
                        throw new ValidationException([], [
                            'bestAnswerPost' => $this->translator->trans('fof-best-answer.forum.errors.mismatch'),
                        ]);
                    }

                    if ($post && (!$this->bestAnswerRepository->canSelectPostAsBestAnswer($actor, $post) || !$post->isVisibleTo($actor))) {
                        throw new PermissionDeniedException();
                    }

                    if (!$post && !$this->bestAnswerRepository->canRemoveBestAnswer($actor, $discussion)) {
                        throw new PermissionDeniedException();
                    }

                    // Attaching a best answer.
                    if ($post) {
                        $previousPost = $discussion->bestAnswerPost;
                        // Drop the cached previous post so afterSave and the response resolve the new one.
                        $discussion->unsetRelation('bestAnswerPost');

                        $discussion->best_answer_post_id = $post->id;
                        $discussion->best_answer_user_id = $actor->id;
                        $discussion->best_answer_set_at = Carbon::now();
                        $discussion->best_answer_notified = false;

                        $discussion->afterSave(function (Discussion $discussion) use ($actor, $previousPost) {
                            // A hard delete, so a later reminder arrives as a new notification (and email) rather than an un-hidden one.
                            $reminders = Notification::query()
                                ->where('type', SelectBestAnswerBlueprint::getType())
                                ->where('subject_id', $discussion->id)
                                ->toBase()
                                ->useWritePdo()
                                ->get(['id', 'user_id']);

                            if ($reminders->isNotEmpty()) {
                                Notification::query()->whereKey($reminders->pluck('id')->all())->delete();
                                Notification::forgetCachedCounts($reminders->pluck('user_id')->all());
                            }

                            if ($previousPost) {
                                $this->bus->dispatch(new BestAnswerUnset($discussion, $previousPost, $actor));
                            }

                            $post = $discussion->bestAnswerPost;
                            $this->bus->dispatch(new BestAnswerSet($discussion, $post, $actor));
                            $this->bus->dispatch(new BestAnswerChanged($discussion, $actor));
                        });
                    }
                    // Removing the best answer.
                    else {
                        if ($discussion->bestAnswerPost === null) {
                            return;
                        }

                        $post = $discussion->bestAnswerPost;

                        $discussion->best_answer_post_id = null;
                        $discussion->best_answer_user_id = null;
                        $discussion->best_answer_set_at = null;
                        $discussion->best_answer_notified = false;
                        $discussion->unsetRelation('bestAnswerPost');

                        $discussion->afterSave(function (Discussion $discussion) use ($actor, $post) {
                            $this->bus->dispatch(new BestAnswerUnset($discussion, $post, $actor));
                            $this->bus->dispatch(new BestAnswerChanged($discussion, $actor));
                        });
                    }

                    $discussion->afterSave(function (Discussion $discussion) {
                        $this->notifications->delete(new SelectBestAnswerBlueprint($discussion));
                    });
                }),
            Schema\Relationship\ToOne::make('bestAnswerUser')
                ->type('users')
                ->includable(),
        ];
    }
}
