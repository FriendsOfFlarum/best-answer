import bootstrapForum from '@flarum/jest-config/src/bootstrap/forum';
import app from 'flarum/forum/app';
import CommentPost from 'flarum/forum/components/CommentPost';
import DiscussionPage from 'flarum/forum/components/DiscussionPage';
import PageState from 'flarum/common/states/PageState';
import PostControls from 'flarum/forum/utils/PostControls';
import type Post from 'flarum/common/models/Post';
import mq from 'mithril-query';
import extend from '../../../src/forum/extend';
import addBestAnswerAction from '../../../src/forum/addBestAnswerAction';

function reply(id: string, number: number) {
  return {
    type: 'posts',
    id,
    attributes: { number, contentType: 'comment', contentHtml: '<p>Hi</p>', createdAt: '2026-10-01T10:00:00Z', canSelectAsBestAnswer: false },
    relationships: { discussion: { data: { type: 'discussions', id: '1' } }, user: { data: { type: 'users', id: '2' } } },
  };
}

// Post 2 is the best answer; neither reply can be selected, as when they await approval.
function pushDiscussion(canSelectBestAnswer: boolean) {
  app.store.pushPayload({
    data: {
      type: 'discussions',
      id: '1',
      attributes: { title: 'How do I reset my password?', slug: '1-how-do-i-reset-my-password', hasBestAnswer: 2, canSelectBestAnswer },
      relationships: { user: { data: { type: 'users', id: '1' } }, bestAnswerPost: { data: { type: 'posts', id: '2' } } },
    },
    included: [{ type: 'users', id: '2', attributes: { username: 'answerer', displayName: 'answerer' } }, reply('2', 2), reply('3', 3)],
  });
}

function offered(postId: string, useAlternativeBestAnswerUi: boolean): boolean {
  app.forum.pushAttributes({ useAlternativeBestAnswerUi });
  const post = app.store.getById<Post>('posts', postId)!;

  return useAlternativeBestAnswerUi
    ? mq(CommentPost, { post }).has('.item-bestAnswer')
    : PostControls.moderationControls(post, new CommentPost()).has('bestAnswer');
}

beforeAll(() => {
  bootstrapForum();
  app.bootExtensions({ 'fof-best-answer': { extend } });
  app.boot();
  addBestAnswerAction();
  app.current = new PageState(DiscussionPage);
});

describe.each([
  ['default', false],
  ['alternative', true],
])('with the %s layout', (_name, alternative) => {
  it('lets the best answer be removed when it could no longer be selected', () => {
    pushDiscussion(true);

    expect(offered('2', alternative)).toBe(true);
    expect(offered('3', alternative)).toBe(false);
  });

  it('does not offer removal without permission in the discussion', () => {
    pushDiscussion(false);

    expect(offered('2', alternative)).toBe(false);
  });
});
