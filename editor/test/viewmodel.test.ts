import { beforeAll, describe, expect, it } from 'vitest';
import { FlowStore } from '../src/model/store';
import { setStrings } from '../src/strings';
import { finishedRule, fromDateInput, health, rows, sourceChoices, toDateInput } from '../src/ui/viewmodel';
import { validate } from '../src/model/validate';
import { course, courseFlow, pathFlow } from './fixtures';

beforeAll(() => setStrings({
  'ui:open': 'Open', 'ui:anytime': 'Any time', 'ui:after': 'After {$a}', 'ui:anyof': 'any of {$a}', 'ui:openson': 'Opens {$a}',
  'ui:startson': 'Starts {$a}', 'ui:inorder': 'Activities in order', 'ui:nottracked': 'Cannot be marked done',
  'ui:issue:nottracked': '“{$a}” cannot be marked done', 'ui:health:fix': '{$a} activities, none can be marked done: we will fix that',
  'ui:health:ok': '{$a->markable} of {$a->all} activities can be marked done', 'ui:onlyfor': 'Only for {$a}',
}));

describe('step list', () => {
  it('nests activities under sections and words their rules', () => {
    const loaded = courseFlow();
    const store = new FlowStore(loaded.flow);
    store.dispatch({ type: 'connect', from: 'section:1', to: 'section:2' });
    store.dispatch({ type: 'inorder', key: 'section:1', on: true });
    const list = rows(loaded, store.flow, validate(store.flow, loaded));
    expect(list.map((r) => [r.key, r.depth])).toEqual([['section:1', 0], ['cm:11', 1], ['cm:12', 1], ['section:2', 0], ['cm:21', 1], ['cm:22', 1]]);
    expect(list[3]).toMatchObject({ status: 'locked', words: 'After “Welcome”' });
    expect(list[0]).toMatchObject({ status: 'locked', words: 'Activities in order' });
    expect(list[4]?.note).toBe('Cannot be marked done');
    expect(list[1]).toMatchObject({ status: 'open', words: 'Open' });
  });

  it('shows an issue in place of the words', () => {
    const loaded = courseFlow();
    const store = new FlowStore(loaded.flow);
    store.dispatch({ type: 'connect', from: 'cm:21', to: 'cm:22' });
    expect(rows(loaded, store.flow, validate(store.flow, loaded))[5]).toMatchObject({ status: 'issue', words: '“Notes” cannot be marked done' });
  });

  it('lists path courses with their health', () => {
    const loaded = pathFlow();
    loaded.courses = [course(1, 'Basics'), { ...course(2, 'Tools'), health: { ...course(2, 'Tools').health, markable: 0 } }, course(3, 'Team')];
    const store = new FlowStore(loaded.flow);
    store.dispatch({ type: 'connect', from: 'course:1', to: 'course:2' });
    const list = rows(loaded, store.flow, []);
    expect(list.map((r) => r.words)).toEqual(['Any time', 'After “Basics”', 'Any time']);
    expect(list[1]?.note).toBe('3 activities, none can be marked done: we will fix that');
    expect(health(loaded.courses[0])).toBe('3 of 3 activities can be marked done');
  });
});

describe('inspector', () => {
  it('offers every other step as a source', () => {
    const loaded = pathFlow();
    expect(sourceChoices(loaded, loaded.flow, 'course:2').map((c) => c.name)).toEqual(['Basics', 'Team']);
  });

  it('round-trips dates in local days', () => {
    const time = fromDateInput('2027-02-03');
    expect(time).not.toBeNull();
    expect(toDateInput(time ?? 0)).toBe('2027-02-03');
    expect(fromDateInput('')).toBeNull();
  });

  it('ignores a year still being typed', () => {
    expect(fromDateInput('0002-01-02')).toBeUndefined();
    expect(fromDateInput('0202-01-02')).toBeUndefined();
  });

  it('takes the course rule over the path rule', () => {
    const loaded = pathFlow();
    const store = new FlowStore(loaded.flow);
    store.dispatch({ type: 'stepsettings', key: 'course:2', settings: { finished: { type: 'these', cmids: [201] } } });
    expect(finishedRule(store.flow, store.flow.steps[1]!)).toEqual({ type: 'these', cmids: [201] });
    expect(finishedRule(store.flow, store.flow.steps[0]!)).toEqual({ type: 'all', cmids: [] });
  });
});
