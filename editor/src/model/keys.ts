/** What a key does on the path editor: take the selected course out, or go back to Path settings. */
export type PathAction = 'remove' | 'back';

interface Key { key: string; ctrlKey: boolean; metaKey: boolean; altKey: boolean }
interface On { tagName: string; isContentEditable: boolean }

const TYPING = ['INPUT', 'SELECT', 'TEXTAREA'];

/** Del or Backspace removes the selected course, Esc goes back; never while typing or with a modifier. */
export const pathKey = (e: Key, on: On, selected: string): PathAction | null => {
  if (!selected || e.ctrlKey || e.metaKey || e.altKey || TYPING.includes(on.tagName) || on.isContentEditable) return null;
  if (e.key === 'Delete' || e.key === 'Backspace') return 'remove';
  if (e.key === 'Escape') return 'back';
  return null;
};
