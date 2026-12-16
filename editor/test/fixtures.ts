import type { CourseInfo, Flow, Loaded, ModIcon, Step, Target } from '../src/model/types';

export const icon = (modname: string, purpose = 'content'): ModIcon => ({
  url: `https://moodle.test/theme/image.php/boost/${modname}/1/monologo?filtericon=1`, purpose, iconclass: 'activityicon icon',
  branded: false, title: modname,
});

export const step = (kind: Step['kind'], instanceid: number, sortorder = 0, extra: Partial<Step> = {}): Step => ({
  kind, instanceid, gates: [], label: '', x: null, y: null, settings: {}, hash: '', needsupdate: false, sortorder, ...extra,
});

export const target = (kind: Target['kind'], id: number, name: string, sectionid: number, tracked = true): Target => ({
  key: `${kind}:${id}`, kind, id, name, sectionid, number: sectionid, modname: kind === 'cm' ? 'page' : '',
  icon: kind === 'cm' ? icon('page') : null, visible: true, tracked, graded: false, hash: '',
  url: kind === 'cm' ? `https://moodle.test/course/modedit.php?update=${id}` : undefined,
});

/** A course with two sections: Welcome (two tracked pages) and Practice (an untracked page and a quiz). */
export const courseFlow = (): Loaded => {
  const targets = [
    target('section', 1, 'Welcome', 1), target('cm', 11, 'Read me', 1), target('cm', 12, 'Meet the team', 1),
    target('section', 2, 'Practice', 2), target('cm', 21, 'Notes', 2, false), target('cm', 22, 'Quiz', 2),
  ];
  const flow: Flow = {
    id: 0, scope: 'course', contextid: 5, courseid: 7, name: 'Course flow', mode: 'free', accesspolicy: 'open', cohortid: 0,
    settings: {}, needsupdate: false, suggested: [],
    steps: targets.map((t, i) => step(t.kind, t.id, i)),
  };
  return { flow, targets, groups: [{ id: 1, name: 'Blue' }], groupings: [], coursestart: 1767225600, history: [], canundo: false, readonly: false };
};

/** A course whose activities all have "Mark as done", unless untracked names some of them by index. */
export const course = (id: number, name: string, activities = 3, untracked: number[] = [], criteria = false): CourseInfo => ({
  id, name, startdate: 0, enddate: 0,
  health: { siteenabled: true, enabled: true, activities, markable: activities - untracked.length, criteria,
    url: `https://moodle.test/course/completion.php?id=${id}` },
  activities: Array.from({ length: activities }, (_, i) => ({ id: id * 100 + i, name: `${name} ${i + 1}`, modname: 'page', icon: icon('page'),
    tracked: !untracked.includes(i), conditions: untracked.includes(i) ? [] : ['Mark as done'],
    url: `https://moodle.test/course/modedit.php?update=${id * 100 + i}` })),
});

/** A path of three courses, no gates yet. */
export const pathFlow = (): Loaded => {
  const courses = [course(1, 'Basics'), course(2, 'Tools'), course(3, 'Team')];
  const flow: Flow = {
    id: 9, scope: 'path', contextid: 1, courseid: 0, name: 'Onboarding', mode: 'guided', accesspolicy: 'open', cohortid: 0,
    settings: {}, needsupdate: false, suggested: [],
    steps: courses.map((c, i) => step('course', c.id, i)),
  };
  return { flow, courses, cohorts: [{ id: 4, name: 'Starters' }], history: [], canundo: false, readonly: false };
};
