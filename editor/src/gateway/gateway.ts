import type { ApplyResult, Flow, FoundCourse, Loaded, Person, PlannedWrite, Scope } from '../model/types';

/** Everything the editor asks of Moodle. */
export interface FlowGateway {
  load(scope: Scope, id: number): Promise<Loaded>;
  preview(scope: Scope, id: number, flow: Flow): Promise<PlannedWrite[]>;
  apply(scope: Scope, id: number, flow: Flow): Promise<ApplyResult>;
  undo(scope: Scope, id: number): Promise<ApplyResult>;
  savePath(id: number, contextid: number, flow: Partial<Flow>): Promise<number>;
  deletePath(id: number): Promise<ApplyResult>;
  searchCourses(query: string, contextid: number): Promise<FoundCourse[]>;
  /** People matching the words, or the learners of a course when courseid is set. */
  searchPeople(pathid: number, query: string, courseid?: number): Promise<Person[]>;
}

/** A Moodle error the user can read. */
export class GatewayError extends Error {
  constructor(message: string, readonly errorcode: string = '') {
    super(message);
  }
}
