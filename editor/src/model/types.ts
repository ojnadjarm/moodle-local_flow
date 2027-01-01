export type Scope = 'course' | 'path';
export type StepKind = 'section' | 'cm' | 'course';
export type SourceKind = 'cm' | 'section' | 'course' | 'previous';
export type GateType = 'after' | 'opens' | 'closes' | 'onlyfor' | 'inorder' | 'custom' | 'broken' | 'starts' | 'ends';
export type GateMode = 'done' | 'passed' | 'score' | 'finished';

export interface Source {
  kind: SourceKind;
  id: number;
}

export interface Gate {
  type: GateType;
  show: boolean;
  sources?: Source[];
  mode?: GateMode;
  min?: number;
  time?: number;
  target?: string;
  targetid?: number;
  json?: string;
  meaning?: Record<string, unknown>;
}

export interface Step {
  kind: StepKind;
  instanceid: number;
  gates: Gate[];
  label: string;
  x: number | null;
  y: number | null;
  settings: Record<string, unknown>;
  hash: string;
  needsupdate: boolean;
  sortorder: number;
}

export interface Edge {
  from: string;
  to: string;
  kind: 'after' | 'suggested';
  mode: GateMode;
  anygroup: number;
}

export interface Flow {
  id: number;
  scope: Scope;
  contextid: number;
  courseid: number;
  name: string;
  mode: 'free' | 'guided';
  accesspolicy: string;
  cohortid: number;
  settings: Record<string, unknown>;
  needsupdate: boolean;
  steps: Step[];
  suggested: Edge[];
  /** Paths: people of the path's own group, null when it takes an existing group. */
  people?: Person[] | null;
}

export interface Person {
  id: number;
  name: string;
  /** An identity field the user may see, such as the email. */
  detail?: string;
}

/** The icon core draws for an activity: image, purpose colour, classes. */
export interface ModIcon {
  url: string;
  purpose: string;
  iconclass: string;
  branded: boolean;
  title: string;
}

export interface Target {
  key: string;
  kind: 'section' | 'cm';
  id: number;
  name: string;
  sectionid: number;
  number: number;
  modname: string;
  icon: ModIcon | null;
  visible: boolean;
  tracked: boolean;
  graded: boolean;
  hash: string;
  /** Activity settings in Moodle, for activities. */
  url?: string;
}

export interface Activity {
  id: number;
  name: string;
  modname: string;
  icon: ModIcon;
  /** Has completion conditions in Moodle. */
  tracked: boolean;
  /** The conditions in Moodle's words, e.g. "View", "Receive a grade". */
  conditions: string[];
  /** Its settings in Moodle. */
  url: string;
}

export interface Health {
  siteenabled: boolean;
  enabled: boolean;
  activities: number;
  markable: number;
  /** The course has completion criteria in Moodle. */
  criteria: boolean;
  /** Course completion settings in Moodle. */
  url: string;
}

export interface CourseInfo {
  id: number;
  name: string;
  startdate: number;
  enddate: number;
  health: Health;
  activities: Activity[];
}

export interface Named {
  id: number;
  name: string;
}

export interface Revision {
  id: number;
  summary: string;
  time: number;
  undone: boolean;
}

export interface Loaded {
  flow: Flow;
  targets?: Target[];
  groups?: Named[];
  groupings?: Named[];
  coursestart?: number;
  courses?: CourseInfo[];
  cohorts?: Named[];
  /** Paths: may the user pick people (cohort rights), and the path's own group id, 0 when not made yet. */
  who?: { canpeople: boolean; own: number };
  history: Revision[];
  canundo: boolean;
  readonly: boolean;
}

export interface PlannedWrite {
  kind: string;
  targetid: number;
  label: string;
  now: string;
  after: string;
  conflict: boolean;
  refused: string;
  courseid: number;
  lose: number;
  gain: number;
  sampled: boolean;
  keep: boolean;
}

export interface ApplyResult {
  /** Path id, set when a path was saved. */
  id?: number;
  revisionid: number;
  applied: string[];
  skipped: string[];
}

export interface FoundCourse extends CourseInfo {
  shortname: string;
  category: string;
}

export const stepKey = (s: { kind: string; instanceid: number }): string => `${s.kind}:${s.instanceid}`;
