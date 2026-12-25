import Discussion from 'flarum/common/models/Discussion';
import commonExtend from '../common/extend';
import Extend from 'flarum/common/extenders';
import Post from 'flarum/common/models/Post';
import User from 'flarum/common/models/User';
import Model from 'flarum/common/Model';
import SelectBestAnswerNotification from './components/SelectBestAnswerNotification';
import AwardedBestAnswerNotification from './components/AwardedBestAnswerNotification';
import BestAnswerInDiscussionNotification from './components/BestAnswerInDiscussionNotification';
import deckColumns from './deck/deckColumns';
import realtime from './realtime';

export default [
  ...commonExtend,

  new Extend.Model(Discussion) //
    .hasOne<Post>('bestAnswerPost')
    .hasOne<User>('bestAnswerUser')
    .attribute<number | false>('hasBestAnswer')
    .attribute<boolean>('canSelectBestAnswer')
    .attribute('bestAnswerSetAt', Model.transformDate),

  new Extend.Model(User) //
    .attribute<number>('bestAnswerCount'),

  new Extend.Model(Post) //
    .attribute<boolean>('canSelectAsBestAnswer'),

  new Extend.Notification() //
    .add('selectBestAnswer', SelectBestAnswerNotification)
    .add('awardedBestAnswer', AwardedBestAnswerNotification)
    .add('bestAnswerInDiscussion', BestAnswerInDiscussionNotification),

  ...('flarum-deck' in flarum.extensions ? [deckColumns()] : []),
  ...('flarum-realtime' in flarum.extensions ? [realtime()] : []),
];
