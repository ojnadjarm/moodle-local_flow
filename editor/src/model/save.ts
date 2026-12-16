/** What the Save button needs to know. */
export interface SaveInput { pending: boolean; issues: number; busy: boolean; readonly: boolean }

/** Whether Save can run now, and the string key saying why not. */
export const saveState = ({ pending, issues, busy, readonly }: SaveInput): { enabled: boolean; reason: string } => {
  const reason = readonly ? 'ui:save:readonly' : busy ? 'ui:save:busy' : issues > 0 ? 'ui:save:issues' : !pending ? 'ui:save:nothing' : '';
  return { enabled: reason === '', reason };
};
