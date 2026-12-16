import { describe, expect, it } from 'vitest';
import { pathKey } from '../src/model/keys';

const key = (k: string, mods: Partial<{ ctrlKey: boolean; metaKey: boolean; altKey: boolean }> = {}) => ({ key: k, ctrlKey: false, metaKey: false, altKey: false, ...mods });
const on = (tagName: string, isContentEditable = false) => ({ tagName, isContentEditable });

describe('pathKey', () => {
  it('Del and Backspace take the selected course out', () => {
    expect(pathKey(key('Delete'), on('BUTTON'), 'course:2')).toBe('remove');
    expect(pathKey(key('Backspace'), on('DIV'), 'course:2')).toBe('remove');
  });

  it('never acts while typing in a field', () => {
    for (const tag of ['INPUT', 'SELECT', 'TEXTAREA']) {
      expect(pathKey(key('Delete'), on(tag), 'course:2')).toBeNull();
      expect(pathKey(key('Escape'), on(tag), 'course:2')).toBeNull();
    }
    expect(pathKey(key('Backspace'), on('DIV', true), 'course:2')).toBeNull();
  });

  it('Esc goes back to Path settings', () => {
    expect(pathKey(key('Escape'), on('BUTTON'), 'course:2')).toBe('back');
  });

  it('does nothing with no course selected or with a modifier', () => {
    expect(pathKey(key('Delete'), on('BUTTON'), '')).toBeNull();
    expect(pathKey(key('Escape'), on('BUTTON'), '')).toBeNull();
    expect(pathKey(key('Backspace', { ctrlKey: true }), on('BUTTON'), 'course:2')).toBeNull();
    expect(pathKey(key('Delete', { metaKey: true }), on('BUTTON'), 'course:2')).toBeNull();
  });
});
