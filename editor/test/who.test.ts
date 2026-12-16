import { describe, expect, it } from 'vitest';
import { FlowStore } from '../src/model/store';
import { addPeople, groupChoices, hasWho, switchWho, whoMode } from '../src/model/who';
import { blockers, startWizard, wizardFlow } from '../src/model/wizard';
import { pathFlow } from './fixtures';

const withPeople = () => {
  const loaded = pathFlow();
  loaded.cohorts = [{ id: 4, name: 'Starters' }, { id: 5, name: 'Managers' }, { id: 8, name: 'Onboarding' }];
  loaded.who = { canpeople: true, own: 8 };
  loaded.flow = { ...loaded.flow, cohortid: 8, people: [{ id: 21, name: 'Ann' }] };
  return loaded;
};

describe('Who picker', () => {
  it('lists the site groups, without the path\'s own one when people can be picked', () => {
    const loaded = withPeople();
    expect(groupChoices(loaded).map((c) => c.name)).toEqual(['Starters', 'Managers']);
    expect(groupChoices({ ...loaded, who: { canpeople: false, own: 8 } })).toHaveLength(3);
    expect(groupChoices({ ...loaded, cohorts: [] })).toEqual([]);
  });

  it('picks people: added once each, kept in order, undoable', () => {
    const loaded = withPeople();
    const store = new FlowStore(loaded.flow);
    expect(whoMode(store.flow)).toBe('people');
    const people = addPeople(store.flow.people ?? [], [{ id: 22, name: 'Bob' }, { id: 21, name: 'Ann' }]);
    store.dispatch({ type: 'people', people });
    expect(store.flow.people?.map((p) => p.id)).toEqual([21, 22]);
    expect(store.dirty).toBe(true);
    store.undo();
    expect(store.flow.people?.map((p) => p.id)).toEqual([21]);
  });

  it('switches between picked people and an existing group', () => {
    const loaded = withPeople();
    const store = new FlowStore(loaded.flow);
    store.dispatch(switchWho('group', loaded));
    expect(whoMode(store.flow)).toBe('group');
    expect(store.flow).toMatchObject({ people: null, cohortid: 0 });
    expect(hasWho(store.flow)).toBe(false);
    store.dispatch({ type: 'cohort', cohortid: 5 });
    expect(hasWho(store.flow)).toBe(true);
    store.dispatch(switchWho('people', loaded));
    expect(store.flow).toMatchObject({ people: [{ id: 21, name: 'Ann' }], cohortid: 8 });
  });

  it('a new path with cohort rights starts on picked people and the wizard needs at least one person', () => {
    const loaded = pathFlow();
    loaded.who = { canpeople: true, own: 0 };
    loaded.flow = { ...loaded.flow, steps: [], people: [] };
    const state = startWizard(loaded);
    expect(state).toMatchObject({ cohortid: 0, people: [] });
    expect(blockers(state, 'who')).toEqual([['ui:who:needpeople', '']]);
    const picked = { ...state, people: [{ id: 21, name: 'Ann' }] };
    expect(blockers(picked, 'who')).toEqual([]);
    expect(wizardFlow(loaded.flow, picked).people).toEqual([{ id: 21, name: 'Ann' }]);
  });
});
