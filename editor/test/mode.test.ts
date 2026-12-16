import { describe, expect, it } from 'vitest';
import { inferMode, orderState } from '../src/model/mode';
import { FlowStore } from '../src/model/store';
import { courseFlow, pathFlow } from './fixtures';

describe('the mode follows what is set', () => {
  it('reads a flow with nothing set as any order', () => {
    const loaded = courseFlow();
    loaded.flow.mode = 'guided';
    expect(inferMode(loaded.flow)).toBe('free');
    expect(orderState(loaded.flow)).toBe('none');
  });

  it('turns ordered when a link is set and back to any order when it goes', () => {
    const store = new FlowStore(courseFlow().flow);
    store.dispatch({ type: 'connect', from: 'section:1', to: 'section:2' });
    expect(inferMode(store.flow)).toBe('guided');
    expect(orderState(store.flow)).toBe('order');
    store.dispatch({ type: 'disconnect', from: 'section:1', to: 'section:2' });
    expect(inferMode(store.flow)).toBe('free');
  });

  it('counts activities in order as an order, dates and groups as rules', () => {
    const store = new FlowStore(courseFlow().flow);
    store.dispatch({ type: 'inorder', key: 'section:1', on: true });
    expect(orderState(store.flow)).toBe('order');
    const dated = new FlowStore(courseFlow().flow);
    dated.dispatch({ type: 'date', key: 'section:2', date: 'opens', time: 1767225600 });
    expect(inferMode(dated.flow)).toBe('guided');
    expect(orderState(dated.flow)).toBe('rules');
  });

  it('ignores rules made by hand in Moodle', () => {
    const loaded = courseFlow();
    loaded.flow.steps[1]!.gates = [{ type: 'custom', show: true, json: '{"type":"profile"}' }];
    expect(inferMode(loaded.flow)).toBe('free');
  });

  it('keeps a path ordered', () => {
    expect(inferMode(pathFlow().flow)).toBe('guided');
  });
});
