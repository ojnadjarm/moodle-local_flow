import { describe, expect, it } from 'vitest';
import { applyCommand } from '../src/model/commands';
import { CARD, positions, tidy } from '../src/model/layout';
import { courseFlow, pathFlow } from './fixtures';

const colx = CARD.width + CARD.gapx;
const rowy = CARD.height + CARD.gapy;

describe('layout', () => {
  it('puts each section in a column with its activities below', () => {
    const { flow, targets } = courseFlow();
    const pos = tidy(flow, targets);
    expect(pos['section:1']).toEqual({ x: 0, y: 0 });
    expect(pos['cm:12']).toEqual({ x: 0, y: 2 * rowy });
    expect(pos['section:2']).toEqual({ x: colx, y: 0 });
    expect(pos['cm:22']).toEqual({ x: colx, y: 2 * rowy });
  });

  it('lays a linear path from left to right', () => {
    let { flow } = pathFlow();
    flow = applyCommand(flow, { type: 'connect', from: 'course:1', to: 'course:2' });
    flow = applyCommand(flow, { type: 'connect', from: 'course:2', to: 'course:3' });
    const pos = tidy(flow);
    expect(pos['course:1']!.x).toBeLessThan(pos['course:2']!.x);
    expect(pos['course:2']!.x).toBeLessThan(pos['course:3']!.x);
  });

  it('keeps places the user set', () => {
    const { flow, targets } = courseFlow();
    const moved = applyCommand(flow, { type: 'move', positions: { 'cm:11': { x: 500, y: 40 } } });
    const pos = positions(moved, targets);
    expect(pos['cm:11']).toEqual({ x: 500, y: 40 });
    expect(pos['section:2']).toEqual({ x: colx, y: 0 });
  });
});
