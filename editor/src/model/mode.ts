import type { Flow, GateType } from './types';

const ORDER: GateType[] = ['after', 'inorder'];
const RULES: GateType[] = [...ORDER, 'opens', 'closes', 'onlyfor'];

const has = (flow: Flow, types: GateType[]): boolean => flow.steps.some((s) => s.gates.some((g) => types.includes(g.type)));

/** What a course flow sets: nothing (any order), an order, or only dates and groups. */
export const orderState = (flow: Flow): 'none' | 'order' | 'rules' =>
  has(flow, ORDER) ? 'order' : has(flow, RULES) ? 'rules' : 'none';

/** The stored mode follows what is set: nothing set is any order ('free'); a path is always ordered. */
export const inferMode = (flow: Flow): Flow['mode'] =>
  flow.scope === 'path' || orderState(flow) !== 'none' ? 'guided' : 'free';
