import RealtimeExtend from 'ext:flarum/realtime/forum/extenders/Realtime';
import { BEST_ANSWER_EVENT } from './deck/deckColumns';

export default function realtime(): RealtimeExtend {
  return new RealtimeExtend().onDiscussionStreamEvent(BEST_ANSWER_EVENT);
}
