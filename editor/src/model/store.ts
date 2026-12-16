import type { Flow } from './types';
import { applyCommand, type Command } from './commands';

type Listener = (flow: Flow) => void;

const LIMIT = 100;

/** The flow being edited: commands, local undo and redo, and whether it differs from what was loaded. */
export class FlowStore {
  private current: Flow;
  private baseline: string;
  private past: Flow[] = [];
  private future: Flow[] = [];
  private readonly listeners = new Set<Listener>();

  constructor(flow: Flow) {
    this.current = flow;
    this.baseline = JSON.stringify(flow);
  }

  get flow(): Flow {
    return this.current;
  }

  get canUndo(): boolean {
    return this.past.length > 0;
  }

  get canRedo(): boolean {
    return this.future.length > 0;
  }

  get dirty(): boolean {
    return JSON.stringify(this.current) !== this.baseline;
  }

  /** Svelte store contract. */
  subscribe(listener: Listener): () => void {
    this.listeners.add(listener);
    listener(this.current);
    return () => this.listeners.delete(listener);
  }

  dispatch(cmd: Command): void {
    const next = applyCommand(this.current, cmd);
    if (next === this.current) return;
    this.past.push(this.current);
    if (this.past.length > LIMIT) this.past.shift();
    this.future = [];
    this.set(next);
  }

  undo(): void {
    const previous = this.past.pop();
    if (!previous) return;
    this.future.push(this.current);
    this.set(previous);
  }

  redo(): void {
    const next = this.future.pop();
    if (!next) return;
    this.past.push(this.current);
    this.set(next);
  }

  /** Starts over from a flow Moodle sent; history is cleared. */
  reset(flow: Flow): void {
    this.past = [];
    this.future = [];
    this.baseline = JSON.stringify(flow);
    this.set(flow);
  }

  private set(flow: Flow): void {
    this.current = flow;
    for (const listener of this.listeners) listener(flow);
  }
}
