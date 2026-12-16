import type { ApplyResult, Flow, FoundCourse, Loaded, PlannedWrite, Scope } from '../model/types';

/** Everything the editor asks of Moodle. */
export interface FlowGateway {
  load(scope: Scope, id: number): Promise<Loaded>;
  preview(scope: Scope, id: number, flow: Flow): Promise<PlannedWrite[]>;
  apply(scope: Scope, id: number, flow: Flow): Promise<ApplyResult>;
  undo(scope: Scope, id: number): Promise<ApplyResult>;
  savePath(id: number, contextid: number, flow: Partial<Flow>): Promise<number>;
  deletePath(id: number): Promise<ApplyResult>;
  searchCourses(query: string, contextid: number): Promise<FoundCourse[]>;
}

/** A Moodle error the user can read. */
export class GatewayError extends Error {
  constructor(message: string, readonly errorcode: string = '') {
    super(message);
  }
}
