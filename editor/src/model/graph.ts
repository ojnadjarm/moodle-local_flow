import type { Edge, Flow, Gate, Step } from './types';
import { stepKey } from './types';

/** Key of a gate source as a step key. */
export const sourceKey = (s: { kind: string; id: number }): string => `${s.kind}:${s.id}`;

/** Edges: one per source of every after gate, then the suggested ones. */
export const edgesOf = (flow: Flow): Edge[] => {
  const edges: Edge[] = [];
  for (const step of flow.steps) {
    step.gates.forEach((gate, i) => {
      if (gate.type !== 'after') return;
      for (const source of gate.sources ?? []) {
        edges.push({ from: sourceKey(source), to: stepKey(step), kind: 'after', mode: gate.mode ?? 'done', anygroup: i });
      }
    });
  }
  return [...edges, ...flow.suggested];
};

/** Step keys on a cycle of after edges; empty when there is none. */
export const cycleKeys = (flow: Flow): string[] => {
  const next = new Map<string, string[]>();
  for (const e of edgesOf(flow)) {
    if (e.kind !== 'after') continue;
    next.set(e.from, [...(next.get(e.from) ?? []), e.to]);
  }
  const state = new Map<string, 1 | 2>();
  const stack: string[] = [];
  const visit = (key: string): string[] => {
    state.set(key, 1);
    stack.push(key);
    for (const to of next.get(key) ?? []) {
      if (state.get(to) === 1) return stack.slice(stack.indexOf(to));
      if (!state.has(to)) {
        const found = visit(to);
        if (found.length) return found;
      }
    }
    stack.pop();
    state.set(key, 2);
    return [];
  };
  for (const key of next.keys()) {
    if (!state.has(key)) {
      const found = visit(key);
      if (found.length) return found;
    }
  }
  return [];
};

/** A step by key. */
export const stepOf = (flow: Flow, key: string): Step | undefined => flow.steps.find((s) => stepKey(s) === key);

/** Gates of one type. */
export const gatesOf = (step: Step, type: Gate['type']): Gate[] => step.gates.filter((g) => g.type === type);
