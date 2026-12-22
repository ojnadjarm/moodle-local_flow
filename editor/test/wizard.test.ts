import { describe, expect, it } from 'vitest';
import { gatesOf, stepOf } from '../src/model/graph';
import { validate } from '../src/model/validate';
import { addCourse, blockers, moveCourse, refreshCourses, startWizard, wizardFlow, type WizardState } from '../src/model/wizard';
import { course, pathFlow } from './fixtures';

const empty = () => {
  const loaded = pathFlow();
  loaded.flow = { ...loaded.flow, name: 'Untitled path', steps: [], settings: {} };
  return loaded;
};

describe('path wizard', () => {
  it('starts one after another, locked until the previous course is finished, with the only cohort', () => {
    const state = startWizard(empty());
    expect(state).toMatchObject({ shape: 'linear', policy: 'hidden', cohortid: 4, courses: [] });
    expect(wizardFlow(empty().flow, state).accesspolicy).toBe('hidden');
  });

  it('blocks each screen until it has what it needs', () => {
    let state = startWizard(empty());
    expect(blockers(state, 'shape')).toEqual([['ui:wz:needname', '']]);
    expect(blockers(state, 'courses')).toEqual([['ui:wz:needcourse', '']]);
    state = addCourse({ ...state, name: 'Onboarding' }, course(1, 'Basics'));
    expect(blockers(state, 'shape')).toEqual([]);
    expect(blockers(state, 'courses')).toEqual([]);
    state = { ...state, rules: { 1: { type: 'activities', cmids: [] } } };
    expect(blockers(state, 'finished')).toEqual([['ui:issue:nothingcounts', 'Basics']]);
    expect(blockers({ ...state, cohortid: 0 }, 'who')).toEqual([['ui:nocohort', '']]);
  });

  it('takes in completion set in Moodle meanwhile, and keeps a rule picked by hand', () => {
    let state = addCourse(addCourse(startWizard(empty()), course(1, 'Basics', 2, [0, 1])), course(2, 'Tools', 3));
    state = { ...state, rules: { ...state.rules, 2: { type: 'activities', cmids: [201] } } };
    expect(blockers(state, 'finished')).toEqual([['ui:issue:nothingcounts', 'Basics']]);
    state = refreshCourses(state, [course(1, 'Basics', 2, [1]), course(2, 'Tools', 3)]);
    expect(blockers(state, 'finished')).toEqual([]);
    expect(state.rules).toEqual({ 1: { type: 'activities', cmids: [100] }, 2: { type: 'activities', cmids: [201] } });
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
    expect(stepOf(flow, 'course:1')?.settings['finished']).toEqual({ type: 'activities', cmids: [100, 101, 102] });
    expect(validate(flow, { courses: state.courses })).toEqual([]);
  });

  it('leaves any-order paths without links and gives each course its own rule', () => {
    const loaded = empty();
    let state: WizardState = { ...startWizard(loaded), name: 'Any', shape: 'any', policy: 'open' };
    state = addCourse(addCourse(state, course(1, 'Basics', 3, [], true)), course(2, 'Tools', 2, [0]));
    const flow = wizardFlow(loaded.flow, state);
    expect(flow.steps.every((s) => s.gates.length === 0)).toBe(true);
    expect(flow.accesspolicy).toBe('open');
    expect(flow.settings['shape']).toBe('any');
    expect(stepOf(flow, 'course:1')?.settings['finished']).toEqual({ type: 'course', cmids: [] });
    expect(stepOf(flow, 'course:2')?.settings['finished']).toEqual({ type: 'activities', cmids: [201] });
  });

  it('blocks course completion on a course without criteria', () => {
    let state = { ...startWizard(empty()), name: 'Onboarding' };
    state = addCourse(state, course(1, 'Basics'));
    state = { ...state, rules: { 1: { type: 'course', cmids: [] } } };
    expect(blockers(state, 'finished')).toEqual([['ui:issue:nothingcounts', 'Basics']]);
  });
});
