import type { ApplyResult, Flow, FoundCourse, Loaded, Person, PlannedWrite, Scope } from '../model/types';
import { stepKey } from '../model/types';
import { GatewayError, type FlowGateway } from './gateway';

const clone = <T>(value: T): T => JSON.parse(JSON.stringify(value)) as T;

/** In-memory gateway for tests and offline previews: one write per changed step, undo restores the last apply. */
export class FakeGateway implements FlowGateway {
  readonly calls: string[] = [];
  private readonly data = new Map<string, Loaded>();
  private readonly undoStack = new Map<string, Flow[]>();
  private nextId = 100;

  constructor(seed: Loaded[] = [], private readonly courses: FoundCourse[] = [], private readonly people: Person[] = []) {
    for (const loaded of seed) this.data.set(this.key(loaded.flow.scope, loaded.flow.scope === 'course' ? loaded.flow.courseid : loaded.flow.id), clone(loaded));
  }

  async load(scope: Scope, id: number, contextid = 0): Promise<Loaded> {
    this.calls.push(`load ${scope} ${id}`);
    if (scope === 'path' && id === 0) return this.blank(contextid);
    return clone(this.get(scope, id));
  }

  async preview(scope: Scope, id: number, flow: Flow): Promise<PlannedWrite[]> {
    this.calls.push(`preview ${scope} ${id}`);
    const base = scope === 'path' && id === 0 ? this.blank(flow.contextid) : this.get(scope, id);
    const stored = new Map(base.flow.steps.map((s) => [stepKey(s), s]));
    return flow.steps
      .filter((s) => JSON.stringify(s.gates) !== JSON.stringify(stored.get(stepKey(s))?.gates ?? []))
      .map((s) => ({
        kind: scope === 'course' ? `availability_${s.kind}` : 'enrol_instance', targetid: s.instanceid, label: s.label || stepKey(s),
        now: `${stored.get(stepKey(s))?.gates.length ?? 0} rules`, after: `${s.gates.length} rules`, conflict: false, refused: '',
        courseid: scope === 'course' ? flow.courseid : s.instanceid, lose: 0, gain: 0, sampled: false,
      }));
  }

  async apply(scope: Scope, id: number, flow: Flow): Promise<ApplyResult> {
    this.calls.push(`apply ${scope} ${id}`);
    if (scope === 'path' && id === 0) {
      id = this.nextId++;
      flow = { ...flow, id };
      this.data.set(this.key(scope, id), { ...this.blank(flow.contextid), flow: { ...this.blank(flow.contextid).flow, id } });
    }
    const loaded = this.get(scope, id);
    const writes = await this.preview(scope, id, flow);
    const stack = this.undoStack.get(this.key(scope, id)) ?? [];
    stack.push(clone(loaded.flow));
    this.undoStack.set(this.key(scope, id), stack);
    loaded.flow = clone(flow);
    loaded.canundo = true;
    loaded.history.unshift({ id: this.nextId++, summary: `Changed ${writes.length} steps`, time: 0, undone: false });
    return { id, revisionid: this.nextId, applied: writes.map((w) => w.label), skipped: [] };
  }

  async undo(scope: Scope, id: number): Promise<ApplyResult> {
    this.calls.push(`undo ${scope} ${id}`);
    const loaded = this.get(scope, id);
    const previous = this.undoStack.get(this.key(scope, id))?.pop();
    if (!previous) return { revisionid: 0, applied: [], skipped: [] };
    loaded.flow = previous;
    loaded.canundo = (this.undoStack.get(this.key(scope, id))?.length ?? 0) > 0;
    return { revisionid: this.nextId++, applied: ['undo'], skipped: [] };
  }

  async savePath(id: number, contextid: number, flow: Partial<Flow>): Promise<number> {
    this.calls.push(`savePath ${id}`);
    const pathid = id || this.nextId++;
    const existing = this.data.get(this.key('path', pathid));
    const base: Flow = existing?.flow ?? { id: pathid, scope: 'path', contextid, courseid: 0, name: '', mode: 'guided', accesspolicy: 'open',
      cohortid: 0, settings: {}, needsupdate: false, steps: [], suggested: [] };
    const saved = { ...base, ...clone(flow), id: pathid, scope: 'path' as const };
    this.data.set(this.key('path', pathid), { ...(existing ?? { courses: [], cohorts: [], history: [], canundo: false, readonly: false }), flow: saved });
    return pathid;
  }

  async deletePath(id: number): Promise<ApplyResult> {
    this.calls.push(`deletePath ${id}`);
    this.data.delete(this.key('path', id));
    return { revisionid: 0, applied: [], skipped: [] };
  }

  async searchCourses(query: string): Promise<FoundCourse[]> {
    this.calls.push(`search ${query}`);
    const q = query.toLowerCase();
    return this.courses.filter((c) => c.name.toLowerCase().includes(q));
  }

  async readCourses(ids: number[]): Promise<FoundCourse[]> {
    return this.courses.filter((c) => ids.includes(c.id));
  }

  async searchPeople(pathid: number, query: string, courseid = 0): Promise<Person[]> {
    this.calls.push(`people ${pathid} ${query} ${courseid}`);
    const q = query.toLowerCase();
    return courseid ? this.people : this.people.filter((p) => q && p.name.toLowerCase().includes(q));
  }

  /** Paths stored so far. */
  get paths(): number {
    return [...this.data.keys()].filter((k) => k.startsWith('path:')).length;
  }

  private blank(contextid: number): Loaded {
    return { flow: { id: 0, scope: 'path', contextid, courseid: 0, name: 'New path', mode: 'guided', accesspolicy: 'hidden', cohortid: 0,
      settings: {}, needsupdate: false, steps: [], suggested: [] }, courses: [], cohorts: [], history: [], canundo: false, readonly: false };
  }

  private key(scope: Scope, id: number): string {
    return `${scope}:${id}`;
  }

  private get(scope: Scope, id: number): Loaded {
    const loaded = this.data.get(this.key(scope, id));
    if (!loaded) throw new GatewayError('Not found', 'notfound');
    return loaded;
  }
}
