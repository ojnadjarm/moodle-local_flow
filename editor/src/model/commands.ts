import type { Edge, Flow, Gate, GateMode, Step } from './types';
import { stepKey } from './types';
import { sourceKey } from './graph';

export type DateType = 'opens' | 'closes' | 'starts' | 'ends';

/** Every edit the editor can make; each is undoable. */
export type Command =
  | { type: 'mode'; mode: Flow['mode'] }
  | { type: 'name'; name: string }
  | { type: 'cohort'; cohortid: number }
  | { type: 'settings'; settings: Record<string, unknown> }
  | { type: 'gates'; key: string; gates: Gate[] }
  | { type: 'connect'; from: string; to: string; mode?: GateMode; min?: number }
  | { type: 'disconnect'; from: string; to: string }
  | { type: 'date'; key: string; date: DateType; time: number | null; meaning?: Record<string, unknown> }
  | { type: 'onlyfor'; key: string; target: 'group' | 'grouping'; id: number | null }
  | { type: 'inorder'; key: string; on: boolean }
  | { type: 'show'; key: string; show: boolean }
  | { type: 'move'; positions: Record<string, { x: number; y: number }> }
  | { type: 'reorder'; key: string; index: number }
  | { type: 'add'; step: Step }
  | { type: 'remove'; key: string }
  | { type: 'label'; key: string; label: string }
  | { type: 'stepsettings'; key: string; settings: Record<string, unknown> }
  | { type: 'track'; keys: string[] }
  | { type: 'suggest'; edge: Edge; on: boolean }
  | { type: 'replace'; flow: Flow };

const OWN_ORDER: Gate['type'][] = ['after', 'opens', 'closes', 'starts', 'ends', 'onlyfor', 'inorder'];

const withStep = (flow: Flow, key: string, change: (s: Step) => Step): Flow => ({
  ...flow,
  steps: flow.steps.map((s) => (stepKey(s) === key ? change(s) : s)),
});

const sortGates = (gates: Gate[]): Gate[] => {
  const own = gates.filter((g) => OWN_ORDER.includes(g.type)).sort((a, b) => OWN_ORDER.indexOf(a.type) - OWN_ORDER.indexOf(b.type));
  return [...own, ...gates.filter((g) => !OWN_ORDER.includes(g.type))];
};

const defaultMode = (flow: Flow): GateMode => (flow.scope === 'path' ? 'finished' : 'done');

/** The flow after one command; pure, the input is never changed. */
export const applyCommand = (flow: Flow, cmd: Command): Flow => {
  switch (cmd.type) {
    case 'mode':
      return { ...flow, mode: cmd.mode };
    case 'name':
      return { ...flow, name: cmd.name };
    case 'cohort':
      return { ...flow, cohortid: cmd.cohortid };
    case 'settings':
      return { ...flow, settings: { ...flow.settings, ...cmd.settings } };
    case 'gates':
      return withStep(flow, cmd.key, (s) => ({ ...s, gates: sortGates(cmd.gates) }));
    case 'connect': {
      if (cmd.from === cmd.to) return flow;
      const [kind, id] = cmd.from.split(':');
      return withStep(flow, cmd.to, (s) => {
        if (s.gates.some((g) => g.type === 'after' && g.sources?.some((src) => sourceKey(src) === cmd.from))) return s;
        const gate: Gate = { type: 'after', show: true, sources: [{ kind: kind as 'cm', id: Number(id) }], mode: cmd.mode ?? defaultMode(flow) };
        if (cmd.min !== undefined) gate.min = cmd.min;
        return { ...s, gates: sortGates([...s.gates, gate]) };
      });
    }
    case 'disconnect':
      return withStep(flow, cmd.to, (s) => ({
        ...s,
        gates: s.gates
          .map((g) => (g.type === 'after' ? { ...g, sources: (g.sources ?? []).filter((src) => sourceKey(src) !== cmd.from) } : g))
          .filter((g) => g.type !== 'after' || (g.sources?.length ?? 0) > 0),
      }));
    case 'date':
      return withStep(flow, cmd.key, (s) => {
        const rest = s.gates.filter((g) => g.type !== cmd.date);
        if (cmd.time === null) return { ...s, gates: rest };
        const gate: Gate = { type: cmd.date, show: true, time: cmd.time };
        if (cmd.meaning) gate.meaning = cmd.meaning;
        return { ...s, gates: sortGates([...rest, gate]) };
      });
    case 'onlyfor':
      return withStep(flow, cmd.key, (s) => {
        const rest = s.gates.filter((g) => g.type !== 'onlyfor');
        return cmd.id === null ? { ...s, gates: rest }
          : { ...s, gates: sortGates([...rest, { type: 'onlyfor', show: true, target: cmd.target, targetid: cmd.id }]) };
      });
    case 'inorder':
      return withStep(flow, cmd.key, (s) => {
        const rest = s.gates.filter((g) => g.type !== 'inorder');
        return { ...s, gates: cmd.on ? sortGates([...rest, { type: 'inorder', show: true }]) : rest };
      });
    case 'show':
      return withStep(flow, cmd.key, (s) => ({
        ...s,
        gates: s.gates.map((g) => (OWN_ORDER.includes(g.type) ? { ...g, show: cmd.show } : g)),
      }));
    case 'move':
      return { ...flow, steps: flow.steps.map((s) => {
        const p = cmd.positions[stepKey(s)];
        return p ? { ...s, x: p.x, y: p.y } : s;
      }) };
    case 'reorder': {
      const steps = [...flow.steps];
      const from = steps.findIndex((s) => stepKey(s) === cmd.key);
      if (from < 0) return flow;
      const [moved] = steps.splice(from, 1);
      steps.splice(Math.max(0, Math.min(cmd.index, steps.length)), 0, moved as Step);
      return { ...flow, steps: steps.map((s, i) => ({ ...s, sortorder: i })) };
    }
    case 'add':
      if (flow.steps.some((s) => stepKey(s) === stepKey(cmd.step))) return flow;
      return { ...flow, steps: [...flow.steps, { ...cmd.step, sortorder: flow.steps.length }] };
    case 'remove': {
      const [kind, id] = cmd.key.split(':');
      const steps = flow.steps
        .filter((s) => stepKey(s) !== cmd.key)
        .map((s, i) => ({
          ...s,
          sortorder: i,
          gates: s.gates
            .map((g) => (g.type === 'after' ? { ...g, sources: (g.sources ?? []).filter((src) => !(src.kind === kind && src.id === Number(id))) } : g))
            .filter((g) => g.type !== 'after' || (g.sources?.length ?? 0) > 0),
        }));
      return { ...flow, steps, suggested: flow.suggested.filter((e) => e.from !== cmd.key && e.to !== cmd.key) };
    }
    case 'label':
      return withStep(flow, cmd.key, (s) => ({ ...s, label: cmd.label }));
    case 'track':
      return { ...flow, steps: flow.steps.map((s) => (cmd.keys.includes(stepKey(s)) ? { ...s, settings: { ...s.settings, track: true } } : s)) };
    case 'stepsettings':
      return withStep(flow, cmd.key, (s) => ({ ...s, settings: { ...s.settings, ...cmd.settings } }));
    case 'suggest': {
      const others = flow.suggested.filter((e) => !(e.from === cmd.edge.from && e.to === cmd.edge.to));
      return { ...flow, suggested: cmd.on ? [...others, cmd.edge] : others };
    }
    case 'replace':
      return cmd.flow;
  }
};
