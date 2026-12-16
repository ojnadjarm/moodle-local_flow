import { describe, expect, it } from 'vitest';
import { FlowStore } from '../src/model/store';
import { edgesOf } from '../src/model/graph';
import { validate } from '../src/model/validate';
import { course, courseFlow, pathFlow } from './fixtures';

describe('FlowStore', () => {
  it('connects, undoes and redoes, and knows when it is dirty', () => {
    const loaded = courseFlow();
    const store = new FlowStore(loaded.flow);
    store.dispatch({ type: 'connect', from: 'cm:11', to: 'section:2' });
    store.dispatch({ type: 'date', key: 'section:2', date: 'opens', time: 100 });
    expect(store.dirty).toBe(true);
    expect(edgesOf(store.flow)).toEqual([{ from: 'cm:11', to: 'section:2', kind: 'after', mode: 'done', anygroup: 0 }]);
    store.undo();
    store.undo();
    expect(store.flow).toEqual(loaded.flow);
    expect(store.dirty).toBe(false);
    store.redo();
    expect(edgesOf(store.flow)).toHaveLength(1);
    expect(store.canRedo).toBe(true);
  });

  it('removing a course drops edges to it and renumbers the order', () => {
    const store = new FlowStore(pathFlow().flow);
    store.dispatch({ type: 'connect', from: 'course:1', to: 'course:2' });
    store.dispatch({ type: 'connect', from: 'course:2', to: 'course:3' });
    store.dispatch({ type: 'remove', key: 'course:2' });
    expect(store.flow.steps.map((s) => [s.instanceid, s.sortorder])).toEqual([[1, 0], [3, 1]]);
    expect(edgesOf(store.flow)).toEqual([]);
  });

  it('reorders courses', () => {
    const store = new FlowStore(pathFlow().flow);
    store.dispatch({ type: 'reorder', key: 'course:3', index: 0 });
    expect(store.flow.steps.map((s) => s.instanceid)).toEqual([3, 1, 2]);
  });
});

describe('validate', () => {
  it('finds a cycle', () => {
    const store = new FlowStore(pathFlow().flow);
    store.dispatch({ type: 'connect', from: 'course:1', to: 'course:2' });
    store.dispatch({ type: 'connect', from: 'course:2', to: 'course:1' });
    expect(validate(store.flow).filter((i) => i.rule === 'cycle').map((i) => i.key).sort()).toEqual(['course:1', 'course:2']);
  });

  it('finds an end before the start', () => {
    const store = new FlowStore(pathFlow().flow);
    store.dispatch({ type: 'date', key: 'course:2', date: 'starts', time: 200 });
    store.dispatch({ type: 'date', key: 'course:2', date: 'ends', time: 100 });
    expect(validate(store.flow)).toEqual([{ key: 'course:2', rule: 'dates' }]);
    store.dispatch({ type: 'date', key: 'course:2', date: 'ends', time: 300 });
    expect(validate(store.flow)).toEqual([]);
  });

  it('finds a step waiting on something that cannot be marked done', () => {
    const loaded = courseFlow();
    const store = new FlowStore(loaded.flow);
    store.dispatch({ type: 'connect', from: 'cm:21', to: 'cm:22' });
    store.dispatch({ type: 'connect', from: 'section:1', to: 'section:2' });
    expect(validate(store.flow, loaded)).toEqual([{ key: 'cm:22', rule: 'nottracked', about: 'Notes', fix: ['cm:21'] }]);
  });

  it('clears the issue once the fix lets learners mark it done', () => {
    const loaded = courseFlow();
    loaded.targets = loaded.targets!.map((t) => (t.kind === 'cm' && t.sectionid === 1 ? { ...t, tracked: false } : t));
    const store = new FlowStore(loaded.flow);
    store.dispatch({ type: 'connect', from: 'section:1', to: 'section:2' });
    const [issue] = validate(store.flow, loaded);
    expect(issue).toEqual({ key: 'section:2', rule: 'nottracked', about: 'Welcome', fix: ['cm:11', 'cm:12'] });
    store.dispatch({ type: 'track', keys: issue?.fix ?? [] });
    expect(validate(store.flow, loaded)).toEqual([]);
    expect(store.flow.steps.find((s) => s.instanceid === 11)?.settings['track']).toBe(true);
    store.undo();
    expect(validate(store.flow, loaded)).toHaveLength(1);
  });

  it('finds a course where nothing counts', () => {
    const loaded = pathFlow();
    loaded.courses = [course(1, 'Basics', 0), course(2, 'Tools'), course(3, 'Team')];
    const store = new FlowStore(loaded.flow);
    store.dispatch({ type: 'stepsettings', key: 'course:2', settings: { finished: { type: 'these', cmids: [] } } });
    expect(validate(store.flow, loaded).map((i) => [i.key, i.rule])).toEqual([['course:1', 'nothingcounts'], ['course:2', 'nothingcounts']]);
  });
});
