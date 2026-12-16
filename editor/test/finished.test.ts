import { describe, expect, it } from 'vitest';
import { defaultRule, finishedRule, pickable } from '../src/model/finished';
import { validate } from '../src/model/validate';
import { course, pathFlow, step } from './fixtures';

describe('finished when', () => {
  it('offers only activities with completion conditions; the others stay greyed with a link to their settings', () => {
    const c = course(1, 'Basics', 3, [1]);
    expect(pickable(c).map((a) => a.id)).toEqual([100, 102]);
    expect(c.activities[1]).toMatchObject({ tracked: false, conditions: [], url: 'https://moodle.test/course/modedit.php?update=101' });
  });

  it('defaults to course completion when Moodle has criteria or nothing to pick, else every activity with conditions', () => {
    expect(defaultRule(course(1, 'Basics', 3, [], true))).toEqual({ type: 'course', cmids: [] });
    expect(defaultRule(course(1, 'Basics', 3, [0]))).toEqual({ type: 'activities', cmids: [101, 102] });
    expect(defaultRule(course(1, 'Basics', 2, [0, 1]))).toEqual({ type: 'course', cmids: [] });
  });

  it('keeps a stored pick, dropping activities that lost their conditions', () => {
    const c = course(1, 'Basics', 3, [2]);
    const s = step('course', 1, 0, { settings: { finished: { type: 'activities', cmids: [100, 102] } } });
    expect(finishedRule(s, c)).toEqual({ type: 'activities', cmids: [100] });
    expect(finishedRule(step('course', 1, 0, { settings: { finished: { type: 'course' } } }), c)).toEqual({ type: 'course', cmids: [] });
  });

  it('flags a course nothing can finish: no criteria for course completion, or no pick', () => {
    const loaded = pathFlow();
    loaded.flow.steps[0]!.settings = { finished: { type: 'course' } };
    loaded.flow.steps[1]!.settings = { finished: { type: 'activities', cmids: [] } };
    expect(validate(loaded.flow, loaded).map((i) => [i.key, i.rule])).toEqual([
      ['course:1', 'nothingcounts'], ['course:2', 'nothingcounts'],
    ]);
  });
});
