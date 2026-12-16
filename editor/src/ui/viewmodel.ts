import type { CourseInfo, Flow, Gate, Loaded, ModIcon, PlannedWrite, Step, Target } from '../model/types';
import { stepKey } from '../model/types';
import { gatesOf, sourceKey } from '../model/graph';
import type { Issue } from '../model/validate';
import { defaultPick } from '../model/wizard';
import { t } from '../strings';

export { defaultPick };

export type Status = 'open' | 'opens' | 'locked' | 'custom' | 'broken' | 'needsupdate' | 'conflict' | 'issue' | 'hidden';

export interface Row {
  key: string;
  depth: number;
  name: string;
  kind: Step['kind'];
  modname: string;
  icon: ModIcon | null;
  status: Status;
  words: string;
  note: string;
}

/** What a canvas card shows and calls back. */
export interface CardData {
  row: Row;
  selected: boolean;
  linking: boolean;
  readonly: boolean;
  onselect: (key: string) => void;
  onkey: (e: KeyboardEvent, key: string) => void;
  [k: string]: unknown;
}

/** A readable date in the user's locale, tabular. */
export const day = (time: number): string =>
  new Date(time * 1000).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });

/** Display name of any step key. */
export const nameOf = (loaded: Loaded, key: string): string => {
  const [kind, id] = key.split(':');
  if (kind === 'course') return loaded.courses?.find((c) => c.id === Number(id))?.name ?? key;
  if (kind === 'previous') return t('ui:previous');
  return loaded.targets?.find((x) => x.key === key)?.name ?? t('ui:missing');
};

/** Module icon of an activity key (cm:ID) in the course or in any path course, null for anything else. */
export const iconOf = (loaded: Loaded, key: string): ModIcon | null => {
  const [kind, id] = key.split(':');
  if (kind !== 'cm') return null;
  return loaded.targets?.find((x) => x.key === key)?.icon
    ?? loaded.courses?.flatMap((c) => c.activities).find((a) => a.id === Number(id))?.icon ?? null;
};

/** One plain-words line and a status for a step's rules. */
export const describe = (loaded: Loaded, step: Step, issues: Issue[], conflicts: Set<string> = new Set()): { status: Status; words: string } => {
  const key = stepKey(step);
  const issue = issues.find((i) => i.key === key);
  if (issue) return { status: 'issue', words: t(`ui:issue:${issue.rule}`, issue.about ?? '') };
  if (conflicts.has(key)) return { status: 'conflict', words: t('ui:conflict') };
  if (step.needsupdate) return { status: 'needsupdate', words: t('ui:needsupdate') };
  if (step.gates.some((g) => g.type === 'broken')) return { status: 'broken', words: t('ui:broken') };
  const after = gatesOf(step, 'after');
  const words: string[] = [];
  for (const gate of after) {
    const names = (gate.sources ?? []).map((s) => `“${nameOf(loaded, sourceKey(s))}”`);
    words.push(t('ui:after', names.length > 1 ? t('ui:anyof', names.join(', ')) : names[0] ?? ''));
  }
  for (const type of ['opens', 'starts'] as const) {
    const time = gatesOf(step, type)[0]?.time;
    if (time) words.push(t(`ui:${type}on`, day(time)));
  }
  const onlyfor = gatesOf(step, 'onlyfor')[0];
  if (onlyfor) words.push(t('ui:onlyfor', groupName(loaded, onlyfor)));
  if (gatesOf(step, 'inorder').length) words.push(t('ui:inorder'));
  const custom = step.gates.some((g) => g.type === 'custom');
  if (custom) words.push(t('ui:custom'));
  if (!words.length) return { status: 'open', words: t(step.kind === 'course' ? 'ui:anytime' : 'ui:open') };
  const status: Status = after.length ? 'locked' : custom && words.length === 1 ? 'custom'
    : gatesOf(step, 'opens').length || gatesOf(step, 'starts').length ? 'opens' : 'locked';
  return { status, words: words.join(' · ') };
};

/** Group or grouping name of an "only for" gate. */
export const groupName = (loaded: Loaded, gate: Gate): string => {
  const list = gate.target === 'grouping' ? loaded.groupings : loaded.groups;
  return `“${list?.find((g) => g.id === gate.targetid)?.name ?? '?'}”`;
};

/** A course's health in one line, e.g. "12 activities, none can be marked done: we will fix that". */
export const health = (course: CourseInfo | undefined): string => {
  if (!course) return '';
  const h = course.health;
  if (h.locked) return t('ui:health:locked');
  if (h.custom) return t('ui:health:custom');
  if (!h.activities) return t('ui:health:empty');
  if (!h.markable) return t('ui:health:fix', h.activities);
  return t('ui:health:ok', { all: h.activities, markable: h.markable });
};

/** Rows of the step list: sections with their activities indented, or courses in path order. */
export const rows = (loaded: Loaded, flow: Flow, issues: Issue[], conflicts: Set<string> = new Set()): Row[] => {
  const steps = new Map(flow.steps.map((s) => [stepKey(s), s]));
  if (flow.scope === 'path') {
    return flow.steps.map((s) => {
      const key = stepKey(s);
      const course = loaded.courses?.find((c) => c.id === s.instanceid);
      return { key, depth: 0, name: course?.name ?? key, kind: 'course', modname: '', icon: null, ...describe(loaded, s, issues, conflicts), note: health(course) };
    });
  }
  return (loaded.targets ?? []).flatMap((target: Target): Row[] => {
    const step = steps.get(target.key);
    if (!step) return [];
    const hidden = !target.visible;
    const d = describe(loaded, step, issues, conflicts);
    return [{ key: target.key, depth: target.kind === 'cm' ? 1 : 0, name: target.name, kind: target.kind, modname: target.modname, icon: target.icon,
      status: hidden && d.status === 'open' ? 'hidden' : d.status, words: hidden && d.status === 'open' ? t('ui:hidden') : d.words,
      note: target.kind !== 'cm' || target.tracked ? '' : t(step.settings['track'] === true ? 'ui:willtrack' : 'ui:nottracked') }];
  });
};

/** Steps that can be picked as "After" sources for a step: every other step, sections and courses first. */
export const sourceChoices = (loaded: Loaded, flow: Flow, key: string): { key: string; name: string }[] =>
  flow.steps.map((s) => stepKey(s)).filter((k) => k !== key).map((k) => ({ key: k, name: nameOf(loaded, k) }));

/** Date input value for a time, in local days. */
export const toDateInput = (time: number | undefined): string => {
  if (!time) return '';
  const d = new Date(time * 1000);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

/** Time of a date input value at local midnight, null when empty. */
export const fromDateInput = (value: string): number | null | undefined => {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
  if (!m) return value === '' ? null : undefined;
  // Browsers report each typed year digit as a full date (0002, 0020...): wait for a real year.
  if (Number(m[1]) < 1970) return undefined;
  return Math.floor(new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])).getTime() / 1000);
};


/** The "Finished when" rule of a course step: its own, the path's, or "These activities" with the default pick. */
export const finishedRule = (flow: Flow, step: Step, course?: CourseInfo): { type: 'all' | 'these' | 'keep'; cmids: number[] } => {
  const fallback = course ? { type: 'these', cmids: defaultPick(course) } : { type: 'all' };
  const rule = (step.settings['finished'] ?? flow.settings['finished'] ?? fallback) as { type?: string; cmids?: number[] };
  const type = rule.type === 'these' || rule.type === 'keep' ? rule.type : 'all';
  return { type, cmids: rule.cmids ?? [] };
};

/** Step keys whose Moodle side changed since the editor loaded, from a preview. */
export const conflictKeys = (writes: PlannedWrite[], scope: Flow['scope']): Set<string> => new Set(writes.filter((w) => w.conflict).map((w) => {
  if (scope === 'path') return `course:${w.courseid}`;
  return `${w.kind === 'availability_section' ? 'section' : 'cm'}:${w.targetid}`;
}));
