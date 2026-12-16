import { describe, expect, it } from 'vitest';
import { gatesOf, stepOf } from '../src/model/graph';
import { QUICK_STARTS, quickStart } from '../src/model/quickstarts';
import { validate } from '../src/model/validate';
import { courseFlow, target } from './fixtures';

const WEEK = 7 * 86400;

describe('course quick starts', () => {
  const loaded = courseFlow();
  loaded.targets = [target('section', 9, 'General', 0), ...(loaded.targets ?? [])];
  loaded.targets[0]!.number = 0;
  loaded.flow.steps = [{ ...loaded.flow.steps[0]!, kind: 'section', instanceid: 9 }, ...loaded.flow.steps];

  it('offers four starts', () => {
    expect(QUICK_STARTS).toEqual(['sections', 'everything', 'weekly', 'blank']);
  });

  it('chains sections after the first, leaving the general section open', () => {
    const flow = quickStart('sections', loaded);
    expect(flow.mode).toBe('guided');
    expect(gatesOf(stepOf(flow, 'section:9')!, 'after')).toEqual([]);
    expect(gatesOf(stepOf(flow, 'section:1')!, 'after')).toEqual([]);
    expect(gatesOf(stepOf(flow, 'section:2')!, 'after')[0]?.sources).toEqual([{ kind: 'section', id: 1 }]);
    expect(validate(flow, loaded)).toEqual([]);
  });

  it('puts every activity in order too', () => {
    const flow = quickStart('everything', loaded);
    expect(gatesOf(stepOf(flow, 'section:2')!, 'after')).toHaveLength(1);
    expect(gatesOf(stepOf(flow, 'section:1')!, 'inorder')).toHaveLength(1);
    expect(gatesOf(stepOf(flow, 'section:2')!, 'inorder')).toHaveLength(1);
    expect(gatesOf(stepOf(flow, 'section:9')!, 'inorder')).toEqual([]);
  });

  it('opens one section per week from the course start', () => {
    const flow = quickStart('weekly', loaded);
    expect(gatesOf(stepOf(flow, 'section:1')!, 'opens')[0]?.time).toBe(loaded.coursestart);
    expect(gatesOf(stepOf(flow, 'section:2')!, 'opens')[0]?.time).toBe((loaded.coursestart ?? 0) + WEEK);
    expect(gatesOf(stepOf(flow, 'section:9')!, 'opens')).toEqual([]);
  });

  it('starts blank as guided with nothing set', () => {
    const flow = quickStart('blank', loaded);
    expect(flow.mode).toBe('guided');
    expect(flow.steps.every((s) => s.gates.length === 0)).toBe(true);
  });
});
