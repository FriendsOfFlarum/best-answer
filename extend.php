<?php

/*
 * This file is part of fof/best-answer.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\BestAnswer;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource;
use Flarum\Api\Schema;
use Flarum\Api\Sort;
use Flarum\Audit\Extend\Audit;
use Flarum\Discussion\Discussion;
use Flarum\Discussion\Search\DiscussionSearcher;
use Flarum\Extend;
use Flarum\Mcp\Extend\Mcp;
use Flarum\Post\Filter\PostSearcher;
use Flarum\Post\Post;
use Flarum\Realtime\Extend\Realtime;
use Flarum\Search\Database\DatabaseSearchDriver;
use Flarum\Settings\Event\Reset as SettingsReset;
use Flarum\Settings\Event\Saving as SettingsSaving;
use Flarum\Tags\Api\Resource\TagResource;
use Flarum\Tags\Tag;
use Flarum\User\User;
use FoF\BestAnswer\Events\BestAnswerSet;
use FoF\BestAnswer\Events\BestAnswerUnset;
use FoF\BestAnswer\Mcp\BestAnswerInstructions;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/resources/less/forum.less'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js'),

    new Extend\Locales(__DIR__.'/resources/locale'),

    (new Extend\Model(Discussion::class))
        ->belongsTo('bestAnswerPost', Post::class, 'best_answer_post_id')
        ->belongsTo('bestAnswerUser', User::class, 'best_answer_user_id')
        ->cast('best_answer_post_id', 'int')
        ->cast('best_answer_user_id', 'int')
        ->cast('best_answer_set_at', 'datetime')
        ->cast('best_answer_notified', 'boolean')
        ->default('best_answer_notified', false),

    (new Extend\View())
        ->namespace('fof-best-answer', __DIR__.'/resources/views'),

    (new Extend\Model(Tag::class))
        ->cast('is_qna', 'boolean')
        ->cast('qna_reminders', 'boolean'),

    (new Extend\Model(User::class))
        ->cast('best_answer_count', 'int')
        // Existing users start as NULL, which means not calculated yet.
        ->default('best_answer_count', 0),

    (new Extend\Event())
        ->listen(BestAnswerSet::class, Listeners\QueueNotificationJobs::class)
        ->listen(BestAnswerUnset::class, Listeners\WithdrawBestAnswerNotifications::class)
        ->subscribe(Listeners\RecalculateBestAnswerCounts::class)
        ->subscribe(Listeners\UpdateBestAnswerTags::class)
        ->subscribe(Listeners\UnsetBestAnswerOnDeletion::class)
        ->listen(SettingsSaving::class, Listeners\SaveTagSettings::class)
        ->listen(SettingsReset::class, [Listeners\SaveTagSettings::class, 'reset']),

    (new Extend\Notification())
        ->type(Notification\SelectBestAnswerBlueprint::class, ['alert', 'email'])
        ->type(Notification\AwardedBestAnswerBlueprint::class, ['alert'])
        ->type(Notification\BestAnswerSetInDiscussionBlueprint::class, []),

    (new Extend\ApiResource(Resource\ForumResource::class))
        ->fields(Api\ForumAttributes::class),

    (new Extend\ApiResource(Resource\DiscussionResource::class))
        ->fields(Api\DiscussionAttributes::class)
        ->endpoint(Endpoint\Show::class, function (Endpoint\Show $endpoint) {
            return $endpoint
                ->addDefaultInclude(['bestAnswerPost', 'bestAnswerPost.user', 'bestAnswerUser']);
        }),

    (new Extend\ApiResource(Resource\PostResource::class))
        ->fields(Api\PostAttributes::class)
        ->endpoint(Endpoint\Index::class, function (Endpoint\Index $endpoint) {
            return $endpoint
                ->addDefaultInclude(['discussion.bestAnswerPost', 'discussion.bestAnswerUser', 'discussion.bestAnswerPost.user'])
                // canSelectAsBestAnswer on each post reads its discussion's tags.
                ->eagerLoad(['discussion.tags'])
                ->eagerLoadWhenIncluded([
                    'discussion.bestAnswerPost'      => ['discussion.bestAnswerPost'],
                    'discussion.bestAnswerPost.user' => ['discussion.bestAnswerPost.user.groups'],
                    'discussion.bestAnswerUser'      => ['discussion.bestAnswerUser.groups'],
                ])
                ->beforeSerialization(function (Context $context, array $results) {
                    // Core only points a listed post's own relations back at it, so each included answer would load its discussion again.
                    foreach ($results['models'] as $post) {
                        $discussion = $post->relationLoaded('discussion') ? $post->discussion : null;
                        $answer = $discussion?->relationLoaded('bestAnswerPost') ? $discussion->bestAnswerPost : null;

                        // Older versions allowed an answer from another discussion.
                        if ($answer && $answer->discussion_id === $discussion->id) {
                            $answer->setRelation('discussion', $discussion);
                        }
                    }
                });
        }),

    (new Extend\ApiResource(Resource\UserResource::class))
        ->fields(Api\UserBestAnswerCount::class)
        ->sorts(fn () => [
            Sort\SortColumn::make('bestAnswerCount'),
        ]),

    (new Extend\ApiResource(TagResource::class))
        ->fields(fn () => [
            Schema\Boolean::make('isQnA')
                ->property('is_qna'),
            // Nothing on the forum needs the reminder flag, so only admins get it.
            Schema\Boolean::make('qnaReminders')
                ->property('qna_reminders')
                ->visible(fn (Tag $tag, Context $context) => $context->getActor()->isAdmin()),
        ]),

    (new Extend\Settings())
        ->default('fof-best-answer.stop_overnight', false)
        ->default('fof-best-answer.store_log_output', false)
        ->default('fof-best-answer.enabled-tags', '[]')
        ->default('fof-best-answer.remind-tags', '[]')
        ->default('fof-best-answer.select_best_answer_tags', '[]')
        ->default('fof-best-answer.select_best_answer_reminder_days', 0)
        ->default('fof-best-answer.show_filter_dropdown', true)
        ->default('fof-best-answer.show_max_lines', 0)
        ->default('fof-best-answer.use_alternative_ui', false)
        ->default('fof-best-answer.discussion_sidebar_jump_button', false)
        ->serializeToForum('fof-best-answer.show_max_lines', 'fof-best-answer.show_max_lines', 'intVal'),

    (new Extend\Console())
        ->command(Console\NotifyCommand::class)
        ->command(Console\UpdateBestAnswerCounts::class)
        ->schedule(Console\NotifyCommand::class, Console\NotifySchedule::class),

    (new Extend\SearchDriver(DatabaseSearchDriver::class))
        ->addFilter(DiscussionSearcher::class, Search\BestAnswerFilter::class)
        ->addFilter(DiscussionSearcher::class, Search\QuestionFilter::class)
        ->addFilter(PostSearcher::class, Search\BestAnswerPostFilter::class),

    (new Extend\Conditional())
        ->whenExtensionEnabled('flarum-audit', fn () => [
            (new Audit())
                ->listen(BestAnswerSet::class, 'discussion.best_answer_set', fn (BestAnswerSet $event) => [
                    'discussion_id' => $event->discussion->id,
                    'post_id'       => $event->post->id,
                ])
                ->listen(BestAnswerUnset::class, 'discussion.best_answer_unset', fn (BestAnswerUnset $event) => [
                    'discussion_id' => $event->discussion->id,
                    'post_id'       => $event->post->id,
                ]),
        ])
        ->whenExtensionEnabled('flarum-mcp', fn () => [
            (new Mcp())
                ->instructions(new BestAnswerInstructions()),
        ])
        ->whenExtensionEnabled('flarum-mentions', fn () => [
            (new Extend\ApiResource(Resource\PostResource::class))
                ->endpoint(Endpoint\Index::class, fn (Endpoint\Index $endpoint) => $endpoint->beforeSerialization((new Api\LoadMentionsInBestAnswers())(...))),
        ])
        ->whenExtensionEnabled('flarum-realtime', fn () => [
            (new Realtime())
                ->broadcastModelEvent(
                    [BestAnswerSet::class, BestAnswerUnset::class],
                    fn (BestAnswerSet|BestAnswerUnset $event) => $event->discussion,
                    // Unsets with no acting user (deletes and hides outside the API) carry a Guest, which a queued job can't restore.
                    fn (BestAnswerSet|BestAnswerUnset $event) => $event->actor->isGuest() ? null : $event->actor,
                    'bestAnswerEvent'
                ),
        ]),
];
