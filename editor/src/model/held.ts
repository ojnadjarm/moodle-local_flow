import type { Flow, Source, Target } from './types';
import { stepKey } from './types';
import { gatesOf, sourceKey } from './graph';

/** What is hidden from learners and the steps that wait for it, as names; a hidden section stands for its activities. */
export const heldBack = (flow: Flow, targets: Target[]): { hidden: string; waiting: string[] }[] => {
  const byKey = new Map(targets.map((x) => [x.key, x]));
  const tracked = targets.filter((x) => x.kind === 'cm' && x.tracked);
  const held = new Map<Target, Set<string>>();
  const sourcesOf = (source: Source, key: string): Target[] => {
    if (source.kind === 'section') return tracked.filter((x) => x.sectionid === source.id);
    if (source.kind === 'previous') {
      const at = targets.findIndex((x) => x.key === key);
      return tracked.filter((x) => targets.indexOf(x) < at).slice(-1);
    }
    return targets.filter((x) => x.key === sourceKey(source));
  };
  const hold = (hidden: Target[], key: string): void => {
    const waiting = byKey.get(key);
    if (!waiting?.visible) return;
    for (const activity of hidden) {
      const section = byKey.get(`section:${activity.sectionid}`);
      const cause = section && !section.visible ? section : activity;
      held.set(cause, (held.get(cause) ?? new Set()).add(waiting.name));
    }
  };
  for (const step of flow.steps) {
    const key = stepKey(step);
    for (const gate of gatesOf(step, 'after')) {
      const hidden = (gate.sources ?? []).map((s) => sourcesOf(s, key).filter((x) => !x.visible));
      if (hidden.every((h) => h.length > 0)) hold(hidden.flat(), key);
    }
    if (gatesOf(step, 'inorder').length) {
      const inside = tracked.filter((x) => x.sectionid === step.instanceid);
      inside.slice(1).forEach((x, i) => hold(inside.slice(i, i + 1).filter((before) => !before.visible), x.key));
    }
  }
  return [...held].map(([cause, waiting]) => ({ hidden: cause.name, waiting: [...waiting] }));
};
