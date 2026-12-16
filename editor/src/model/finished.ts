import type { Activity, CourseInfo, Step } from './types';

/** What finishes a course on a path, as Moodle decides it: the course's criteria, or picked activities. */
export interface FinishedRule {
  type: 'course' | 'activities';
  cmids: number[];
}

/** Activities that can be picked: those with completion conditions in Moodle. */
export const pickable = (course: CourseInfo): Activity[] => course.activities.filter((a) => a.tracked);

/** Every activity with completion conditions when the course has no criteria, else course completion. */
export const defaultRule = (course: CourseInfo): FinishedRule => {
  const cmids = pickable(course).map((a) => a.id);
  return course.health.criteria || !cmids.length ? { type: 'course', cmids: [] } : { type: 'activities', cmids };
};

/** A step's rule: the stored one with picks Moodle can track, or the default. */
export const finishedRule = (step: Step, course?: CourseInfo): FinishedRule => {
  const stored = step.settings['finished'] as { type?: string; cmids?: number[] } | undefined;
  if (stored?.type === 'course') return { type: 'course', cmids: [] };
  if (!course) return { type: stored?.type === 'activities' ? 'activities' : 'course', cmids: stored?.cmids ?? [] };
  if (stored?.type !== 'activities') return defaultRule(course);
  const tracked = new Set(pickable(course).map((a) => a.id));
  return { type: 'activities', cmids: (stored.cmids ?? []).filter((id) => tracked.has(id)) };
};

/** Whether nothing could ever finish the course under a rule. */
export const unfinishable = (rule: FinishedRule, course?: CourseInfo): boolean =>
  rule.type === 'course' ? !course?.health.criteria : rule.cmids.length === 0;
