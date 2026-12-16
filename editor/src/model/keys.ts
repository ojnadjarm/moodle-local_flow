/** What a key does in the editor: take the selected course out of a path, or go back to the level's settings. */
export type PathAction = 'remove' | 'back';

interface Key { key: string; ctrlKey: boolean; metaKey: boolean; altKey: boolean }
interface On { tagName: string; isContentEditable: boolean }

const TYPING = ['INPUT', 'SELECT', 'TEXTAREA'];
const CONTROLS = 'button, a, input, select, textarea, label, [contenteditable="true"]';

/** Del or Backspace removes the selected course (paths only), Esc goes back; never while typing or with a modifier. */
export const pathKey = (e: Key, on: On, selected: string, path: boolean): PathAction | null => {
  if (!selected || e.ctrlKey || e.metaKey || e.altKey || TYPING.includes(on.tagName) || on.isContentEditable) return null;
  if (path && (e.key === 'Delete' || e.key === 'Backspace')) return 'remove';
  if (e.key === 'Escape') return 'back';
  return null;
};

/** Whether a click landed on empty space rather than on a control. */
export const emptySpace = (on: { closest: (selector: string) => unknown }): boolean => !on.closest(CONTROLS);

/** Whether a pointer went more than 4 px between press and click (a drag); no press is a keyboard click. */
export const moved = (from: { x: number; y: number } | null, to: { x: number; y: number }): boolean =>
  !!from && Math.hypot(to.x - from.x, to.y - from.y) > 4;
