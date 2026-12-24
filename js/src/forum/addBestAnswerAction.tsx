import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import Button from 'flarum/common/components/Button';
import PostControls from 'flarum/forum/utils/PostControls';
import DiscussionPage from 'flarum/forum/components/DiscussionPage';
import CommentPost from 'flarum/forum/components/CommentPost';
import Discussion from 'flarum/common/models/Discussion';
import Post from 'flarum/common/models/Post';
import extractText from 'flarum/common/utils/extractText';

export default function addBestAnswerAction() {
  const isThisBestAnswer = (discussion: Discussion, post: Post): boolean => {
    const bAPost = discussion.bestAnswerPost?.();
    const hasBestAnswer = !!discussion.hasBestAnswer();
    return hasBestAnswer && !!bAPost && bAPost.id?.() === post.id();
  };

  const ineligible = (discussion: Discussion, post: Post) => {
    if (!app.session.user) return true;

    // Removing the best answer only takes permission in the discussion, even if the post can't be selected any more.
    if (isThisBestAnswer(discussion, post)) return !discussion.canSelectBestAnswer();

    return post.isHidden() || post.number() === 1 || !post.canSelectAsBestAnswer();
  };

  const actionLabel = (isBestAnswer: boolean): string => {
    return extractText(app.translator.trans(isBestAnswer ? 'fof-best-answer.forum.remove_best_answer' : 'fof-best-answer.forum.this_best_answer'));
  };

  const saveDiscussion = (discussion: Discussion, isBestAnswer: boolean, post: Post) =>
    discussion
      .save(
        {
          relationships: {
            // @ts-expect-error
            bestAnswerPost: isBestAnswer ? post : { data: null },
          },
        },
        {
          params: {
            include: 'tags',
          },
        }
      )
      .then(() => {
        if (!isBestAnswer) {
          if (discussion.data.relationships) {
            // Emptied, not deleted: after a failed save, core only restores relationships that were present before it.
            Object.assign(discussion.data.relationships, { bestAnswerPost: { data: null }, bestAnswerUser: { data: null } });
          }
        }

        if (app.current.matches(DiscussionPage)) {
          app.current.get('stream').update();
        }

        m.redraw();

        if (isBestAnswer) {
          m.route.set(app.route.discussion(discussion));
        }
      });

  extend(PostControls, 'moderationControls', function (items, post) {
    if (app.forum.attribute('useAlternativeBestAnswerUi')) return;

    const discussion = post.discussion();
    let isBestAnswer = isThisBestAnswer(discussion, post);

    if (post.contentType() !== 'comment') return;

    if (ineligible(discussion, post) || !app.current.matches(DiscussionPage)) return;

    items.add(
      'bestAnswer',
      <Button
        icon={`fa${isBestAnswer ? 's' : 'r'} fa-comment-dots`}
        onclick={() => {
          isBestAnswer = !isBestAnswer;

          saveDiscussion(discussion, isBestAnswer, post).finally(() => {
            isBestAnswer = isThisBestAnswer(discussion, post);
          });
        }}
      >
        {actionLabel(isBestAnswer)}
      </Button>
    );
  });

  extend(CommentPost.prototype, 'actionItems', function (items) {
    if (!app.forum.attribute('useAlternativeBestAnswerUi')) return;

    const post = this.attrs.post;
    const discussion = this.attrs.post.discussion();
    let isBestAnswer = isThisBestAnswer(discussion, post);
    let hasBestAnswer = !!discussion.bestAnswerPost();

    if (ineligible(discussion, post) || !app.current.matches(DiscussionPage)) return;

    items.add(
      'bestAnswer',
      <Button
        className={`Button Button--${!hasBestAnswer || isBestAnswer ? 'primary' : 'link'}`}
        onclick={() => {
          hasBestAnswer = !hasBestAnswer;
          isBestAnswer = !isBestAnswer;

          saveDiscussion(discussion, isBestAnswer, post).finally(() => {
            hasBestAnswer = !!discussion.hasBestAnswer() && !!discussion.bestAnswerPost();
            isBestAnswer = isThisBestAnswer(discussion, post);
          });
        }}
      >
        {actionLabel(isBestAnswer)}
      </Button>
    );
  });
}
