/** Runs work each time the user comes back to this tab, for example from a Moodle settings page. */
export const onReturn = (work: () => Promise<void>): (() => void) => {
  const back = (): void => { if (document.visibilityState === 'visible') work().catch(() => undefined); };
  document.addEventListener('visibilitychange', back);
  return () => document.removeEventListener('visibilitychange', back);
};
