import type { ApplyResult, Flow, FoundCourse, Loaded, Person, PlannedWrite, Scope } from '../model/types';
import { GatewayError, type FlowGateway } from './gateway';

export interface Session {
  wwwroot: string;
  sesskey: string;
}

type Fetch = (input: string, init: RequestInit) => Promise<Response>;

interface AjaxReply {
  error: boolean;
  data?: unknown;
  exception?: { message?: string; errorcode?: string };
}

/** Calls the plugin's web services through lib/ajax/service.php with the session's sesskey. */
export class AjaxGateway implements FlowGateway {
  constructor(
    private readonly session: Session,
    private readonly fetchFn: Fetch = (input, init) => fetch(input, init),
  ) {}

  async load(scope: Scope, id: number, contextid = 0): Promise<Loaded> {
    const reply = await this.call<{ json: string }>('local_flow_get_flow', { scope, id, contextid });
    return JSON.parse(reply.json) as Loaded;
  }

  async preview(scope: Scope, id: number, flow: Flow): Promise<PlannedWrite[]> {
    const reply = await this.call<{ writes: PlannedWrite[] }>('local_flow_preview_flow', { scope, id, flow: JSON.stringify(flow),
      contextid: flow.contextid });
    return reply.writes;
  }

  apply(scope: Scope, id: number, flow: Flow): Promise<ApplyResult> {
    return this.call('local_flow_apply_flow', { scope, id, flow: JSON.stringify(flow), contextid: flow.contextid });
  }

  undo(scope: Scope, id: number): Promise<ApplyResult> {
    return this.call('local_flow_undo_flow', { scope, id });
  }

  async savePath(id: number, contextid: number, flow: Partial<Flow>): Promise<number> {
    return (await this.call<{ id: number }>('local_flow_save_path', { id, contextid, json: JSON.stringify(flow) })).id;
  }

  deletePath(id: number): Promise<ApplyResult> {
    return this.call('local_flow_delete_path', { id });
  }

  searchCourses(query: string, contextid: number): Promise<FoundCourse[]> {
    return this.call('local_flow_search_courses', { query, contextid });
  }

  readCourses(ids: number[], contextid: number): Promise<FoundCourse[]> {
    return this.call('local_flow_search_courses', { query: '', contextid, ids });
  }

  searchPeople(pathid: number, query: string, courseid = 0, contextid = 0): Promise<Person[]> {
    return this.call('local_flow_search_people', { pathid, query, courseid, contextid });
  }

  private async call<T>(methodname: string, args: Record<string, unknown>): Promise<T> {
    const url = `${this.session.wwwroot}/lib/ajax/service.php?sesskey=${encodeURIComponent(this.session.sesskey)}&info=${methodname}`;
    const response = await this.fetchFn(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify([{ index: 0, methodname, args }]),
    });
    if (!response.ok) {
      throw new GatewayError(`HTTP ${response.status}`);
    }
    const replies = (await response.json()) as AjaxReply[] | AjaxReply;
    const reply = Array.isArray(replies) ? replies[0] : replies;
    if (!reply || reply.error) {
      throw new GatewayError(reply?.exception?.message ?? 'Unknown error', reply?.exception?.errorcode ?? '');
    }
    return reply.data as T;
  }
}
