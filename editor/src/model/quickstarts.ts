import { applyCommand } from './commands';
import type { Flow, Loaded } from './types';

export const QUICK_STARTS = ['sections', 'everything', 'weekly', 'blank'] as const;
export type QuickStart = (typeof QUICK_STARTS)[number];

const WEEK = 7 * 86400;

/** A guided course flow filled from one quick start; the general section always stays open. */
export const quickStart = (start: QuickStart, loaded: Loaded): Flow => {
  let flow: Flow = { ...loaded.flow, mode: 'guided' };
  const keys = new Set(flow.steps.map((s) => `${s.kind}:${s.instanceid}`));
  const sections = (loaded.targets ?? []).filter((t) => t.kind === 'section' && t.number > 0 && keys.has(t.key));
  sections.forEach((section, i) => {
    const previous = sections[i - 1];
    if ((start === 'sections' || start === 'everything') && previous) {
      flow = applyCommand(flow, { type: 'connect', from: previous.key, to: section.key });
    }
    if (start === 'everything') flow = applyCommand(flow, { type: 'inorder', key: section.key, on: true });
    if (start === 'weekly') flow = applyCommand(flow, { type: 'date', key: section.key, date: 'opens', time: (loaded.coursestart ?? 0) + i * WEEK });
  });
  return flow;
};
