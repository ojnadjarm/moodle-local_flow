import { describe, expect, it } from 'vitest';
import type { Command } from '../src/model/commands';
import { heldBack } from '../src/model/held';
import { FlowStore } from '../src/model/store';
import { courseFlow } from './fixtures';

/** What is held back once these targets are hidden and these edits made. */
const held = (hidden: string[], ...edits: Command[]): string[] => {
  const loaded = courseFlow();
  for (const target of loaded.targets ?? []) target.visible = !hidden.includes(target.key);
  const store = new FlowStore(loaded.flow);
  edits.forEach((edit) => store.dispatch(edit));
  return heldBack(store.flow, loaded.targets ?? []).map((h) => `${h.hidden}: ${h.waiting.join(', ')}`);
};
const connect = (from: string, to: string): Command => ({ type: 'connect', from, to });

describe('hidden activities that others wait for', () => {
  it('names the activity and every step behind it', () => {
    expect(held(['cm:11'], connect('cm:11', 'cm:21'), connect('section:1', 'section:2'))).toEqual(['Read me: Practice, Notes']);
    expect(held([], connect('cm:11', 'cm:21'))).toEqual([]);
    expect(held(['cm:12'], connect('cm:11', 'cm:21'))).toEqual([]);
  });

  it('names a hidden section once, not each activity in it', () => {
    expect(held(['section:1', 'cm:11', 'cm:12'], connect('section:1', 'section:2'))).toEqual(['Welcome: Practice']);
  });

  it('follows activities in order', () => {
    expect(held(['cm:11'], { type: 'inorder', key: 'section:1', on: true })).toEqual(['Read me: Meet the team']);
    expect(held(['cm:12'], { type: 'inorder', key: 'section:1', on: true })).toEqual([]);
  });

  it('says nothing for a step learners do not see, or while another way in is open', () => {
    expect(held(['cm:11', 'cm:21'], connect('cm:11', 'cm:21'))).toEqual([]);
    const loaded = courseFlow();
    const gate = { type: 'after' as const, show: true, mode: 'done' as const, sources: [{ kind: 'cm' as const, id: 11 }, { kind: 'cm' as const, id: 12 }] };
    loaded.flow.steps[5]!.gates = [gate];
    loaded.targets![1]!.visible = false;
    expect(heldBack(loaded.flow, loaded.targets!)).toEqual([]);
    loaded.targets![2]!.visible = false;
    expect(heldBack(loaded.flow, loaded.targets!).map((h) => h.hidden)).toEqual(['Read me', 'Meet the team']);
    loaded.flow.steps[5]!.gates = [{ ...gate, sources: [{ kind: 'previous', id: 0 }] }];
    expect(heldBack(loaded.flow, loaded.targets!)).toEqual([{ hidden: 'Meet the team', waiting: ['Quiz'] }]);
  });
});
