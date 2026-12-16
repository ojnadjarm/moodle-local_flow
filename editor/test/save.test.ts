import { describe, expect, it } from 'vitest';
import { saveState } from '../src/model/save';

describe('the Save button', () => {
  const ready = { pending: true, issues: 0, busy: false, readonly: false };

  it('saves when there are unsaved edits and no issues', () => {
    expect(saveState(ready)).toEqual({ enabled: true, reason: '' });
  });

  it('is disabled with no edits, saying why', () => {
    expect(saveState({ ...ready, pending: false })).toEqual({ enabled: false, reason: 'ui:save:nothing' });
  });

  it('names issues, read-only and a save in progress before anything else', () => {
    expect(saveState({ ...ready, issues: 2 }).reason).toBe('ui:save:issues');
    expect(saveState({ ...ready, readonly: true, issues: 2 }).reason).toBe('ui:save:readonly');
    expect(saveState({ ...ready, busy: true }).reason).toBe('ui:save:busy');
  });
});
