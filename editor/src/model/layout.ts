import dagre from '@dagrejs/dagre';
import { edgesOf } from './graph';
import type { Flow, Target } from './types';
import { stepKey } from './types';

export interface Pos { x: number; y: number }

export const CARD = { width: 240, height: 72, gapx: 48, gapy: 24 };

/** Course flows as one column per section with its activities below; paths laid out by dagre along their after edges. */
export const tidy = (flow: Flow, targets: Target[] = []): Record<string, Pos> => {
  const keys = new Set(flow.steps.map(stepKey));
  const out: Record<string, Pos> = {};
  if (flow.scope === 'course') {
    let col = -1;
    let row = 0;
    for (const target of targets) {
      if (!keys.has(target.key)) continue;
      if (target.kind === 'section' || col < 0) { col++; row = 0; } else { row++; }
      out[target.key] = { x: col * (CARD.width + CARD.gapx), y: row * (CARD.height + CARD.gapy) };
    }
    return out;
  }
  const g = new dagre.graphlib.Graph();
  g.setGraph({ rankdir: 'LR', nodesep: CARD.gapy, ranksep: CARD.gapx });
  g.setDefaultEdgeLabel(() => ({}));
  for (const key of keys) g.setNode(key, { width: CARD.width, height: CARD.height });
  for (const e of edgesOf(flow)) if (keys.has(e.from) && keys.has(e.to)) g.setEdge(e.from, e.to);
  dagre.layout(g);
  for (const key of keys) {
    const n = g.node(key);
    out[key] = { x: Math.round(n.x - CARD.width / 2), y: Math.round(n.y - CARD.height / 2) };
  }
  return out;
};

/** Where each step is drawn: its saved place, else its tidy place. */
export const positions = (flow: Flow, targets: Target[] = []): Record<string, Pos> => {
  const auto = tidy(flow, targets);
  return Object.fromEntries(flow.steps.map((s) => {
    const key = stepKey(s);
    return [key, s.x !== null && s.y !== null ? { x: s.x, y: s.y } : (auto[key] ?? { x: 0, y: 0 })];
  }));
};

/** The opening zoom of a wide map: readable, or a little less so no card is cut at the right edge. */
export const startZoom = (cards: { x: number; width: number }[], width: number, readable = 0.75, floor = 0.6): number => {
  const left = Math.min(...cards.map((c) => c.x));
  const edge = left + (width - 48) / readable;
  const cut = cards.filter((c) => c.x < edge && c.x + c.width > edge).map((c) => c.x + c.width);
  if (!cut.length) return readable;
  const zoom = (width - 48) / (Math.max(...cut) - left);
  return zoom >= floor ? zoom : readable;
};
