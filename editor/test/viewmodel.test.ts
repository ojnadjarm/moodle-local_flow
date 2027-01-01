import { beforeAll, describe, expect, it } from 'vitest';
import { FlowStore } from '../src/model/store';
import { setStrings } from '../src/strings';
import { conflictKeys, fromDateInput, health, iconOf, rows, sourceChoices, toDateInput } from '../src/ui/viewmodel';
import { validate } from '../src/model/validate';
import { course, courseFlow, icon, pathFlow } from './fixtures';

beforeAll(() => setStrings({
  'ui:open': 'Open', 'ui:anytime': 'Any time', 'ui:after': 'After {$a}', 'ui:anyof': 'any of {$a}', 'ui:openson': 'Opens {$a}',
  'ui:startson': 'Starts {$a}', 'ui:inorder': 'Activities in order', 'ui:nottracked': 'No completion conditions',
  'ui:issue:nottracked': '“{$a}” has no completion conditions', 'ui:health:none': '{$a} activities, none has completion conditions yet',
  'ui:health:ok': '{$a->markable} of {$a->all} activities have completion conditions', 'ui:onlyfor': 'Only for {$a}',
  'ui:conflict': 'Changed in Moodle since you opened the editor', 'ui:health:criteria': 'Course completion is set',
  'ui:health:off': 'Completion tracking is off in this course',
}));

describe('step list', () => {
  it('draws each activity with its module icon, sections and courses with none', () => {
    const loaded = courseFlow();
    loaded.targets![5]!.icon = icon('quiz', 'assessment');
    const list = rows(loaded, loaded.flow, []);
    expect(list.map((r) => r.icon?.purpose ?? null)).toEqual([null, 'content', 'content', null, 'content', 'assessment']);
    expect(list[5]?.icon?.url).toContain('/quiz/');
    expect(iconOf(loaded, 'cm:22')?.title).toBe('quiz');
    expect(iconOf(loaded, 'section:1')).toBeNull();
    const path = pathFlow();
    expect(rows(path, path.flow, []).every((r) => r.icon === null)).toBe(true);
    expect(iconOf(path, 'cm:101')?.title).toBe('page');
  });

  it('nests activities under sections and words their rules', () => {
    const loaded = courseFlow();
    const store = new FlowStore(loaded.flow);
    store.dispatch({ type: 'connect', from: 'section:1', to: 'section:2' });
    store.dispatch({ type: 'inorder', key: 'section:1', on: true });
    const list = rows(loaded, store.flow, validate(store.flow, loaded));
    expect(list.map((r) => [r.key, r.depth])).toEqual([['section:1', 0], ['cm:11', 1], ['cm:12', 1], ['section:2', 0], ['cm:21', 1], ['cm:22', 1]]);
    expect(list[3]).toMatchObject({ status: 'locked', words: 'After “Welcome”' });
    expect(list[0]).toMatchObject({ status: 'locked', words: 'Activities in order' });
    expect(list[4]?.note).toBe('No completion conditions');
    expect(list[1]).toMatchObject({ status: 'open', words: 'Open' });
  });

  it('shows an issue in place of the words', () => {
    const loaded = courseFlow();
    const store = new FlowStore(loaded.flow);
    store.dispatch({ type: 'connect', from: 'cm:21', to: 'cm:22' });
    expect(rows(loaded, store.flow, validate(store.flow, loaded))[5]).toMatchObject({ status: 'issue', words: '“Notes” has no completion conditions' });
  });

  it('shows a conflict, and an activity without completion conditions', () => {
    const loaded = courseFlow();
    const list = rows(loaded, loaded.flow, [], new Set(['cm:22']));
    expect(list[5]).toMatchObject({ status: 'conflict', words: 'Changed in Moodle since you opened the editor' });
    expect(list[4]?.note).toBe('No completion conditions');
  });

  it('maps conflicting writes to step keys', () => {
    const write = { label: '', now: '', after: '', refused: '', lose: 0, gain: 0, sampled: false, keep: false, courseid: 2 };
    expect([...conflictKeys([
      { ...write, kind: 'availability_cm', targetid: 22, conflict: true },
      { ...write, kind: 'availability_section', targetid: 1, conflict: false },
      { ...write, kind: 'course_field', targetid: 2, conflict: true },
    ], 'path')]).toEqual(['course:2']);
    expect([...conflictKeys([{ ...write, kind: 'availability_cm', targetid: 22, conflict: true }], 'course')]).toEqual(['cm:22']);
  });

  it('lists path courses with their health', () => {
    const loaded = pathFlow();
    loaded.courses = [course(1, 'Basics'), course(2, 'Tools', 3, [0, 1, 2]), course(3, 'Team', 3, [], true)];
    const store = new FlowStore(loaded.flow);
    store.dispatch({ type: 'connect', from: 'course:1', to: 'course:2' });
    const list = rows(loaded, store.flow, []);
    expect(list.map((r) => r.words)).toEqual(['Any time', 'After “Basics”', 'Any time']);
    expect(list[1]?.note).toBe('3 activities, none has completion conditions yet');
    expect(health(loaded.courses[0])).toBe('3 of 3 activities have completion conditions');
    expect(health(loaded.courses[2])).toBe('Course completion is set · 3 of 3 activities have completion conditions');
    expect(health({ ...course(4, 'Off'), health: { ...course(4, 'Off').health, enabled: false } })).toBe('Completion tracking is off in this course');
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
});
