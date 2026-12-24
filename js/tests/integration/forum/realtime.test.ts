import bootstrapForum from '@flarum/jest-config/src/bootstrap/forum';
import app from 'flarum/forum/app';
import RealtimeState from 'ext:flarum/realtime/forum/RealtimeState';

it('updates open discussions on best answer changes when realtime is enabled', async () => {
  bootstrapForum();
  // The extenders check for it when their module loads.
  (flarum.extensions as Record<string, unknown>)['flarum-realtime'] = {};
  const { default: extend } = await import('../../../src/forum/extend');

  app.bootExtensions({ 'fof-best-answer': { extend } });

  expect(RealtimeState.getDiscussionStreamEventNames()).toContain('bestAnswerEvent');
});
