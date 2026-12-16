import { describe, expect, it } from 'vitest';
import { gatesOf, stepOf } from '../src/model/graph';
import { validate } from '../src/model/validate';
import { addCourse, blockers, moveCourse, startWizard, wizardFlow, type WizardState } from '../src/model/wizard';
import { course, pathFlow } from './fixtures';

const empty = () => {
  const loaded = pathFlow();
  loaded.flow = { ...loaded.flow, name: 'Untitled path', steps: [], settings: {} };
  return loaded;
};

describe('path wizard', () => {
  it('starts one after another, with these activities and the only group of people', () => {
    const state = startWizard(empty());
    expect(state).toMatchObject({ shape: 'linear', rule: 'these', cohortid: 4, courses: [] });
  });

  it('blocks each screen until it has what it needs', () => {
    let state = startWizard(empty());
    expect(blockers(state, 'shape')).toEqual([['ui:wz:needname', '']]);
    expect(blockers(state, 'courses')).toEqual([['ui:wz:needcourse', '']]);
    state = addCourse({ ...state, name: 'Onboarding' }, course(1, 'Basics'));
    expect(blockers(state, 'shape')).toEqual([]);
    expect(blockers(state, 'courses')).toEqual([]);
    state = { ...state, picks: { 1: [] } };
    expect(blockers(state, 'finished')).toEqual([['ui:issue:nothingcounts', 'Basics']]);
    expect(blockers({ ...state, cohortid: 0 }, 'who')).toEqual([['ui:nocohort', '']]);
  });

  it('builds a linear path in the chosen order with picked activities and dates', () => {
    const loaded = empty();
    let state = { ...startWizard(loaded), name: ' Onboarding ' };
    for (const c of [course(1, 'Basics'), course(2, 'Tools'), course(3, 'Team')]) state = addCourse(state, c);
    state = moveCourse(state, 3, 0);
    state = { ...state, dates: { 2: { starts: 100, ends: 200 } } };
    const flow = wizardFlow(loaded.flow, state);
    expect(flow.name).toBe('Onboarding');
    expect(flow.cohortid).toBe(4);
    expect(flow.steps.map((s) => s.instanceid)).toEqual([3, 1, 2]);
    expect(gatesOf(stepOf(flow, 'course:3')!, 'after')).toEqual([]);
    expect(gatesOf(stepOf(flow, 'course:1')!, 'after')[0]?.sources).toEqual([{ kind: 'course', id: 3 }]);
    expect(gatesOf(stepOf(flow, 'course:2')!, 'starts')[0]?.time).toBe(100);
    expect(stepOf(flow, 'course:1')?.settings['finished']).toEqual({ type: 'these', cmids: [100, 101, 102] });
    expect(validate(flow, { courses: state.courses })).toEqual([]);
  });

  it('leaves any-order paths without links and keeps a path-wide rule', () => {
    const loaded = empty();
    let state: WizardState = { ...startWizard(loaded), name: 'Any', shape: 'any', rule: 'all' };
    state = addCourse(addCourse(state, course(1, 'Basics')), course(2, 'Tools'));
    const flow = wizardFlow(loaded.flow, state);
    expect(flow.steps.every((s) => s.gates.length === 0)).toBe(true);
    expect(flow.settings['finished']).toEqual({ type: 'all' });
    expect(flow.settings['shape']).toBe('any');
  });

  it('leaves a course whose rule is locked by progress as it is', () => {
    const loaded = empty();
    const locked = course(2, 'Tools');
    locked.health = { ...locked.health, locked: true };
    let state = { ...startWizard(loaded), name: 'Onboarding' };
    state = addCourse(addCourse(state, course(1, 'Basics')), locked);
    state = { ...state, picks: { ...state.picks, 2: [] } };
    expect(blockers(state, 'finished')).toEqual([]);
    expect(stepOf(wizardFlow(loaded.flow, state), 'course:2')?.settings['finished']).toBeUndefined();
  });
});
