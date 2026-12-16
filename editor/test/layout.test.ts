import { describe, expect, it } from 'vitest';
import { applyCommand } from '../src/model/commands';
import { CARD, positions, startZoom, tidy } from '../src/model/layout';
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

describe('the map opens at a readable zoom', () => {
  const card = (x: number) => ({ x, width: 180 });

  it('keeps 0.75 when no card crosses the right edge', () => {
    expect(startZoom([card(0), card(216), card(432), card(864)], 669)).toBe(0.75);
  });

  it('zooms out a little rather than cut a card at the right edge', () => {
    const zoom = startZoom([card(0), card(216), card(432), card(700)], 669);
    expect(zoom).toBeCloseTo(621 / 880);
    expect(zoom).toBeGreaterThanOrEqual(0.6);
  });

  it('never goes below 0.6 to do so', () => {
    expect(startZoom([card(0), { x: 800, width: 400 }], 669)).toBe(0.75);
  });
});
