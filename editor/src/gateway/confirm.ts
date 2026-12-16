/** Asks the user to confirm; resolves true on yes. */
export type Confirm = (title: string, question: string, label: string) => Promise<boolean>;

type Amd = (deps: string[], done: (notification: { saveCancelPromise: (t: string, q: string, l: string) => Promise<unknown> }) => void) => void;

/** Moodle's own save/cancel modal, or the browser's confirm outside Moodle. */
export const moodleConfirm: Confirm = (title, question, label) => {
  const amd = (window as unknown as { require?: Amd }).require;
  if (typeof amd !== 'function') return Promise.resolve(window.confirm(question));
  return new Promise((resolve) => {
    amd(['core/notification'], (notification) => {
      notification.saveCancelPromise(title, question, label).then(() => resolve(true), () => resolve(false));
    });
  });
};
