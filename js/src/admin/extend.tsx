import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import commonExtend from '../common/extend';

export default [
  ...commonExtend,

  new Extend.Admin()
    .section(
      () => ({
        id: 'tags',
        icon: 'fas fa-tags',
        label: app.translator.trans('fof-best-answer.admin.settings.label.tags'),
        description: app.translator.trans('fof-best-answer.admin.settings.tags_info'),
      }),
      30
    )
    .section(
      () => ({
        id: 'display',
        icon: 'fas fa-eye',
        label: app.translator.trans('fof-best-answer.admin.settings.label.display'),
        description: app.translator.trans('fof-best-answer.admin.settings.label.display_notice'),
      }),
      20
    )
    .section(
      () => ({
        id: 'reminders',
        icon: 'fas fa-bell',
        label: app.translator.trans('fof-best-answer.admin.settings.label.reminders'),
        description: [
          app.translator.trans('fof-best-answer.admin.settings.label.reminders_notice'),
          ' ',
          <a href="https://docs.flarum.org/console/#schedule" target="_blank">
            {app.translator.trans('fof-best-answer.admin.settings.documentation')}
          </a>,
        ],
      }),
      10
    )
    .setting(() => ({
      type: 'flarum-tags.select-tags',
      setting: 'fof-best-answer.enabled-tags',
      section: 'tags',
      label: app.translator.trans('fof-best-answer.admin.settings.enabled_tags_label'),
      help: app.translator.trans('fof-best-answer.admin.settings.enabled_tags_help'),
      options: {
        requireParentTag: false,
      },
    }))
    .setting(() => ({
      type: 'flarum-tags.select-tags',
      setting: 'fof-best-answer.select_best_answer_tags',
      section: 'tags',
      label: app.translator.trans('fof-best-answer.admin.settings.select_best_answer_tags_label'),
      help: app.translator.trans('fof-best-answer.admin.settings.select_best_answer_tags_help'),
      options: {
        requireParentTag: true,
        limits: {
          max: {
            primary: 0,
          },
        },
      },
    }))
    .setting(() => ({
      type: 'boolean',
      setting: 'fof-best-answer.use_alternative_ui',
      section: 'display',
      label: app.translator.trans('fof-best-answer.admin.settings.use_alt_ui'),
      help: app.translator.trans('fof-best-answer.admin.settings.use_alt_ui_help'),
    }))
    .setting(() => ({
      type: 'boolean',
      setting: 'fof-best-answer.show_filter_dropdown',
      section: 'display',
      label: app.translator.trans('fof-best-answer.admin.settings.show_filter_label'),
      help: app.translator.trans('fof-best-answer.admin.settings.show_filter_help'),
    }))
    .setting(() => ({
      type: 'number',
      setting: 'fof-best-answer.show_max_lines',
      section: 'display',
      label: app.translator.trans('fof-best-answer.admin.settings.show_max_lines_label'),
      help: app.translator.trans('fof-best-answer.admin.settings.show_max_lines_help'),
    }))
    .setting(() => ({
      type: 'boolean',
      setting: 'fof-best-answer.discussion_sidebar_jump_button',
      section: 'display',
      label: app.translator.trans('fof-best-answer.admin.settings.discussion_sidebar_jump_button'),
      help: app.translator.trans('fof-best-answer.admin.settings.discussion_sidebar_jump_button_help'),
    }))
    .setting(() => ({
      type: 'number',
      setting: 'fof-best-answer.select_best_answer_reminder_days',
      section: 'reminders',
      label: app.translator.trans('fof-best-answer.admin.settings.select_best_answer_reminder_days'),
      help: app.translator.trans('fof-best-answer.admin.settings.select_best_answer_reminder_days_help'),
      placeholder: '0',
      min: 0,
    }))
    .setting(() => ({
      type: 'flarum-tags.select-tags',
      setting: 'fof-best-answer.remind-tags',
      section: 'reminders',
      label: app.translator.trans('fof-best-answer.admin.settings.remind_tags_label'),
      help: app.translator.trans('fof-best-answer.admin.settings.remind_tags_help'),
      options: {
        requireParentTag: false,
      },
    }))
    .setting(() => ({
      type: 'boolean',
      setting: 'fof-best-answer.stop_overnight',
      section: 'reminders',
      label: app.translator.trans('fof-best-answer.admin.settings.schedule_stop_overnight'),
      help: app.translator.trans('fof-best-answer.admin.settings.schedule_stop_overnight_help'),
    }))
    .setting(() => ({
      type: 'boolean',
      setting: 'fof-best-answer.store_log_output',
      section: 'reminders',
      label: app.translator.trans('fof-best-answer.admin.settings.schedule_log_output'),
      help: app.translator.trans('fof-best-answer.admin.settings.schedule_log_output_help'),
    }))
    .permission(
      () => ({
        icon: 'far fa-comment',
        label: app.translator.trans('fof-best-answer.admin.permissions.best_answer'),
        permission: 'discussion.selectBestAnswerOwnDiscussion',
      }),
      'reply'
    )
    .permission(
      () => ({
        icon: 'far fa-comment',
        label: app.translator.trans('fof-best-answer.admin.permissions.best_answer_not_own_discussion'),
        permission: 'discussion.selectBestAnswerNotOwnDiscussion',
      }),
      'reply'
    )
    .permission(
      () => ({
        icon: 'fas fa-check',
        label: app.translator.trans('fof-best-answer.admin.permissions.allow_select_own_post'),
        permission: 'discussion.fof-best-answer.allow_select_own_post',
      }),
      'reply'
    ),
] satisfies object[];
