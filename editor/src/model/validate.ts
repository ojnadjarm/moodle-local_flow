import type { CourseInfo, Flow, Target } from './types';
import { stepKey } from './types';
import { cycleKeys, gatesOf, sourceKey } from './graph';

export type Rule = 'cycle' | 'dates' | 'nottracked' | 'nothingcounts';

export interface Issue {
  key: string;
  rule: Rule;
  /** Name of the source or activity the issue is about, when there is one. */
  about?: string;
}

export interface Facts {
  targets?: Target[];
  courses?: CourseInfo[];
}

/** Problems that block Review: a loop, an end before its start, a step that waits on what cannot be marked done. */
export const validate = (flow: Flow, facts: Facts = {}): Issue[] => {
  const issues: Issue[] = cycleKeys(flow).map((key) => ({ key, rule: 'cycle' as const }));
  const targets = new Map((facts.targets ?? []).map((t) => [t.key, t]));
  for (const step of flow.steps) {
    const key = stepKey(step);
    const [open, close] = flow.scope === 'path' ? ['starts', 'ends'] as const : ['opens', 'closes'] as const;
    const from = gatesOf(step, open)[0]?.time;
    const to = gatesOf(step, close)[0]?.time;
    if (from !== undefined && to !== undefined && to <= from) issues.push({ key, rule: 'dates' });
    if (flow.scope === 'course') {
      for (const gate of gatesOf(step, 'after')) {
        for (const source of gate.sources ?? []) {
          const target = targets.get(sourceKey(source));
          if (!target) continue;
          const tracked = target.kind === 'section'
            ? (facts.targets ?? []).some((t) => t.kind === 'cm' && t.sectionid === target.id && t.tracked)
            : target.tracked || gate.mode === 'score';
          if (!tracked) issues.push({ key, rule: 'nottracked', about: target.name });
        }
      }
    } else {
      const course = facts.courses?.find((c) => c.id === step.instanceid);
      const rule = (step.settings['finished'] ?? flow.settings['finished'] ?? { type: 'all' }) as { type?: string; cmids?: number[] };
      const counted = rule.type === 'these' ? (rule.cmids ?? []).length : course?.health.activities ?? 1;
      if (rule.type !== 'keep' && counted === 0) issues.push({ key, rule: 'nothingcounts', about: course?.name ?? '' });
    }
  }
  return issues;
};
