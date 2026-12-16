import type { Command } from './commands';
import type { Flow, Loaded, Named, Person } from './types';

export type WhoMode = 'people' | 'group';

/** People picked by hand (the path's own cohort) or a cohort that already exists. */
export const whoMode = (flow: Flow): WhoMode => (Array.isArray(flow.people) ? 'people' : 'group');

/** Groups the path can take; its own group shows as picked people when the user may edit it. */
export const groupChoices = (loaded: Loaded): Named[] =>
  (loaded.cohorts ?? []).filter((c) => !(loaded.who?.canpeople && c.id === loaded.who.own));

/** The list with the found people added once each, in the order they came. */
export const addPeople = (have: Person[], found: Person[]): Person[] => {
  const ids = new Set(have.map((p) => p.id));
  return [...have, ...found.filter((p) => !ids.has(p.id) && ids.add(p.id))];
};

/** Someone takes the path: a group, or at least one person picked. */
export const hasWho = (flow: Pick<Flow, 'cohortid' | 'people'>): boolean => flow.cohortid > 0 || (flow.people?.length ?? 0) > 0;

/** The edit that switches between picked people (as last loaded) and an existing group (none chosen yet). */
export const switchWho = (mode: WhoMode, loaded: Loaded): Command => mode === 'people'
  ? { type: 'people', people: loaded.flow.people ?? [], cohortid: loaded.who?.own ?? 0 }
  : { type: 'people', people: null, cohortid: 0 };
