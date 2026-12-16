import { applyCommand } from './commands';
import type { CourseInfo, Flow, Loaded } from './types';

export type Shape = 'linear' | 'any' | 'blank';
export type FinishedRule = 'all' | 'these' | 'keep';
export const SCREENS = ['shape', 'courses', 'finished', 'who'] as const;
export type Screen = (typeof SCREENS)[number];

export interface WizardState {
  name: string;
  shape: Shape;
  courses: CourseInfo[];
  rule: FinishedRule;
  picks: Record<number, number[]>;
  cohortid: number;
  dates: Record<number, { starts?: number; ends?: number }>;
}

/** Activities picked by default: those learners can mark done, or all when none can (Review then adds the fix). */
export const defaultPick = (course: CourseInfo): number[] => {
  const markable = course.activities.filter((a) => a.tracked).map((a) => a.id);
  return markable.length ? markable : course.activities.map((a) => a.id);
};

/** Defaults: one after another, "these activities", and the only group of people when there is just one. */
export const startWizard = (loaded: Loaded): WizardState => ({
  name: '', shape: 'linear', courses: [], rule: 'these', picks: {}, dates: {},
  cohortid: loaded.cohorts?.length === 1 ? (loaded.cohorts[0]?.id ?? 0) : 0,
});

/** Adds a course at the end with its default activities. */
export const addCourse = (state: WizardState, course: CourseInfo): WizardState =>
  state.courses.some((c) => c.id === course.id) ? state
    : { ...state, courses: [...state.courses, course], picks: { ...state.picks, [course.id]: defaultPick(course) } };

/** Moves a course to a new place in the order. */
export const moveCourse = (state: WizardState, id: number, to: number): WizardState => {
  const courses = state.courses.filter((c) => c.id !== id);
  const course = state.courses.find((c) => c.id === id);
  if (!course) return state;
  courses.splice(Math.max(0, Math.min(to, courses.length)), 0, course);
  return { ...state, courses };
};

/** What keeps a screen from going on, as language string keys with their value. */
export const blockers = (state: WizardState, screen: Screen): [string, string][] => {
  switch (screen) {
    case 'shape':
      return state.name.trim() ? [] : [['ui:wz:needname', '']];
    case 'courses':
      return state.courses.length ? [] : [['ui:wz:needcourse', '']];
    case 'finished':
      return state.rule !== 'these' ? []
        : state.courses.filter((c) => !c.health.locked && !(state.picks[c.id] ?? []).length).map((c): [string, string] => ['ui:issue:nothingcounts', c.name]);
    case 'who': {
      const out: [string, string][] = state.cohortid ? [] : [['ui:nocohort', '']];
      for (const c of state.courses) {
        const d = state.dates[c.id];
        if (d?.starts && d.ends && d.ends <= d.starts) out.push(['ui:wz:dates', c.name]);
      }
      return out;
    }
  }
};

/** The path the wizard describes, built with the editor's own commands. */
export const wizardFlow = (base: Flow, state: WizardState): Flow => {
  const settings: Record<string, unknown> = { ...base.settings, shape: state.shape };
  if (state.rule === 'these') delete settings['finished'];
  else settings['finished'] = { type: state.rule };
  let flow: Flow = { ...base, name: state.name.trim(), cohortid: state.cohortid, mode: 'guided', settings, steps: [] };
  state.courses.forEach((course, i) => {
    const key = `course:${course.id}`;
    const finished = state.rule === 'these' && !course.health.locked ? { finished: { type: 'these', cmids: state.picks[course.id] ?? [] } } : {};
    flow = applyCommand(flow, { type: 'add', step: { kind: 'course', instanceid: course.id, gates: [], label: '', x: null, y: null,
      settings: finished, hash: '', needsupdate: false, sortorder: i } });
    const previous = state.courses[i - 1];
    if (state.shape === 'linear' && previous) flow = applyCommand(flow, { type: 'connect', from: `course:${previous.id}`, to: key });
    const dates = state.dates[course.id] ?? {};
    if (dates.starts) flow = applyCommand(flow, { type: 'date', key, date: 'starts', time: dates.starts });
    if (dates.ends) flow = applyCommand(flow, { type: 'date', key, date: 'ends', time: dates.ends });
  });
  return flow;
};
