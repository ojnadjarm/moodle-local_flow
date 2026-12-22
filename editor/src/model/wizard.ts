import { applyCommand } from './commands';
import { defaultRule, unfinishable, type FinishedRule } from './finished';
import type { CourseInfo, Flow, Loaded, Person } from './types';
import { hasWho } from './who';

export type Shape = 'linear' | 'any' | 'blank';
export type Policy = 'open' | 'hidden' | 'enrol';
export const POLICIES: Policy[] = ['open', 'hidden', 'enrol'];
export const SCREENS = ['shape', 'courses', 'finished', 'who'] as const;
export type Screen = (typeof SCREENS)[number];

export interface WizardState {
  name: string;
  shape: Shape;
  courses: CourseInfo[];
  rules: Record<number, FinishedRule>;
  cohortid: number;
  /** People picked by hand, null when an existing group takes the path. */
  people: Person[] | null;
  policy: Policy;
  dates: Record<number, { starts?: number; ends?: number }>;
}

/** Defaults: one after another, hidden until the previous course is finished, people picked by hand when the user may,
 * else the only cohort when there is one. */
export const startWizard = (loaded: Loaded): WizardState => {
  const people = Array.isArray(loaded.flow.people) ? loaded.flow.people : null;
  return { name: '', shape: 'linear', courses: [], rules: {}, dates: {}, policy: 'hidden', people,
    cohortid: people ? (loaded.who?.own ?? 0) : loaded.cohorts?.length === 1 ? (loaded.cohorts[0]?.id ?? 0) : 0 };
};

/** Adds a course at the end with its default rule. */
export const addCourse = (state: WizardState, course: CourseInfo): WizardState =>
  state.courses.some((c) => c.id === course.id) ? state
    : { ...state, courses: [...state.courses, course], rules: { ...state.rules, [course.id]: defaultRule(course) } };

/** Takes in courses read again from Moodle; one that nothing could finish before gets its default rule. */
export const refreshCourses = (state: WizardState, read: CourseInfo[]): WizardState => {
  const rules = { ...state.rules };
  const courses = state.courses.map((old) => {
    const course = read.find((c) => c.id === old.id) ?? old;
    if (unfinishable(rules[old.id] ?? defaultRule(old), old)) rules[old.id] = defaultRule(course);
    return course;
  });
  return { ...state, courses, rules };
};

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
      return state.courses.filter((c) => unfinishable(state.rules[c.id] ?? defaultRule(c), c))
        .map((c): [string, string] => ['ui:issue:nothingcounts', c.name]);
    case 'who': {
      const out: [string, string][] = hasWho(state) ? [] : [[state.people ? 'ui:who:needpeople' : 'ui:nocohort', '']];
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
  delete settings['finished'];
  let flow: Flow = { ...base, name: state.name.trim(), cohortid: state.cohortid, people: state.people, mode: 'guided', settings,
    steps: [], accesspolicy: state.policy };
  state.courses.forEach((course, i) => {
    const key = `course:${course.id}`;
    const finished = { ...(state.rules[course.id] ?? defaultRule(course)) };
    flow = applyCommand(flow, { type: 'add', step: { kind: 'course', instanceid: course.id, gates: [], label: '', x: null, y: null,
      settings: { finished }, hash: '', needsupdate: false, sortorder: i } });
    const previous = state.courses[i - 1];
    if (state.shape === 'linear' && previous) flow = applyCommand(flow, { type: 'connect', from: `course:${previous.id}`, to: key });
    const dates = state.dates[course.id] ?? {};
    if (dates.starts) flow = applyCommand(flow, { type: 'date', key, date: 'starts', time: dates.starts });
    if (dates.ends) flow = applyCommand(flow, { type: 'date', key, date: 'ends', time: dates.ends });
  });
  return flow;
};
