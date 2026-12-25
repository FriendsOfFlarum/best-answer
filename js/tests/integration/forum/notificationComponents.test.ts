import bootstrapForum from '@flarum/jest-config/src/bootstrap/forum';
import app from 'flarum/forum/app';
import extend from '../../../src/forum/extend';
import AwardedBestAnswerNotification from '../../../src/forum/components/AwardedBestAnswerNotification';
import BestAnswerInDiscussionNotification from '../../../src/forum/components/BestAnswerInDiscussionNotification';
import SelectBestAnswerNotification from '../../../src/forum/components/SelectBestAnswerNotification';

it('registers a component for each of its notification types', () => {
  bootstrapForum();
  app.bootExtensions({ 'fof-best-answer': { extend } });

  expect(app.notificationComponents).toMatchObject({
    selectBestAnswer: SelectBestAnswerNotification,
    awardedBestAnswer: AwardedBestAnswerNotification,
    bestAnswerInDiscussion: BestAnswerInDiscussionNotification,
  });
});
